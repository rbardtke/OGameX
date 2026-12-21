<script setup lang="ts">
import { computed, ref } from 'vue'
import { addFleet, deleteQuickProfile, fleetsOf, hasQuickProfile, moveFleet, removeFleet, saveQuickProfile, selectedFleet, useOwnFleet, useQuickProfile, wave } from '../../store'
import { t } from '../../i18n'
import { compact } from '../../format'
import { UNITS } from '../../game/units'
import Icon from '../ui/Icon.vue'
import ImportBar from './ImportBar.vue'
import PlayerSection from './PlayerSection.vue'
import UnitGrid from './UnitGrid.vue'
import PlanetSection from './PlanetSection.vue'
import FlightSection from './FlightSection.vue'
import { DEFENSES, FLEET_SHIPS } from '../../game/units'

const props = defineProps<{ side: 'atk' | 'def' }>()

const fleets = computed(() => fleetsOf(props.side))
const index = computed(() => Math.min(selectedFleet[props.side], fleets.value.length - 1))
const fleet = computed(() => fleets.value[index.value])
const isTarget = computed(() => props.side === 'def' && index.value === 0)
const accent = computed(() => (props.side === 'atk' ? 'text-atk' : 'text-def'))
const short = computed(() => (props.side === 'atk' ? 'A' : 'D'))
/** Tab label: the player's name (A1/D1 without one), plus the send-order group. */
const tabLabel = (f: (typeof fleets.value)[number], i: number) =>
  `${f.owner?.trim() || `${short.value}${i + 1}`}${f.group ? ` · ${t(`send.group.${f.group}`)}` : ''}`

/** Ratio value of a side (ids < 400), for the header. */
const value = computed(() =>
  fleets.value.reduce((a, f) => a + Object.entries(f.ships).reduce((b, [k, n]) => b + (+k < 400 ? UNITS[+k].ratio_value * n : 0), 0), 0),
)
const units = computed(() => fleets.value.reduce((a, f) => a + Object.entries(f.ships).reduce((b, [k, n]) => b + (+k <= 500 ? n : 0), 0), 0))

const planetShips = [...FLEET_SHIPS, 212, 217]
const shipIds = computed(() => (isTarget.value ? planetShips : FLEET_SHIPS))
const defenseIds = [...DEFENSES, 502]

const profileExists = ref(hasQuickProfile())
function saveProfileFromBoard() {
  saveQuickProfile()
  profileExists.value = true
}
function loadProfileIntoBoard() {
  useQuickProfile()
}
// Two clicks to delete, like removing a fleet.
const confirmDeleteProfile = ref(false)
function removeProfile() {
  if (!confirmDeleteProfile.value) {
    confirmDeleteProfile.value = true
    setTimeout(() => (confirmDeleteProfile.value = false), 2500)
    return
  }
  confirmDeleteProfile.value = false
  deleteQuickProfile()
  profileExists.value = false
}

const confirmRemove = ref(false)
function remove() {
  if (!confirmRemove.value) {
    confirmRemove.value = true
    setTimeout(() => (confirmRemove.value = false), 2500)
    return
  }
  confirmRemove.value = false
  removeFleet(props.side, index.value)
}

const remaining = computed(() => {
  const r = wave.value.results?.[wave.value.selected]
  if (!r) return null
  return (props.side === 'atk' ? r.remaining.attackers : r.remaining.defenders)[index.value] ?? null
})
</script>

<template>
  <div class="panel flex min-w-0 flex-col overflow-hidden">
    <!-- Side header -->
    <header class="flex flex-wrap items-center gap-2 border-b border-line px-3 py-2.5">
      <span class="h-2.5 w-2.5 rounded-full" :class="props.side === 'atk' ? 'bg-atk' : 'bg-def'" />
      <h2 class="text-sm font-semibold" :class="accent">{{ props.side === 'atk' ? (wave.anomaly ? t('anomaly.npcWave') : t('side.atk')) : wave.anomaly ? t('anomaly.own') : t('side.def') }}</h2>
      <span class="chip" :title="t('sim.units', units)">{{ compact(units) }}</span>
      <span class="chip" title="Fleet value">{{ compact(value) }} pts</span>
      <button class="btn btn-ghost ml-auto px-2 py-0.5 text-xs" :title="t('own.fleetHint')" data-test="own-fleet" @click="useOwnFleet(props.side, index)">
        <Icon name="rocket" :size="14" />{{ t('own.fleet') }}
      </button>
      <span v-if="props.side === 'atk'" class="flex items-center gap-1">
        <button v-if="profileExists" class="btn btn-ghost px-2 py-0.5 text-xs" :title="t('profile.loadHint')" @click="loadProfileIntoBoard">
          <Icon name="download" :size="14" />{{ t('profile.load') }}
        </button>
        <button
          v-if="profileExists"
          class="btn btn-ghost px-1.5 py-0.5 text-xs"
          :class="confirmDeleteProfile ? 'text-bad' : 'text-muted'"
          :title="confirmDeleteProfile ? t('profile.deleteConfirm') : t('profile.delete')"
          @click="removeProfile"
        >
          <Icon name="trash" :size="14" /><span v-if="confirmDeleteProfile">{{ t('profile.deleteConfirm') }}</span>
        </button>
        <button class="btn btn-ghost px-2 py-0.5 text-xs" :title="t('profile.saveHint')" @click="saveProfileFromBoard">
          <Icon name="zap" :size="14" />{{ t('profile.save') }}
        </button>
      </span>
    </header>

    <!-- Fleet tabs -->
    <div class="flex items-center gap-1 overflow-x-auto border-b border-line px-2 py-1.5">
      <button
        v-for="(f, i) in fleets"
        :key="f.id"
        class="flex shrink-0 items-center gap-1 rounded-md px-2 py-1 text-xs font-semibold transition"
        :class="i === index ? (props.side === 'atk' ? 'bg-atk-soft text-atk' : 'bg-def-soft text-def') : 'text-muted hover:bg-panel-2'"
        @click="selectedFleet[props.side] = i"
      >
        <Icon v-if="props.side === 'def' && i === 0" name="target" :size="12" />
        {{ tabLabel(f, i) }}
      </button>
      <button class="btn btn-ghost shrink-0 px-1.5 py-1" :title="t('fleet.add')" @click="addFleet(props.side)"><Icon name="plus" :size="14" /></button>
      <div class="ml-auto flex shrink-0 items-center">
        <button
          v-if="!isTarget && fleets.length > 1"
          class="btn btn-ghost px-1.5 py-1"
          :title="t('fleet.moveLeft')"
          :disabled="index <= (props.side === 'def' ? 1 : 0)"
          @click="moveFleet(props.side, index, -1)"
        >
          <Icon name="chevron-left" :size="14" />
        </button>
        <button
          v-if="!isTarget && fleets.length > 1"
          class="btn btn-ghost px-1.5 py-1"
          :title="t('fleet.moveRight')"
          :disabled="index >= fleets.length - 1"
          @click="moveFleet(props.side, index, 1)"
        >
          <Icon name="chevron-right" :size="14" />
        </button>
        <button
          v-if="!isTarget && fleets.length > 1"
          class="btn btn-ghost px-1.5 py-1"
          :class="confirmRemove ? 'text-bad' : ''"
          :title="t('fleet.remove')"
          @click="remove"
        >
          <Icon name="trash" :size="14" />
        </button>
      </div>
    </div>

    <ImportBar :side="props.side" :index="index" :fleet="fleet" />

    <div class="min-h-0 flex-1">
      <PlayerSection :side="props.side" :index="index" :fleet="fleet" />
      <UnitGrid
        :id="`${props.side}-ships`"
        :title="t('ships.title')"
        icon="rocket"
        :fleet="fleet"
        :side="props.side"
        :index="index"
        :ids="shipIds"
        :remaining="remaining"
      />
      <template v-if="isTarget">
        <UnitGrid id="def-defense" :title="t('defense.title')" icon="shield" :fleet="fleet" side="def" :index="0" :ids="defenseIds" :remaining="remaining" />
        <PlanetSection :fleet="fleet" />
      </template>
      <FlightSection v-else :side="props.side" :index="index" :fleet="fleet" />
    </div>
  </div>
</template>
