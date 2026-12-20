// Theme: follows the OS colour scheme by default; light/dark can be forced.
// The page applies the same logic inline before first paint to avoid a flash.

import { computed, ref, watch } from 'vue'

export type ThemeMode = 'system' | 'light' | 'dark'

const STORAGE_KEY = 'ogamex.combatsimulator.theme'
const media = matchMedia('(prefers-color-scheme: light)')

function savedMode(): ThemeMode {
  try {
    const v = localStorage.getItem(STORAGE_KEY)
    if (v === 'light' || v === 'dark') return v
  } catch {
    /* storage unavailable */
  }
  return 'system'
}

export const themeMode = ref<ThemeMode>(savedMode())
const systemLight = ref(media.matches)
media.addEventListener('change', (e) => (systemLight.value = e.matches))

/** The theme actually shown. */
export const theme = computed<'light' | 'dark'>(() =>
  themeMode.value === 'system' ? (systemLight.value ? 'light' : 'dark') : themeMode.value,
)

watch(
  theme,
  (t) => {
    document.documentElement.dataset.theme = t
    document.documentElement.style.colorScheme = t
  },
  { immediate: true },
)

watch(themeMode, (m) => {
  try {
    if (m === 'system') localStorage.removeItem(STORAGE_KEY)
    else localStorage.setItem(STORAGE_KEY, m)
  } catch {
    /* ignore */
  }
})

const ORDER: ThemeMode[] = ['system', 'light', 'dark']
export function cycleTheme() {
  themeMode.value = ORDER[(ORDER.indexOf(themeMode.value) + 1) % ORDER.length]
}
