// Types shared between the engine worker pool and the simulator domain code.

/** Static combat values of one unit type inside one fleet (engine input). */
export interface EngineUnit {
  unit_id: number
  amount: number
  attack_power: number
  shield_points: number
  /** Structural integrity / 10. */
  hull_plating: number
  /** Rapidfire against unit id -> amount. */
  rapidfire: Record<number, number>
}

export interface EngineFleet {
  /** Fleet slot index (0-based) on its side; fleets fire in this order. */
  fleet_mission_id: number
  owner_id: number
  units: Record<number, EngineUnit>
}

export interface EngineInput {
  attacker_fleets: EngineFleet[]
  defender_fleets: EngineFleet[]
}

/** Per-round statistics of one battle. */
export interface RoundStats {
  attackerUnits: number
  defenderUnits: number
  hitsAttacker: number
  hitsDefender: number
  strengthAttacker: number
  strengthDefender: number
  absorbedAttacker: number
  absorbedDefender: number
}

/** Compact result of a single battle, as returned by a worker. */
export interface BattleRun {
  rounds: number
  /** Remaining units per attacker fleet index: unit id -> amount. */
  attackers: Record<number, number>[]
  /** Remaining units per defender fleet index: unit id -> amount. */
  defenders: Record<number, number>[]
  roundStats: RoundStats[]
}

export type WorkerRequest =
  | { type: 'init'; wasm: ArrayBuffer }
  | { type: 'load'; input: string; attackers: number; defenders: number }
  | { type: 'run' }

export type WorkerResponse =
  | { type: 'ready' }
  | { type: 'loaded' }
  | { type: 'result'; run: BattleRun }
  | { type: 'error'; message: string }
