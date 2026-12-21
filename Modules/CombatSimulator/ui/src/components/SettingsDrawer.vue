<script setup lang="ts">
// Simulator settings (runs, workers, memory, big fights, rules) and the universe's settings, which are the game's own
// and shown read-only.
import { onBeforeUnmount, onMounted } from 'vue'
import { autoMemoryGb, logicalCores } from '../engine/pool'
import type { ServerSettings } from '../game/settings'
import { state } from '../store'
import { t } from '../i18n'
import Icon from './ui/Icon.vue'
import NumberInput from './ui/NumberInput.vue'

const emit = defineEmits<{ close: [] }>()

// Escape closes the drawer, as it does the dialogs.
function onKey(e: KeyboardEvent) {
  if (e.key === 'Escape') emit('close')
}
onMounted(() => window.addEventListener('keydown', onKey))
onBeforeUnmount(() => window.removeEventListener('keydown', onKey))
const s = state.server

type Field = { key: keyof ServerSettings; kind: 'int' | 'float' | 'pct' | 'bool' }
const groups: { title: string; fields: Field[] }[] = [
  {
    title: 'settings.universe',
    fields: [
      { key: 'galaxies', kind: 'int' },
      { key: 'systems', kind: 'int' },
      { key: 'donutGalaxy', kind: 'bool' },
      { key: 'donutSystem', kind: 'bool' },
      { key: 'speedFleetWar', kind: 'int' },
      { key: 'speedFleetHolding', kind: 'int' },
      { key: 'speedFleetPeaceful', kind: 'int' },
      { key: 'rapidFire', kind: 'bool' },
      { key: 'debrisFactor', kind: 'pct' },
      { key: 'debrisFactorDef', kind: 'pct' },
      { key: 'deuteriumInDebris', kind: 'bool' },
      { key: 'repairFactor', kind: 'pct' },
      { key: 'globalDeuteriumSaveFactor', kind: 'float' },
      { key: 'probeCargo', kind: 'bool' },
      { key: 'combatDebrisFieldLimit', kind: 'pct' },
      { key: 'fleetIgnoreEmptySystems', kind: 'bool' },
      { key: 'fleetIgnoreInactiveSystems', kind: 'bool' },
    ],
  },
  {
    title: 'settings.general',
    fields: [
      { key: 'warriorBonusFasterCombatShips', kind: 'pct' },
      { key: 'warriorBonusFuelConsumption', kind: 'pct' },
      { key: 'warriorBonusRecyclerCargoCapacity', kind: 'pct' },
    ],
  },
  {
    title: 'settings.collector',
    fields: [
      { key: 'minerBonusFasterTradingShips', kind: 'pct' },
      { key: 'minerBonusIncreasedCargoCapacityForTradingShips', kind: 'pct' },
    ],
  },
  {
    title: 'settings.wreckfield',
    fields: [
      { key: 'wfEnabled', kind: 'bool' },
      { key: 'wfMinimumRessLost', kind: 'int' },
      { key: 'wfMinimumLossPercentage', kind: 'int' },
      { key: 'wfBasicPercentageRepairable', kind: 'int' },
    ],
  },
]

const num = (k: keyof ServerSettings) => s[k] as number
const pct = (k: keyof ServerSettings) => Math.round(num(k) * 1000) / 10
const shown = (f: Field) => (f.kind === 'bool' ? (num(f.key) ? '✓' : '–') : f.kind === 'pct' ? `${pct(f.key)}%` : String(num(f.key)))
</script>

<template>
  <Teleport to="body">
    <div class="fixed inset-0 z-40 bg-black/50 backdrop-blur-[2px]" @click="emit('close')" />
    <aside class="fixed inset-y-0 right-0 z-50 flex w-full max-w-md flex-col border-l border-line bg-panel shadow-2xl">
      <header class="flex items-center justify-between border-b border-line px-4 py-3">
        <h2 class="flex items-center gap-2 font-semibold"><Icon name="settings" />{{ t('settings.title') }}</h2>
        <button class="btn btn-ghost px-1.5" @click="emit('close')"><Icon name="x" /></button>
      </header>
      <div class="flex-1 space-y-6 overflow-y-auto p-4 text-sm">
        <section class="space-y-2">
          <h3 class="label">{{ t('settings.simulator') }}</h3>
          <label class="flex items-center justify-between gap-3"><span>{{ t('settings.simulations') }}</span><NumberInput v-model="state.settings.simulations" :min="1" :max="10000" class="w-24" /></label>
          <label class="flex items-center justify-between gap-3"><span>{{ t('settings.workers') }} <span class="text-faint">({{ logicalCores() }})</span></span><NumberInput v-model="state.settings.workers" :max="256" class="w-24" /></label>
          <label class="flex items-center justify-between gap-3"><span>{{ t('settings.memory') }} <span class="text-faint">({{ autoMemoryGb() }})</span></span><NumberInput v-model="state.settings.memoryGb" :max="512" class="w-24" /></label>
          <label class="flex items-start justify-between gap-3">
            <span>
              {{ t('settings.bigFights') }}
              <span class="mt-0.5 block text-xs text-muted">{{ t('settings.bigFightsHint') }}</span>
            </span>
            <select v-model="state.settings.bigFights" class="field field-left mt-1 w-28" data-test="settings-big-fights">
              <option v-for="m in ['scaled', 'full'] as const" :key="m" :value="m">{{ t(`settings.bigFights.${m}`) }}</option>
            </select>
          </label>
          <label class="flex items-start justify-between gap-3">
            <span>
              {{ t('settings.corrected') }}
              <span class="mt-0.5 block text-xs text-muted">{{ t('settings.correctedHint') }}</span>
            </span>
            <input v-model="state.settings.corrected" type="checkbox" class="mt-1 h-4 w-4 accent-[var(--color-accent)]" />
          </label>
        </section>

        <p class="text-xs text-muted">{{ t('settings.fromGame') }}</p>
        <section v-for="g in groups" :key="g.title" class="space-y-1.5">
          <h3 class="label">{{ t(g.title) }}</h3>
          <label v-for="f in g.fields" :key="f.key" class="flex items-center justify-between gap-3">
            <span>{{ t(`settings.${f.key}`) }}</span>
            <span class="font-mono text-muted">{{ shown(f) }}</span>
          </label>
        </section>
      </div>
    </aside>
  </Teleport>
</template>
