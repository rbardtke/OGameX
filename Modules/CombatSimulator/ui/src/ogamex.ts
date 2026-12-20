// The game's side of the simulator: the data the page hands over (units, the player's own fleet, research and
// lifeform bonuses, the universe's settings, espionage reports and anomaly waves) and the report import.
//
// The page (Modules/CombatSimulator/resources/views/index.blade.php) writes it as JSON into #combatsimulator-data.

import { newPlayer, type Player, type UnitBonus } from './game/model'
import type { ServerSettings } from './game/settings'
import type { CombatInformation, FleetImport, ReportImport } from './game/imports'
import { res } from './game/resources'
import { allowedIn, UNITS, TECHS, type TechId } from './game/units'

export interface GameUnit {
  id: number
  machine_name: string
  title: string
  type: 'ship' | 'defense'
  attack: number
  shield: number
  structural_integrity: number
  rapidfire: Record<string, number>
  price: { metal: number; crystal: number; deuterium: number }
  base_cargo: number
  base_speed: number
  base_fuel: number
  mobile: boolean
  military: boolean
}

export interface GameMissile {
  id: number
  machine_name: string
  title: string
  attack: number
  structural_integrity: number
  price: { metal: number; crystal: number; deuterium: number }
}

/** Lifeform bonuses as the game reads them: fractions of the base value. */
export interface GameLifeform {
  class_booster: number
  units: Record<string, Partial<Record<'weapon' | 'shield' | 'armour' | 'cargo' | 'speed' | 'fuel', number>>>
}

export interface GameOwn {
  techs: Record<string, number>
  class: number | null
  alliance_class: number | null
  lifeform: GameLifeform
  ships: Record<string, number>
  planet: { name: string; galaxy: number; system: number; position: number }
  buildings: Record<string, number>
}

export interface GameReport {
  key: string
  created_at: string | null
  coordinates: { galaxy: number; system: number; position: number; type: number }
  player: { name: string | null; class: number | null; alliance_class: number | null }
  resources: { metal: number; crystal: number; deuterium: number; energy: number }
  ships: Record<string, number> | null
  defense: Record<string, number> | null
  buildings: Record<string, number> | null
  research: Record<string, number> | null
  lifeform: GameLifeform | null
}

export interface GameWave {
  anomaly_id: number
  wave: number
  waves: number
  coordinates: string
  arrives_at: number
  units: Record<string, number>
  weapon: number
  shield: number
  armor: number
  fleet: Record<string, number>
  label: string
}

export interface GameConfig {
  units: GameUnit[]
  missiles: GameMissile[]
  own: GameOwn
  server: ServerSettings
  reports: { key: string; label: string }[]
  waves: GameWave[]
  urls: { report: string; wasm: string; game: string; home: string }
  initial_key: string
  i18n: Record<string, string>
  locale: string
}

export const config: GameConfig = JSON.parse(document.getElementById('combatsimulator-data')?.textContent ?? '{}')

/** Research ids of the techs the simulator uses, by the game's machine names. */
const TECH_NAMES: Record<TechId, string> = {
  109: 'weapon_technology',
  110: 'shielding_technology',
  111: 'armor_technology',
  114: 'hyperspace_technology',
  115: 'combustion_drive',
  117: 'impulse_drive',
  118: 'hyperspace_drive',
}

const idByMachine: Record<string, number> = {}

/**
 * The game's unit values over the built-in table, so costs, combat values, cargo, speed, fuel and rapidfire are the
 * universe's own: names, costs, structural integrity, shield, weapon, base cargo, speed and fuel, rapidfire.
 */
export function applyGameUnits() {
  for (const u of config.units ?? []) {
    idByMachine[u.machine_name] = u.id
    const d = UNITS[u.id]
    if (!d) continue
    d.key = u.machine_name
    d.name = u.title
    d.cost = { metal: u.price.metal, crystal: u.price.crystal, deuterium: u.price.deuterium, energy: d.cost.energy }
    d.structural_integrity = u.structural_integrity
    d.shield = u.shield
    d.weapon = u.attack
    d.cargo = u.base_cargo
    if (u.type === 'ship') {
      d.speed = u.base_speed
      d.fuel = u.base_fuel
    }
    d.rapidfire_against = { ...u.rapidfire }
    // Fleet escape points (TacticalRetreatService): military ships their cost / 1000, civil ships a quarter of it,
    // probes, satellites, crawlers and defence nothing.
    const cost = u.price.metal + u.price.crystal + u.price.deuterium
    d.ratio_value = u.type !== 'ship' || ['espionage_probe', 'solar_satellite', 'crawler'].includes(u.machine_name) ? 0 : (u.military ? cost : cost * 0.25) / 1000
  }
  for (const m of config.missiles ?? []) {
    idByMachine[m.machine_name] = m.id
    const d = UNITS[m.id]
    if (!d) continue
    d.key = m.machine_name
    d.name = m.title
    d.cost = { metal: m.price.metal, crystal: m.price.crystal, deuterium: m.price.deuterium, energy: d.cost.energy }
    d.weapon = m.attack
    d.structural_integrity = m.structural_integrity
  }
  for (const d of Object.values(UNITS)) d.rapidfire_from = {}
  for (const d of Object.values(UNITS)) {
    for (const [target, n] of Object.entries(d.rapidfire_against)) {
      if (UNITS[+target]) UNITS[+target].rapidfire_from[String(d.id)] = n
    }
  }
}

const unitId = (machineName: string): number | null => idByMachine[machineName] ?? Object.values(UNITS).find((u) => u.key === machineName)?.id ?? null

/** The game's lifeform fractions as the simulator's percent bonuses (exact: no rounding). */
function bonusesOf(lifeform: GameLifeform | null, player: Player) {
  if (!lifeform) return
  for (const [machineName, b] of Object.entries(lifeform.units ?? {})) {
    const id = unitId(machineName)
    if (!id) continue
    const bonus: UnitBonus = {}
    if (b.weapon) bonus.weapon = 100 * b.weapon
    if (b.shield) bonus.shield = 100 * b.shield
    if (b.armour) bonus.armour = 100 * b.armour
    if (id < 400) {
      if (b.cargo) bonus.cargo = 100 * b.cargo
      if (b.speed) bonus.speed = 100 * b.speed
      if (b.fuel) bonus.fuel = 100 * b.fuel
    }
    if (Object.keys(bonus).length) player.bonuses[id] = bonus
  }
  // The game's class booster raises the bonuses of the player's own class.
  const booster = 100 * (lifeform.class_booster || 0)
  player.classBooster = { 1: booster, 2: booster, 3: booster }
}

function techsOf(levels: Record<string, number> | null, player: Player) {
  if (!levels) return
  for (const id of TECHS) player.techs[id] = Number(levels[TECH_NAMES[id]]) || 0
}

function shipsOf(units: Record<string, number> | null, side: 'atk' | 'def', index: number, into: Record<number, number> = {}) {
  for (const [machineName, n] of Object.entries(units ?? {})) {
    const id = unitId(machineName)
    if (id && n > 0 && allowedIn(id, side, index)) into[id] = Math.floor(n)
  }
  return into
}

/** The player: class, alliance class, research and lifeform bonuses. */
export function ownPlayer(): Player {
  const p = newPlayer()
  const own = config.own
  p.playerClass = (own.class ?? 0) as Player['playerClass']
  p.allianceClass = (own.alliance_class ?? 0) as Player['allianceClass']
  techsOf(own.techs, p)
  bonusesOf(own.lifeform, p)
  // The Space Dock of the current planet (a General's wreck field forms at the origin).
  p.spaceDock = Number(own.buildings?.space_dock) || 0
  return p
}

/** The player's fleet: the ships on the current planet (or the given ships), from the current planet. */
export function ownFleet(ships: Record<string, number> = config.own.ships, side: 'atk' | 'def' = 'atk', index = 0): FleetImport {
  const planet = config.own.planet
  return { player: ownPlayer(), origin: { galaxy: planet.galaxy, system: planet.system, position: planet.position }, ships: shipsOf(ships, side, index) }
}

export const ownLabel = () => `${config.own.planet.name} [${config.own.planet.galaxy}:${config.own.planet.system}:${config.own.planet.position}]`

/** An espionage report of the game, by its API key. */
export async function fetchReport(key: string): Promise<GameReport> {
  const r = await fetch(config.urls.report.replace('__KEY__', encodeURIComponent(key.trim())), {
    headers: { Accept: 'application/json' },
    credentials: 'same-origin',
  })
  const body = await r.json().catch(() => ({}))
  if (!r.ok) throw new Error((body as { error?: string }).error || `report ${r.status}`)
  return body as GameReport
}

/** What an espionage report brings to the board (the attacked planet, D1). */
export function reportImport(r: GameReport): ReportImport {
  const p = newPlayer()
  p.playerClass = (r.player.class ?? 0) as Player['playerClass']
  p.allianceClass = (r.player.alliance_class ?? 0) as Player['allianceClass']
  techsOf(r.research, p)
  bonusesOf(r.lifeform, p)
  p.spaceDock = Number(r.buildings?.space_dock) || 0
  const ships = shipsOf(r.ships, 'def', 0)
  shipsOf(r.defense, 'def', 0, ships)
  const missing: string[] = []
  if (r.ships === null) missing.push('ships')
  if (r.defense === null) missing.push('defense')
  if (r.research === null) missing.push('research')
  const c = r.coordinates
  const coords = `${c.galaxy}:${c.system}:${c.position}`
  return {
    fleet: { player: p, origin: { galaxy: c.galaxy, system: c.system, position: c.position }, ships },
    resources: res(r.resources.metal || 0, r.resources.crystal || 0, r.resources.deuterium || 0),
    plunder: 50,
    community: '',
    number: 0,
    label: `${r.player.name ?? ''} [${coords}] ${c.type === 3 ? 'moon' : 'planet'}`.trim(),
    owner: r.player.name ?? '',
    missing,
    moon: c.type === 3,
  }
}

/** An anomaly wave as the simulator's wave data: the NPC fleet with its weapons, shielding and armour levels. */
export function waveCombatInformation(w: GameWave): CombatInformation {
  const ships: NonNullable<CombatInformation['ships']> = {}
  for (const [machineName, n] of Object.entries(w.units)) {
    const id = unitId(machineName)
    if (id) ships[String(id)] = { amount: n }
  }
  return { coords: w.coordinates, researches: { 109: w.weapon, 110: w.shield, 111: w.armor }, ships }
}

/** The coming waves of one anomaly, in order. */
export const anomalyWaves = (anomalyId: number) => config.waves.filter((w) => w.anomaly_id === anomalyId).sort((a, b) => a.wave - b.wave)
