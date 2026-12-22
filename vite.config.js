import { defineConfig, minifySync } from 'vite'
import laravel from 'laravel-vite-plugin'
import { checkLoadOrder, formatReport } from './scripts/check-js-load-order.mjs'
import { readFileSync, writeFileSync, mkdirSync, readdirSync, statSync } from 'node:fs'
import { resolve, relative } from 'node:path'
import { createHash } from 'node:crypto'
import { gzipSync, brotliCompressSync, constants as zlibConstants } from 'node:zlib'

/**
 * The OGame client code, one file per feature in resources/js/ingame/ogame/, in name (= load) order.
 */
function ogameClientFiles() {
    const dir = 'resources/js/ingame/ogame'
    return readdirSync(resolve(dir))
        .filter(f => f.endsWith('.js'))
        .sort()
        .map(f => `${dir}/${f}`)
}

const ingameScripts = [
    'resources/js/ingame/jquery-1.12.4.min.js',
    'resources/js/ingame/vendor/jquery-ui-1.12.1.js',
    'resources/js/ingame/vendor/anythingslider-1.9.7.js',
    'resources/js/ingame/vendor/jquery.ba-bbq-1.4pre.js',
    'resources/js/ingame/vendor/jquery.colorpicker.js',
    'resources/js/ingame/jquery.js',
    'resources/js/ingame/inventory.js',
    'resources/js/ingame/jquery-spinners.js',
    'resources/js/ingame/messages.js',
    'resources/js/ingame/tooltips.js',
    'resources/js/ingame/trader.js',
    'resources/js/ingame/timerhandler.js',
    // Gameforge's client code, split by feature; the files are joined in name order (see resources/js/ingame/ogame/README.md).
    ...ogameClientFiles(),
    'resources/js/ingame/messages-pagination.js',
    'node_modules/pusher-js/dist/web/pusher.min.js',
    'node_modules/laravel-echo/dist/echo.iife.js',
    'resources/js/ingame/echo.js',
    'resources/js/ingame/chat.js',
]

const outgameScripts = [
    'resources/js/outgame/6b1759b4d8ae0aeb3b4f566299ad46.js',
    'resources/js/outgame/22838c9f0f7e8e3535367164b832ce.js',
    'resources/js/outgame/22ef0d59ed3309209b51ac1d7d8674.js',
    'resources/js/outgame/f02d853270851b55790fb41a4113e9.js',
    'resources/js/outgame/799ec2f0eba935380926ea7756db23.js',
    'resources/js/outgame/d0437255213d95b42db39070285d8c.js',
    'resources/js/outgame/0b5c68ed173515e7cb0965c287aa0c.js',
    'resources/js/outgame/4c590fd581de4bc24b47347d879e94.js',
    'resources/js/outgame/6871e1cb7f618a30edcba23801e23c.js',
    'resources/js/outgame/0136dd84cb21c44f18865ec6f6b10a.js',
    'resources/js/outgame/60cd95d4ce5cb91a86861f433773d1.js',
    'resources/js/outgame/b55eb79922e157d28e811c7452ab10.js',
]

const BASE64 = 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789+/'

function base64Vlq(value) {
    let vlq = value < 0 ? (-value << 1) | 1 : value << 1
    let out = ''
    do {
        let digit = vlq & 31
        vlq >>>= 5
        if (vlq) digit |= 32
        out += BASE64[digit]
    } while (vlq)
    return out
}

/**
 * Joins the files with ';\n' (the same text the dev server serves) and builds a source map
 * from the joined text back to the original files, with a mapping at every token start.
 * It is handed to the minifier as its input map, so the final map points at the real files.
 */
function concatWithSourceMap(files, mapDir) {
    const contents = files.map(f => readFileSync(resolve(f), 'utf-8'))
    const mappings = []
    let prevSource = 0, prevLine = 0, prevColumn = 0

    contents.forEach((text, source) => {
        text.split('\n').forEach((line, lineNo) => {
            const segments = []
            const token = /[\w$]+|[^\s\w$]/g
            let prevGenerated = 0, match
            while ((match = token.exec(line))) {
                const column = match.index
                segments.push(
                    base64Vlq(column - prevGenerated) + base64Vlq(source - prevSource)
                    + base64Vlq(lineNo - prevLine) + base64Vlq(column - prevColumn),
                )
                prevGenerated = column
                prevSource = source
                prevLine = lineNo
                prevColumn = column
            }
            mappings.push(segments.join(','))
        })
    })

    return {
        code: contents.join(';\n'),
        map: {
            version: 3,
            sources: files.map(f => relative(mapDir, resolve(f))),
            sourcesContent: contents,
            names: [],
            mappings: mappings.join(';'),
        },
    }
}

/**
 * Minifies a legacy bundle. These files are classic scripts: their top-level functions and
 * variables are globals used by inline <script> blocks and onclick attributes in the Blade
 * views, so top-level names are never renamed (module: false, toplevel: false). Local names are
 * mangled; the minifier leaves every scope that contains a direct eval() unmangled. Target
 * es2020 keeps the syntax floor of the sources (they already use ?. and ??).
 */
function minifyLegacyBundle(fileName, code, inputMap) {
    const result = minifySync(fileName, code, {
        module: false,
        compress: { target: 'es2020' },
        mangle: { toplevel: false },
        sourcemap: true,
        inputMap,
    })
    if (result.errors.length) {
        throw new Error(`Minifying ${fileName} failed: ${result.errors.map(e => e.message).join('; ')}`)
    }
    return result
}

/**
 * Writes a .gz (zlib level 9) and a .br (brotli quality 11) next to every text asset, for
 * nginx gzip_static (and a brotli-capable server or CDN). Files under 1 KB are skipped.
 */
function precompressAssets(dir) {
    for (const entry of readdirSync(dir, { recursive: true })) {
        const file = resolve(dir, entry)
        if (!/\.(js|mjs|css|svg|json|map|html|txt|xml|wasm)$/.test(file) || !statSync(file).isFile()) continue

        const content = readFileSync(file)
        if (content.length < 1024) continue

        const gzip = gzipSync(content, { level: 9, memLevel: 9 })
        if (gzip.length < content.length) writeFileSync(`${file}.gz`, gzip)

        const brotli = brotliCompressSync(content, {
            params: {
                [zlibConstants.BROTLI_PARAM_QUALITY]: zlibConstants.BROTLI_MAX_QUALITY,
                [zlibConstants.BROTLI_PARAM_LGWIN]: zlibConstants.BROTLI_MAX_WINDOW_BITS,
                [zlibConstants.BROTLI_PARAM_SIZE_HINT]: content.length,
                [zlibConstants.BROTLI_PARAM_MODE]: file.endsWith('.wasm')
                    ? zlibConstants.BROTLI_MODE_GENERIC
                    : zlibConstants.BROTLI_MODE_TEXT,
            },
        })
        if (brotli.length < content.length) writeFileSync(`${file}.br`, brotli)
    }
}

/**
 * Concatenates legacy (non-ESM) JS files and integrates them with the Vite manifest.
 *
 * These scripts use jQuery globals and cannot be loaded as ES modules, so they are
 * concatenated as plain text rather than bundled by Rollup.
 *
 * - Dev mode:  a middleware serves the concatenated content at the source path so
 *              @vite() resolves correctly against the dev server.
 * - Build mode: files are minified (with a source map back to the original files), written
 *               to the output dir, and entries are injected into manifest.json so @vite()
 *               resolves correctly from the manifest. Then every asset is pre-compressed.
 *               The file hash covers the minified output, so any change to it (including
 *               minifier settings) gets a new URL; nginx caches /build/assets/ as immutable.
 */
function concatLegacyBundles(bundles, outDir = 'public/build') {
    let command

    return {
        name: 'concat-legacy-bundles',

        configResolved(config) {
            command = config.command
            outDir = resolve(config.root, config.build.outDir ?? outDir)
        },

        configureServer(server) {
            for (const { src, files } of bundles) {
                server.middlewares.use((req, res, next) => {
                    if ((req.url ?? '').split('?')[0] === `/${src}`) {
                        const content = files
                            .map(f => readFileSync(resolve(f), 'utf-8'))
                            .join(';\n')
                        res.setHeader('Content-Type', 'application/javascript')
                        res.end(content)
                    } else {
                        next()
                    }
                })
            }
        },

        closeBundle: {
            order: 'post',
            handler() {
                if (command !== 'build') return

                const manifestPath = resolve(outDir, 'manifest.json')
                let manifest = {}
                try {
                    manifest = JSON.parse(readFileSync(manifestPath, 'utf-8'))
                } catch {
                    // manifest may not exist on first run
                }

                mkdirSync(resolve(outDir, 'assets'), { recursive: true })

                const assetsDir = resolve(outDir, 'assets')

                for (const { src, files, name } of bundles) {
                    const joined = concatWithSourceMap(files, assetsDir)
                    const { code, map } = minifyLegacyBundle(`${name}.js`, joined.code, joined.map)

                    const hash = createHash('sha256')
                        .update(code)
                        .digest('hex')
                        .slice(0, 8)

                    const fileName = `assets/${name}-${hash}.js`
                    const baseName = `${name}-${hash}.js`
                    writeFileSync(resolve(outDir, fileName), `${code.trimEnd()}\n//# sourceMappingURL=${baseName}.map\n`)
                    writeFileSync(resolve(outDir, `${fileName}.map`), JSON.stringify({ ...map, file: baseName }))
                    manifest[src] = { file: fileName, src, isEntry: true }
                }

                writeFileSync(manifestPath, JSON.stringify(manifest, null, 2))

                // Runs here rather than in its own plugin: closeBundle is a parallel hook, so a
                // separate plugin could compress before the bundles above are written.
                precompressAssets(assetsDir)
            },
        },
    }
}

/**
 * Fails the build when a legacy script uses, while loading, something a later script defines
 * (scripts/check-js-load-order.mjs). The split OGame client files are also checked on their own (after jQuery):
 * in the full list, earlier copies of names such as ogame or TimerHandler would hide their order.
 */
function checkLegacyLoadOrder() {
    return {
        name: 'check-legacy-load-order',
        buildStart() {
            const lists = {
                ingame: ingameScripts,
                outgame: outgameScripts,
                'ogame client files': ['resources/js/ingame/jquery-1.12.4.min.js', ...ogameClientFiles()],
            }
            for (const [name, files] of Object.entries(lists)) {
                const result = checkLoadOrder(files)
                if (result.violations.length > 0) {
                    throw new Error(`Load order of the ${name} scripts:\n${formatReport(result)}`)
                }
            }
        },
    }
}

export default defineConfig({
    plugins: [
        checkLegacyLoadOrder(),
        laravel({
            input: [
                'resources/css/ingame.css',
                'resources/css/outgame.css',
            ],
            refresh: [
                'resources/js/**',
                'resources/views/**',
            ],
        }),
        concatLegacyBundles([
            { src: 'resources/js/ingame.js', files: ingameScripts, name: 'ingame' },
            { src: 'resources/js/outgame.js', files: outgameScripts, name: 'outgame' },
        ]),
    ],
})
