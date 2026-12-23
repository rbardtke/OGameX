# Upstream issues on live-parity

Where the 96 issues open on lanedirt/OGameX on 2026-12-23 stand on this branch, judged from the code.
Sizes: S small, M medium, L large.

| Done | Partly done | Open | Unclear | Upstream only |
|---|---|---|---|---|
| 37 | 28 | 27 | 1 | 3 |

## Done (37)

- [x] [1651](https://github.com/lanedirt/OGameX/issues/1651) Chat: no reconnect, no realtime on mobile (live chat never connected at all before; missed messages are fetched after an outage)
- [x] [1645](https://github.com/lanedirt/OGameX/issues/1645) Chat: realtime silently disabled in production (address read from the config, production settings and nginx proxy added)
- [x] [1624](https://github.com/lanedirt/OGameX/issues/1624) Lab can't always be torn down (requirements no longer block a teardown; rule taken from upstream PR 1625, check live)
- [x] [1537](https://github.com/lanedirt/OGameX/issues/1537) Wreck field lookup ignores the owner
- [x] [1350](https://github.com/lanedirt/OGameX/issues/1350) Quick mining expedition debris yields half (Pathfinders are counted with their own capacity)
- [x] [1203](https://github.com/lanedirt/OGameX/issues/1203) Admins can be attacked (protected unless the "admins play as normal players" setting is on)
- [x] [709](https://github.com/lanedirt/OGameX/issues/709) Larger limits for ship and defence counts (64-bit columns; the Rust battle engine takes at most 4,294,967,295 of a unit type per fleet and refuses such a battle cleanly)
- [x] [91](https://github.com/lanedirt/OGameX/issues/91) Language switcher (Traditional Chinese is saved too)
- [x] [1718](https://github.com/lanedirt/OGameX/issues/1718) Galaxy stuck loading after abandoning a planet
- [x] [1670](https://github.com/lanedirt/OGameX/issues/1670) Plasma bonus missing in production
- [x] [1661](https://github.com/lanedirt/OGameX/issues/1661) Fusion reactor consumption reduced by the production factor
- [x] [1660](https://github.com/lanedirt/OGameX/issues/1660) Production factor rounded down too early
- [x] [1650](https://github.com/lanedirt/OGameX/issues/1650) Chat: reply author missing on live messages
- [x] [1649](https://github.com/lanedirt/OGameX/issues/1649) Reverb accepts connections from any origin (`REVERB_ALLOWED_ORIGINS`, by default the game's own hosts)
- [x] [1648](https://github.com/lanedirt/OGameX/issues/1648) Chat: player names not escaped
- [x] [1647](https://github.com/lanedirt/OGameX/issues/1647) Chat: no rate limit (20 messages a minute)
- [x] [1646](https://github.com/lanedirt/OGameX/issues/1646) Chat: endless resend loop on NOT_AUTHORIZED
- [x] [1644](https://github.com/lanedirt/OGameX/issues/1644) Chat "load more" shows any alliance's history
- [x] [1642](https://github.com/lanedirt/OGameX/issues/1642) Root-owned log file breaks error logging
- [x] [1641](https://github.com/lanedirt/OGameX/issues/1641) One failing fleet gives a 500 on every page (the fleet waits and is logged, the player keeps playing)
- [x] [1640](https://github.com/lanedirt/OGameX/issues/1640) `planet()` can't find a destroyed parent planet
- [x] [1639](https://github.com/lanedirt/OGameX/issues/1639) Fleets arriving at an abandoned moon crash the account (every fleet flies on to the moon's planet; if that is gone too, fleets turn around, which is assumed)
- [x] [1629](https://github.com/lanedirt/OGameX/issues/1629) Energy values differ between resource settings and header
- [x] [1613](https://github.com/lanedirt/OGameX/issues/1613) Errors after starting Docker
- [x] [1554](https://github.com/lanedirt/OGameX/issues/1554) Split the original JS files (73 files under `resources/js/ingame/ogame`, joined at build time)
- [x] [1538](https://github.com/lanedirt/OGameX/issues/1538) Flaky fleet speed test
- [x] [1288](https://github.com/lanedirt/OGameX/issues/1288) Planet selection shared across sessions (every login starts on the homeworld)
- [x] [1188](https://github.com/lanedirt/OGameX/issues/1188) Espionage report lacks the player class
- [x] [1168](https://github.com/lanedirt/OGameX/issues/1168) Incorrect fleet dispatch text
- [x] [1030](https://github.com/lanedirt/OGameX/issues/1030) Tune Dark Matter from expeditions
- [x] [1005](https://github.com/lanedirt/OGameX/issues/1005) Dark Matter acceleration discount per class
- [x] [911](https://github.com/lanedirt/OGameX/issues/911) Panning animation on the merchant page
- [x] [895](https://github.com/lanedirt/OGameX/issues/895) Prevent fleet and resource duplication
- [x] [843](https://github.com/lanedirt/OGameX/issues/843) Directives (switched on in the server settings)
- [x] [631](https://github.com/lanedirt/OGameX/issues/631) Multi-universe system (MultiUniverse module, off by default)
- [x] [227](https://github.com/lanedirt/OGameX/issues/227) Merchant functions
- [x] [142](https://github.com/lanedirt/OGameX/issues/142) Empire page (Empire module, off by default)

## Partly done (28)

| Issue | Still missing | Size |
|---|---|---|
| [1612](https://github.com/lanedirt/OGameX/issues/1612) Shorter resource numbers | tooltips and building costs still use Mn for any size | S |
| [1561](https://github.com/lanedirt/OGameX/issues/1561) Stale mock data in battle reports | the short battle report still has the mock block and fixed tooltip numbers | S |
| [1513](https://github.com/lanedirt/OGameX/issues/1513) Dev shortcut for expedition debris | works in the AdminPanel module; the classic page fills the wrong form | S |
| [1344](https://github.com/lanedirt/OGameX/issues/1344) Overhaul fuel consumption | a finished Deployment still credits half the fuel to the target; check live | S |
| [1341](https://github.com/lanedirt/OGameX/issues/1341) Destroyed moons break messages | messages about a permanently deleted planet or moon lose its name or the whole report | M |
| [1327](https://github.com/lanedirt/OGameX/issues/1327) Email system and password reset | forgot-email page, mail settings in the example env files, styled mails | M |
| [1303](https://github.com/lanedirt/OGameX/issues/1303) Module system | Composer packages, versions and dependencies in `module.json`, install from the admin page | M |
| [1226](https://github.com/lanedirt/OGameX/issues/1226) Scrap merchant max value | the max button is cut short in browsers that group digits with a space or apostrophe | S |
| [1216](https://github.com/lanedirt/OGameX/issues/1216) Fleet events always say "Own Fleet" | partner and hostile fleets inside an ACS attack, and the hold row of an ACS defend | S |
| [1084](https://github.com/lanedirt/OGameX/issues/1084) DOM assertion tests | a shared helper and structure tests for the main pages | M |
| [1072](https://github.com/lanedirt/OGameX/issues/1072) Items | M.O.O.N.S. and alliance class change items, items from expeditions | M |
| [1025](https://github.com/lanedirt/OGameX/issues/1025) API for espionage, fleet and debris | keys exist for espionage reports only; ours are random, the issue asks for a computable hash | M |
| [1021](https://github.com/lanedirt/OGameX/issues/1021) Factories in tests | some tests still write without a rollback | S |
| [947](https://github.com/lanedirt/OGameX/issues/947) Highscore military view | moon destruction, espionage and missile fights do not count; the backfill command wipes live points | M |
| [944](https://github.com/lanedirt/OGameX/issues/944) Refactor JS and CSS | dead duplicate chat code, unused files, hash-named outgame files | M |
| [859](https://github.com/lanedirt/OGameX/issues/859) Trash button on message tabs | restoring deleted messages; the page forgets the open tab | M |
| [855](https://github.com/lanedirt/OGameX/issues/855) Alliance Combat System | five-player limit on defend, newbie protection, holding fleets in espionage reports, depot supply on moons and its capacity | M |
| [842](https://github.com/lanedirt/OGameX/issues/842) Alliance classes | selection rules differ from the issue (alliance age, who may choose); check live | S |
| [748](https://github.com/lanedirt/OGameX/issues/748) Delete old database records | processed fleets, finished queue rows and orphaned reports are never deleted | M |
| [742](https://github.com/lanedirt/OGameX/issues/742) Honour system | no effect on loot, no galaxy marker, battle report always shows 0 | M |
| [676](https://github.com/lanedirt/OGameX/issues/676) Highscore doesn't scroll to your position | players ranked exactly 100, 200, … still land on the wrong page | S |
| [322](https://github.com/lanedirt/OGameX/issues/322) Refactor against race conditions | fleets and the jump gate lock the planets they change, other writes don't all do so | M |
| [307](https://github.com/lanedirt/OGameX/issues/307) Fewer ships built than ordered | the reported case is fixed; directive rewards still write without a lock | S |
| [305](https://github.com/lanedirt/OGameX/issues/305) Validation on admin settings | no server-side checks or field errors | M |
| [296](https://github.com/lanedirt/OGameX/issues/296) Battle report loot tooltips | short battle and espionage reports have fixed sample numbers | M |
| [229](https://github.com/lanedirt/OGameX/issues/229) Officers | hide foreign cargo without a Commander, Admiral save slots, officer descriptions | S |
| [202](https://github.com/lanedirt/OGameX/issues/202) Comments on messages | comments work when sharing, not on the report itself | M |
| [167](https://github.com/lanedirt/OGameX/issues/167) More admin options | probe cargo, deuterium factor, 4 galaxies, planet size, editing players, logs, cron | L |

## Open (27)

### Game features

- [ ] [1560](https://github.com/lanedirt/OGameX/issues/1560) Tactical retreat: honour and bandit status (M)
- [ ] [1516](https://github.com/lanedirt/OGameX/issues/1516) Colony limit in the galaxy tooltips (S)
- [ ] [978](https://github.com/lanedirt/OGameX/issues/978) Choose a nickname at registration (M)
- [ ] [892](https://github.com/lanedirt/OGameX/issues/892) Modern newbie protection (L)
- [ ] [767](https://github.com/lanedirt/OGameX/issues/767) Expedition slot depletion; check live (M)
- [ ] [758](https://github.com/lanedirt/OGameX/issues/758) Battle engine for large attacks (L)
- [ ] [668](https://github.com/lanedirt/OGameX/issues/668) Limit incoming attack details by espionage level; check live (M)
- [ ] [363](https://github.com/lanedirt/OGameX/issues/363) Process fleet missions in the background (L)

### Interface

- [ ] [1539](https://github.com/lanedirt/OGameX/issues/1539) Button next to Facilities should open the Space Dock (S)
- [ ] [1514](https://github.com/lanedirt/OGameX/issues/1514) Auto-select Recycle on position 16 (S)
- [ ] [1374](https://github.com/lanedirt/OGameX/issues/1374) Report icon on chat messages (M)
- [ ] [1281](https://github.com/lanedirt/OGameX/issues/1281) Language setting in the options (S)
- [ ] [712](https://github.com/lanedirt/OGameX/issues/712) Consistent number formatting for ships (S)
- [ ] [378](https://github.com/lanedirt/OGameX/issues/378) Planet activity in espionage messages; check live (M)
- [ ] [359](https://github.com/lanedirt/OGameX/issues/359) Active fleets in the galaxy; check live (M)
- [ ] [207](https://github.com/lanedirt/OGameX/issues/207) Planet sorting (M)
- [ ] [158](https://github.com/lanedirt/OGameX/issues/158) Shortcut keys (S)
- [ ] [152](https://github.com/lanedirt/OGameX/issues/152) Technology tab in the "?" popup (M)
- [ ] [124](https://github.com/lanedirt/OGameX/issues/124) Den capacity; check live (M)
- [ ] [20](https://github.com/lanedirt/OGameX/issues/20) "Construction possible in" time (M)

### Admin, code and tests

- [ ] [1257](https://github.com/lanedirt/OGameX/issues/1257) Tracking script setting (S)
- [ ] [1256](https://github.com/lanedirt/OGameX/issues/1256) Discord link in the footer (S)
- [ ] [1210](https://github.com/lanedirt/OGameX/issues/1210) Broadcast messages to players (M)
- [ ] [922](https://github.com/lanedirt/OGameX/issues/922) Delete inactive players (L)
- [ ] [319](https://github.com/lanedirt/OGameX/issues/319) Tests for espionage report contents (S)
- [ ] [122](https://github.com/lanedirt/OGameX/issues/122) PHPStan level 9 (L)
- [ ] [92](https://github.com/lanedirt/OGameX/issues/92) Translations in the admin panel (M)

## Unclear

- [1004](https://github.com/lanedirt/OGameX/issues/1004) Class selection overlaps the fleet widget: needs a look in the browser

## Upstream only

These concern the upstream repository itself.

- [1721](https://github.com/lanedirt/OGameX/issues/1721) Private server list in the README
- [673](https://github.com/lanedirt/OGameX/issues/673) Crowdin for translations
- [534](https://github.com/lanedirt/OGameX/issues/534) Windows build check in GitHub Actions
