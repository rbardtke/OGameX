<script setup lang="ts">
import { ref } from 'vue'
import type { Fleet } from '../../game/model'
import { detectImport } from '../../game/imports'
import { importInto, importing, notify } from '../../store'
import { t } from '../../i18n'
import Icon from '../ui/Icon.vue'

const props = defineProps<{ side: 'atk' | 'def'; index: number; fleet: Fleet }>()
const text = ref('')

async function load() {
  if (!detectImport(text.value)) {
    notify(t('import.failed'), 'error')
    return
  }
  try {
    await importInto(props.side, props.index, text.value)
    // Never keep report keys or API strings around after import.
    text.value = ''
  } catch (e) {
    notify(`${t('import.failed')}: ${(e as Error).message}`, 'error')
  }
}

async function onPaste(e: ClipboardEvent) {
  const pasted = e.clipboardData?.getData('text') ?? ''
  if (detectImport(pasted)) {
    e.preventDefault()
    text.value = pasted.trim()
    await load()
  }
}
</script>

<template>
  <div class="border-b border-line px-3 py-2.5">
    <form class="flex gap-1.5" @submit.prevent="load">
      <input
        v-model="text"
        class="field field-left min-w-0 flex-1 font-mono text-xs"
        :placeholder="t('import.placeholder')"
        spellcheck="false"
        autocomplete="off"
        @paste="onPaste"
      />
      <button class="btn" type="submit" :disabled="importing || !text.trim()">
        <Icon name="download" :size="14" />{{ t('import.load') }}
      </button>
    </form>
    <div class="mt-1.5 flex items-center gap-2 text-xs">
      <label class="flex items-center gap-1.5 text-muted" :title="t('fleet.ownerHint')">
        {{ t('fleet.owner') }}
        <input
          v-model.trim="props.fleet.owner"
          class="field field-left w-32 py-0.5 text-xs"
          :placeholder="`${props.side === 'atk' ? 'A' : 'D'}${props.index + 1}`"
          data-test="fleet-owner"
        />
      </label>
      <span v-if="props.fleet.importLabel" class="flex min-w-0 items-center gap-1 truncate text-muted">
        <Icon name="check" :size="12" class="text-ok" />{{ props.fleet.importLabel }}
      </span>
    </div>
  </div>
</template>
