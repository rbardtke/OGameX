<script setup lang="ts">
// ACS split of simulated waves (results panel): this wave or all waves, the attackers or the
// defenders (an ACS defend), then the split panel.
import { computed, ref, watch } from 'vue'
import type { SplitPlayer, SplitSide, SplitSource } from '../../game/acsSplit'
import { res, type Res } from '../../game/resources'
import { t } from '../../i18n'
import Modal from '../ui/Modal.vue'
import Segmented from '../ui/Segmented.vue'
import SplitPanel from '../SplitPanel.vue'

const props = defineProps<{ sources: SplitSource[]; side?: SplitSide }>()
const emit = defineEmits<{ close: [] }>()

const sourceKey = ref(props.sources[0]?.key ?? '')
const side = ref<SplitSide>(props.side ?? 'atk')
const players = ref<SplitPlayer[]>([])
const field = ref<Res>(res())
const fieldTo = ref(-1)
function load() {
  const src = props.sources.find((s) => s.key === sourceKey.value) ?? props.sources[0]
  if (!src) return
  const x = src.load(side.value)
  players.value = JSON.parse(JSON.stringify(x.players))
  field.value = x.field
  fieldTo.value = x.fieldTo
}
load()
watch([sourceKey, side], load)
const sourceOptions = computed(() => props.sources.map((s) => ({ value: s.key, label: s.label })))
const sideOptions = computed(() => [
  { value: 'atk' as const, label: t('split.side.atk') },
  { value: 'def' as const, label: t('split.side.def'), title: t('split.side.defHint') },
])
</script>

<template>
  <Modal :title="t('split.title')" wide @close="emit('close')">
    <SplitPanel v-model:field-to="fieldTo" :players="players" :field="field" :intro="t(side === 'def' ? 'split.introDef' : 'split.intro')">
      <template #top>
        <div class="flex flex-wrap gap-2">
          <Segmented v-model="side" :options="sideOptions" size="sm" data-test="split-side" />
          <Segmented v-if="sourceOptions.length > 1" v-model="sourceKey" :options="sourceOptions" size="sm" />
        </div>
      </template>
      <p class="text-faint">{{ t('split.reportsHint') }}</p>
    </SplitPanel>
  </Modal>
</template>
