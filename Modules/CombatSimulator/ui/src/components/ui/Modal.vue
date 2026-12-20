<script setup lang="ts">
import { onBeforeUnmount, onMounted } from 'vue'
import Icon from './Icon.vue'
import { t } from '../../i18n'

const props = withDefaults(defineProps<{ title: string; wide?: boolean }>(), { wide: false })
const emit = defineEmits<{ close: [] }>()

const onKey = (e: KeyboardEvent) => {
  if (e.key === 'Escape') emit('close')
}
onMounted(() => window.addEventListener('keydown', onKey))
onBeforeUnmount(() => window.removeEventListener('keydown', onKey))
</script>

<template>
  <Teleport to="body">
    <div class="fixed inset-0 z-50 flex items-start justify-center overflow-y-auto bg-black/60 p-3 backdrop-blur-sm sm:p-8" @mousedown.self="emit('close')">
      <div class="panel w-full shadow-2xl" :class="props.wide ? 'max-w-5xl' : 'max-w-xl'" role="dialog" :aria-label="props.title">
        <header class="flex items-center justify-between border-b border-line px-4 py-3">
          <h2 class="text-base font-semibold">{{ props.title }}</h2>
          <button class="btn btn-ghost px-1.5" :title="t('common.close')" @click="emit('close')"><Icon name="x" /></button>
        </header>
        <div class="p-4"><slot /></div>
        <footer v-if="$slots.footer" class="flex justify-end gap-2 border-t border-line px-4 py-3"><slot name="footer" /></footer>
      </div>
    </div>
  </Teleport>
</template>
