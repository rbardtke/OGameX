# Live parity: OGameX against the live game

Gap analysis of OGameX's game rules and numbers against the live OGame game (late 2026, game version 13.x).
The goal is a private sandbox that behaves like a live universe, so builds and strategies can be tested.

Scope: game mechanics and numbers only. No artwork, layouts or in-game texts beyond what OGameX already ships.

Audit base: branch `pr1106-merge` at `e0e5dfa5`. File and line references point at that commit; most also hold on
upstream `main` (the branch only adds highscore/military-statistics work).

## How to read this

**Confidence of the live value.** Every live value carries the label of where it comes from. A label is never upgraded.

| Label | Meaning |
|---|---|
| **live** | Fitted to real account data (Empire view, resource settings page, lifeform bonuses page, build timers, combat reports) and reproduced exactly or to the stated precision. |
| **serverData** | Gameforge's public `serverData.xml` (universe settings and the lifeform section). |
| **GF** | Gameforge's own news, changelog or guide. |
| **wiki** | Formulas on the OGame fandom wiki. |
| **sim** | The ogame-tools combat simulator's data and rules. Widely used, but **not** checked against the live game. |
| **community** | Community calculators and collected data. |
| **3rd-party** | Rules another planning tool applies. **Not checked in game.** |
| **players** | Figures from player boards. May be stale. |
| **unverified** | Assumed. Needs an in-game check before it is treated as a rule. |

**Size.** S: under a day, one focused commit. M: a few days. L: a week or more, or design-heavy.

**Config.** "config" means the difference is a universe setting that OGameX already exposes, so no code change is
needed, only the right value. "setting needed" means the live game reads the value from server data but OGameX
hard-codes it.

**Combat.** OGameX has two battle engines (`PhpBattleEngine` and `RustBattleEngine`). Unit stats are computed in PHP
and passed to both, so a data or stat change reaches both automatically. A change to the shot loop must be made
twice. Rows mark whether a fix changes the engines' random-number stream.

---

## Implementation status (branch `live-parity`, 13 Dec 2026)

Done, with tests using the live numbers:

- §1: D1–D6, P1–P6 (production per hour is now stored as a float), H1.
- §2: T1–T3.
- §3: U1–U8, B1–B3, F1, F2, F4, R8; a flight with ships costs at least 1 deuterium.
- §4: E1–E8.
- §5: C1 (Discoverer loot from inactive defenders only), C2–C5 (class values, Reaper limit, wreck fields),
  galaxy/system wrap-around and system count as settings. The battle report shows the General's combat levels
  with the class enhancement.
- §6: officers (admin setter; no Dark Matter purchase), Technocrat, Admiral expedition slot, Engineer defence repair.
- §7: H1, H3 (honour points; battle report still shows ±0 honour).
- §8: L1–L18 (economy and fleet), L19 population and food (living space, growth, food made, eaten, stored and
  converted by the IAS, starvation, T2/T3, research deactivated below its slot's population; master data as the
  public LF Food Planner publishes it, food storage live for Rock'tal only). Not done: L20–L21 (unlocking,
  exploration, other building effects), T2/T3 training speed (not known).
- §9: slice A (IAS, Lithium, conversion, Control Centre, DM purchase) and slice B (delivery missions, PvE and PvP:
  47% of offers PvP, measured from one account's 472 scans; PvP rewards ×2; the General's +50%/+100% applied as the
  player's class is) and most of slice C: every mission type players list (25, with their type factors; the
  Chaos Mission's 32 or 25 is a universe setting because sources differ), delivery types Delivery, Valuable
  Delivery, Lost Deliveries and the Mysterious Cloud Nebula, all others combat, at the measured offer mix. A combat
  offer pays resources only, ships only or both (players), rolled per offer (equal odds and a half-and-half mix are
  invented); each wave is sized at scan time so its 12.5% × Recovery Centre share of ships is worth 0.75 × its
  part of the whole value (class bonus included) at shipyard cost (live): a ships-only offer pays that share, a
  mixed one half of it, a resources-only one none. Wave fleets follow 382 live anomaly fights: the waves of one
  anomaly are worth the same and share their tech levels, but each draws its own fleet from recurring templates
  (Fighter Patrol fighters only, Pirate Hideout with defences, every other type one general pool; Deathstars round
  up). Waves attack the holders through the normal battle engine at a planet-less site; losses are permanent with
  debris at the anomaly, of which the holders' Reapers take 25% at once (live); rewards and reward ships fly home
  to the body the fleet was sent from. Lifeform Rescue (from 58 logged scans and 48 logged waves of three accounts):
  every won wave pays lifeform experience, 1 to 10 × level × stars, and about 40% of the waves that pay no ships pay
  artefacts, 0.1 to 1 × level, instead of resources; both × (1 + 0.2% × summed Anomaly Analysis Centre levels).
  The offer lists the sums over its waves (live format "Lifeform Experience a – b", "Artefacts a – b"). Assumed:
  uniform draws; the experience goes to the receiving body's lifeform (else the first planet with one); artefacts
  follow the artefact cap. Not done: espionage on anomalies (live hides unspied waves), the Special Merchant's
  premium items (it pays resources and ships), attacks on PvP holders, takeover, reward interception,
  co-op, Lithium Discovery, mission-14 button on the fleet dispatch page.
- §10: alliance classes. Selection on the alliance page (first free, then 500,000 Dark Matter, 5-minute cooldown:
  wiki), Traders (+5% production and energy on the Geologist base, reproduces a live resource settings page; +10%
  transporter speed; +10% storage), Warriors (+1 combat levels, +1 espionage level, +10% speed to members),
  Researchers (+10% expedition speed, +5% planet size). Not done: system espionage, system phalanx, the class in
  espionage reports and highscores.

Open:

- H2 belongs to the open highscore PR #1106; after it merges, `HonourService` must read the renamed military columns.
- R3–R7 come from the battle-engine PR #1558, merged into this branch; R1's exact explosion roll is done on top (both engines). R1's "no roll on destroyed targets" and R2 are still to check. F3, F5 not done.
- Everything in §12 still needs an in-game check; the values are kept in labelled constants or settings.

---

## Summary and proposed order

OGameX's base economy is close to live: costs and factors of almost every building and research, mine and energy
base formulas, position bonuses, plasma, crawlers, building and shipyard times, flight distance and time, debris
and moon chance all match. The gaps fall into four groups:

1. **Wrong numbers** (cheap): deuterium temperature term, four prices, two unit stats, four rapidfire tables, fuel
   on drive switch, the crawler cap.
2. **Bugs against OGameX's own intent**: the General's +2 combat levels show in reports but are not applied to
   unit stats; the Discoverer's 75% loot applies to every defender, though OGameX's own class text says inactive
   players only.
3. **Rule and rounding differences**: production rounding, expedition finds (the largest gameplay gap: finds are
   several times too large), General fuel, Reaper harvest, wreck fields, highscore details, combat-engine details.
4. **Missing systems**: officers (all stubs), lifeforms, Orion/IAS, items and boosters, alliance classes, honour points.

Proposed order (one area per commit, tests with live numbers):

| Phase | Content | Items | Rough effort |
|---|---|---|---|
| 1a | Data fixes backed by live or wiki values | §1 D1–D3, D6; §7 H1 (cumulative cost, needed by lifeforms) | 1 day |
| 1b | Data fixes backed by the simulator only: confirm in the in-game techtree first (minutes) | §1 D4, D5; §3 U1–U8 | 1 day |
| 2 | Bugs and small rule fixes | §3 B1–B3, F2, F4, R8; §5 C1 | 1–2 days |
| 3 | Production, energy and time rounding | §1 P1–P6; §2 T1 | 1–2 days |
| 4 | Officers (sandbox toggle, effects), Technocrat time rule | §6; §2 T2 | 2–3 days |
| 5 | Expedition finds | §4 E1–E8 | 3–4 days |
| 6 | Class values and other hard-coded values as settings, General fuel, Reaper/wreck field | §5; §2 T3; §3 F1; §11 | 2–3 days |
| 7 | Lifeforms (see §8 for the two subset options) | §8 | 3–6 weeks |
| 8 | Orion economy core (IAS, Lithium, Control Centre) | §9 slice A | ~1 week |
| 9 | Highscore split and honour | §7 H2–H4 | 3–5 days |
| 10 | Combat-engine rules: R3–R7 from PR #1558 (merged here) and R1's exact roll are done; the rest of R1 and R2 remain | §3 R1–R7 | open |
| 11 | Orion PvE delivery missions; moon destruction speed | §9 slice B; §3 F3 | 2–3 weeks |
| later | Orion combat waves and PvP/co-op, items, population/exploration | §9 C–D, §10 | open |

Not scheduled: F5 (config only, live value unknown) and everything in §12 until it has been checked.

Phases 1–6 are about two weeks of work and make the existing game match live. Lifeforms are the single largest
item and the one that matters most for economy planning on a lifeform universe. Orion beyond its economy core rests
on mechanics nobody outside Gameforge has published (wave generation, offer generation), so it would be partly invented.

Effort figures assume the full tool chain from `AGENTS.md` (Rector, Pint, PHPStan, tests) on every commit.

---

## 1. Costs, production, energy

### Matches

- Base costs and cost factors of all mines, power plants, storages, robotics, nanite, shipyard, research lab,
  terraformer, alliance depot, missile silo, lunar base, jump gate and every research (wiki). Per-level costs are
  floored; Astrophysics rounds to the nearest 100.
- Every ship cost and every defence cost except the two in D3/D4.
- Mine formulas 30/20/10 · L · 1.1^L and mine energy 10/10/20 · L · 1.1^L (wiki).
- Basic income 30 metal / 15 crystal, scaled by speed and the position bonus, not by the production factor (wiki, live).
- Position bonuses: metal at positions 6–10 +17/23/35/23/17%, crystal at 1–3 +40/30/20% (metal 8 and 9 live; metal
  6, 7, 10 and all crystal values unverified, so the agreement there is not live-confirmed).
- Bonuses all additive on the same mine base: plasma 1/0.66/0.33%, geologist 10%, commanding staff 2%, Collector 25%
  (wiki, live).
- Crawlers: 0.02% each, limit 8 per mine level summed over the three mines, 50 energy each (wiki).
- Solar plant 20 · L · 1.1^L; fusion 30 · L · (1.05 + 0.01 · energy tech)^L, burning 10 · L · 1.1^L deuterium × speed;
  satellites floor((Tavg + 160) / 6) (wiki). OGameX writes the satellite formula with Tmax + 140, which is the same
  because OGameX always uses a 40° range.

### Differs

| # | Item | OGameX now | Live | Confidence | Size |
|---|---|---|---|---|---|
| D1 | Deuterium temperature term | `1.44 − 0.004 · Tavg` (`app/GameObjects/BuildingObjects.php:86`) | `1.36 − 0.004 · Tavg` (equivalently 1.44 with Tmax). OGameX overproduces deuterium by 4–7% on every planet. | live, wiki | S |
| D2 | Space Dock cost factor | 2 (`app/GameObjects/StationObjects.php:156`) | 5 | wiki | S |
| D3 | Sensor Phalanx deuterium | 10,000 (`app/GameObjects/StationObjects.php:192`) | 20,000 (20k/40k/20k) | wiki | S |
| D4 | Ion Cannon price | 2,000 metal / 6,000 crystal (`app/GameObjects/DefenseObjects.php:115`) | 5,000 metal / 3,000 crystal | sim | S |
| D5 | Anti-Ballistic Missile price | 8,000 metal / 2,000 **crystal** (`app/GameObjects/DefenseObjects.php:193`) | 8,000 metal / 2,000 **deuterium** | sim | S |
| D6 | Crawler bonus cap | none (`app/GameObjects/Models/Fields/GameObjectProduction.php:393-400`) | total crawler bonus capped at 50% | wiki | S |
| P1 | Mine production rounding | each bonus row floored separately, each object's total rounded up, the planet total rounded up again (`GameObjectProduction.php:191-238`, `app/Services/PlanetService.php:2106-2108, 2180-2182`) | the mine base is truncated once; bonuses are added unrounded on that base. OGameX is 1–2 per hour high. | live | S |
| P2 | Basic income rounding | unrounded, then folded into the planet's rounded-up total (`PlanetService.php:1956-1961`) | truncated per resource | live | S |
| P3 | Mine energy rounding | floor of a negative number, i.e. rounded **up** (`PlanetService.php:2183`) | rounded **down** | live | S |
| P4 | Energy with officers/class | each bonus floored per source (`GameObjectProduction.php:254-257, 349-352, 529-532`) | floor of (sum of floored sources × total multiplier) | live (Collector part unverified) | S |
| P5 | Production factor | floored to a whole percent (`PlanetService.php:2229`) | exact ratio production / consumption | live data fits it; no separate tag | S |
| P6 | Fusion burn when energy is short | the reactor's deuterium burn is scaled by the production factor (`PlanetService.php:2096-2099`) | burn is not scaled; the factor applies to mines only | wiki (burn), scope not separately tagged | S |

### Missing

| Item | Live | Confidence | Size |
|---|---|---|---|
| Production and energy boosters (items) | the item's % joins the additive bonus sum; one per kind per planet. `calculateItems()` is a TODO (`GameObjectProduction.php:542-546`) | live (that they add), tooltip values | M |
| Alliance class Trader: +5% production, +5% energy | needs alliance classes (§10) | wiki | M |
| Collector with Geologist: crawler limit × 1.1 | OGameX advertises it (`app/Enums/CharacterClass.php:81`) but does not apply it | unverified | S, after a check |

### Leave as is (no better value known)

- Crawler energy above 100% overload: OGameX 100 per crawler at 150%, the other model 75. Neither is checked.
- Storage capacity `5000 · floor(2.5 · e^(20L/33))`: no live formula available to compare.
- Energy cost of Terraformer, Space Dock, Graviton; fusion shut-off at zero deuterium; new-colony temperature at
  position 1 (OGameX range midpoint 240 vs typical 260).

---

## 2. Build, research and shipyard times

### Matches

- Building time `(metal + crystal) / (2500 · max(4 − L/2, 1) · (1 + robotics) · 2^nanite · speed)` hours, floored,
  at least 1 s (wiki; one live sample).
- Research time `(metal + crystal) / (1000 · (1 + labs) · speed)`; ship and defence time per unit
  `(metal + crystal) / (2500 · (1 + shipyard) · 2^nanite · speed)` (wiki).
- Discoverer −25% research time (serverData).

### Differs

| # | Item | OGameX now | Live | Confidence | Size |
|---|---|---|---|---|---|
| T1 | Research time rounding | floored, then × 0.75 for the Discoverer and floored again (`app/Services/PlanetService.php:999-1006`) | one floor at the end | unverified for normal research (only lifeform research was matched to the second; normal research fits within 1%, which cannot settle a 1 s floor) | S |
| T2 | Combining research-time cuts | Discoverer × 0.75 alone | Technocrat 25% and Discoverer 25% **add** (−50% with both); lifeform cuts then **multiply** on top | unverified: fits two real timers within 1% (multiplying all three was 14% off), but the source itself is inconsistent about whether it was checked | S, with officers |
| T3 | Discoverer % | hard-coded (`app/Services/CharacterClassService.php:488`) | serverData `explorerBonusIncreasedResearchSpeed` | serverData | setting needed, S |

### Missing

- Technocrat −25% research time: `hasTechnocrat()` is a stub (`app/Services/PlayerService.php:968-972`). See §6.
- Lifeform time reductions (research building, Megalith, ship-time buildings, research-time techs): see §8.

### Open, do not change from this audit

- IRN: OGameX counts the research planet's lab plus the best other labs that meet the requirements. That is
  plausible; the comparison model simply assumes the best planet, which is no evidence either way.
- The level factor `max(4 − L/2, 1)` on stations and moon buildings; the 1 s minimum per unit vs per batch;
  teardown cost and time; Dark Matter halving. No live values to compare.
- OGameX's time tests only check `> 0` or the 1 s minimum. New work should add exact values.

---

## 3. Units, combat, flight

### Matches

- Structural integrity, shield, weapon, base speed and cargo of every ship and defence, including Reaper and
  Pathfinder (sim); rapidfire of every unit except U3–U6.
- Drive switches: Small Cargo to impulse at Impulse 5, Recycler at Impulse 17 and Hyperspace 15, Bomber at Hyperspace 8.
- +10% per level for weapons, shields, armour; +10/20/30% speed per drive level.
- Collector +100% speed and +25% cargo on Small/Large Cargo; General +100% speed on combat ships and recyclers,
  +20% cargo on Recycler and Pathfinder; Hyperspace Technology +5% cargo per level.
- Six rounds, 70% hull explosion threshold, rapidfire as a chained re-shot, units destroyed in a round stay
  targetable until the round ends (live).
- Moon chance `floor(debris / 100,000)%`, capped at 20; maximum moon diameter 8,944 km.
- Debris 30% of ships, defence rebuild 70% rolled per unit.
- Distance formula (galaxy, system, planet, same position), flight time and fuel formula shapes (sim).

### Unit data

| # | Item | OGameX now | Live | Confidence | Size |
|---|---|---|---|---|---|
| U1 | Colony Ship fuel | 100 (`app/GameObjects/CivilShipObjects.php:97`) | 1,000 | sim | S |
| U2 | Solar Satellite weapon | 0 (`CivilShipObjects.php:173`) | 1 | sim | S |
| U3 | Reaper rapidfire | vs Light Fighter 4, Heavy Fighter 3, Small/Large Cargo 3 (`app/GameObjects/MilitaryShipObjects.php:281-289`) | vs Battleship 7, Bomber 4, Destroyer 3 (plus probe, satellite, crawler 5) | sim | S |
| U4 | Pathfinder rapidfire | vs Small Cargo 3 (`CivilShipObjects.php:218-223`) | vs Cruiser 3, Light Fighter 3, Heavy Fighter 2 (plus probe, satellite, crawler 5) | sim | S |
| U5 | Battleship vs Pathfinder | none (`MilitaryShipObjects.php:116-120`) | 5 | sim | S |
| U6 | Ion Cannon vs Reaper | none | 2 | sim | S |
| U7 | Fuel after a drive switch | unchanged (no fuel field on the speed upgrade; `app/Services/FleetMissionService.php:198, 201`) | Small Cargo 20 on impulse; Recycler 600 on impulse, 900 on hyperspace | sim; Small Cargo 10 → 20 also stated for the live game | S |
| U8 | Pathfinder drive | combustion by default, impulse or hyperspace from level 3 (`CivilShipObjects.php:211-229`) | always hyperspace | sim | S |

### Bugs

| # | Item | OGameX now | Live | Confidence | Size |
|---|---|---|---|---|---|
| B1 | General +2 combat levels | shown in the battle report (`app/GameMissions/BattleEngine/BattleEngine.php:133-144`) but weapon, shield and armour use raw research (`app/GameObjects/Services/Properties/AttackPropertyService.php:22-24` and the shield/armour equivalents). Missiles too (`app/GameMissions/MissileMission.php:333, 370-371`). | +2 levels of each in combat | sim, and OGameX's own report | S, stats only, no RNG change |
| B2 | Speed steps | every player gets 5% steps, by design (`app/Http/Controllers/FleetController.php:520-526`); server validation only, the fleet page was not checked | 10% steps; 5% only for the General | sim | S |
| B3 | Deathstar General speed | gets +100% (`app/GameObjects/Services/Properties/SpeedPropertyService.php:174`) | excluded | sim | S |

### Flight

| # | Item | OGameX now | Live | Confidence | Size |
|---|---|---|---|---|---|
| F1 | General fuel cut | 50% off the fleet total after rounding (`FleetMissionService.php:216-219`) | per ship: floor, minimum 1; probe and Deathstar exempt; value from serverData; class and lifeform cuts together capped at 90% | sim structure; cap from calculator readings, not checked on the dispatch page | S |
| F2 | Consumption rounding | per type max(x, 1), summed, rounded (`FleetMissionService.php:200-209`) | per type rounded, then summed | sim | S |
| F3 | Moon destruction flight (since 12.9.0) | normal speed | Deathstars fly at a fixed 310 at universe speed 1, ignoring techs and class | live, one sample; the rest assumed | M |
| F4 | Missile flight time | universe speed hard-coded to 1, truncated, no wrap-around (`app/Http/Controllers/GalaxyController.php:940-942`) | rounded, divided by war speed, wrap-around | sim | S |
| F5 | System-skip minimum | at least 1 system skipped distance (`FleetMissionService.php:152-153`) | may reach 0 | unverified either way | config only |

### Combat-engine rules (phase 10)

The battle-engine PR #1558 (engine v2), merged into this branch, implements R3–R7: 1% shield steps, bounce only
while the shield is up, exact (n − 1)/n rapidfire, deterministic firing order, and per-fleet stats in ACS; bounced
shots never roll for an explosion. On top, both engines now roll the explosion with the exact chance (R1's first
half); with that the Rust engine matches an external reference simulator on close fights. Still to check: R1's "no roll on destroyed
targets" and R2 (rapidfire stops after the last enemy dies). R8 is report code, not engine code.

These change outcomes. All except R3 change the random-number stream, so they are deliberate rule changes, not
optimisations. Only R1 and R2 were isolated by measurement against live reports; R3–R6 are rules the reference
model's engine applies without a live measurement.

| # | Item | OGameX now | Live | Confidence | Size |
|---|---|---|---|---|---|
| R1 | Explosion roll | PHP rolls integers 0–100 against the unfloored chance; Rust against the floored chance; both roll on already-destroyed targets (`app/GameMissions/BattleEngine/Models/BattleUnit.php:55-64`, `rust/battle_engine_ffi/src/lib.rs:432-440`) | exact float chance, no roll on destroyed targets or bounced shots. **The two OGameX engines disagree today.** | live (combat-report replays) | S, both engines |
| R2 | Rapidfire after the last enemy dies | keeps chaining on wrecks | stops; remaining units fire one shot each | live (shot counts) | S, both engines |
| R3 | Rapidfire chance | `100 − floor(100/n · 100)/100` | exactly (n − 1)/n | reference engine | S, both engines, no stream change |
| R4 | 1% bounce rule scope | bounces against max shield even when the shield is down; a bounce ends the rapidfire chain | bounces only while the shield is up; rapidfire still rolls | reference engine | S, both engines |
| R5 | Shield damage | continuous | whole 1% steps of max shield | reference engine | M, both engines |
| R6 | Firing order | PHP insertion order; Rust HashMap order (random per run) | fleets in slot order, unit types by id | reference engine | S, both engines |
| R7 | ACS defender techs (Rust only) | every defender fleet fights with the planet owner's techs; fleets sharing a unit type share stats (`app/GameMissions/BattleEngine/RustBattleEngine.php:137-151`) | each fleet its own techs (the PHP engine already does this) | bug | M |
| R8 | Mutual destruction | scored as a defender win (`app/Models/BattleReport.php:396-411`) | a draw | sim notes; no source cited | S, report only |

### Missing

- Engineer: halves defence losses (rebuild 85% instead of 70%) (sim). See §6.
- Universe settings `globalDeuteriumSaveFactor` and probe cargo (serverData), alliance class combat bonuses (§10),
  lifeform ship bonuses (§8).

### Open

- Flight time `round` vs `ceil`; Bomber fuel on hyperspace; probe weapon/shield 0 vs 0.01; universe speed for
  holding and recycle missions; plunder fill order; holding-time fuel; moon size formula; Hamill Manoeuvre.
- Expedition pirate/alien Deathstars appear to fire about twice their rapidfire (three live fights, low confidence).
- Expedition fights run in the Rust engine only (`app/GameMissions/ExpeditionMission.php:755`), not through the
  configured engine.

---

## 4. Expeditions

### Matches

- Target position 16, Astrophysics required, slots `floor(sqrt(Astrophysics))`, Discoverer +2 slots.
- Top-score tiers (10k … 100M); each OGameX tier maximum equals the live "largest find at the cap".
- Find-size odds 89 / 10 / 1%; Pathfinder doubles resource and ship finds; Discoverer × 1.5 × economy speed;
  deuterium finds are a third of metal; outcome set; black hole.

### Differs

| # | Item | OGameX now | Live | Confidence | Size |
|---|---|---|---|---|---|
| E1 | Resource find size | random 10–100% of the tier maximum, fleet size ignored (`app/GameMissions/ExpeditionMission.php:1040-1120`) | `f × min(expedition points, cap) × class factor`, f = 10–50 / 50–100 / 100–200 for normal / large / huge | GF (points, cap), community (f ranges) | L, with E2 |
| E2 | Find-size scaling | an extra multiplier ×1, ×2–3, ×5–10 on top (`ExpeditionMission.php:949-960`); finds can reach 10× the live maximum | the size only picks the f range | community | with E1 |
| E3 | Economy speed for Collector and General | not applied (`CharacterClassService.php:502-509`) | every class gets × economy speed since 13.1.0 | GF changelog, confirmed on a live log | S |
| E4 | Crystal finds | 2/3 of the metal value (`ExpeditionMission.php:372`) | 1/2 | community | S |
| E5 | Ship finds | full value, ship counts priced with deuterium (`ExpeditionMission.php:510-545`) | half the resource value, priced in metal + crystal | community | S |
| E6 | Ship ladder | probe, Small Cargo and Light Fighter share a step; a Deathstar is not on the ladder (`ExpeditionMission.php:411-454`) | strict order probe < SC < LF < LC < HF < Cruiser < Pathfinder < BS < BC < Bomber < Destroyer < Reaper; Deathstar counts as the top step | community | S |
| E7 | Dark Matter amount | 150–200 × size multiplier (`app/Services/DarkMatterService.php:233-247`) | mostly 300–1,800; class, Pathfinder and fleet size have no effect | GF guide | S / config |
| E8 | Discoverer factor | hard-coded 1.5 | serverData `explorerBonusIncreasedExpeditionOutcome` (0.5) | serverData | setting needed, S |

### Missing

- Expedition points per ship (structural integrity × 5 / 1000) as the basis of E1 (GF). M, part of E1.
- Admiral +1 expedition slot (wiki). See §6.
- Item finds (the outcome is never rolled), system depletion (live messages show levels 1–4; effect wiki-only), and
  lifeform find bonuses (§8).

### Open (wiki-only values, do not change without a check)

- Outcome odds, delay and early-return sizes, pirate/alien fleet strength, DM package split.
- OGameX's early return rolls 5–10% while its comment says 5–30%.

---

## 5. Classes

### Matches

Collector production, energy, cargo/speed and crawler multipliers; General speed, cargo, wreck field and 5% steps;
Discoverer research time, expedition factor and slots (see the sections above).

### Differs

| # | Item | OGameX now | Live | Confidence | Size |
|---|---|---|---|---|---|
| C1 | Discoverer 75% loot | applied to every defender (`BattleEngine.php:65-67`, `app/GameMissions/BattleEngine/Services/LootService.php:43-45`) | inactive players only (OGameX's own label says so, `app/Enums/CharacterClass.php:106`) | unverified (player wiki), and OGameX's own text | S |
| C2 | Class values | all hard-coded (`CharacterClassService.php:230-604`) | per-universe serverData (`minerBonus*`, `warriorBonus*`, `explorerBonus*`) | serverData | M (settings) |
| C3 | Reaper debris harvest | 30% of the field, any class, after plunder; the defender takes 30% of the rest (`CharacterClassService.php:471-476`, `app/GameMissions/AttackMission.php:311-385`) | serverData limit (25%) of the whole field, each side, before plunder; possibly General-only | sim; class gate and order need an in-game check | S |
| C4 | Attacker wreck field without a Space Dock | Space Dock clamped to level 1 (`AttackMission.php:623`) | needs Space Dock > 0 | sim | S |
| C5 | Wreck field contents and thresholds | counts crawlers, includes defences in the thresholds (`app/Services/WreckFieldService.php:216`, `BattleEngine.php:732-745`) | excludes probe, satellite, crawler and all defences | sim | S |

### Missing

- Class enhancement research (lifeform slot 18), scaling every class bonus: §8.
- Alliance classes: §10.

---

## 6. Officers (missing, phase 4)

All five officers are stubs that return false (`app/Services/PlayerService.php:943-981`). Their effects are partly
wired already (Geologist and Engineer in production, Admiral in tactical retreat), so they never apply.

| Officer | Effect to wire | Confidence | State in OGameX |
|---|---|---|---|
| Geologist | +10% mine production | wiki | wired, flag missing |
| Engineer | +10% energy; defence losses halved | wiki; defence part sim | energy wired, defence missing |
| Technocrat | −25% research time, added to the Discoverer cut (T2) | value: player wiki; add rule unverified (T2) | missing |
| Admiral | +1 expedition slot; 3:1 tactical retreat | expedition slot wiki; retreat is OGameX's existing rule | retreat wired, slot missing |
| Commanding Staff | all five: +2% production, +2% energy | live (only the sum with Geologist is measured; the split is assumed) | wired |

Other officer effects (Commander, further Admiral bonuses) are not covered by this audit's sources and need
sourcing before they are added.

Sandbox need: a per-user officer state with expiry. Buying with Dark Matter can come later; a settable flag is
enough to plan builds. Size M.

---

## 7. Highscore points

### Matches

Points are (metal + crystal + deuterium) / 1000 at full cost; research counted once; moons and ships in flight
included; energy excluded; defence counted in both economy and military; destroyed and lost counters only grow.

### Differs and missing

| # | Item | OGameX now | Live | Confidence | Size |
|---|---|---|---|---|---|
| H1 | Cumulative level cost | closed-form sum, skips per-level floors and Astrophysics' rounding (`app/Services/ObjectService.php:774-786`) | sum of each level's rounded cost | wiki | S |
| H2 | Military vs military built | both read one recomputed column (`app/Http/Controllers/HighscoreController.php:100-108`) | two separate types; "built" is a growing counter | public highscore API; exact meaning of "built" unverified | M; overlaps the open highscore work on this branch |
| H3 | Honour points | stub (`HighscoreController.php:73-97`) | each side gets `floor(value^0.9 / 1000)` of what it destroyed (full cost, civil ships excluded, defence × (1 − repair rate)); honourable fights add, dishonourable ones subtract for the attacker | live (401 combat reports reproduced exactly); the dishonourable loss and the honourable/dishonourable rules unverified | L |
| H4 | Lifeform score types | missing | four lifeform types; lifeform levels count at full cost | public highscore API | with §8 |

Open: rounding order across planets and types, how civil ships and rebuilt defence count in destroyed/lost points.

---

## 8. Lifeforms (missing)

OGameX has no lifeform system; only a disabled flag (`app/Http/Controllers/GalaxyController.php:747`) and
commented-out view blocks.

### The live system, short

- Four species (Humans, Rock'tal, Mechas, Kaelesh), one active per planet.
- 12 buildings per species, per planet, in their own queue parallel to normal buildings. They use no fields.
  Cost `base · factor^(L−1) · L` per resource; time `L · base · factor^L / ((1 + robotics) · 2^nanite) / speed`;
  many use energy.
- 18 research slots per planet in three tiers of six. Each slot holds one research of any discovered species. Own
  queue per planet. Effects are empire-wide: each planet's levels count, scaled by (1 + XP of the planet's species +
  that planet's tech boost).
- XP per species: +0.1% per level on every lifeform research effect, level capped at 100 (live).
- Tech-boost buildings raise the scaling on their planet (3rd-party values).
- Population and food gate the tiers; population is never spent.
- Switching species keeps the old levels inactive (they still count for points).

### Structural decisions in OGameX

1. **Level storage.** Every building is a `planets` column and every research a `users_tech` column. ~120 lifeform
   objects per planet call for a key/value table (`planet_id, object_id, level`) instead; switching species then
   keeps old levels for free. Decide once; everything depends on it.
2. **Cost formula** has no `· L` term (`app/Services/ObjectService.php:660-705`), and the closed-form cumulative cost
   (`:715-790`) cannot sum it. Fix together with H1.
3. **Build time is derived from price** (`app/Services/PlanetService.php:806-848`); lifeform objects need their own
   time base and factor. Applying a discount inside the price would silently shorten mine build times too.
4. **Research is per user** with one queue per account (`app/Services/ResearchQueueService.php:303-330`); lifeform
   research is per planet with its own queue, so it needs a new object type.
5. **One build queue per planet** (`app/Services/BuildingQueueService.php:360-367`); live runs three per planet.
6. **Ship bonuses use integer percent** (`app/GameObjects/Services/Properties/Abstracts/ObjectPropertyService.php:33-47`);
   lifeform bonuses are fractional.

### Sub-items

| # | Sub-item | Depends on | Confidence of the data | Size |
|---|---|---|---|---|
| L1 | Universe flag, per-planet species, level storage | – | – | S |
| L2 | Building data (48 objects: cost, time, energy) | L1 | costs from a public MIT-licensed library's tables; energy live for Rock'tal and most Mecha, unverified for Humans/Kaelesh | M |
| L3 | Building queue (second queue per planet) | L2 | time formula live (one timer to the second) | M |
| L4 | Research data and slots (72 objects, free slot picks) | L1 | costs as L2; slot tables unverified | M |
| L5 | Research queue (per planet) | L4 | live (one timer) | M |
| L6 | XP as a settable level per species | L1 | live (effect); how XP is earned not modelled | S |
| L7 | Species switch (keep levels and slot sets, cancel queues) | L3, L5 | not checked in game | M |
| L8 | Production hooks: buildings (Rock'tal +2%/level per resource; Humans +1.5%/+1%) | L2 | live | S |
| L9 | Production hooks: research (empire-wide) | L4, L6 | live for most; five research have no known value | M |
| L10 | Energy hooks (Disruption Chamber, High-Performance Transformer, Volcanic Batteries, building consumption) | L2, L4 | live | M |
| L11 | Tech-boost buildings (Metropolis, High-Performance Transformer, Chip Mass Production, Cloning Lab) | L4, L6 | 3rd-party | S |
| L12 | Cost discounts (Mineral Research Centre, Megalith, research buildings, Improved Stellarator) | L2, L4 | 3rd-party (Stellarator live) | S |
| L13 | Time reductions (research buildings, Megalith, ship-time buildings, research-time techs) | L4, L6 | serverData | M |
| L14 | Class enhancement (slot 18), incl. crawler bonus and limit | L4, L6 | Kaelesh live; Rock'tal/Mecha 3rd-party | M |
| L15 | Points and lifeform score types | L2, L4, H1 | public highscore API | M |
| L16 | Plain functional page per planet (species, buildings, slots, bonuses summary) | L2–L5 | – | M |
| L17 | Ship and fleet bonuses (weapon/shield/armour/speed/cargo/fuel per ship) | L4, L6 | live for most; both engines via stats | L |
| L18 | Expedition and exploration bonuses | L4, E1 | live per level; how they combine is 3rd-party | M |
| L19 | Population and food | L2 | food model live on two species; training speed unknown | L (or skip) |
| L20 | Tier unlocking, artefacts, exploration missions | L19 | unverified | L (skip for a sandbox) |
| L21 | Other building effects (debris share, wreck-field repair) | L2 | sim / forum | M each |

### Subset options for a sandbox

Both options skip population, unlocking and exploration (L19, L20): all tiers unlocked, slots freely pickable.

| Option | Sub-items | Covers | Rough effort |
|---|---|---|---|
| Economy only | L1–L13, L15, L16; L14 limited to the Collector part | production, energy, costs, times, species switching | 3–4 weeks |
| Economy and fleet | the above, plus L17 and the General and Discoverer parts of L14 (and L18 once E1 is done) | adds per-ship weapon/shield/armour/speed/cargo/fuel bonuses and the class enhancements that scale General and Discoverer bonuses, which matter for a General account and for Mecha's fleet research | 5–6 weeks |

Values to flag as sandbox-only until checked in game: Mecha High-Performance Synthesiser deuterium bonus (no
value), Chip Mass Production (0.4% vs 0.3% in sources), all tech-boost and discount values (3rd-party), five
production research with no value, switching rules.

Data sources for implementation: lifeform costs and times should come from public sources (the MIT-licensed
library's tables and Gameforge's `serverData.xml`), so nothing private ends up in OGameX.

---

## 9. Orion / Interstellar Anomaly Scanner (missing)

A per-universe feature since 13.1.0 (universes opened from 6 Nov 2026). OGameX has none of it.

### Known well enough to build faithfully

- **IAS (building 45):** cost `floor((90, 45, 15) × 1.5^(L−1))` (live); requirements Astrophysics 5, Shipyard 5,
  Combustion Drive 1 (players).
- **Lithium:** account-wide; produced per planet by converting one chosen resource at 3 metal, 2 crystal or
  1 deuterium per Lithium, workload 0–100% in 10% steps; `floor(15.36 × L × 1.1^L × economy speed)` per hour at
  100%; storage 168 × the hourly total (all live). Buyable with Dark Matter (rate: players).
- **Scan cost** `hourly Lithium ÷ 2 × chosen level ÷ highest level`; **claim cost**
  `hourly Lithium ÷ 4 × level ÷ highest × stars × waves`, fixed at scan, paid per wave (live).
- **Reward value** for delivery types: `claim cost × 0.3 × (waves + 50)/50 × type factor × (2 on PvP)`, an equal
  share per wave (live for a few offers). The PvP ×2 also fits the median listed rewards per Lithium of one
  account's 472 scanned offers (×1.9–2.2 for most types, Delivery ×2.08).
- **PvP share of offers:** 221 of 472 scanned offers on one account were PvP (46.8%), about even for every type.
- **Control Centre (4001–4007):** costs ×1.5 per level, 1 s build, no fields, unlocked by mission levels 50…350;
  High-Pressure Deuterium Tanks +0.2%/level (live, one observation); Catalytic Convertor −0.05%/level on the
  conversion fee (live, food only).
- **Delivery waves:** cargo-only fleets, any warship forfeits, the fleet must carry at least the convoy's capacity (live).
- **Wave timing** (measured from one account's 472 scanned offers; the scanner's duration is the time from
  Investigate to the last wave and depends on the wave count only): deliveries ≈ 35.4 + 24.7 × (waves − 1) min
  (1 wave 28–50 min, median 34), combat ≈ 33.5 + 15.2 × (waves − 1) min (1 wave 20–37 min, median 28). One live
  Defend: first wave 33 min in, then 10–21 min gaps. "Remove" counts down to the last wave; uncollected rewards
  last one more hour. OGameX draws deliveries around these averages (spread invented).
- **Collecting:** waves in order, rewards lost 1 h after the last wave, carried home as mission 20 in Large Cargos (live).
- **Combat framing:** the NPC is the attacker, normal stat formulas, its losses leave no debris and give no points (live).

### Guesswork (nobody outside Gameforge has published these)

Which units appear at low levels (all live fights were at level 300 or more), NPC techs by level, how often
Chaos Mission waves bring defences, offer generation (type mix, stars, waves, placement), the spread of
wave timing around the measured averages, how a combat wave's value splits across rewards, the Lithium refund, slot progression, holding rules,
PvP takeover, co-op split.

### OGameX-specific notes

- Without lifeforms there is no food, so Lithium would come only from metal, crystal and deuterium. On live servers
  food is the main free source. This is a balance difference to keep in mind.
- Lithium belongs on the user (like Dark Matter), not in `Resources`, which feeds cargo and loot sums.
- Mission processing is lazy and keyed to a player's own planets (`app/Http/Middleware/GlobalGame.php:61`); anomalies
  have no planet and involve several players, so waves need their own scheduler with locking.
- Building id 45 and mission ids 14 and 20 are free and match the live ids.
- Most English UI text has not been captured; `AGENTS.md` requires OGame-exact English, so strings need sourcing.

### Orion booster items (December 2026)

Live items, 7, 30 or 90 days, bought with Dark Matter. OGameX stores the active ones per player
(`orion_boosters`, `OrionBoosterService`); there is no shop page yet, so they are activated with
`php artisan ogamex:dev:orion-booster` or for a run with `ogamex:dev:orion-run --boosters=highest` (a run is only
saved with `--commit`, and a production server refuses it without `--force`).

| Item | Effect | Known tiers |
|---|---|---|
| Anomaly Computer | new offer levels rolled in a range of the scan level | Gold 100% – 140% (normally ±20%) |
| Lithium Production | the scanners' Lithium × factor, the extra Lithium costs nothing | Epic ×2 |
| Orion Resource Booster | metal, crystal and deuterium rewards + 10% … 40% | all seven steps |
| Orion Ship Booster | number of reward ships + 10% … 40% | all seven steps |

Known prices: Anomaly Computer Gold 30 days 1,000,000 DM; Lithium Production Epic ×2 7 days 250,000 DM; Resource
Booster +40% 90 days 2,000,000 DM; Ship Booster +40% 30 days 450,000 DM. Live adds the reward booster's percent to
the Control Centre bonus (an overview shows 112% + 40% = 152%; `REWARD_BOOSTERS_MULTIPLY` switches to multiplying).
Assumed: the Ship Booster adds to the Recovery Centre bonus the same way, the Lithium item leaves storage capacity and
claim costs alone, and a second item of an active kind is refused unless it is the same item, which extends it.

### Slices

| Slice | Content | Size | Confidence |
|---|---|---|---|
| A. Economy core | universe switch, Lithium stock, IAS, metal/crystal/deuterium conversion, Control Centre buildings and their known effects, DM purchase. On its own it only lets Lithium be produced: there is nothing to spend it on until slice B, and the Control Centre unlock (completed mission levels) has to be stubbed or made settable. | M–L (~1 week) | mostly live |
| B. PvE delivery missions | scanner, offers, slots, anomaly entity, galaxy display, mission 14, wave scheduler, delivery waves, rewards, mission 20, IAS page | L (2–3 weeks) | live formulas; offer generation and convoy size invented |
| C. PvE combat waves | wave generator, battles at anomalies, ship rewards (done); espionage on anomalies (open) | L | ship share players' fit; wave templates from live fights |
| D. PvP and co-op | attacks on holders, takeover, co-op split | L | mostly players/guide/open |

---

## 10. Other missing systems

| Item | Content | Confidence | Size |
|---|---|---|---|
| Items and boosters | catalogue, shop, inventory and activation exist (below) | live (stacking), values partly wiki | M |
| Alliance classes | Trader (+5% production and energy, +10% SC/LC speed), Warrior (+1 combat level), Researcher; OGameX has a view only (`app/Http/Controllers/AllianceController.php:385`) | wiki / sim | M |

### Item catalogue, Auctioneer and Import / Export (December 2026)

- **Catalogue** (`ItemConstants`, texts in `t_items`): the 173 items of the live shop list (type, rarity, duration,
  Dark Matter price, image names) plus 13 seen only in live auctions (Bronze metal/crystal/deuterium/energy boosters,
  KRAKEN, DETROID, NEWTRON). Players hold items in `user_items`; nothing can be activated yet.
- **Auctioneer** (`AuctionService`, `/merchant/auctioneer`). Live: an auction every full hour from 06:00 to 23:00,
  ending 30–45 minutes later and shown as "approx. Xm" in 5-minute steps; bids in metal, crystal and deuterium
  (values 1 / 1.5 / 3) from any planets and moons add up; the minimum bid is the current bid + 1,000; bid resources are
  never refunded; the highest bid wins the item. The admin server settings list which items can come up; by default the
  ones seen in live auctions (one-week metal, crystal, deuterium and energy boosters of every quality; KRAKEN, DETROID,
  NEWTRON). Assumed: rarity weights 8 / 5 / 3 / 1 (common … epic; live says only that better items are rarer).
  Honour points can be bid too (100 each). Differs: the page polls every 10 s instead of a socket, and no outbid/win
  messages are sent.
- **Import / Export** (`ImportExportService`, `/merchant/import-export`). Live: one container a day of known quality and
  unknown contents for resources (same values); after paying it can be exchanged for another container of the same
  quality at most twice for 500 / 1,500 / 4,500 / 13,500 Dark Matter, then taken. Assumed: one container per player,
  reset at 00:00 server time, prices per quality (35–60k, 130–165k, 170–450k, 800–850k), contents from the
  Auctioneer's item list; a bought container not taken goes into the inventory the next day.
- Item images: OGameX ships none of these item images; the pages show a framed title instead.
- **Artefact Shop** (`ArtefactShopService`, `/artefact-shop`, set up under Admin → Artefact Shop). Live: during an
  event, one item per reward tier is bought with artefacts and the player moves on to the next tier; with the
  Commanding Staff each tier's bonus item is free. The live event's eight tiers (235 … 1,880 artefacts) are the
  default setup and its 32 reward items are in the catalogue (own references, not sold for Dark Matter). Live: no
  artefacts are added at or above the cap (3,600), but one find may pass it. Assumed: tier n opens on day n of the event;
  Artefact Packages follow the same cap rule; a new event start resets everyone's progress. Not built: reward items
  expiring after a week, the Lifeform Experience and Robotics Factory+ items (refused on
  activation). New item effects: Expedition Turbo (expedition delays −75%), packages with
  named hours, KRAKEN / NEWTRON (Lifeforms) on the lifeform building and research queues.
- **Lifeform discovery missions** (mission 18, `DiscoveryService`, `LifeformDiscoveryMission`; the DNA icon and "send to
  the whole system" of the galaxy view). Live: needs Intergalactic Envoys on any planet; 5,000 metal, 1,000 crystal,
  500 deuterium and a fleet slot; positions 1–15; 50 missions a day that accumulate; once a week per position;
  outcomes nothing / artefacts / lifeform (a new species, or XP for a known one) / ship lost; lifeform level L to L+1
  needs 900 × (L+1) XP. From one detailed community measurement (not official): chances 60 / 25 / 10 / 5 %, artefact
  finds small 79.5 % (1–19), medium 20 % (19–181), large 0.5 % (181–1,819), XP 1,000–10,000, speed 10,000 + 2,000 per
  Impulse Drive level (Envoys shorten the flight). Assumed: the allowance counts from the account's creation; the
  ship flies back after its find and is used up; discoveries cannot be recalled; a player knows the species of their
  planets and those with experience until a discovery is tracked. The lifeform discovery highscore counts lifeform
  finds. Message texts for artefacts, lifeform, experience and loss follow a community proposal, the others are
  written to fit. Event bonus missions (live tooltip): while an Artefact Shop event runs, each player gets 100
  discovery missions a day (they add up) with a higher artefact chance, used before the regular ones; once the event
  ends they are regular missions again. The chance is not published: admin setting, 50% by default (regular 25%);
  the other outcomes share the rest in their usual proportions.
- **Lifeform research slots** (Lifeforms FAQ). Single slots cannot be swapped: Reset Tier empties the tier's six slots
  (levels are kept, the research is inactive until chosen again), and each empty slot is filled with the planet
  species' own research (free), a discovered species' research (200 / 400 / 600 artefacts by tier) or a random
  discovered species' research. The previous choice can be restored for 60 minutes. The research page shows
  "Artefacts collected: X/3,600". A reset cancels the tier's research in progress (resources returned); while a tier
  has an empty slot, the tiers after it give no bonuses (both from a community wiki). A free reset blocks the next
  free one for 8 / 16 / 24 hours per selected technology (tier 1 / 2 / 3; a 2022 forum post, the current FAQ only
  says it depends on the number of active techs); during that cooldown a reset costs Dark Matter and starts no
  cooldown. Assumed: the random pick is free; restoring a reset also undoes the cooldown it started, unless a
  slot was filled in between; the Dark Matter
  price is not published, so it is an admin setting (Server settings → "Tier reset price", 0 = off, the default).
- **Galaxy system actions.** Discoveries sends Exploration Ships to every position of the system that can take one,
  until the fleet slots are used up. System Phalanx (Researchers alliance class, live item text): from the current
  moon's Sensor Phalanx, the system within its range, 40,000 deuterium; shows the fleet movements at the system's
  planets (not one's own, not admins'). System Espionage (Warriors alliance class, live item text): the chosen number of
  probes to every matching target, with live's options (celestial bodies, time since the last espionage, player
  activity: active or inactive by OGameX's 7-day rule); fleet slots and probes limit it. The dialogs are OGameX's own.
- **Shop** (`ItemPurchaseService`): every catalogue item with a live Dark Matter price can be bought, or bought and
  activated at once (nothing is paid when it cannot act). The list is grouped by OGameX's own categories, not live's.
- **Activation** (`ItemActivationService`, Shop → Inventory; `php artisan ogamex:dev:give-item` puts items in an
  inventory). Items act on the current planet or moon, or on the account:
  - metal, crystal, deuterium and resource boosters and energy boosters: their percentage joins the planet's
    production bonuses for the item's time (the accrual is split at the expiry, as for officers);
  - fleet and expedition slots: extra slots; Expedition Resource Booster: expedition resource finds × (1 + %);
  - Orion items start the Orion booster; class items change the class without Dark Matter;
  - packages add a day of the planet's production; Planet / Moon Fields add fields (Moon Fields only on a moon);
  - KRAKEN shortens the building under construction, NEWTRON the research in progress, DETROID the current shipyard
    order (units for the removed time are delivered, later orders move up);
  - Scrap Merchant Offer sets the planet's scrap offer.
  Live: the same item while it runs extends it (any duration); moon-only items are refused on planets. Assumed:
  - another item of the same kind is refused while one runs; a metal booster and a Resource Booster add up;
  - the boosters add to the other production bonuses; the expedition booster multiplies the find;
  - a package pays one day of the planet's own production (not the empire's);
  - field items stack without a limit.
  Not built (refused): M.O.O.N.S., avatars, the Expedition Computer and alliance class items; Orion items while Orion is
  off. The refusal texts for planets, buildings and shipyard are live's item texts, the research one comes from the
  research page, the others are written to fit.
- Texts not verified against live (written to fit): the container titles for uncommon and epic quality, "show less", and
  the error messages of both traders (live texts not found). The other texts are live's.

---

## 11. Universe settings (config only)

These need no code, only the values of the universe being mirrored. Those values are in the universe's public
`serverData.xml`; a seeding step can read them in. OGameX already exposes them in the admin
server settings (`app/Services/SettingsService.php`): economy and research speed, war/holding/peaceful fleet
speeds, basic income, debris percentages for ships and defence, deuterium in debris, wreck-field thresholds,
defence repair rate, moon chance cap, galaxy count, planet field bonus, skipping empty/inactive systems, ACS,
bonus expedition slots, expedition outcome weights and reward multipliers.

Not configurable in OGameX today (setting needed): galaxy and system wrap-around (always on), system count (fixed
at 499), class bonus values (C2), Discoverer percentages (T3, E8), General
fuel cut (F1), Reaper harvest limit (C3), wreck-field base percentage, `globalDeuteriumSaveFactor`, probe cargo.

---

## 12. Needs an in-game check before implementing

- Ion Cannon and ABM prices, and every rapidfire change (sim data; widely used, never checked live by the reference).
- Reaper harvest: General-only? before or after plunder? 25% each side?
- Wreck fields: Space Dock 0, thresholds with defences, the base formula.
- Mutual destruction scored as a draw.
- Collector with Geologist crawler limit; crawler energy above 100%.
- Expedition outcome odds and delay sizes.
- All lifeform discount and tech-boost values; Mecha High-Performance Synthesiser.
- Orion: everything in the guesswork list.
