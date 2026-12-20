// Number formatting and parsing helpers.

import { locale } from './i18n'

const formatters = new Map<string, Intl.NumberFormat>()
function nf(key: string, opts: Intl.NumberFormatOptions) {
  const k = `${locale.value}:${key}`
  let f = formatters.get(k)
  if (!f) {
    f = new Intl.NumberFormat(locale.value === 'de' ? 'de-DE' : 'en-US', opts)
    formatters.set(k, f)
  }
  return f
}

/** Full number, truncated toward zero, with thousands separators. */
export const fmt = (n: number) => nf('int', { maximumFractionDigits: 0 }).format(Math.trunc(n) || 0)

/** Compact number: 1.2M, 34.5k. */
export const compact = (n: number) => nf('compact', { notation: 'compact', maximumFractionDigits: 1 }).format(Math.trunc(n) || 0)

/** Compact with up to two decimals: 484.03M. */
export const compact2 = (n: number) => nf('compact2', { notation: 'compact', maximumFractionDigits: 2 }).format(n || 0)

/** From 10 million on, a short number on the stats cards: 50m, 81.8m, 256m, 1.23b, 12.3b (three
 * digits at most); below that the full number. The highscore tables keep the full numbers. */
export const BIG_FROM = 10_000_000
export function big(n: number): string {
  const a = Math.abs(Math.trunc(n) || 0)
  if (a < BIG_FROM) return fmt(n)
  const [v, unit] = a >= 1e9 ? [a / 1e9, 'b'] : [a / 1e6, 'm']
  const digits = v >= 100 ? 0 : v >= 10 ? 1 : 2
  const s = nf(`big${digits}`, { maximumFractionDigits: digits, minimumFractionDigits: 0, useGrouping: false }).format(Math.trunc(v * 10 ** digits) / 10 ** digits)
  return `${n < 0 ? '−' : ''}${s}${unit}`
}
/** The full number on hover where `big` shortened it. */
export const bigTitle = (n: number) => (Math.abs(n) >= BIG_FROM ? fmt(n) : undefined)

export const pct = (n: number) => `${nf('pct', { maximumFractionDigits: 1 }).format(n)}%`

/** Exactly one decimal: 199.3 / 199,3. */
export const fixed1 = (n: number) => nf('fixed1', { minimumFractionDigits: 1, maximumFractionDigits: 1 }).format(n)

/** Percent with exactly two decimals: 6.13%. */
export const pct2 = (n: number) => `${nf('pct2', { minimumFractionDigits: 2, maximumFractionDigits: 2 }).format(n)}%`

export function bytes(n: number): string {
  if (n >= 1024 ** 3) return `${(n / 1024 ** 3).toFixed(1)} GB`
  return `${Math.round(n / 1024 ** 2)} MB`
}

/** Time since a unix timestamp: 5 min, 3 h, 2 d. */
export function ago(unix: number, now = Date.now()): string {
  const min = Math.max(0, Math.round((now / 1000 - unix) / 60))
  if (min < 60) return `${min} min`
  if (min < 48 * 60) return `${Math.round(min / 60)} h`
  return `${Math.round(min / 1440)} d`
}

/** A build time: "45 min", "5 h 12 min", "7.2 d" (from 2 days on). */
export function buildTime(hours: number): string {
  const min = Math.max(1, Math.round(hours * 60))
  if (min < 60) return `${min} min`
  if (min < 48 * 60) return min % 60 ? `${Math.floor(min / 60)} h ${min % 60} min` : `${min / 60} h`
  return `${fixed1(hours / 24)} d`
}

export function seconds(ms: number): string {
  return ms >= 10_000 ? `${(ms / 1000).toFixed(1)} s` : `${(ms / 1000).toFixed(2)} s`
}

/**
 * Parse user number input: "1.5m", "2k", "1,234,567", "1.234.567", "3b".
 * Returns NaN for unparseable input.
 */
export function parseAmount(raw: string): number {
  const s = raw.trim().toLowerCase().replace(/\s|_|'/g, '')
  if (!s) return 0
  const m = /^([\d.,]+)([kmbg]|kk|mrd)?$/.exec(s)
  if (!m) return NaN
  let num = m[1]
  const suffix = m[2]
  if (suffix) {
    // With a suffix, "," or "." is a decimal separator.
    num = num.replace(',', '.')
  } else {
    // Without a suffix, separators are thousands separators.
    num = num.replace(/[.,]/g, '')
  }
  const mult = { k: 1e3, m: 1e6, kk: 1e6, b: 1e9, g: 1e9, mrd: 1e9 }[suffix ?? ''] ?? 1
  const v = parseFloat(num) * mult
  return Number.isFinite(v) ? Math.floor(v) : NaN
}
