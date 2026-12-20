// Translations of the simulator page: the module's language files (lang/<locale>/t_combatsimulator_app.php), handed
// over by the page. Placeholders are {0}, {1}, ...; a missing key shows the key.

import { ref } from 'vue'
import { config } from './ogamex'
import { UNITS } from './game/units'

type Dict = Record<string, string>

const dict: Dict = config.i18n ?? {}

/** Short labels for the unit badges. */
export const UNIT_SHORT: Record<number, string> = {
  202: 'SC', 203: 'LC', 204: 'LF', 205: 'HF', 206: 'CR', 207: 'BS', 208: 'CS', 209: 'REC', 210: 'EP', 211: 'BB', 212: 'SAT',
  213: 'DST', 214: 'RIP', 215: 'BC', 217: 'CRW', 218: 'RPR', 219: 'PF', 401: 'RL', 402: 'LL', 403: 'HL', 404: 'GC',
  405: 'IC', 406: 'PT', 407: 'SSD', 408: 'LSD', 502: 'ABM', 503: 'IPM',
}

export type Locale = string

/** The game's language (the page follows the player's language setting in the game). */
export const locale = ref<Locale>(config.locale || 'en')

export function t(key: string, ...args: (string | number)[]): string {
  const s = dict[key] ?? key
  // One pass over the placeholders, so an argument may contain "{1}" or "$'" without being read as one.
  return s.replace(/\{(\d+)\}/g, (_, i: string) => String(args[+i] ?? ''))
}

/** A unit's name in the game's language. */
export const unitName = (id: number) => UNITS[id]?.name ?? String(id)
