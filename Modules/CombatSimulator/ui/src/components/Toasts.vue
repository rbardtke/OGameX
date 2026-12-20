<script setup lang="ts">
import { dismiss, toasts } from '../store'
</script>

<template>
  <div class="pointer-events-none fixed bottom-4 left-1/2 z-[60] flex w-full max-w-md -translate-x-1/2 flex-col gap-2 px-4">
    <TransitionGroup name="toast">
      <div
        v-for="m in toasts"
        :key="m.id"
        class="pointer-events-auto rounded-lg border px-3 py-2 text-sm shadow-xl backdrop-blur"
        :class="{
          'border-ok/40 bg-ok/15 text-ink': m.kind === 'ok',
          'border-bad/40 bg-bad/15 text-ink': m.kind === 'error',
          'border-line bg-panel/90 text-ink': m.kind === 'info',
        }"
        role="status"
      >
        <span class="flex items-center gap-3">
          <span class="flex-1">{{ m.text }}</span>
          <button v-if="m.action" class="btn px-2 py-0.5 text-xs" @click="m.action.run(); dismiss(m.id)">{{ m.action.label }}</button>
        </span>
      </div>
    </TransitionGroup>
  </div>
</template>

<style scoped>
.toast-enter-active,
.toast-leave-active {
  transition: all 0.2s ease;
}
.toast-enter-from,
.toast-leave-to {
  opacity: 0;
  transform: translateY(8px);
}
</style>
