#!/usr/bin/env node
/**
 * Load-order checker for the legacy (non-module) JavaScript that vite.config.js
 * concatenates into one classic script (ingameScripts / outgameScripts).
 *
 * All files are treated as ONE script, executed in the given order:
 *   - top-level `function` declarations are hoisted and usable everywhere;
 *   - everything else (var/let/const/class, global assignments, `X.y = …`,
 *     `X.prototype.y = …`, `$.fn.y = …`, `$.extend(…)`, `Object.assign(…)`,
 *     object-literal keys, class members) is defined when it executes.
 *
 * Load-time code (top-level statements, IIFEs, UMD factories, synchronous
 * iterator callbacks and functions called from load-time code, followed
 * transitively) is walked in execution order. A read of a name or member path
 * whose first definition executes later is a violation. Names no file defines
 * (browser globals, libraries loaded elsewhere) are ignored. Code inside other
 * functions (event handlers, $(fn), $(document).ready, setTimeout, …) runs later
 * and is not checked.
 *
 * CLI:    node scripts/check-js-load-order.mjs [--json] [--strict] <file1> <file2> ...
 * Import: import { checkLoadOrder, formatReport } from './scripts/check-js-load-order.mjs'
 *         const { violations, stats } = checkLoadOrder(files, { cwd })
 */
import { readFileSync } from 'node:fs'
import { createRequire } from 'node:module'
import { relative, resolve } from 'node:path'
import { pathToFileURL } from 'node:url'

async function loadParseSync() {
    try {
        return (await import('rolldown/experimental')).parseSync
    } catch {
        const req = createRequire(resolve(process.cwd(), 'package.json'))
        return (await import(pathToFileURL(req.resolve('rolldown/experimental')).href)).parseSync
    }
}

const parseSync = await loadParseSync()

const TDZ_KINDS = new Set(['let', 'const', 'class'])
const GLOBAL_OBJECT = new Set(['window', 'self', 'globalThis'])
// Callbacks passed to these run synchronously, so their bodies are load-time code.
const SYNC_CALLBACK_METHODS = new Set([
    'forEach', 'map', 'filter', 'some', 'every', 'reduce', 'reduceRight', 'find', 'findIndex',
    'findLast', 'findLastIndex', 'flatMap', 'sort', 'each', 'grep',
])
// jQuery methods that return the jQuery object, so `$(x).find(y).plugin()` reads $.fn.plugin.
const JQ_CHAIN_METHODS = new Set([
    'find', 'filter', 'closest', 'parent', 'parents', 'children', 'siblings', 'next', 'prev',
    'nextAll', 'prevAll', 'first', 'last', 'eq', 'not', 'add', 'end', 'each', 'addClass',
    'removeClass', 'toggleClass', 'show', 'hide', 'on', 'off', 'bind', 'unbind', 'delegate',
    'append', 'prepend', 'after', 'before', 'empty', 'remove', 'fadeIn', 'fadeOut', 'slideUp',
    'slideDown', 'off', 'one', 'trigger', 'removeAttr', 'appendTo', 'prependTo',
])
const UMD_GLOBALS = new Set(['define', 'exports', 'module'])
const MAX_OBJECT_DEPTH = 8
const JQ = Symbol('jquery-object')

const isFunctionNode = (n) =>
    n && (n.type === 'FunctionExpression' || n.type === 'ArrowFunctionExpression')

function unparen(n) {
    while (n && (n.type === 'ParenthesizedExpression' || n.type === 'ChainExpression')) n = n.expression
    return n
}

function memberKey(n) {
    if (!n.computed) return n.property.type === 'Identifier' ? n.property.name : null
    const p = unparen(n.property)
    return p.type === 'Literal' && (typeof p.value === 'string' || typeof p.value === 'number')
        ? String(p.value)
        : null
}

function propertyKey(p) {
    if (p.computed) {
        const k = unparen(p.key)
        return k.type === 'Literal' && (typeof k.value === 'string' || typeof k.value === 'number')
            ? String(k.value)
            : null
    }
    if (p.key.type === 'Identifier') return p.key.name
    if (p.key.type === 'Literal') return String(p.key.value)
    return null
}

function patternNames(p, out = []) {
    if (!p) return out
    switch (p.type) {
        case 'Identifier': out.push(p.name); break
        case 'AssignmentPattern': patternNames(p.left, out); break
        case 'RestElement': patternNames(p.argument, out); break
        case 'ArrayPattern': for (const e of p.elements) patternNames(e, out); break
        case 'ObjectPattern':
            for (const prop of p.properties) patternNames(prop.type === 'RestElement' ? prop.argument : prop.value, out)
            break
    }
    return out
}

class Scope {
    constructor(parent) {
        this.parent = parent
        this.vars = new Map()
    }
}

function lookup(scope, name) {
    for (let s = scope; s; s = s.parent) {
        const b = s.vars.get(name)
        if (b) return b
    }
    return null
}

const key = (segs) => segs.join('.')

// base.k with the global object stripped and jQuery canonicalised to $. Paths reached through the
// global object (window.foo, or a parameter bound to window) are tagged viaGlobal.
function extendPath(base, k) {
    let out
    if (base.length === 0 && k === 'jQuery') out = ['$']
    else if (base.length === 0 && GLOBAL_OBJECT.has(k)) out = []
    else out = [...base, k]
    if (base.length === 0 || base.viaGlobal) out.viaGlobal = true
    return out
}

class LoadOrderWalker {
    constructor(files) {
        this.files = files
        this.tick = 0
        this.defs = new Map() // path -> { tick, kind, fi, start }
        this.reads = [] // { tick, segs, fi, start, full, gLen }
        this.globalFns = new Map() // name -> { node, scope: null, fi }
        this.pathFns = new Map() // path -> { node, scope, fi }
        this.walked = new Set()
        this.stack = new Set()
        this.functionsFollowed = 0
        this.topLevelStatements = 0
        this.top = -1 // index of the top-level statement currently executing
    }

    // ---------- events ----------

    def(segs, kind, node, fi) {
        if (!segs || segs.length === 0) return
        const k = key(segs)
        if (!this.defs.has(k)) this.defs.set(k, { tick: this.tick++, top: this.top, kind, fi, start: node.start })
    }

    read(segs, node, ctx, full = false) {
        if (!Array.isArray(segs) || segs.length === 0) return
        let gLen = 0
        if (ctx.guards.length) {
            for (let i = segs.length; i > 0; i--) {
                if (ctx.guards.includes(key(segs.slice(0, i)))) {
                    gLen = i
                    break
                }
            }
        }
        this.reads.push({ tick: this.tick++, top: this.top, segs, viaGlobal: segs.viaGlobal === true, fi: ctx.fi, start: node.start, full, gLen })
    }

    // ---------- name resolution ----------

    resolveId(name, scope) {
        const b = lookup(scope, name)
        if (b) return b.alias ?? null
        if (name === 'undefined') return null
        if (GLOBAL_OBJECT.has(name)) return []
        if (name === 'jQuery') return ['$']
        return [name]
    }

    // Pure: the canonical global path of an expression, or null.
    staticPath(node, scope, ctx) {
        node = unparen(node)
        if (!node) return null
        if (node.type === 'Identifier') return this.resolveId(node.name, scope)
        if (node.type === 'ThisExpression') return ctx.thisPath
        if (node.type === 'MemberExpression') {
            const k = memberKey(node)
            if (k === null) return null
            const base = this.staticPath(node.object, scope, ctx)
            return base ? extendPath(base, k) : null
        }
        if (node.type === 'ConditionalExpression') {
            // "undefined" != typeof window ? window : this
            const c = this.staticPath(node.consequent, scope, ctx)
            const a = this.staticPath(node.alternate, scope, ctx)
            return c && a && key(c) === key(a) && c.length === a.length ? c : null
        }
        return null
    }

    isJqObject(node, scope, ctx) {
        node = unparen(node)
        if (!node || node.type !== 'CallExpression') return false
        const callee = unparen(node.callee)
        const p = this.staticPath(callee, scope, ctx)
        if (p && p.length === 1 && p[0] === '$') return true
        return callee.type === 'MemberExpression' && JQ_CHAIN_METHODS.has(memberKey(callee))
            && this.isJqObject(callee.object, scope, ctx)
    }

    // Visits the non-path parts of a member chain; returns the path (or JQ / null).
    chain(node, scope, ctx) {
        node = unparen(node)
        switch (node.type) {
            case 'Identifier': return this.resolveId(node.name, scope)
            case 'ThisExpression': return ctx.thisPath
            case 'MemberExpression': {
                const k = memberKey(node)
                const base = this.chain(node.object, scope, ctx)
                if (node.computed && k === null) this.visit(node.property, scope, ctx)
                if (base === JQ) return k !== null ? ['$', 'fn', k] : null
                if (base) {
                    if (k !== null) return extendPath(base, k)
                    this.read(base, node, ctx)
                }
                return null
            }
            case 'CallExpression':
                if (this.isJqObject(node, scope, ctx)) {
                    this.visitCall(node, scope, ctx)
                    return JQ
                }
                this.visit(node, scope, ctx)
                return null
            default:
                this.visit(node, scope, ctx)
                return null
        }
    }

    // ---------- guards (existence tests) ----------

    visitGuarded(node, scope, ctx) {
        const n = unparen(node)
        if (n && (n.type === 'Identifier' || n.type === 'MemberExpression' || n.type === 'ThisExpression')) {
            const p = this.chain(n, scope, ctx)
            if (Array.isArray(p)) this.read(p, n, ctx, true)
        } else {
            this.visit(node, scope, ctx)
        }
    }

    // An expression in a test position (if/?:/!/&&-operand): bare paths are existence tests.
    visitTest(node, scope, ctx) {
        const n = unparen(node)
        if (n && n.type === 'LogicalExpression' && n.operator !== '??') {
            this.visitTest(n.left, scope, ctx)
            return this.visitTest(n.right, scope, this.withGuards(ctx, this.guardPaths(n.left, scope, ctx, n.operator === '&&')))
        }
        if (n && n.type === 'UnaryExpression' && n.operator === '!') return this.visitTest(n.argument, scope, ctx)
        return this.visitGuarded(node, scope, ctx)
    }

    isUndefinedLike(n) {
        n = unparen(n)
        return (n.type === 'Identifier' && n.name === 'undefined')
            || (n.type === 'Literal' && (n.value === null || n.value === 'undefined'))
            || (n.type === 'UnaryExpression' && n.operator === 'void')
    }

    // Paths that are known to exist when `test` is truthy (positive) or falsy (negative).
    guardPaths(test, scope, ctx, positive, out = []) {
        const t = unparen(test)
        if (!t) return out
        if (t.type === 'Identifier' || t.type === 'MemberExpression') {
            if (positive) {
                const p = this.staticPath(t, scope, ctx)
                if (p && p.length) out.push(key(p))
            }
        } else if (t.type === 'UnaryExpression' && t.operator === '!') {
            this.guardPaths(t.argument, scope, ctx, !positive, out)
        } else if (t.type === 'LogicalExpression') {
            if ((t.operator === '&&' && positive) || (t.operator === '||' && !positive)) {
                this.guardPaths(t.left, scope, ctx, positive, out)
                this.guardPaths(t.right, scope, ctx, positive, out)
            }
        } else if (t.type === 'BinaryExpression' && ['==', '!=', '===', '!=='].includes(t.operator)) {
            const neq = t.operator[0] === '!'
            for (const [a, b] of [[t.left, t.right], [t.right, t.left]]) {
                const ua = unparen(a)
                const isTypeof = ua.type === 'UnaryExpression' && ua.operator === 'typeof'
                const target = isTypeof ? ua.argument : ua
                if (this.isUndefinedLike(b) && (neq === positive)) {
                    const p = this.staticPath(target, scope, ctx)
                    if (p && p.length) out.push(key(p))
                } else if (isTypeof && unparen(b).type === 'Literal' && unparen(b).value !== 'undefined' && neq !== positive) {
                    const p = this.staticPath(target, scope, ctx)
                    if (p && p.length) out.push(key(p))
                }
            }
        }
        return out
    }

    withGuards(ctx, guards) {
        return guards.length ? { ...ctx, guards: [...ctx.guards, ...guards] } : ctx
    }

    mentionsUmd(node, scope) {
        let found = false
        const walk = (n) => {
            if (found || !n || typeof n !== 'object') return
            if (Array.isArray(n)) return n.forEach(walk)
            if (n.type === 'Identifier' && UMD_GLOBALS.has(n.name) && !lookup(scope, n.name)) {
                found = true
                return
            }
            if (isFunctionNode(n)) return
            for (const k in n) if (k !== 'type' && k !== 'start' && k !== 'end') walk(n[k])
        }
        walk(node)
        return found
    }

    // ---------- expressions ----------

    visit(node, scope, ctx) {
        if (!node) return
        switch (node.type) {
            case 'ParenthesizedExpression':
            case 'ChainExpression':
                return this.visit(node.expression, scope, ctx)
            case 'Identifier': {
                const p = this.resolveId(node.name, scope)
                if (p && p.length) this.read(p, node, ctx)
                return
            }
            case 'ThisExpression':
            case 'Literal':
            case 'Super':
            case 'MetaProperty':
            case 'PrivateIdentifier':
            case 'FunctionExpression':
            case 'ArrowFunctionExpression':
                return // function bodies run later
            case 'MemberExpression': {
                const p = this.chain(node, scope, ctx)
                if (Array.isArray(p)) this.read(p, node, ctx)
                return
            }
            case 'CallExpression': return this.visitCall(node, scope, ctx)
            case 'NewExpression': return this.visitNew(node, scope, ctx)
            case 'AssignmentExpression': return this.visitAssign(node, scope, ctx)
            case 'ClassExpression': return this.visitClass(node, scope, ctx, null)
            case 'ObjectExpression':
                for (const p of node.properties) {
                    if (p.type === 'SpreadElement') this.visit(p.argument, scope, ctx)
                    else {
                        if (p.computed) this.visit(p.key, scope, ctx)
                        if (p.kind === 'init') this.visit(p.value, scope, ctx)
                    }
                }
                return
            case 'UnaryExpression':
                if (node.operator === 'typeof') return this.visitGuarded(node.argument, scope, ctx)
                if (node.operator === '!') return this.visitTest(node.argument, scope, ctx)
                return this.visit(node.argument, scope, ctx)
            case 'LogicalExpression': {
                this.visitTest(node.left, scope, ctx)
                const g = this.guardPaths(node.left, scope, ctx, node.operator === '&&')
                return this.visit(node.right, scope, this.withGuards(ctx, node.operator === '??' ? [] : g))
            }
            case 'BinaryExpression':
                if (['==', '!=', '===', '!=='].includes(node.operator)) {
                    if (this.isUndefinedLike(node.right)) {
                        this.visitGuarded(node.left, scope, ctx)
                        return
                    }
                    if (this.isUndefinedLike(node.left)) {
                        this.visitGuarded(node.right, scope, ctx)
                        return
                    }
                }
                this.visit(node.left, scope, ctx)
                return this.visit(node.right, scope, ctx)
            case 'ConditionalExpression': {
                if (this.mentionsUmd(node.test, scope)) return this.visit(node.alternate, scope, ctx)
                this.visitTest(node.test, scope, ctx)
                this.visit(node.consequent, scope, this.withGuards(ctx, this.guardPaths(node.test, scope, ctx, true)))
                return this.visit(node.alternate, scope, this.withGuards(ctx, this.guardPaths(node.test, scope, ctx, false)))
            }
            case 'UpdateExpression': return this.visit(node.argument, scope, ctx)
            case 'TaggedTemplateExpression':
                this.visit(node.tag, scope, ctx)
                return this.visit(node.quasi, scope, ctx)
            default:
                // Generic: SequenceExpression, ArrayExpression, TemplateLiteral, SpreadElement, Await, Yield, …
                for (const k in node) {
                    if (k === 'type' || k === 'start' || k === 'end') continue
                    const v = node[k]
                    if (Array.isArray(v)) {
                        for (const c of v) if (c && typeof c.type === 'string') this.visit(c, scope, ctx)
                    } else if (v && typeof v.type === 'string') {
                        this.visit(v, scope, ctx)
                    }
                }
        }
    }

    visitArgs(args, scope, ctx, syncCallbacks) {
        for (const a of args) {
            const u = unparen(a)
            if (isFunctionNode(u)) {
                if (syncCallbacks) this.walkFunction({ node: u, scope, fi: ctx.fi }, [], scope, ctx, null)
            } else {
                this.visit(a.type === 'SpreadElement' ? a.argument : a, scope, ctx)
            }
        }
    }

    // Function value a callee refers to, if it is known (for following load-time calls).
    calleeTarget(callee, scope, ctx) {
        callee = unparen(callee)
        if (callee.type === 'Identifier') {
            const b = lookup(scope, callee.name)
            if (b) return b.fn ? { target: b.fn, thisPath: [] } : null
            const fn = this.globalFns.get(callee.name) ?? this.pathFns.get(callee.name)
            return fn ? { target: fn, thisPath: [] } : null
        }
        if (callee.type === 'MemberExpression') {
            const p = this.staticPath(callee, scope, ctx)
            if (p && p.length) {
                const fn = this.pathFns.get(key(p)) ?? (p.length === 1 ? this.globalFns.get(p[0]) : null)
                if (fn) return { target: fn, thisPath: p.slice(0, -1) }
            }
        }
        return null
    }

    visitCall(node, scope, ctx) {
        const callee = unparen(node.callee)
        const args = node.arguments

        // IIFE: (function(){})(), !function(){}(), (() => {})()
        if (isFunctionNode(callee)) {
            this.visitArgs(args, scope, ctx, false)
            const thisPath = callee.type === 'ArrowFunctionExpression' ? ctx.thisPath : []
            return this.walkFunction({ node: callee, scope, fi: ctx.fi }, args, scope, ctx, thisPath)
        }

        // fn.call(thisArg, …) / fn.apply(thisArg, …)
        if (callee.type === 'MemberExpression' && !callee.computed
            && (callee.property.name === 'call' || callee.property.name === 'apply')) {
            const obj = unparen(callee.object)
            const t = isFunctionNode(obj) ? { target: { node: obj, scope, fi: ctx.fi } } : this.calleeTarget(obj, scope, ctx)
            if (t) {
                if (!isFunctionNode(obj)) this.visit(obj, scope, ctx)
                this.visitArgs(args, scope, ctx, false)
                const thisPath = args.length ? this.staticPath(args[0], scope, ctx) : []
                const callArgs = callee.property.name === 'call' ? args.slice(1) : []
                return this.walkFunction(t.target, callArgs, scope, ctx, thisPath)
            }
        }

        const t = this.calleeTarget(callee, scope, ctx)
        this.visit(callee, scope, ctx)
        const sync = callee.type === 'MemberExpression' && SYNC_CALLBACK_METHODS.has(memberKey(callee))
        this.visitArgs(args, scope, ctx, sync)
        if (t) this.walkFunction(t.target, args, scope, ctx, t.thisPath)
        this.callDefs(node, callee, scope, ctx)
    }

    visitNew(node, scope, ctx) {
        const callee = unparen(node.callee)
        if (isFunctionNode(callee)) {
            this.visitArgs(node.arguments, scope, ctx, false)
            return this.walkFunction({ node: callee, scope, fi: ctx.fi }, node.arguments, scope, ctx, null)
        }
        const t = this.calleeTarget(callee, scope, ctx)
        this.visit(callee, scope, ctx)
        this.visitArgs(node.arguments, scope, ctx, false)
        if (t) this.walkFunction(t.target, node.arguments, scope, ctx, null)
    }

    // Definitions made by well-known calls.
    callDefs(node, callee, scope, ctx) {
        const cp = this.staticPath(callee, scope, ctx)
        if (!cp) return
        const ck = key(cp)
        const args = node.arguments
        if (ck === '$.extend' || ck === '$.fn.extend' || ck === 'Object.assign') {
            let i = 0
            if (ck === '$.extend' && args[0] && unparen(args[0]).type === 'Literal' && typeof unparen(args[0]).value === 'boolean') i = 1
            let target
            let objs
            if (ck === '$.fn.extend') {
                target = ['$', 'fn']
                objs = args
            } else if (ck === '$.extend' && args.length - i === 1) {
                target = ['$']
                objs = [args[i]]
            } else {
                target = args[i] ? this.staticPath(args[i], scope, ctx) : null
                objs = args.slice(i + 1)
            }
            if (target) for (const o of objs) this.defineObjectKeys(target, unparen(o), scope, ctx, 0)
        } else if (ck === 'Object.defineProperty' && args.length >= 2) {
            const target = this.staticPath(args[0], scope, ctx)
            const k = unparen(args[1])
            if (target && k.type === 'Literal' && typeof k.value === 'string') this.def([...target, k.value], 'member', node, ctx.fi)
        } else if (ck === '$.widget' && args.length >= 2) {
            const n = unparen(args[0])
            if (n.type === 'Literal' && typeof n.value === 'string' && n.value.includes('.')) {
                const [ns, name] = n.value.split('.')
                this.def(['$', ns, name], 'member', node, ctx.fi)
                this.def(['$', 'fn', name], 'member', node, ctx.fi)
            }
        }
    }

    // ---------- definitions ----------

    unwrapValue(v) {
        for (;;) {
            v = unparen(v)
            if (!v) return v
            if (v.type === 'AssignmentExpression' && v.operator === '=') v = v.right
            else if (v.type === 'LogicalExpression' && (v.operator === '||' || v.operator === '??')) v = v.right
            else return v
        }
    }

    defineObjectKeys(segs, obj, scope, ctx, depth) {
        if (!obj || obj.type !== 'ObjectExpression' || depth > MAX_OBJECT_DEPTH) return
        for (const p of obj.properties) {
            if (p.type !== 'Property') continue
            const k = propertyKey(p)
            if (k === null) continue
            const sub = [...segs, k]
            this.def(sub, 'member', p, ctx.fi)
            if (p.kind === 'init') this.defineValue(sub, p.value, scope, ctx, depth + 1)
        }
    }

    // Records sub-definitions implied by the value assigned to `segs`.
    defineValue(segs, value, scope, ctx, depth = 0) {
        const v = this.unwrapValue(value)
        if (!v || !segs.length) return
        const k = key(segs)
        switch (v.type) {
            case 'ObjectExpression':
                return this.defineObjectKeys(segs, v, scope, ctx, depth)
            case 'FunctionExpression':
                this.def([...segs, 'prototype'], 'member', v, ctx.fi)
                this.pathFns.set(k, { node: v, scope, fi: ctx.fi })
                return
            case 'ArrowFunctionExpression':
                this.pathFns.set(k, { node: v, scope, fi: ctx.fi })
                return
            case 'ClassExpression':
                this.defineClassMembers(segs, v, ctx)
                this.pathFns.set(k, { node: v, scope, fi: ctx.fi })
                return
            case 'Identifier': {
                const b = lookup(scope, v.name)
                const fn = b ? b.fn : (this.globalFns.get(v.name) ?? null)
                if (fn) {
                    if (fn.node.type !== 'ArrowFunctionExpression') this.def([...segs, 'prototype'], 'member', v, ctx.fi)
                    this.pathFns.set(k, fn)
                }
            }
        }
    }

    defineClassMembers(segs, cls, ctx) {
        this.def([...segs, 'prototype'], 'member', cls, ctx.fi)
        for (const m of cls.body.body) {
            if (m.type !== 'MethodDefinition' && m.type !== 'PropertyDefinition') continue
            if (m.kind === 'constructor') continue
            const k = propertyKey(m)
            if (k === null) continue
            if (m.static) this.def([...segs, k], 'member', m, ctx.fi)
            else if (m.type === 'MethodDefinition') this.def([...segs, 'prototype', k], 'member', m, ctx.fi)
        }
    }

    // Binding-level definition of `name` (from a declaration or assignment).
    bindName(name, kind, valueNode, node, scope, ctx, declScope) {
        if (declScope) {
            const b = lookup(declScope, name)
            if (b) this.updateBinding(b, valueNode, scope, ctx)
            return
        }
        this.def([name], kind, node, ctx.fi)
        if (valueNode) this.defineValue([name], valueNode, scope, ctx)
    }

    updateBinding(b, valueNode, scope, ctx) {
        const v = this.unwrapValue(valueNode)
        b.fn = null
        b.alias = null
        if (!v) return
        if (isFunctionNode(v) || v.type === 'ClassExpression') b.fn = { node: v, scope, fi: ctx.fi }
        else if (v.type === 'Identifier' && lookup(scope, v.name)?.fn) b.fn = lookup(scope, v.name).fn
        else b.alias = this.staticPath(v, scope, ctx)
    }

    visitAssign(node, scope, ctx) {
        const left = unparen(node.left)
        const op = node.operator
        if (left.type === 'Identifier') {
            const b = lookup(scope, left.name)
            if (op !== '=') {
                if (op === '||=' || op === '??=') this.visitGuarded(left, scope, ctx)
                else this.visit(left, scope, ctx)
            }
            this.visit(node.right, scope, ctx)
            if (b) {
                if (op === '=') this.updateBinding(b, node.right, scope, ctx)
                return
            }
            const p = this.resolveId(left.name, scope)
            if (p && p.length) {
                this.def(p, 'assign', left, ctx.fi)
                if (op === '=') this.defineValue(p, node.right, scope, ctx)
            }
            return
        }
        if (left.type === 'MemberExpression') {
            const k = memberKey(left)
            const base = this.chain(left.object, scope, ctx) // reads X.a for X.a.b = …
            if (left.computed && k === null) this.visit(left.property, scope, ctx)
            const target = Array.isArray(base) && k !== null ? extendPath(base, k) : null
            if (Array.isArray(base) && base.length) this.read(base, left.object, ctx)
            if (op !== '=' && target) this.read(target, left, ctx, op === '||=' || op === '??=')
            this.visit(node.right, scope, ctx)
            if (target && target.length) {
                this.def(target, 'member', left, ctx.fi)
                if (op === '=') this.defineValue(target, node.right, scope, ctx)
            }
            return
        }
        // Destructuring assignment
        this.visitPattern(left, scope, ctx)
        this.visit(node.right, scope, ctx)
        for (const name of patternNames(left)) {
            if (!lookup(scope, name)) this.def([name], 'assign', left, ctx.fi)
        }
    }

    visitPattern(p, scope, ctx) {
        if (!p) return
        switch (p.type) {
            case 'AssignmentPattern':
                this.visitPattern(p.left, scope, ctx)
                return this.visit(p.right, scope, ctx)
            case 'ArrayPattern': for (const e of p.elements) this.visitPattern(e, scope, ctx); return
            case 'ObjectPattern':
                for (const prop of p.properties) {
                    if (prop.type === 'RestElement') this.visitPattern(prop.argument, scope, ctx)
                    else {
                        if (prop.computed) this.visit(prop.key, scope, ctx)
                        this.visitPattern(prop.value, scope, ctx)
                    }
                }
                return
            case 'RestElement': return this.visitPattern(p.argument, scope, ctx)
            case 'MemberExpression': return this.visit(p.object, scope, ctx)
        }
    }

    visitClass(node, scope, ctx, declScope) {
        if (node.superClass) this.visit(node.superClass, scope, ctx)
        const name = node.id?.name
        let segs = null
        if (node.type === 'ClassDeclaration' && name) {
            if (declScope) {
                const b = lookup(declScope, name)
                if (b) b.fn = { node, scope, fi: ctx.fi }
            } else {
                segs = [name]
                this.def(segs, 'class', node, ctx.fi)
                this.defineClassMembers(segs, node, ctx)
                this.pathFns.set(name, { node, scope, fi: ctx.fi })
            }
        }
        for (const m of node.body.body) {
            if (m.computed && m.key) this.visit(m.key, scope, ctx)
            if (!m.static) continue
            const sctx = { ...ctx, thisPath: segs, guards: [] }
            if (m.type === 'PropertyDefinition' && m.value) this.visit(m.value, scope, sctx)
            else if (m.type === 'StaticBlock') this.walkBody(m.body, new Scope(scope), sctx, true)
        }
    }

    // ---------- functions ----------

    bindArg(arg, callerScope, callerCtx) {
        if (!arg) return {}
        const a = unparen(arg)
        if (isFunctionNode(a)) return { fn: { node: a, scope: callerScope, fi: callerCtx.fi } }
        if (a.type === 'Identifier') {
            const b = lookup(callerScope, a.name)
            if (b?.fn) return { fn: b.fn }
            if (!b && this.globalFns.has(a.name)) return { fn: this.globalFns.get(a.name), alias: [a.name] }
        }
        const p = this.staticPath(a, callerScope, callerCtx)
        return p ? { alias: p } : {}
    }

    walkFunction(target, argNodes, callerScope, callerCtx, thisPath) {
        let fn = target.node
        if (fn.type === 'ClassDeclaration' || fn.type === 'ClassExpression') {
            const ctor = fn.body.body.find((m) => m.type === 'MethodDefinition' && m.kind === 'constructor')
            if (!ctor) return
            fn = ctor.value
        }
        if (this.walked.has(fn) || this.stack.has(fn)) return
        this.walked.add(fn)
        this.stack.add(fn)
        this.functionsFollowed++

        const fs = new Scope(target.scope)
        const isArrow = fn.type === 'ArrowFunctionExpression'
        if (fn.type === 'FunctionExpression' && fn.id) fs.vars.set(fn.id.name, { fn: { node: fn, scope: target.scope, fi: target.fi } })
        if (!isArrow) fs.vars.set('arguments', {})
        fn.params.forEach((p, i) => {
            if (p.type === 'Identifier') fs.vars.set(p.name, this.bindArg(argNodes[i], callerScope, callerCtx))
            else for (const n of patternNames(p)) fs.vars.set(n, {})
        })
        const ctx = { fi: target.fi, thisPath: isArrow ? callerCtx.thisPath : thisPath, guards: [] }
        for (const p of fn.params) if (p.type !== 'Identifier') this.visitPattern(p, fs, ctx)
        if (fn.body.type === 'BlockStatement') this.walkBody(fn.body.body, fs, ctx, true)
        else this.visit(fn.body, fs, ctx)
        this.stack.delete(fn)
    }

    // Hoists var / function / lexical declarations of a function body into `fs`.
    hoistFunctionScope(stmts, fs, fi) {
        const hoistVars = (s) => {
            if (!s) return
            switch (s.type) {
                case 'VariableDeclaration':
                    if (s.kind === 'var') for (const d of s.declarations) for (const n of patternNames(d.id)) if (!fs.vars.has(n)) fs.vars.set(n, {})
                    return
                case 'IfStatement': hoistVars(s.consequent); hoistVars(s.alternate); return
                case 'BlockStatement': s.body.forEach(hoistVars); return
                case 'ForStatement': hoistVars(s.init); hoistVars(s.body); return
                case 'ForInStatement':
                case 'ForOfStatement': hoistVars(s.left); hoistVars(s.body); return
                case 'WhileStatement':
                case 'DoWhileStatement':
                case 'LabeledStatement':
                case 'WithStatement': hoistVars(s.body); return
                case 'TryStatement': hoistVars(s.block); hoistVars(s.handler?.body); hoistVars(s.finalizer); return
                case 'SwitchStatement': for (const c of s.cases) c.consequent.forEach(hoistVars)
            }
        }
        stmts.forEach(hoistVars)
        this.declareLexical(stmts, fs, fi)
    }

    // Declares let/const/class/function declared directly in `stmts` into `scope`.
    declareLexical(stmts, scope, fi) {
        for (const s of stmts) {
            if (s.type === 'FunctionDeclaration' && s.id) scope.vars.set(s.id.name, { fn: { node: s, scope, fi } })
            else if (s.type === 'ClassDeclaration' && s.id) scope.vars.set(s.id.name, {})
            else if (s.type === 'VariableDeclaration' && s.kind !== 'var') for (const d of s.declarations) for (const n of patternNames(d.id)) scope.vars.set(n, {})
        }
    }

    hasLexical(stmts) {
        return stmts.some((s) => s.type === 'FunctionDeclaration' || s.type === 'ClassDeclaration'
            || (s.type === 'VariableDeclaration' && s.kind !== 'var'))
    }

    walkBody(stmts, scope, ctx, isFunctionScope) {
        if (isFunctionScope) this.hoistFunctionScope(stmts, scope, ctx.fi)
        const c = isFunctionScope ? { ...ctx, fnScope: scope } : ctx
        for (const s of stmts) this.stmt(s, scope, c)
    }

    blockScope(stmts, scope, ctx) {
        if (!this.hasLexical(stmts)) return scope
        const bs = new Scope(scope)
        this.declareLexical(stmts, bs, ctx.fi)
        return bs
    }

    stmt(s, scope, ctx) {
        if (!s) return
        switch (s.type) {
            case 'ExpressionStatement': return this.visit(s.expression, scope, ctx)
            case 'VariableDeclaration': return this.varDecl(s, scope, ctx)
            case 'FunctionDeclaration': return // hoisted
            case 'ClassDeclaration': return this.visitClass(s, scope, ctx, scope)
            case 'IfStatement': {
                if (this.mentionsUmd(s.test, scope)) return this.stmt(s.alternate, scope, ctx)
                this.visitTest(s.test, scope, ctx)
                this.stmt(s.consequent, scope, this.withGuards(ctx, this.guardPaths(s.test, scope, ctx, true)))
                return this.stmt(s.alternate, scope, this.withGuards(ctx, this.guardPaths(s.test, scope, ctx, false)))
            }
            case 'BlockStatement': {
                const bs = this.blockScope(s.body, scope, ctx)
                for (const x of s.body) this.stmt(x, bs, ctx)
                return
            }
            case 'ForStatement': {
                const fsc = s.init?.type === 'VariableDeclaration' ? this.blockScope([s.init], scope, ctx) : scope
                if (s.init) {
                    if (s.init.type === 'VariableDeclaration') this.stmt(s.init, fsc, ctx)
                    else this.visit(s.init, fsc, ctx)
                }
                this.visit(s.test, fsc, ctx)
                this.stmt(s.body, fsc, ctx)
                return this.visit(s.update, fsc, ctx)
            }
            case 'ForInStatement':
            case 'ForOfStatement': {
                this.visit(s.right, scope, ctx)
                const fsc = s.left.type === 'VariableDeclaration' ? this.blockScope([s.left], scope, ctx) : scope
                if (s.left.type !== 'VariableDeclaration') this.visitPattern(s.left, scope, ctx)
                return this.stmt(s.body, fsc, ctx)
            }
            case 'WhileStatement':
                this.visitTest(s.test, scope, ctx)
                return this.stmt(s.body, scope, ctx)
            case 'DoWhileStatement':
                this.stmt(s.body, scope, ctx)
                return this.visit(s.test, scope, ctx)
            case 'TryStatement': {
                this.stmt(s.block, scope, ctx)
                if (s.handler) {
                    const hs = new Scope(scope)
                    for (const n of patternNames(s.handler.param)) hs.vars.set(n, {})
                    this.stmt(s.handler.body, hs, ctx)
                }
                return this.stmt(s.finalizer, scope, ctx)
            }
            case 'SwitchStatement': {
                this.visit(s.discriminant, scope, ctx)
                const all = s.cases.flatMap((c) => c.consequent)
                const bs = this.blockScope(all, scope, ctx)
                for (const c of s.cases) {
                    this.visit(c.test, bs, ctx)
                    for (const x of c.consequent) this.stmt(x, bs, ctx)
                }
                return
            }
            case 'ReturnStatement':
            case 'ThrowStatement':
                return this.visit(s.argument, scope, ctx)
            case 'LabeledStatement': return this.stmt(s.body, scope, ctx)
            case 'WithStatement':
                this.visit(s.object, scope, ctx)
                return this.stmt(s.body, scope, ctx)
            default:
                return // Empty, Break, Continue, Debugger, Directive-less
        }
    }

    varDecl(s, scope, ctx) {
        // var goes to the function scope (null = global); let/const to the current block scope.
        const declScope = s.kind === 'var' ? ctx.fnScope ?? null : scope
        for (const d of s.declarations) {
            if (d.init) this.visit(d.init, scope, ctx)
            if (d.id.type === 'Identifier') {
                if (d.init || s.kind !== 'var') this.bindName(d.id.name, s.kind, d.init, d.id, scope, ctx, declScope)
            } else {
                this.visitPattern(d.id, scope, ctx)
                if (!declScope) for (const n of patternNames(d.id)) this.def([n], s.kind, d.id, ctx.fi)
            }
        }
    }

    // ---------- driver ----------

    run() {
        // Top-level function declarations of every file are hoisted to the start; in one script the
        // last declaration of a name wins, also for calls that come before it.
        this.files.forEach((f, fi) => {
            for (const s of f.ast.body) {
                if (s.type === 'FunctionDeclaration' && s.id) {
                    this.globalFns.set(s.id.name, { node: s, scope: null, fi })
                    this.def([s.id.name], 'function', s, fi)
                    this.def([s.id.name, 'prototype'], 'function', s, fi)
                }
            }
        })
        for (const d of this.defs.values()) d.tick = -1
        this.files.forEach((f, fi) => {
            const ctx = { fi, thisPath: [], guards: [], fnScope: null }
            this.topLevelStatements += f.ast.body.length
            for (const s of f.ast.body) {
                this.top++
                this.stmt(s, null, ctx)
            }
        })
    }

    // A member path read and then first defined while the same top-level statement executes is not
    // reported unless `strict`: their order is fixed by that statement and cannot change when files
    // are split or reordered, and it is the "wrap the existing value" pattern
    // ($.fn.show = (function (orig) { … })($.fn.show)) for members defined by untracked code (jQuery
    // core), or `var _$ = window.$` before `window.$ = jQuery`. Bare global names are always
    // reported (window.Echo = new Echo() before laravel-echo).
    violations(strict = false) {
        const out = []
        const seen = new Set()
        for (const r of this.reads) {
            if (r.segs[0] !== '$' && !this.defs.has(r.segs[0])) continue // root never defined here: external
            if (r.gLen > 0) {
                // Inside an existence test (if (typeof X !== 'undefined') { X.run() }): if X does not
                // exist yet the guarded code does not run, so nothing below X is read either.
                const g = this.defs.get(key(r.segs.slice(0, r.gLen)))
                if (g && g.tick > r.tick && !TDZ_KINDS.has(g.kind)) continue
            }
            for (let i = 1; i <= r.segs.length; i++) {
                if (i <= r.gLen) continue
                const k = key(r.segs.slice(0, i))
                const d = this.defs.get(k)
                if (!d || d.tick < r.tick) continue
                if (!strict && (i > 1 || r.viaGlobal) && d.top === r.top) continue
                if (i === r.segs.length && r.full && !TDZ_KINDS.has(d.kind)) continue
                const id = `${r.fi}:${r.start}:${k}`
                if (!seen.has(id)) {
                    seen.add(id)
                    out.push({ type: 'order', path: k, use: this.loc(r.fi, r.start), def: this.loc(d.fi, d.start), defKind: d.kind })
                }
                break
            }
        }
        return out
    }

    loc(fi, offset) {
        const f = this.files[fi]
        const ls = f.lineStarts
        let lo = 0
        let hi = ls.length - 1
        while (lo < hi) {
            const mid = (lo + hi + 1) >> 1
            if (ls[mid] <= offset) lo = mid
            else hi = mid - 1
        }
        return { file: f.rel, line: lo + 1, column: offset - ls[lo] + 1 }
    }
}

function lineStarts(src) {
    const out = [0]
    for (let i = 0; i < src.length; i++) if (src.charCodeAt(i) === 10) out.push(i + 1)
    return out
}

// Duplicate top-level lexical declarations are a SyntaxError for the whole concatenated script.
function redeclarations(walker) {
    const out = []
    const lexical = new Map()
    const other = new Map()
    walker.files.forEach((f, fi) => {
        const varNames = []
        const collectVars = (s) => {
            if (!s) return
            if (s.type === 'VariableDeclaration' && s.kind === 'var') {
                for (const d of s.declarations) for (const n of patternNames(d.id)) varNames.push([n, d.id.start])
            } else if (['IfStatement', 'BlockStatement', 'ForStatement', 'ForInStatement', 'ForOfStatement', 'WhileStatement',
                'DoWhileStatement', 'LabeledStatement', 'TryStatement', 'SwitchStatement'].includes(s.type)) {
                for (const k of ['consequent', 'alternate', 'body', 'init', 'left', 'block', 'finalizer']) {
                    const v = s[k]
                    if (Array.isArray(v)) v.forEach(collectVars)
                    else if (v && typeof v.type === 'string') collectVars(v)
                }
                if (s.handler) collectVars(s.handler.body)
                if (s.cases) for (const c of s.cases) c.consequent.forEach(collectVars)
            }
        }
        for (const s of f.ast.body) {
            if ((s.type === 'ClassDeclaration' && s.id) || (s.type === 'VariableDeclaration' && s.kind !== 'var')) {
                const names = s.type === 'ClassDeclaration' ? [[s.id.name, s.start]] : s.declarations.flatMap((d) => patternNames(d.id).map((n) => [n, d.id.start]))
                for (const [n, start] of names) {
                    const here = walker.loc(fi, start)
                    const prev = lexical.get(n) ?? other.get(n)
                    if (prev) out.push({ type: 'redeclare', path: n, use: here, def: prev, message: `top-level \`${n}\` is declared twice; the concatenated script fails with a SyntaxError` })
                    else lexical.set(n, here)
                }
            } else if (s.type === 'FunctionDeclaration' && s.id) {
                varNames.push([s.id.name, s.start])
            } else {
                collectVars(s)
            }
        }
        for (const [n, start] of varNames) {
            const here = walker.loc(fi, start)
            if (lexical.has(n)) out.push({ type: 'redeclare', path: n, use: here, def: lexical.get(n), message: `\`${n}\` is declared with var/function and with let/const/class at top level; the concatenated script fails with a SyntaxError` })
            else if (!other.has(n)) other.set(n, here)
        }
    })
    return out
}

/**
 * @param {string[]} files ordered list of script paths (relative to options.cwd)
 * @param {{ cwd?: string, strict?: boolean, details?: boolean }} [options] strict: also compare
 *        reads and definitions made within the same top-level statement; details: add
 *        result.details with every tracked definition and load-time read
 * @returns {{ violations: object[], stats: object }}
 */
export function checkLoadOrder(files, options = {}) {
    const cwd = options.cwd ?? process.cwd()
    const started = Date.now()
    const parsed = []
    const violations = []
    for (const file of files) {
        const abs = resolve(cwd, file)
        const rel = relative(cwd, abs) || file
        let src
        try {
            src = readFileSync(abs, 'utf-8')
        } catch (e) {
            violations.push({ type: 'read', use: { file: rel, line: 0, column: 0 }, message: `cannot read file: ${e.message}` })
            continue
        }
        const res = parseSync(abs, src, { sourceType: 'script', lang: 'js' })
        const f = { rel, src, ast: res.program, lineStarts: lineStarts(src) }
        const errors = res.errors.filter((e) => e.severity !== 'Warning')
        if (errors.length) {
            const tmp = new LoadOrderWalker([f])
            for (const e of errors) {
                const at = e.labels?.[0]?.start ?? 0
                violations.push({ type: 'parse', use: tmp.loc(0, at), message: `parse error: ${e.message}` })
            }
            continue
        }
        parsed.push(f)
    }

    const walker = new LoadOrderWalker(parsed)
    walker.run()
    violations.push(...redeclarations(walker), ...walker.violations(options.strict === true))

    const result = {
        violations,
        stats: {
            files: files.length,
            topLevelStatements: walker.topLevelStatements,
            definedPaths: walker.defs.size,
            loadTimeReads: walker.reads.length,
            functionsFollowed: walker.functionsFollowed,
            ms: Date.now() - started,
        },
    }
    if (options.details) {
        // Debugging aid: every tracked definition and load-time read with its location.
        result.details = {
            defs: [...walker.defs].map(([path, d]) => ({ path, kind: d.kind, ...(d.tick < 0 ? { hoisted: true } : {}), ...walker.loc(d.fi, d.start) })),
            reads: walker.reads.map((r) => ({ path: key(r.segs), ...walker.loc(r.fi, r.start) })),
        }
    }
    return result
}

const KIND_LABEL = {
    function: 'function declaration',
    var: 'var',
    let: 'let',
    const: 'const',
    class: 'class',
    assign: 'global assignment',
    member: 'member definition',
}

export function formatReport({ violations, stats }) {
    const lines = []
    const s = stats
    const summary = `${s.files} files, ${s.topLevelStatements} top-level statements, ${s.definedPaths} defined names/paths, `
        + `${s.loadTimeReads} load-time reads checked, ${s.functionsFollowed} load-time functions followed (${s.ms} ms)`
    if (!violations.length) return `JS load order OK: ${summary}`
    lines.push(`JS load order: ${violations.length} violation(s)`)
    for (const v of violations) {
        const at = `${v.use.file}:${v.use.line}:${v.use.column}`
        if (v.type === 'order') {
            lines.push(`  ${at}  reads \`${v.path}\` at load time before it is defined`)
            lines.push(`      first defined at ${v.def.file}:${v.def.line} (${KIND_LABEL[v.defKind] ?? v.defKind})`)
        } else if (v.type === 'redeclare') {
            lines.push(`  ${at}  ${v.message}`)
            lines.push(`      first declared at ${v.def.file}:${v.def.line}`)
        } else {
            lines.push(`  ${at}  ${v.message}`)
        }
    }
    lines.push(summary)
    return lines.join('\n')
}

if (process.argv[1] && import.meta.url === pathToFileURL(resolve(process.argv[1])).href) {
    const args = process.argv.slice(2)
    const json = args.includes('--json')
    const strict = args.includes('--strict')
    const files = args.filter((a) => a !== '--json' && a !== '--strict')
    if (!files.length) {
        console.error('usage: node scripts/check-js-load-order.mjs [--json] [--strict] <file1> <file2> ...')
        process.exit(2)
    }
    const result = checkLoadOrder(files, { strict })
    if (json) console.log(JSON.stringify(result, null, 2))
    else console.log(formatReport(result))
    process.exit(result.violations.length ? 1 : 0)
}
