<script setup lang="ts">
import { computed, ref } from 'vue'
import type { Fleet } from '../../game/model'
import { coordsString, parseCoords } from '../../game/model'
import { state, wave } from '../../store'
import { t } from '../../i18n'
import { compact } from '../../format'
import Section from '../ui/Section.vue'
import NumberInput from '../ui/NumberInput.vue'
import Icon from '../ui/Icon.vue'
import IpmModal from '../modals/IpmModal.vue'
import { escapeCheck } from '../../game/escape'
import { fmt } from '../../format'

const props = defineProps<{ fleet: Fleet }>()
const p = computed(() => props.fleet.player)
const w = wave
const showIpm = ref(false)

const coordsText = computed({
  get: () => coordsString(props.fleet.origin),
  set: (v: string) => {
    const c = parseCoords(v)
    if (c) Object.assign(props.fleet.origin, c)
    else if (!v.trim()) Object.assign(props.fleet.origin, { galaxy: 0, system: 0, position: 0 })
  },
})

const summary = computed(() => {
  const r = w.value.resources
  return `${coordsString(props.fleet.origin) || '–'} · ${compact(r.metal + r.crystal + r.deuterium)}`
})
const plunderOptions = [50, 75, 100]

const escape = computed(() => w.value.escape ?? { on: false, admiral: false })
const setEscape = (k: 'on' | 'admiral', v: boolean) => (w.value.escape = { ...escape.value, [k]: v })
const check = computed(() => escapeCheck(w.value, state.server))
const fleeingCount = computed(() => Object.values(check.value.fleeing).reduce((a, n) => a + n, 0))
/** What the fleets say about fleet escape, one line. */
const escapeText = computed(() => {
  const c = check.value
  if (!fleeingCount.value) return t('escape.nothing')
  if (!c.ratioMet) return t('escape.noRatio', fmt(c.threshold * c.def), c.threshold)
  if (c.deuteriumNeeded !== null && c.deuteriumOnPlanet < c.deuteriumNeeded) return t('escape.noDeut', fmt(c.deuteriumNeeded), fmt(c.deuteriumOnPlanet))
  return escape.value.on ? t('escape.flees', fmt(fleeingCount.value)) : t('escape.wouldFlee', fmt(fleeingCount.value))
})
const deutText = computed(() => {
  const c = check.value
  if (!fleeingCount.value || !c.ratioMet) return ''
  if (c.deuteriumNeeded !== null && c.deuteriumOnPlanet < c.deuteriumNeeded) return '' // the verdict says it
  return c.deuteriumNeeded === null ? t('escape.deutUnknown') : t('escape.deut', fmt(c.deuteriumNeeded), fmt(c.deuteriumOnPlanet))
})
</script>

<template>
  <Section id="def-planet" :title="t('planet.title')" icon="globe" :summary="summary">
    <div class="space-y-3">
      <label class="flex items-center gap-2 text-xs">
        <span class="w-24 text-muted">{{ t('fleet.planet') }}</span>
        <input v-model.lazy="coordsText" class="field field-left w-32 font-mono" placeholder="1:234:8" />
      </label>
      <label class="flex items-center gap-2 text-xs" :title="t('planet.moonExistsHint')">
        <input v-model="w.moonExists" type="checkbox" class="h-4 w-4 accent-[var(--color-accent)]" data-test="moon-exists" />{{ t('planet.moonExists') }}
      </label>
      <div>
        <div class="label mb-1">{{ t('planet.resources') }}</div>
        <div class="grid grid-cols-2 gap-1.5">
          <label class="flex items-center gap-2 text-xs"><span class="w-16 text-metal">{{ t('res.metal') }}</span><NumberInput v-model="w.resources.metal" compact /></label>
          <label class="flex items-center gap-2 text-xs"><span class="w-16 text-crystal">{{ t('res.crystal') }}</span><NumberInput v-model="w.resources.crystal" compact /></label>
          <label class="flex items-center gap-2 text-xs"><span class="w-16 text-deut">{{ t('res.deuterium') }}</span><NumberInput v-model="w.resources.deuterium" compact /></label>
          <label v-if="state.server.lifeforms" class="flex items-center gap-2 text-xs"><span class="w-16 text-muted">{{ t('res.food') }}</span><NumberInput v-model="w.resources.food" compact /></label>
        </div>
      </div>
      <div class="flex items-center gap-2 text-xs">
        <span class="w-24 text-muted">{{ t('planet.plunder') }}</span>
        <div class="inline-flex rounded-lg border border-line bg-panel-2 p-0.5">
          <button
            v-for="o in plunderOptions"
            :key="o"
            class="rounded-md px-2 py-0.5 font-medium"
            :class="w.plunder === o ? 'bg-accent-fill text-white' : 'text-muted hover:text-ink'"
            @click="w.plunder = o"
          >
            {{ o }}%
          </button>
        </div>
        <NumberInput v-model="w.plunder" :max="100" compact class="w-16" />
      </div>
      <div>
        <div class="label mb-1">{{ t('planet.extras') }}</div>
        <div class="grid grid-cols-2 gap-1.5 text-xs">
          <label class="flex items-center gap-2"><input v-model="p.engineer" type="checkbox" class="h-4 w-4 accent-[var(--color-accent)]" />{{ t('planet.engineer') }}</label>
          <label class="flex items-center gap-2"><span class="flex-1 text-muted">{{ t('planet.spaceDock') }}</span><NumberInput v-model="p.spaceDock" :max="40" compact class="w-14" /></label>
          <!-- The game applies no recycling plant or lifeform wreck field bonus in fights: only the other rules use them. -->
          <template v-if="!state.settings.corrected">
            <label class="flex items-center gap-2"><span class="flex-1 text-muted">{{ t('planet.arp') }}</span><NumberInput v-model="p.advancedRecyclingPlant" :max="100" compact class="w-14" /></label>
            <label class="flex items-center gap-2"><span class="flex-1 text-muted">{{ t('planet.nrb') }}</span><NumberInput v-model="p.nanoRepairBots" :max="100" compact class="w-14" /></label>
            <label class="flex items-center gap-2" :title="t('planet.wfBonusHint')"><span class="flex-1 text-muted">{{ t('planet.wfBonus') }}</span><NumberInput :model-value="p.spaceDockBonus ?? 0" decimals compact class="w-16" @update:model-value="(v: number) => (p.spaceDockBonus = v)" /></label>
          </template>
        </div>
      </div>
      <div data-test="escape">
        <div class="label mb-1 flex items-center gap-1">{{ t('escape.title') }}</div>
        <div class="flex flex-wrap items-center gap-x-4 gap-y-1 text-xs">
          <label class="flex items-center gap-2" :title="t('escape.onHint')">
            <input :checked="escape.on" type="checkbox" class="h-4 w-4 accent-[var(--color-accent)]" data-test="escape-on" @change="setEscape('on', ($event.target as HTMLInputElement).checked)" />{{ t('escape.on') }}
          </label>
          <label class="flex items-center gap-2">
            <input :checked="escape.admiral" type="checkbox" class="h-4 w-4 accent-[var(--color-accent)]" @change="setEscape('admiral', ($event.target as HTMLInputElement).checked)" />{{ t('escape.admiral') }}
          </label>
          <span class="font-mono text-faint">{{ t('escape.points', fmt(check.atk), fmt(check.def), check.def ? fmt(Math.floor(check.atk / check.def)) : '–') }}</span>
        </div>
        <p class="mt-1 text-xs" :class="check.possible ? (escape.on ? 'text-warn' : 'text-muted') : 'text-faint'" data-test="escape-verdict">{{ escapeText }}</p>
        <p v-if="deutText" class="text-[11px] text-faint">{{ deutText }}</p>
      </div>
      <button class="btn" @click="showIpm = true"><Icon name="zap" :size="14" />{{ t('planet.ipm') }}</button>
    </div>
    <IpmModal v-if="showIpm" @close="showIpm = false" />
  </Section>
</template>
