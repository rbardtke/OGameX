<script setup lang="ts" generic="T extends string | number">
// An option with an `href` is a link (a place in the app, so Back and "open in a new tab" work);
// the page's route then sets the model, the control emits nothing for it.
const props = defineProps<{ modelValue: T; options: { value: T; label: string; title?: string; href?: string }[]; size?: 'sm' | 'md' }>()
const emit = defineEmits<{ 'update:modelValue': [T] }>()
const classes = (o: { value: T }) => [
  'rounded-md px-2.5 font-medium transition',
  props.size === 'sm' ? 'py-0.5 text-xs' : 'py-1 text-sm',
  o.value === props.modelValue ? 'bg-accent-fill text-white shadow' : 'text-muted hover:text-ink',
]
</script>

<template>
  <div class="inline-flex flex-wrap rounded-lg border border-line bg-panel-2 p-0.5" role="radiogroup">
    <template v-for="o in props.options" :key="String(o.value)">
      <a v-if="o.href" :href="o.href" role="radio" :aria-checked="o.value === props.modelValue" :title="o.title" :class="classes(o)">{{ o.label }}</a>
      <button v-else type="button" role="radio" :aria-checked="o.value === props.modelValue" :title="o.title" :class="classes(o)" @click="emit('update:modelValue', o.value)">
        {{ o.label }}
      </button>
    </template>
  </div>
</template>
