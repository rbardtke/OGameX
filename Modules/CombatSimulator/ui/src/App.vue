<script setup lang="ts">
import { onBeforeUnmount, onMounted, ref, watchEffect } from 'vue'
import FleetPanel from './components/fleet/FleetPanel.vue'
import ResultsPanel from './components/results/ResultsPanel.vue'
import WavesTotal from './components/results/WavesTotal.vue'
import SimBar from './components/SimBar.vue'
import SettingsDrawer from './components/SettingsDrawer.vue'
import Toasts from './components/Toasts.vue'
import Icon from './components/ui/Icon.vue'
import { coordsString } from './game/model'
import { t } from './i18n'
import { cycleTheme, themeMode } from './theme'
import { importAnomaly, importInto, newSimulation, notify, resetAll, simulate, state, useOwnFleet, wave } from './store'
import { config } from './ogamex'

const showSettings = ref(false)
const mobileTab = ref<'atk' | 'def' | 'res'>('atk')
const waveChoice = ref('')

watchEffect(() => {
  const target = coordsString(wave.value.defenders[0].origin)
  document.title = target ? `[${target}] ${t('app.title')}` : t('app.title')
})

// Enter runs the simulation, except inside forms, dialogs, selects and buttons.
function onKey(e: KeyboardEvent) {
  if (e.key !== 'Enter' || e.isComposing) return
  if ((e.target as HTMLElement).closest('form, textarea, select, button, [role=dialog]')) return
  simulate()
}

/**
 * Entry points in the address: ?key=<sr- key> (an espionage report's "Open in combat simulator") starts a clean board
 * with the own fleet attacking the report's target; ?wave=<anomaly>-<wave> one of the own anomaly waves.
 */
async function handleEntry() {
  const url = new URL(location.href)
  const key = url.searchParams.get('key') ?? config.initial_key
  const waveRef = url.searchParams.get('wave')
  if (key || waveRef) history.replaceState(null, '', url.pathname)
  try {
    if (key) {
      resetAll()
      useOwnFleet('atk', 0)
      await importInto('def', 0, key)
    } else if (waveRef) {
      const [anomaly, n] = waveRef.split('-').map(Number)
      const chosen = config.waves.find((w) => w.anomaly_id === anomaly && w.wave === n)
      if (chosen) importAnomaly(chosen)
    } else if (!state.waves.some((w) => w.attackers.some((f) => Object.keys(f.ships).length))) {
      // A first visit: the own fleet as the attacker.
      useOwnFleet('atk', 0)
    }
  } catch (e) {
    notify(`${t('common.error')}: ${(e as Error).message}`, 'error')
  }
}

function pickWave() {
  const chosen = config.waves[Number(waveChoice.value)]
  waveChoice.value = ''
  if (chosen) importAnomaly(chosen)
}

onMounted(() => {
  window.addEventListener('keydown', onKey)
  handleEntry()
})
onBeforeUnmount(() => window.removeEventListener('keydown', onKey))
</script>

<template>
  <div class="mx-auto flex min-h-full max-w-[1800px] flex-col gap-3 p-3 lg:p-4">
    <header class="flex flex-wrap items-center gap-3">
      <a class="flex items-baseline gap-2" :href="config.urls.home">
        <span class="text-xl font-black tracking-tight">OGame<span class="text-accent">X</span></span>
        <span class="hidden text-xs text-muted sm:inline">{{ t('app.title') }}</span>
      </a>
      <span class="chip" :title="t('app.ownPlanet')"><Icon name="globe" :size="12" class="mr-1" />{{ config.own.planet.name }} · {{ config.own.planet.galaxy }}:{{ config.own.planet.system }}:{{ config.own.planet.position }}</span>
      <select v-if="config.waves.length" v-model="waveChoice" class="field field-left w-auto text-xs" data-test="wave-picker" @change="pickWave">
        <option value="">{{ t('app.anomalyWaves') }}</option>
        <option v-for="(w, i) in config.waves" :key="`${w.anomaly_id}-${w.wave}`" :value="String(i)">{{ w.label }}</option>
      </select>
      <div class="ml-auto flex items-center gap-1">
        <button class="btn btn-ghost" :title="t('nav.newHint')" @click="newSimulation"><Icon name="plus" :size="16" /><span class="hidden sm:inline">{{ t('nav.new') }}</span></button>
        <button class="btn btn-ghost px-2" :title="`${t('nav.theme')}: ${t(`theme.${themeMode}`)}`" @click="cycleTheme">
          <Icon :name="themeMode === 'system' ? 'monitor' : themeMode === 'light' ? 'sun' : 'moon'" :size="16" />
        </button>
        <button class="btn btn-ghost" :title="t('nav.settings')" @click="showSettings = true"><Icon name="settings" :size="16" /><span class="hidden sm:inline">{{ t('nav.settings') }}</span></button>
        <a class="btn btn-ghost" :href="config.urls.game"><Icon name="chevron-left" :size="16" /><span class="hidden sm:inline">{{ t('app.backToGame') }}</span></a>
      </div>
    </header>

    <SimBar />

    <!-- Mobile tabs -->
    <div class="grid grid-cols-3 gap-1 lg:hidden">
      <button class="btn" :class="mobileTab === 'atk' ? 'border-atk text-atk' : ''" @click="mobileTab = 'atk'">{{ t('side.atk') }}</button>
      <button class="btn" :class="mobileTab === 'def' ? 'border-def text-def' : ''" @click="mobileTab = 'def'">{{ t('side.def') }}</button>
      <button class="btn" :class="mobileTab === 'res' ? 'border-accent text-accent' : ''" @click="mobileTab = 'res'">{{ t('result.outcome') }}</button>
    </div>

    <main class="grid flex-1 grid-cols-1 items-start gap-3 lg:grid-cols-2 2xl:grid-cols-[1fr_1fr_1.1fr]">
      <FleetPanel side="atk" :class="mobileTab === 'atk' ? '' : 'max-lg:hidden'" />
      <FleetPanel side="def" :class="mobileTab === 'def' ? '' : 'max-lg:hidden'" />
      <div class="flex min-w-0 flex-col gap-3 lg:col-span-2 2xl:col-span-1" :class="mobileTab === 'res' ? '' : 'max-lg:hidden'">
        <ResultsPanel />
        <WavesTotal />
      </div>
    </main>

    <footer class="pb-2 text-center text-xs text-faint">{{ t('app.footer') }}</footer>

    <SettingsDrawer v-if="showSettings" @close="showSettings = false" />
    <Toasts />
  </div>
</template>
