// Quick profile: a saved set of attacker fleets (in this browser), loaded with one click.

import type { Fleet } from './model'

export const PROFILE_KEY = 'ogamex.combatsimulator.quickProfile'

export interface QuickProfile {
  savedAt: number
  fleets: Fleet[]
}

export function saveProfile(fleets: Fleet[]): QuickProfile {
  const profile: QuickProfile = { savedAt: Date.now(), fleets: JSON.parse(JSON.stringify(fleets)) }
  localStorage.setItem(PROFILE_KEY, JSON.stringify(profile))
  return profile
}

export function loadProfile(): QuickProfile | null {
  try {
    const raw = localStorage.getItem(PROFILE_KEY)
    return raw ? (JSON.parse(raw) as QuickProfile) : null
  } catch {
    return null
  }
}

export function deleteProfile() {
  localStorage.removeItem(PROFILE_KEY)
}

/** Minimal shape check for a profile received from another window. */
export function isProfile(v: unknown): v is QuickProfile {
  const p = v as QuickProfile
  return !!p && typeof p.savedAt === 'number' && Array.isArray(p.fleets) && p.fleets.every((f) => f && typeof f.ships === 'object' && f.player)
}
