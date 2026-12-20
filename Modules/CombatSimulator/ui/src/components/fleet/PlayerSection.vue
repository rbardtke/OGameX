<script setup lang="ts">
import { computed, ref } from 'vue'
import { newPlayer, PlayerClass, type Fleet, type Player } from '../../game/model'
import { classCombatLevels } from '../../game/stats'
import { TECHS, type TechId } from '../../game/units'
import { t } from '../../i18n'
import Section from '../ui/Section.vue'
import Segmented from '../ui/Segmented.vue'
import NumberInput from '../ui/NumberInput.vue'
import Icon from '../ui/Icon.vue'
import LfBonusModal from '../modals/LfBonusModal.vue'

const props = defineProps<{ side: 'atk' | 'def'; index: number; fleet: Fleet }>()
const p = computed(() => props.fleet.player)

const classOptions = computed(() => ([0, 1, 2, 3] as const).map((v) => ({ value: v as Player['playerClass'], label: t(`class.${v}`) })))
const allianceOptions = computed(() => ([0, 1, 2, 3] as const).map((v) => ({ value: v as Player['allianceClass'], label: t(`alliance.${v}`) })))

const bonusLevels = computed(() => classCombatLevels(p.value))
const isCombat = (id: TechId) => id === 109 || id === 110 || id === 111
const lfCount = computed(() => Object.keys(p.value.bonuses).length)
const showLf = ref(false)

/** Class plus the combat levels the engine actually fights with (class bonus included). */
const summary = computed(() => {
  const bonus = bonusLevels.value
  const levels = ([109, 110, 111] as const).map((id) => p.value.techs[id] + bonus).join('/')
  return `${t(`class.${p.value.playerClass}`)} · ${levels}${bonus ? ` (+${bonus})` : ''}`
})

function setClass(v: Player['playerClass']) {
  p.value.playerClass = v
  // Non-Generals only have 10% speed steps.
  if (v !== PlayerClass.General) {
    if (props.fleet.speed % 10) props.fleet.speed += 5
    if (props.fleet.recyclersSpeed % 10) props.fleet.recyclersSpeed += 5
  }
}

function resetPlayer() {
  props.fleet.player = newPlayer()
}
</script>

<template>
  <Section :id="`${props.side}-player`" :title="t('player.title')" icon="sliders" :summary="summary">
    <div class="space-y-3">
      <div>
        <div class="label mb-1">{{ t('player.class') }}</div>
        <Segmented :model-value="p.playerClass" :options="classOptions" size="sm" @update:model-value="setClass" />
      </div>
      <div>
        <div class="label mb-1">{{ t('player.alliance') }}</div>
        <Segmented v-model="p.allianceClass" :options="allianceOptions" size="sm" />
      </div>
      <div>
        <div class="label mb-1">{{ t('player.techs') }}</div>
        <div class="@container">
          <div class="grid grid-cols-2 gap-x-3 gap-y-1.5 @md:grid-cols-3">
            <label v-for="id in TECHS" :key="id" class="flex min-w-0 items-center gap-2 text-xs">
              <span class="min-w-0 flex-1 truncate text-muted" :title="t(`tech.${id}`)">
                {{ t(`tech.${id}`) }}
                <sup v-if="isCombat(id) && bonusLevels" class="font-semibold text-ok" :title="t('tech.classBonus', bonusLevels)">+{{ bonusLevels }}</sup>
              </span>
              <NumberInput v-model="p.techs[id]" :max="60" compact class="w-12 shrink-0" />
            </label>
          </div>
        </div>
      </div>
      <div class="flex flex-wrap items-center gap-1.5">
        <button class="btn" @click="showLf = true">
          <Icon name="layers" :size="14" />{{ t('player.lfBonuses') }}
          <span v-if="lfCount" class="chip ml-1 py-0">{{ lfCount }}</span>
        </button>
        <button class="btn btn-ghost text-muted" @click="resetPlayer"><Icon name="restore" :size="14" />{{ t('player.clear') }}</button>
      </div>
    </div>
    <LfBonusModal v-if="showLf" :player="p" :planet="props.side === 'def' && props.index === 0" @close="showLf = false" />
  </Section>
</template>
