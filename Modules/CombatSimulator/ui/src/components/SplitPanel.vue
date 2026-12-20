<script setup lang="ts">
// ACS split: what every attacker spent and brought home (editable), the split and the
// transports that settle it. The players array is edited in place.
import { computed, reactive, ref, watch } from 'vue'
import { DEFAULT_SPLIT_OPTIONS, newSplitPlayer, splitProfit, unitValue, worth, type SplitOptions, type SplitPlayer } from '../game/acsSplit'
import { add, total, type Res } from '../game/resources'
import { compact, fmt, pct } from '../format'
import { t } from '../i18n'
import NumberInput from './ui/NumberInput.vue'
import Segmented from './ui/Segmented.vue'
import Icon from './ui/Icon.vue'

const props = withDefaults(defineProps<{ players: SplitPlayer[]; field: Res; intro?: string }>(), { intro: '' })
/** The player who collects the debris left in the field, −1 for nobody. */
const fieldTo = defineModel<number>('fieldTo', { default: -1 })

// --- options (remembered in this browser) ----------------------------------------------------
const KEY = 'ogamex.combatsimulator.split.v1'
function loadOptions(): SplitOptions {
  try {
    const o = JSON.parse(localStorage.getItem(KEY) ?? 'null')
    if (o && typeof o === 'object') return { ...DEFAULT_SPLIT_OPTIONS, ...o, rate: { ...DEFAULT_SPLIT_OPTIONS.rate, ...(o.rate ?? {}) } }
  } catch {
    /* no storage */
  }
  return { ...DEFAULT_SPLIT_OPTIONS, rate: { ...DEFAULT_SPLIT_OPTIONS.rate } }
}
const opts = reactive<SplitOptions>(loadOptions())
watch(opts, (o) => {
  try {
    localStorage.setItem(KEY, JSON.stringify(o))
  } catch {
    /* no storage */
  }
}, { deep: true })

// --- the players ----------------------------------------------------------------------------
function addPlayer() {
  props.players.push(newSplitPlayer(`P${props.players.length + 1}`))
}
function removePlayer(i: number) {
  props.players.splice(i, 1)
  if (fieldTo.value === i) fieldTo.value = -1
  else if (fieldTo.value > i) fieldTo.value--
}

/** The players as split: the debris left in the field goes to whoever collects it. */
const effective = computed(() =>
  props.players.map((p, i) => (i === fieldTo.value ? { ...p, debris: add(p.debris, props.field) } : p)),
)
const result = computed(() => (props.players.length ? splitProfit(effective.value, opts) : null))
const value = computed(() => unitValue(opts.rate))
const val = (x: Res) => worth(x, value.value)

// Food only when some plunder has food (lifeform universes).
const showFood = computed(() => props.players.some((p) => p.plunder.food))
const KINDS = computed(() => (showFood.value ? (['metal', 'crystal', 'deuterium', 'food'] as const) : (['metal', 'crystal', 'deuterium'] as const)))
const tone = (k: string) => (k === 'metal' ? 'text-metal' : k === 'crystal' ? 'text-crystal' : k === 'deuterium' ? 'text-deut' : 'text-muted')
const letter = (k: string) => t(`split.res.${k}`)
const signed = (n: number) => (n > 0 ? `+${compact(n)}` : compact(n))
const signTone = (n: number) => (n > 0 ? 'text-ok' : n < 0 ? 'text-bad' : '')

/** Editable rows: one per resource of lost / repaired / plunder / debris, plus fuel. */
type Group = 'lost' | 'wreck' | 'plunder' | 'debris'
const groups = computed(() => [
  { key: 'lost' as Group, label: t('split.lost'), kinds: ['metal', 'crystal', 'deuterium'] as const },
  { key: 'wreck' as Group, label: t('split.wreck'), kinds: ['metal', 'crystal', 'deuterium'] as const },
  { key: 'plunder' as Group, label: t('split.plunder'), kinds: KINDS.value },
  { key: 'debris' as Group, label: t('split.debris'), kinds: ['metal', 'crystal', 'deuterium'] as const },
])

const methods = computed(() => [
  { value: 'equal' as const, label: t('split.method.equal') },
  { value: 'sent' as const, label: t('split.method.sent'), title: t('split.method.sentHint') },
  { value: 'custom' as const, label: t('split.method.custom') },
])
const payouts = computed(() => [
  { value: 'resource' as const, label: t('split.payout.resource') },
  { value: 'mix' as const, label: t('split.payout.mix'), title: t('split.payout.mixHint') },
])

const nameOf = (i: number) => props.players[i]?.name || `P${i + 1}`
const transferText = (r: Res) =>
  KINDS.value.filter((k) => r[k]).map((k) => `${fmt(r[k])} ${t(`split.resName.${k}`)}`).join(', ')

/** The split as plain text, for the alliance chat or a ticket. */
const copied = ref(false)
async function copy() {
  const r = result.value
  if (!r) return
  const how = [t(`split.method.${opts.method}`), opts.refundLosses ? t('split.refundLosses') : '', opts.refundFuel ? t('split.refundFuel') : '', t(`split.payout.${opts.payout}`)].filter(Boolean).join(', ')
  const lines = [`${t('split.title')} (${how})`]
  r.rows.forEach((row, i) => lines.push(`${nameOf(i)}: ${t('split.share')} ${pct(row.share)} · ${t('split.result')} ${fmt(val(row.result))} (${opts.rate.metal}:${opts.rate.crystal}:${opts.rate.deuterium})`))
  lines.push(`${t('split.transfers')}:`)
  if (!r.transfers.length) lines.push(t('split.none'))
  for (const x of r.transfers) lines.push(`${nameOf(x.from)} → ${nameOf(x.to)}: ${transferText(x.res)}`)
  try {
    await navigator.clipboard.writeText(lines.join('\n'))
    copied.value = true
    setTimeout(() => (copied.value = false), 2000)
  } catch {
    /* no clipboard */
  }
}
</script>

<template>
  <div class="space-y-4 text-xs" data-test="split">
      <p v-if="props.intro" class="text-muted">{{ props.intro }}</p>
      <slot name="top" />

      <!-- Options -->
      <div class="flex flex-wrap items-center gap-x-4 gap-y-2">
        <Segmented v-model="opts.method" :options="methods" size="sm" data-test="split-method" />
        <label class="flex items-center gap-1.5"><input v-model="opts.refundLosses" type="checkbox" data-test="split-refund-losses" />{{ t('split.refundLosses') }}</label>
        <label class="flex items-center gap-1.5"><input v-model="opts.refundFuel" type="checkbox" data-test="split-refund-fuel" />{{ t('split.refundFuel') }}</label>
        <Segmented v-model="opts.payout" :options="payouts" size="sm" data-test="split-payout" />
        <span class="flex items-center gap-1" :title="t('split.rateHint')">
          <span class="text-muted">{{ t('split.rate') }}</span>
          <NumberInput v-model="opts.rate.metal" decimals compact class="w-10" />:<NumberInput v-model="opts.rate.crystal" decimals compact class="w-10" />:<NumberInput v-model="opts.rate.deuterium" decimals compact class="w-10" />
        </span>
      </div>
      <slot />

      <!-- Inputs: one column per player -->
      <div class="overflow-x-auto">
        <table class="w-full border-separate border-spacing-x-1 border-spacing-y-0.5">
          <thead>
            <tr>
              <th class="w-40 text-left"></th>
              <th v-for="(p, i) in players" :key="i" class="min-w-28 text-left font-normal">
                <span class="flex items-center gap-1">
                  <input v-model.trim="p.name" class="field field-left py-0.5 text-xs font-semibold" :aria-label="t('split.name')" data-test="split-name" />
                  <button class="btn btn-ghost px-1" :title="t('split.remove')" @click="removePlayer(i)"><Icon name="x" :size="12" /></button>
                </span>
              </th>
              <th class="w-8"><button class="btn btn-ghost px-1" :title="t('split.add')" data-test="split-add" @click="addPlayer"><Icon name="plus" :size="14" /></button></th>
            </tr>
          </thead>
          <tbody>
            <tr>
              <td class="text-muted" :title="t('split.takesShareHint')">{{ t('split.takesShare') }}</td>
              <td v-for="(p, i) in players" :key="i"><input v-model="p.share" type="checkbox" data-test="split-share" /></td>
            </tr>
            <tr>
              <td class="text-muted">{{ t('split.sent') }}</td>
              <td v-for="(p, i) in players" :key="i"><NumberInput v-model="p.sent" compact /></td>
            </tr>
            <tr v-if="opts.method === 'custom'">
              <td class="text-muted">{{ t('split.weight') }}</td>
              <td v-for="(p, i) in players" :key="i"><NumberInput v-model="p.weight" decimals compact data-test="split-weight" /></td>
            </tr>
            <template v-for="g in groups" :key="g.key">
              <tr v-for="(k, j) in g.kinds" :key="`${g.key}-${k}`">
                <td class="whitespace-nowrap"><span v-if="j === 0" class="text-muted">{{ g.label }}</span> <span class="float-right font-mono" :class="tone(k)">{{ letter(k) }}</span></td>
                <td v-for="(p, i) in players" :key="i"><NumberInput v-model="p[g.key][k]" compact :data-test="`split-${g.key}-${k}`" /></td>
              </tr>
            </template>
            <tr>
              <td class="whitespace-nowrap text-muted">{{ t('split.fuel') }} <span class="float-right font-mono text-deut">{{ letter('deuterium') }}</span></td>
              <td v-for="(p, i) in players" :key="i"><NumberInput v-model="p.fuel" compact data-test="split-fuel" /></td>
            </tr>
          </tbody>
        </table>
      </div>

      <!-- Debris nobody planned recyclers for -->
      <div v-if="total(field)" class="flex flex-wrap items-center gap-2 rounded-md bg-panel-2 px-2 py-1">
        <span class="text-muted">{{ t('split.field') }}</span>
        <span class="font-mono"><span class="text-metal">{{ compact(field.metal) }}</span> / <span class="text-crystal">{{ compact(field.crystal) }}</span> / <span class="text-deut">{{ compact(field.deuterium) }}</span></span>
        <span class="text-muted">{{ t('split.fieldTo') }}</span>
        <select v-model.number="fieldTo" class="field field-left w-auto py-0.5 text-xs" data-test="split-field-to">
          <option :value="-1">{{ t('split.nobody') }}</option>
          <option v-for="(_, i) in players" :key="i" :value="i">{{ nameOf(i) }}</option>
        </select>
      </div>

      <!-- The split -->
      <section v-if="result">
        <h3 class="label mb-1">{{ t('split.outcome') }}</h3>
        <div class="overflow-x-auto">
          <table class="w-full text-right">
            <thead class="text-faint">
              <tr>
                <th class="py-1 text-left font-medium">{{ t('split.player') }}</th>
                <th class="px-1 font-medium" :title="t('split.heldHint')">{{ t('split.held') }}</th>
                <th class="px-1 font-medium">{{ t('split.spent') }}</th>
                <th class="px-1 font-medium">{{ t('split.share') }}</th>
                <th class="px-1 font-medium" :title="t('split.dueHint')">{{ t('split.due') }}</th>
                <th class="px-1 font-medium" :title="t('split.resultHint')">{{ t('split.result') }}</th>
              </tr>
            </thead>
            <tbody class="font-mono">
              <tr v-for="(row, i) in result.rows" :key="i" class="border-t border-line/60" data-test="split-row">
                <td class="py-0.5 text-left font-sans font-semibold">{{ nameOf(i) }}</td>
                <td class="px-1" :title="fmt(val(row.held))">{{ compact(val(row.held)) }}</td>
                <td class="px-1" :title="fmt(val(row.spent))">{{ compact(val(row.spent)) }}</td>
                <td class="px-1">{{ pct(row.share) }}</td>
                <td class="px-1">
                  <span v-for="k in KINDS" :key="k" class="ml-1.5" :class="tone(k)" :title="fmt(row.due[k])">{{ compact(row.due[k]) }}</span>
                </td>
                <td class="px-1 font-semibold" :class="signTone(val(row.result))" :title="fmt(val(row.result))" data-test="split-result">{{ signed(val(row.result)) }}</td>
              </tr>
            </tbody>
          </table>
        </div>
        <p class="mt-1 text-faint">{{ t('split.valueNote', opts.rate.metal, opts.rate.crystal, opts.rate.deuterium) }}</p>
        <p v-if="result.short.length" class="mt-1 rounded-md border border-warn/40 bg-warn/10 px-2 py-1 text-warn" data-test="split-short">
          {{ t('split.short', result.short.map((k) => t(`split.resName.${k}`)).join(', ')) }}
        </p>
        <p v-if="result.mixFallback" class="mt-1 text-warn">{{ t('split.mixFallback') }}</p>
      </section>

      <!-- Who sends whom what -->
      <section v-if="result">
        <h3 class="label mb-1 flex items-center justify-between">
          <span>{{ t('split.transfers') }}</span>
          <button class="btn py-0.5 text-xs normal-case tracking-normal" data-test="split-copy" @click="copy"><Icon :name="copied ? 'check' : 'copy'" :size="14" />{{ copied ? t('split.copied') : t('split.copy') }}</button>
        </h3>
        <p v-if="!result.transfers.length" class="text-muted">{{ t('split.none') }}</p>
        <div v-for="(x, i) in result.transfers" :key="i" class="flex flex-wrap items-baseline gap-x-3 border-t border-line/60 py-1" data-test="split-transfer">
          <span class="font-semibold">{{ nameOf(x.from) }} → {{ nameOf(x.to) }}</span>
          <span v-for="k in KINDS" v-show="x.res[k]" :key="k" class="font-mono" :class="tone(k)" :title="fmt(x.res[k])" :data-res="k">{{ fmt(x.res[k]) }} {{ letter(k) }}</span>
        </div>
        <p class="mt-2 text-faint">{{ t('split.rules') }}</p>
      </section>
  </div>
</template>
