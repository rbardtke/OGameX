/*
 * Combat simulator page.
 *
 * The rounds of each fight run in Web Workers with the game's own battle engine compiled to WebAssembly
 * (simulator-worker.js). Everything around the rounds follows the server's BattleEngine base class: unit combat values
 * from research levels, winner, losses, defence repair, debris, moon chance and plunder. Flight time and fuel come
 * from the server (the same service as the fleet page).
 */
(function () {
    'use strict';

    const root = document.getElementById('combatsimulator');
    if (!root) {
        return;
    }

    const data = JSON.parse(document.getElementById('combatsimulator-data').textContent);
    const text = JSON.parse(document.getElementById('combatsimulator-i18n').textContent);
    const unitsById = {};
    const unitsByMachine = {};
    data.units.forEach((unit) => {
        unitsById[unit.id] = unit;
        unitsByMachine[unit.machine_name] = unit;
    });
    const RESOURCES = ['metal', 'crystal', 'deuterium'];
    const SHIELD_DOMES = ['small_shield_dome', 'large_shield_dome'];
    const numberFormat = new Intl.NumberFormat(document.documentElement.lang || 'en');

    // ---------------------------------------------------------------------------------------------------------------
    // Helpers
    // ---------------------------------------------------------------------------------------------------------------

    function t(key, params) {
        let value = text[key] !== undefined ? text[key] : key;
        Object.keys(params || {}).forEach((name) => {
            value = value.split(':' + name).join(params[name]);
        });
        return value;
    }

    function escapeHtml(value) {
        return String(value).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    }

    function fmt(value) {
        return numberFormat.format(Math.round(value));
    }

    function readInt(input) {
        if (!input) {
            return 0;
        }
        const value = parseInt(String(input.value).replace(/[^\d]/g, ''), 10);
        return Number.isNaN(value) ? 0 : value;
    }

    function writeInt(input, value) {
        if (input) {
            input.value = value ? String(value) : '';
        }
    }

    function field(name) {
        return root.querySelector('[name="' + name + '"]');
    }

    function unitInputs(side) {
        return Array.from(root.querySelectorAll('input[data-side="' + side + '"][data-unit]'));
    }

    function formatDuration(seconds) {
        const h = Math.floor(seconds / 3600);
        const m = Math.floor((seconds % 3600) / 60);
        const s = seconds % 60;
        return h + ':' + String(m).padStart(2, '0') + ':' + String(s).padStart(2, '0') + ' h';
    }

    function setStatus(message, isError) {
        const status = root.querySelector('#sim-import-status');
        status.textContent = message;
        status.classList.toggle('sim-error', !!isError);
    }

    // ---------------------------------------------------------------------------------------------------------------
    // Filling the sides: own fleet and research, espionage reports
    // ---------------------------------------------------------------------------------------------------------------

    function bonusLevelsForClass(side, classId) {
        // The player's own extra levels include the class enhancement and the alliance class; for anyone else only the
        // General's +2 combat research levels are known.
        if (side === 'attacker' && String(classId) === String(data.own.class === null ? '' : data.own.class)) {
            return data.own.bonus_levels;
        }
        return String(classId) === '2' ? 2 : 0;
    }

    function loadOwnSide() {
        writeInt(field('attacker_weapon'), data.own.weapon);
        writeInt(field('attacker_shield'), data.own.shield);
        writeInt(field('attacker_armour'), data.own.armour);
        field('attacker_class').value = data.own.class === null ? '' : String(data.own.class);
        writeInt(field('attacker_bonus'), data.own.bonus_levels);
        unitInputs('attacker').forEach((input) => writeInt(input, data.own.ships[input.dataset.unit] || 0));
    }

    function clearSide(side) {
        unitInputs(side).forEach((input) => writeInt(input, 0));
    }

    async function loadReport(key) {
        key = String(key || '').trim();
        if (key === '') {
            return;
        }
        setStatus(t('loading'), false);
        let response;
        let payload;
        try {
            response = await fetch(data.urls.report.replace('__KEY__', encodeURIComponent(key)), {
                headers: { Accept: 'application/json' },
                credentials: 'same-origin',
            });
            payload = await response.json();
        } catch (error) {
            setStatus(t('error_load'), true);
            return;
        }
        if (!response.ok) {
            setStatus(payload && payload.error ? payload.error : t('error_load'), true);
            return;
        }
        applyReport(payload);
    }

    function applyReport(report) {
        const notRevealed = [];

        writeInt(field('target_galaxy'), report.coordinates.galaxy);
        writeInt(field('target_system'), report.coordinates.system);
        writeInt(field('target_position'), report.coordinates.position);
        field('target_moon').checked = report.coordinates.type === 3;

        const classId = report.player.class === null ? '' : String(report.player.class);
        field('defender_class').value = classId;
        writeInt(field('defender_bonus'), bonusLevelsForClass('defender', classId));

        if (report.research !== null) {
            writeInt(field('defender_weapon'), report.research.weapon_technology || 0);
            writeInt(field('defender_shield'), report.research.shielding_technology || 0);
            writeInt(field('defender_armour'), report.research.armor_technology || 0);
        } else {
            notRevealed.push(t('research'));
        }

        clearSide('defender');
        ['ships', 'defense'].forEach((section) => {
            if (report[section] === null) {
                notRevealed.push(t(section === 'ships' ? 'ships' : 'defence'));
                return;
            }
            Object.keys(report[section]).forEach((machineName) => {
                writeInt(root.querySelector('input[data-side="defender"][data-unit="' + machineName + '"]'), report[section][machineName]);
            });
        });

        RESOURCES.forEach((resource) => writeInt(field('defender_' + resource), report.resources[resource]));

        let message = t('loaded', {
            target: '[' + report.coordinates.galaxy + ':' + report.coordinates.system + ':' + report.coordinates.position + ']'
                + (report.coordinates.type === 3 ? ' ' + t('moon') : ''),
            player: report.player.name || '',
        });
        if (notRevealed.length > 0) {
            message += ' ' + t('not_revealed', { sections: notRevealed.join(', ') });
        }
        setStatus(message, false);
    }

    // ---------------------------------------------------------------------------------------------------------------
    // Battle input (as RustBattleEngine::prepareBattleInput builds it)
    // ---------------------------------------------------------------------------------------------------------------

    /**
     * A combat value as the server's property services compute it: base + floor(base x levels x 10%), with the lifeform
     * bonus (a fraction of the base value) added before flooring once.
     */
    function combatValue(base, levels, lifeform) {
        if (lifeform > 0) {
            return base + Math.floor((base * levels * 10) / 100 + base * lifeform + 1e-6);
        }
        return base + Math.floor((base * levels * 10) / 100);
    }

    function readSide(side) {
        const bonus = readInt(field(side + '_bonus'));
        const side_ = {
            weapon: readInt(field(side + '_weapon')) + bonus,
            shield: readInt(field(side + '_shield')) + bonus,
            armour: readInt(field(side + '_armour')) + bonus,
            units: {},
        };
        unitInputs(side).forEach((input) => {
            const amount = readInt(input);
            if (amount > 0) {
                side_.units[unitsByMachine[input.dataset.unit].id] = amount;
            }
        });
        return side_;
    }

    function fleetInput(side, sideData, fleetMissionId, ownerId) {
        const units = {};
        Object.keys(sideData.units).forEach((unitId) => {
            const unit = unitsById[unitId];
            // Only the attacker is the player: the defender's lifeform bonuses are unknown.
            const lifeform = side === 'attacker' ? unit.lifeform : { attack: 0, shield: 0, armour: 0 };
            units[unitId] = {
                unit_id: unit.id,
                amount: sideData.units[unitId],
                attack_power: combatValue(unit.attack, sideData.weapon, lifeform.attack),
                shield_points: combatValue(unit.shield, sideData.shield, lifeform.shield),
                hull_plating: Math.floor(combatValue(unit.structural_integrity, sideData.armour, lifeform.armour) / 10),
                rapidfire: unit.rapidfire,
            };
        });
        return { fleet_mission_id: fleetMissionId, owner_id: ownerId, units: units };
    }

    // ---------------------------------------------------------------------------------------------------------------
    // Running the fights in Web Workers
    // ---------------------------------------------------------------------------------------------------------------

    const workers = [];
    let nextJobId = 1;

    function workerPool(size) {
        while (workers.length < size) {
            workers.push(new Worker(data.urls.worker));
        }
        return workers.slice(0, size);
    }

    function runBattles(input, total, onProgress) {
        return new Promise((resolve, reject) => {
            const poolSize = Math.max(1, Math.min(navigator.hardwareConcurrency || 2, 4, total));
            const pool = workerPool(poolSize);
            const chunkSize = Math.max(1, Math.ceil(total / (poolSize * 10)));
            const json = JSON.stringify(input);
            const results = [];
            let queued = 0;
            let failed = false;

            const next = (worker) => {
                if (failed) {
                    return;
                }
                if (queued >= total) {
                    if (results.length >= total) {
                        resolve(results);
                    }
                    return;
                }
                const count = Math.min(chunkSize, total - queued);
                queued += count;
                const id = nextJobId++;
                worker.onmessage = (event) => {
                    if (event.data.id !== id) {
                        return;
                    }
                    if (event.data.error) {
                        failed = true;
                        reject(new Error(event.data.error));
                        return;
                    }
                    results.push(...event.data.results);
                    onProgress(results.length, total);
                    next(worker);
                };
                worker.onerror = (event) => {
                    failed = true;
                    reject(new Error(event.message || 'worker error'));
                };
                worker.postMessage({ id: id, wasmUrl: data.urls.wasm, input: json, count: count });
            };
            pool.forEach(next);
        });
    }

    // ---------------------------------------------------------------------------------------------------------------
    // After the rounds (as the server's BattleEngine::simulateBattle does)
    // ---------------------------------------------------------------------------------------------------------------

    function winner(rounds, attackerLeft, defenderLeft) {
        // BattleReport::determineWinner: no rounds is an attacker win, units left on both sides (or none) a draw.
        if (rounds === 0) {
            return 'attacker';
        }
        if (attackerLeft > 0 && defenderLeft === 0) {
            return 'attacker';
        }
        if (attackerLeft === 0 && defenderLeft > 0) {
            return 'defender';
        }
        return 'draw';
    }

    function sum(map) {
        return Object.keys(map).reduce((total, key) => total + map[key], 0);
    }

    /** Destroyed defence units that are repaired: each one with the repair rate's chance (DefenseRepairService). */
    function repairedAmount(machineName, lost, rate) {
        let repaired = 0;
        if (rate >= 100) {
            repaired = lost;
        } else if (rate > 0) {
            if (lost <= 5000) {
                for (let i = 0; i < lost; i++) {
                    if (Math.floor(Math.random() * 100) + 1 <= rate) {
                        repaired++;
                    }
                }
            } else {
                // Normal approximation of the binomial distribution for large amounts.
                const p = rate / 100;
                const gaussian = Math.sqrt(-2 * Math.log(1 - Math.random())) * Math.cos(2 * Math.PI * Math.random());
                repaired = Math.max(0, Math.min(lost, Math.round(lost * p + gaussian * Math.sqrt(lost * p * (1 - p)))));
            }
        }
        if (SHIELD_DOMES.includes(machineName)) {
            repaired = Math.min(repaired, 1);
        }
        return repaired;
    }

    function addResources(target, unit, amount, percent) {
        if (percent <= 0) {
            return;
        }
        target.metal += Math.floor(unit.price.metal * amount * (percent / 100));
        target.crystal += Math.floor(unit.price.crystal * amount * (percent / 100));
        if (data.settings.debris_deuterium) {
            target.deuterium += Math.floor(unit.price.deuterium * amount * (percent / 100));
        }
    }

    /** LootService::distributeLoot: loot that does not fit is spread evenly over the three resources. */
    function distributeLoot(loot, capacity) {
        const total = loot.metal + loot.crystal + loot.deuterium;
        if (capacity >= total) {
            return Object.assign({}, loot);
        }
        const out = {};
        const perResource = Math.floor(capacity / 3);
        RESOURCES.forEach((r) => {
            out[r] = Math.min(loot[r], perResource);
        });
        let remaining = capacity - (out.metal + out.crystal + out.deuterium);
        while (remaining > 0) {
            const unfilled = RESOURCES.filter((r) => loot[r] > out[r]).length;
            if (unfilled === 0) {
                break;
            }
            RESOURCES.forEach((r) => {
                if (loot[r] > out[r]) {
                    out[r] = Math.min(loot[r], out[r] + remaining / unfilled);
                }
            });
            remaining = capacity - (out.metal + out.crystal + out.deuterium);
        }
        return out;
    }

    function cargoCapacity(units) {
        return Object.keys(units).reduce((total, unitId) => total + unitsById[unitId].cargo * units[unitId], 0);
    }

    function plunder(scenario, attackerLeft) {
        const loot = {};
        RESOURCES.forEach((r) => {
            loot[r] = Math.max(0, scenario.resources[r]) * (scenario.lootPercent / 100);
        });
        // The loot is first fitted into the whole attacking fleet, then into what survived (one attacking fleet).
        const fitted = distributeLoot(loot, cargoCapacity(scenario.attacker.units));
        let space = cargoCapacity(attackerLeft);
        const taken = {};
        RESOURCES.forEach((r) => {
            taken[r] = Math.max(0, Math.min(Math.floor(fitted[r]), space));
            space -= taken[r];
        });
        return taken;
    }

    function evaluate(scenario, result) {
        const attackerStart = scenario.attacker.units;
        const defenderStart = scenario.defender.units;
        const attackerLeft = result.attacker === null ? Object.assign({}, attackerStart) : result.attacker;
        const defenderLeft = result.defender === null ? Object.assign({}, defenderStart) : result.defender;

        const outcome = {
            winner: winner(result.rounds, sum(attackerLeft), sum(defenderLeft)),
            rounds: result.rounds,
            attackerLost: {},
            defenderLost: {},
            repaired: {},
            attackerLosses: { metal: 0, crystal: 0, deuterium: 0 },
            defenderLosses: { metal: 0, crystal: 0, deuterium: 0 },
            debris: { metal: 0, crystal: 0, deuterium: 0 },
            plunder: { metal: 0, crystal: 0, deuterium: 0 },
            moonChance: 0,
        };

        Object.keys(attackerStart).forEach((unitId) => {
            const lost = attackerStart[unitId] - (attackerLeft[unitId] || 0);
            if (lost > 0) {
                const unit = unitsById[unitId];
                outcome.attackerLost[unitId] = lost;
                RESOURCES.forEach((r) => {
                    outcome.attackerLosses[r] += unit.price[r] * lost;
                });
                addResources(outcome.debris, unit, lost, data.settings.debris_ships);
            }
        });

        Object.keys(defenderStart).forEach((unitId) => {
            const lost = defenderStart[unitId] - (defenderLeft[unitId] || 0);
            if (lost <= 0) {
                return;
            }
            const unit = unitsById[unitId];
            outcome.defenderLost[unitId] = lost;
            RESOURCES.forEach((r) => {
                outcome.defenderLosses[r] += unit.price[r] * lost;
            });
            if (unit.type === 'defense') {
                const repaired = repairedAmount(unit.machine_name, lost, scenario.repairRate);
                outcome.repaired[unitId] = repaired;
                addResources(outcome.debris, unit, lost - repaired, data.settings.debris_defense);
            } else {
                addResources(outcome.debris, unit, lost, data.settings.debris_ships);
            }
        });

        if (!scenario.moonExists) {
            const debrisTotal = outcome.debris.metal + outcome.debris.crystal + outcome.debris.deuterium;
            outcome.moonChance = Math.min(Math.floor(debrisTotal / 100000), data.settings.max_moon_chance);
        }

        if (outcome.winner === 'attacker') {
            outcome.plunder = plunder(scenario, attackerLeft);
        }

        return outcome;
    }

    function aggregate(scenario, results) {
        const total = results.length;
        const summary = {
            total: total,
            wins: { attacker: 0, defender: 0, draw: 0 },
            rounds: 0,
            attackerLost: {},
            defenderLost: {},
            repaired: {},
            attackerLosses: { metal: 0, crystal: 0, deuterium: 0 },
            defenderLosses: { metal: 0, crystal: 0, deuterium: 0 },
            debris: { metal: 0, crystal: 0, deuterium: 0 },
            plunder: { metal: 0, crystal: 0, deuterium: 0 },
            moonChance: 0,
        };
        const add = (target, source) => Object.keys(source).forEach((key) => {
            target[key] = (target[key] || 0) + source[key] / total;
        });
        results.forEach((result) => {
            const outcome = evaluate(scenario, result);
            summary.wins[outcome.winner]++;
            summary.rounds += outcome.rounds / total;
            add(summary.attackerLost, outcome.attackerLost);
            add(summary.defenderLost, outcome.defenderLost);
            add(summary.repaired, outcome.repaired);
            add(summary.attackerLosses, outcome.attackerLosses);
            add(summary.defenderLosses, outcome.defenderLosses);
            add(summary.debris, outcome.debris);
            add(summary.plunder, outcome.plunder);
            summary.moonChance += outcome.moonChance / total;
        });
        return summary;
    }

    // ---------------------------------------------------------------------------------------------------------------
    // Flight time and fuel (server)
    // ---------------------------------------------------------------------------------------------------------------

    async function fetchFlight(scenario) {
        const galaxy = readInt(field('target_galaxy'));
        const system = readInt(field('target_system'));
        const position = readInt(field('target_position'));
        if (!galaxy || !system || !position) {
            return null;
        }
        const ships = {};
        Object.keys(scenario.attacker.units).forEach((unitId) => {
            ships[unitsById[unitId].machine_name] = scenario.attacker.units[unitId];
        });
        try {
            const response = await fetch(data.urls.flight, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content'),
                },
                body: JSON.stringify({ galaxy: galaxy, system: system, position: position, speed: parseFloat(field('speed').value), ships: ships }),
            });
            return response.ok ? await response.json() : null;
        } catch (error) {
            return null;
        }
    }

    // ---------------------------------------------------------------------------------------------------------------
    // Results
    // ---------------------------------------------------------------------------------------------------------------

    function resourceCells(resources) {
        return RESOURCES.map((r) => '<td class="sim-num">' + fmt(resources[r]) + '</td>').join('');
    }

    function resourceTotal(resources) {
        return resources.metal + resources.crystal + resources.deuterium;
    }

    function renderResult(scenario, summary, flight) {
        const percent = (count) => numberFormat.format(Math.round((count / summary.total) * 1000) / 10) + '%';
        let html = '<h3>' + escapeHtml(t('result')) + ' <span class="sim-muted">' + escapeHtml(t('averages', { count: summary.total })) + '</span></h3>';

        html += '<table class="sim-table sim-outcome"><tr>'
            + '<td class="sim-win">' + escapeHtml(t('attacker_wins')) + '<br><b>' + percent(summary.wins.attacker) + '</b></td>'
            + '<td class="sim-draw">' + escapeHtml(t('draw')) + '<br><b>' + percent(summary.wins.draw) + '</b></td>'
            + '<td class="sim-loss">' + escapeHtml(t('defender_wins')) + '<br><b>' + percent(summary.wins.defender) + '</b></td>'
            + '<td>' + escapeHtml(t('rounds')) + '<br><b>' + numberFormat.format(Math.round(summary.rounds * 10) / 10) + '</b></td>'
            + '</tr></table>';

        // Units: start and average losses per side.
        html += '<table class="sim-table"><tr><th>' + escapeHtml(t('unit')) + '</th><th colspan="2">' + escapeHtml(t('attacker'))
            + '</th><th colspan="3">' + escapeHtml(t('defender')) + '</th></tr>'
            + '<tr class="sim-sub"><th></th><th>' + escapeHtml(t('before')) + '</th><th>' + escapeHtml(t('lost')) + '</th><th>'
            + escapeHtml(t('before')) + '</th><th>' + escapeHtml(t('lost')) + '</th><th>' + escapeHtml(t('repaired')) + '</th></tr>';
        data.units.forEach((unit) => {
            const attackerStart = scenario.attacker.units[unit.id] || 0;
            const defenderStart = scenario.defender.units[unit.id] || 0;
            if (!attackerStart && !defenderStart) {
                return;
            }
            const cell = (value, show) => '<td class="sim-num">' + (show ? fmt(value || 0) : '') + '</td>';
            html += '<tr><td>' + escapeHtml(unit.title) + '</td>'
                + cell(attackerStart, attackerStart) + cell(summary.attackerLost[unit.id], attackerStart)
                + cell(defenderStart, defenderStart) + cell(summary.defenderLost[unit.id], defenderStart)
                + cell(summary.repaired[unit.id], defenderStart && unit.type === 'defense') + '</tr>';
        });
        html += '</table>';

        // Resources.
        const resourceHeader = '<tr><th></th>' + RESOURCES.map((r) => '<th>' + escapeHtml(t(r)) + '</th>').join('') + '<th>' + escapeHtml(t('total')) + '</th></tr>';
        const resourceRow = (label, resources) => '<tr><td>' + escapeHtml(label) + '</td>' + resourceCells(resources)
            + '<td class="sim-num">' + fmt(resourceTotal(resources)) + '</td></tr>';
        html += '<table class="sim-table">' + resourceHeader
            + resourceRow(t('attacker_losses'), summary.attackerLosses)
            + resourceRow(t('defender_losses'), summary.defenderLosses)
            + resourceRow(t('debris'), summary.debris)
            + resourceRow(t('plunder'), summary.plunder)
            + '</table>';

        // Extras: recyclers, cargo, moon, flight, profit.
        const debrisTotal = resourceTotal(summary.debris);
        const recycler = unitsByMachine.recycler;
        const fullLoot = RESOURCES.reduce((total, r) => total + Math.max(0, scenario.resources[r]) * (scenario.lootPercent / 100), 0);
        const rows = [];
        if (recycler && recycler.cargo > 0) {
            rows.push([t('recyclers'), fmt(Math.ceil(debrisTotal / recycler.cargo))]);
        }
        rows.push([t('cargo_capacity'), fmt(cargoCapacity(scenario.attacker.units)) + ' / ' + fmt(fullLoot)]);
        ['small_cargo', 'large_cargo'].forEach((machineName) => {
            const ship = unitsByMachine[machineName];
            if (ship && ship.cargo > 0) {
                rows.push([t('cargo_needed', { ship: ship.title }), fmt(Math.ceil(fullLoot / ship.cargo))]);
            }
        });
        rows.push([t('moon_chance'), scenario.moonExists ? t('moon_exists') : numberFormat.format(Math.round(summary.moonChance * 10) / 10) + '%']);
        let fuel = 0;
        if (flight) {
            rows.push([t('flight_time'), formatDuration(flight.duration)]);
            rows.push([t('fuel'), fmt(flight.consumption)]);
            fuel = flight.consumption;
        }
        const profit = resourceTotal(summary.plunder) - resourceTotal(summary.attackerLosses) - fuel;
        rows.push([t('profit'), fmt(profit)]);
        rows.push([t('profit_debris'), fmt(profit + debrisTotal)]);
        html += '<table class="sim-table sim-extras">' + rows.map((row) => '<tr><td>' + escapeHtml(row[0]) + '</td><td class="sim-num">' + escapeHtml(row[1]) + '</td></tr>').join('') + '</table>';

        const box = root.querySelector('#sim-result');
        box.innerHTML = html;
        box.hidden = false;
    }

    // ---------------------------------------------------------------------------------------------------------------
    // Simulate
    // ---------------------------------------------------------------------------------------------------------------

    let running = false;

    async function simulate() {
        if (running) {
            return;
        }
        const scenario = {
            attacker: readSide('attacker'),
            defender: readSide('defender'),
            resources: {},
            lootPercent: Math.min(100, readInt(field('plunder'))),
            moonExists: field('target_moon').checked || field('moon_exists').checked,
            repairRate: data.settings.defense_repair_rate,
        };
        RESOURCES.forEach((r) => {
            scenario.resources[r] = readInt(field('defender_' + r));
        });
        if (field('defender_engineer').checked) {
            // The defender's Engineer halves defence losses (DefenseRepairService::repairRateWithEngineer).
            scenario.repairRate = data.settings.defense_repair_rate_engineer;
        }
        if (sum(scenario.attacker.units) === 0) {
            setRunStatus(t('error_no_attacker'), true);
            return;
        }
        const total = Math.max(1, Math.min(readInt(field('simulations')) || data.settings.default_simulations, data.settings.max_simulations));
        writeInt(field('simulations'), total);

        const input = {
            attacker_fleets: [fleetInput('attacker', scenario.attacker, 1, 1)],
            defender_fleets: [fleetInput('defender', scenario.defender, 0, 2)],
        };

        running = true;
        const button = root.querySelector('#sim-run');
        button.disabled = true;
        setRunStatus(t('running', { done: 0, total: total }), false);
        try {
            const flightPromise = fetchFlight(scenario);
            const results = await runBattles(input, total, (done) => setRunStatus(t('running', { done: done, total: total }), false));
            const summary = aggregate(scenario, results);
            renderResult(scenario, summary, await flightPromise);
            setRunStatus('', false);
        } catch (error) {
            setRunStatus(t('error_engine', { error: error.message }), true);
        } finally {
            running = false;
            button.disabled = false;
        }
    }

    function setRunStatus(message, isError) {
        const status = root.querySelector('#sim-run-status');
        status.textContent = message;
        status.classList.toggle('sim-error', !!isError);
    }

    // ---------------------------------------------------------------------------------------------------------------
    // Wiring
    // ---------------------------------------------------------------------------------------------------------------

    root.querySelector('#sim-load').addEventListener('click', () => loadReport(field('api_key').value));
    field('api_key').addEventListener('keydown', (event) => {
        if (event.key === 'Enter') {
            event.preventDefault();
            loadReport(field('api_key').value);
        }
    });
    const reportPicker = field('report');
    if (reportPicker) {
        reportPicker.addEventListener('change', () => {
            if (reportPicker.value !== '') {
                field('api_key').value = reportPicker.value;
                loadReport(reportPicker.value);
            }
        });
    }
    root.querySelector('#sim-own').addEventListener('click', loadOwnSide);
    root.querySelectorAll('[data-clear]').forEach((button) => button.addEventListener('click', () => clearSide(button.dataset.clear)));
    ['attacker', 'defender'].forEach((side) => {
        field(side + '_class').addEventListener('change', () => writeInt(field(side + '_bonus'), bonusLevelsForClass(side, field(side + '_class').value)));
    });
    root.querySelector('#sim-run').addEventListener('click', simulate);

    // The game replaces every <select> with its own dropdown on page load, which does not follow values set from
    // script: keep the plain selects here (after the game's own ready handlers have run).
    if (window.jQuery && window.jQuery.fn.ogameDropDown) {
        window.jQuery(() => setTimeout(() => window.jQuery('#combatsimulator select').ogameDropDown('destroy'), 0));
    }

    loadOwnSide();
    if (data.initial_key) {
        field('api_key').value = data.initial_key;
        loadReport(data.initial_key);
    }
}());
