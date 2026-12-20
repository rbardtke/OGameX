<script setup lang="ts">
// Number field that accepts "1.5m", "2k", "1.234.567" and shows thousands separators
// while not focused.
import { computed, ref } from 'vue'
import { fmt, parseAmount } from '../../format'

const props = withDefaults(
  defineProps<{ modelValue: number; min?: number; max?: number; decimals?: boolean; placeholder?: string; compact?: boolean }>(),
  { min: 0, max: Number.MAX_SAFE_INTEGER, decimals: false, placeholder: '0', compact: false },
)
const emit = defineEmits<{ 'update:modelValue': [number] }>()

const focused = ref(false)
const draft = ref('')

const shown = computed(() => {
  if (focused.value) return draft.value
  if (!props.modelValue) return ''
  return props.decimals ? String(props.modelValue) : fmt(props.modelValue)
})

function onFocus(e: FocusEvent) {
  focused.value = true
  draft.value = props.modelValue ? String(props.modelValue) : ''
  // Swap the formatted text for the raw number and select it synchronously. Waiting for
  // Vue's re-render (or a frame) leaves a window in which pasted or fast-typed input is
  // appended to the old value instead of replacing it ("31000000" + "30m").
  const el = e.target as HTMLInputElement
  el.value = draft.value
  el.select()
}

function commit() {
  const raw = draft.value.trim()
  let v = props.decimals ? parseFloat(raw.replace(',', '.')) : parseAmount(raw)
  if (raw === '') v = 0
  if (Number.isNaN(v)) return
  v = Math.min(props.max, Math.max(props.min, v))
  if (v !== props.modelValue) emit('update:modelValue', v)
}

function onInput(e: Event) {
  draft.value = (e.target as HTMLInputElement).value
  commit()
}

function onBlur() {
  commit()
  focused.value = false
}
</script>

<template>
  <input
    class="field"
    :class="{ 'py-0.5 text-xs': props.compact }"
    type="text"
    inputmode="decimal"
    autocomplete="off"
    spellcheck="false"
    :placeholder="props.placeholder"
    :value="shown"
    @focus="onFocus"
    @input="onInput"
    @blur="onBlur"
    @keydown.enter="($event.target as HTMLInputElement).blur()"
  />
</template>
