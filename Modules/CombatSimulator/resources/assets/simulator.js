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
    const SIDES = ['attacker', 'defender'];
    const RESOURCES = ['metal', 'crystal', 'deuterium'];
    const SHIELD_DOMES = ['small_shield_dome', 'large_shield_dome'];
    const WORKERS = Math.max(1, Math.min(navigator.hardwareConcurrency || 2, 8));
    const numberFormat = new Intl.NumberFormat(document.documentElement.lang || 'en');
    // The anomaly wave on the board, or null for a normal attack.
    let anomaly = null;

    // ---------------------------------------------------------------------------------------------------------------
    // Helpers
    // ---------------------------------------------------------------------------------------------------------------

    function t(key, params) {
        let value = text[key] !== undefined ? text[key] : key;
        // Longest names first, so ':wave' does not replace the start of ':waves'.
        Object.keys(params || {}).sort((a, b) => b.length - a.length).forEach((name) => {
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

    /** Short number: 950, 24K, 249.6K, 1.25M, 3.4B. */
    function compact(value) {
        const sign = value < 0 ? '-' : '';
        const abs = Math.abs(value);
        const steps = [[1e9, 'B'], [1e6, 'M'], [1e3, 'K']];
        for (const [size, suffix] of steps) {
            if (abs >= size) {
                const scaled = abs / size;
                const factor = scaled < 100 ? 10 : 1;
                return sign + numberFormat.format(Math.round(scaled * factor) / factor) + suffix;
            }
        }
        return sign + numberFormat.format(Math.round(abs));
    }

    function compactCell(value, className) {
        return '<td class="' + (className || '') + '" title="' + escapeHtml(fmt(value)) + '">' + compact(value) + '</td>';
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

    function unitInputs(side, type) {
        return Array.from(root.querySelectorAll('input[data-side="' + side + '"][data-unit]' + (type ? '[data-type="' + type + '"]' : '')));
    }

    function getRadio(name) {
        const checked = root.querySelector('[name="' + name + '"]:checked');
        return checked ? checked.value : '';
    }

    function setRadio(name, value) {
        const radio = root.querySelector('[name="' + name + '"][value="' + (value === null || value === undefined ? '' : String(value)) + '"]');
        if (radio) {
            radio.checked = true;
        }
    }

    /**
     * Percent fields (lifeform bonuses, class booster) hold a fraction of the base value. A prefilled value keeps the
     * server's exact fraction (so no floor moves by a percent round trip); a typed one is read from the percent.
     */
    function readFraction(input) {
        if (!input) {
            return 0;
        }
        if (input.dataset.fraction !== undefined) {
            return Number(input.dataset.fraction) || 0;
        }
        const value = parseFloat(String(input.value).replace(',', '.'));
        return Number.isNaN(value) || value < 0 ? 0 : value / 100;
    }

    function writeFraction(input, fraction) {
        if (!input) {
            return;
        }
        fraction = Number(fraction) || 0;
        if (fraction > 0) {
            input.dataset.fraction = String(fraction);
            input.value = String(Math.round(fraction * 100 * 10000) / 10000);
        } else {
            delete input.dataset.fraction;
            input.value = '';
        }
    }

    function lifeformInputs(side) {
        return Array.from(root.querySelectorAll('input[data-lf-side="' + side + '"]'));
    }

    function formatDuration(seconds) {
        const h = Math.floor(seconds / 3600);
        const m = Math.floor((seconds % 3600) / 60);
        const s = seconds % 60;
        return h + ':' + String(m).padStart(2, '0') + ':' + String(s).padStart(2, '0');
    }

    function setStatus(id, message, isError) {
        const status = root.querySelector(id);
        if (status) {
            status.textContent = message;
            status.classList.toggle('error', !!isError);
        }
    }

    // ---------------------------------------------------------------------------------------------------------------
    // The board: totals in the headers
    // ---------------------------------------------------------------------------------------------------------------

    function refreshTotals() {
        let all = 0;
        SIDES.forEach((side) => {
            let units = 0;
            let points = 0;
            unitInputs(side).forEach((input) => {
                const amount = readInt(input);
                const unit = unitsByMachine[input.dataset.unit];
                units += amount;
                points += (amount * (unit.price.metal + unit.price.crystal + unit.price.deuterium)) / 1000;
            });
            all += units;
            root.querySelector('[data-units-chip="' + side + '"]').textContent = compact(units);
            root.querySelector('[data-points-chip="' + side + '"]').textContent = compact(points) + ' ' + t('points');
            ['ship', 'defense'].forEach((type) => {
                const sumCell = root.querySelector('[data-section-sum="' + side + '-' + type + '"]');
                if (sumCell) {
                    const count = unitInputs(side, type).reduce((total, input) => total + readInt(input), 0);
                    sumCell.textContent = count ? fmt(count) : '';
                }
            });
            const classRadio = root.querySelector('[name="' + side + '_class"]:checked');
            const className = classRadio ? classRadio.parentElement.textContent.trim() : '';
            const bonus = bonusLevels(side);
            root.querySelector('[data-player-sum="' + side + '"]').textContent = className + ' · '
                + readInt(field(side + '_weapon')) + '/' + readInt(field(side + '_shield')) + '/' + readInt(field(side + '_armour'))
                + (bonus ? ' (+' + bonus + ')' : '');
            root.querySelectorAll('[data-bonus-levels="' + side + '"]').forEach((sup) => {
                sup.textContent = bonus ? '+' + bonus : '';
            });
            const withBonus = new Set(lifeformInputs(side).filter((input) => readFraction(input) > 0).map((input) => input.dataset.unit));
            root.querySelector('[data-lifeform-sum="' + side + '"]').textContent = withBonus.size ? String(withBonus.size) : '';
        });
        root.querySelector('#sim-units-total').textContent = t('units', { count: fmt(all) });
        root.querySelector('#sim-workers').textContent = t('workers', { count: WORKERS });
        root.querySelector('#sim-flight-cargo').textContent = compact(cargoCapacity(readSide('attacker').units));
    }

    // ---------------------------------------------------------------------------------------------------------------
    // Filling the sides: own fleet and research, espionage reports
    // ---------------------------------------------------------------------------------------------------------------

    /**
     * Extra combat research levels: the General's (raised by the lifeform class booster) and the Warriors alliance
     * class's (CharacterClassService / AllianceClassService::getAdditionalCombatResearchLevels).
     */
    function bonusLevels(side) {
        let levels = 0;
        if (getRadio(side + '_class') === '2') {
            levels += Math.floor(data.settings.general_combat_levels * (1 + readFraction(field(side + '_booster'))) + 1e-9);
        }
        if (getRadio(side + '_alliance') === '1') {
            levels += data.settings.warrior_combat_levels;
        }
        return levels;
    }

    function setLifeform(side, lifeform) {
        writeFraction(field(side + '_booster'), lifeform ? lifeform.class_booster : 0);
        lifeformInputs(side).forEach((input) => {
            const unit = lifeform && lifeform.units ? lifeform.units[input.dataset.unit] : null;
            writeFraction(input, unit ? unit[input.dataset.stat] : 0);
        });
    }

    /** The player's own class, research, lifeform bonuses and the given ships on one side. */
    function fillOwn(side, ships) {
        writeInt(field(side + '_weapon'), data.own.weapon);
        writeInt(field(side + '_shield'), data.own.shield);
        writeInt(field(side + '_armour'), data.own.armour);
        setRadio(side + '_class', data.own.class);
        setRadio(side + '_alliance', data.own.alliance_class);
        setLifeform(side, data.own.lifeform);
        unitInputs(side).forEach((input) => writeInt(input, ships[input.dataset.unit] || 0));
    }

    function setAnomaly(wave) {
        anomaly = wave;
        const picker = field('anomaly_wave');
        if (!wave && picker) {
            picker.value = '';
            setStatus('#sim-wave-status', '', false);
        }
    }

    function clearSurvivors() {
        root.querySelectorAll('[data-surv]').forEach((cell) => {
            cell.textContent = '';
            cell.title = '';
            cell.style.color = '';
        });
    }

    function loadOwnSide() {
        if (anomaly) {
            // Leaving an anomaly wave: the defender was the own fleet.
            setAnomaly(null);
            clearDefender();
        }
        fillOwn('attacker', data.own.ships);
        clearSurvivors();
        refreshTotals();
    }

    function clearDefender() {
        ['weapon', 'shield', 'armour', 'metal', 'crystal', 'deuterium'].forEach((name) => writeInt(field('defender_' + name), 0));
        setRadio('defender_class', '');
        setRadio('defender_alliance', '');
        setLifeform('defender', null);
        unitInputs('defender').forEach((input) => writeInt(input, 0));
    }

    /** An anomaly wave: the NPC wave attacks with its own levels, the player's fleet defends (AnomalyBattleService). */
    function applyWave(wave) {
        setAnomaly(wave);
        writeInt(field('attacker_weapon'), wave.weapon);
        writeInt(field('attacker_shield'), wave.shield);
        writeInt(field('attacker_armour'), wave.armor);
        setRadio('attacker_class', '');
        setRadio('attacker_alliance', '');
        setLifeform('attacker', null);
        unitInputs('attacker').forEach((input) => writeInt(input, wave.units[input.dataset.unit] || 0));

        clearDefender();
        fillOwn('defender', Object.keys(wave.fleet).length > 0 ? wave.fleet : data.own.ships);
        const coordinates = String(wave.coordinates).split(':');
        writeInt(field('target_galaxy'), coordinates[0]);
        writeInt(field('target_system'), coordinates[1]);
        writeInt(field('target_position'), coordinates[2]);
        field('target_moon').checked = false;
        field('api_key').value = '';
        setStatus('#sim-import-status', '', false);
        setStatus('#sim-wave-status', t('wave_loaded', { wave: wave.wave, waves: wave.waves, coordinates: wave.coordinates }), false);
        clearSurvivors();
        refreshTotals();
    }

    function clearSide(side, type) {
        unitInputs(side, type).forEach((input) => writeInt(input, 0));
        clearSurvivors();
        refreshTotals();
    }

    function newSimulation() {
        setAnomaly(null);
        clearDefender();
        ['target_galaxy', 'target_system', 'target_position', 'api_key'].forEach((name) => {
            field(name).value = '';
        });
        if (field('report')) {
            field('report').value = '';
        }
        field('target_moon').checked = false;
        field('moon_exists').checked = false;
        field('defender_engineer').checked = false;
        setPlunder(50);
        setStatus('#sim-import-status', '', false);
        root.querySelector('#sim-result').innerHTML = '<div class="empty">' + escapeHtml(t('empty_outcome')) + '</div>';
        root.querySelector('#sim-meta').textContent = '';
        root.querySelector('#sim-flight-time').textContent = '-';
        root.querySelector('#sim-flight-fuel').textContent = '-';
        loadOwnSide();
    }

    async function loadReport(key) {
        key = String(key || '').trim();
        if (key === '') {
            return;
        }
        setStatus('#sim-import-status', t('loading'), false);
        let response;
        let payload;
        try {
            response = await fetch(data.urls.report.replace('__KEY__', encodeURIComponent(key)), {
                headers: { Accept: 'application/json' },
                credentials: 'same-origin',
            });
            payload = await response.json();
        } catch (error) {
            setStatus('#sim-import-status', t('error_load'), true);
            return;
        }
        if (!response.ok) {
            setStatus('#sim-import-status', payload && payload.error ? payload.error : t('error_load'), true);
            return;
        }
        applyReport(payload);
    }

    function applyReport(report) {
        const notRevealed = [];
        if (anomaly) {
            // A report's target is fought by the own fleet again.
            setAnomaly(null);
            fillOwn('attacker', data.own.ships);
        }

        writeInt(field('target_galaxy'), report.coordinates.galaxy);
        writeInt(field('target_system'), report.coordinates.system);
        writeInt(field('target_position'), report.coordinates.position);
        field('target_moon').checked = report.coordinates.type === 3;

        setRadio('defender_class', report.player.class);
        setRadio('defender_alliance', report.player.alliance_class);
        // Older reports have no lifeform data: no bonuses.
        setLifeform('defender', report.lifeform);

        if (report.research !== null) {
            writeInt(field('defender_weapon'), report.research.weapon_technology || 0);
            writeInt(field('defender_shield'), report.research.shielding_technology || 0);
            writeInt(field('defender_armour'), report.research.armor_technology || 0);
        } else {
            // Not revealed: start from zero rather than keep an earlier target's levels.
            ['weapon', 'shield', 'armour'].forEach((tech) => writeInt(field('defender_' + tech), 0));
            notRevealed.push(t('research'));
        }

        unitInputs('defender').forEach((input) => writeInt(input, 0));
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
        setStatus('#sim-import-status', message, false);
        clearSurvivors();
        refreshTotals();
    }

    function setPlunder(percent) {
        writeInt(field('plunder'), percent);
        root.querySelectorAll('[name="plunder_preset"]').forEach((radio) => {
            radio.checked = Number(radio.value) === percent;
        });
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
        const bonus = bonusLevels(side);
        const result = {
            weapon: readInt(field(side + '_weapon')) + bonus,
            shield: readInt(field(side + '_shield')) + bonus,
            armour: readInt(field(side + '_armour')) + bonus,
            units: {},
            lifeform: {},
        };
        lifeformInputs(side).forEach((input) => {
            const unitId = unitsByMachine[input.dataset.unit].id;
            result.lifeform[unitId] = result.lifeform[unitId] || { weapon: 0, shield: 0, armour: 0 };
            result.lifeform[unitId][input.dataset.stat] = readFraction(input);
        });
        unitInputs(side).forEach((input) => {
            const amount = readInt(input);
            if (amount > 0) {
                result.units[unitsByMachine[input.dataset.unit].id] = amount;
            }
        });
        return result;
    }

    function fleetInput(sideData, fleetMissionId, ownerId) {
        const units = {};
        Object.keys(sideData.units).forEach((unitId) => {
            const unit = unitsById[unitId];
            const lifeform = sideData.lifeform[unitId] || { weapon: 0, shield: 0, armour: 0 };
            units[unitId] = {
                unit_id: unit.id,
                amount: sideData.units[unitId],
                attack_power: combatValue(unit.attack, sideData.weapon, lifeform.weapon),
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
            const poolSize = Math.max(1, Math.min(WORKERS, total));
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
                        resolve({ results: results, workers: poolSize });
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

    function resourceTotal(resources) {
        return resources.metal + resources.crystal + resources.deuterium;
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

    function addDebris(target, unit, amount, percent) {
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

    function availableLoot(scenario) {
        const loot = {};
        RESOURCES.forEach((r) => {
            loot[r] = Math.max(0, scenario.resources[r]) * (scenario.lootPercent / 100);
        });
        return loot;
    }

    function plunder(scenario, attackerLeft) {
        // The loot is first fitted into the whole attacking fleet, then into what survived (one attacking fleet).
        const fitted = distributeLoot(availableLoot(scenario), cargoCapacity(scenario.attacker.units));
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
            attackerLeft: attackerLeft,
            defenderLeft: defenderLeft,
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
                RESOURCES.forEach((r) => {
                    outcome.attackerLosses[r] += unit.price[r] * lost;
                });
                // At an anomaly the NPC wave's losses leave no debris.
                if (!scenario.anomaly) {
                    addDebris(outcome.debris, unit, lost, data.settings.debris_ships);
                }
            }
        });

        Object.keys(defenderStart).forEach((unitId) => {
            const lost = defenderStart[unitId] - (defenderLeft[unitId] || 0);
            if (lost <= 0) {
                return;
            }
            const unit = unitsById[unitId];
            RESOURCES.forEach((r) => {
                outcome.defenderLosses[r] += unit.price[r] * lost;
            });
            if (unit.type === 'defense' && !scenario.anomaly) {
                const repaired = repairedAmount(unit.machine_name, lost, scenario.repairRate);
                outcome.repaired[unitId] = repaired;
                addDebris(outcome.debris, unit, lost - repaired, data.settings.debris_defense);
            } else {
                addDebris(outcome.debris, unit, lost, data.settings.debris_ships);
            }
        });

        if (!scenario.moonExists) {
            outcome.moonChance = Math.min(Math.floor(resourceTotal(outcome.debris) / 100000), data.settings.max_moon_chance);
        }

        if (outcome.winner === 'attacker' && !scenario.anomaly) {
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
            attackerLeft: {},
            defenderLeft: {},
            repaired: {},
            attackerLosses: { metal: 0, crystal: 0, deuterium: 0 },
            defenderLosses: { metal: 0, crystal: 0, deuterium: 0 },
            debris: { metal: 0, crystal: 0, deuterium: 0 },
            plunder: { metal: 0, crystal: 0, deuterium: 0 },
            moonChance: 0,
            perRound: [],
        };
        const add = (target, source) => Object.keys(source).forEach((key) => {
            target[key] = (target[key] || 0) + source[key] / total;
        });
        results.forEach((result) => {
            const outcome = evaluate(scenario, result);
            summary.wins[outcome.winner]++;
            summary.rounds += outcome.rounds / total;
            add(summary.attackerLeft, outcome.attackerLeft);
            add(summary.defenderLeft, outcome.defenderLeft);
            add(summary.repaired, outcome.repaired);
            add(summary.attackerLosses, outcome.attackerLosses);
            add(summary.defenderLosses, outcome.defenderLosses);
            add(summary.debris, outcome.debris);
            add(summary.plunder, outcome.plunder);
            summary.moonChance += outcome.moonChance / total;
            (result.perRound || []).forEach((values, index) => {
                const row = summary.perRound[index] || (summary.perRound[index] = { count: 0, values: [0, 0, 0, 0, 0, 0] });
                row.count++;
                values.forEach((value, i) => {
                    row.values[i] += value;
                });
            });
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

    function showSurvivors(scenario, summary) {
        clearSurvivors();
        SIDES.forEach((side) => {
            const start = scenario[side].units;
            const left = side === 'attacker' ? summary.attackerLeft : summary.defenderLeft;
            Object.keys(start).forEach((unitId) => {
                const cell = root.querySelector('[data-surv="' + side + '"][data-unit="' + unitsById[unitId].machine_name + '"]');
                if (!cell) {
                    return;
                }
                const remaining = left[unitId] || 0;
                cell.textContent = compact(remaining);
                cell.title = fmt(remaining) + ' / ' + fmt(start[unitId]);
                cell.style.color = remaining >= start[unitId] ? 'var(--ok)' : remaining <= 0 ? 'var(--bad)' : 'var(--warn)';
            });
        });
    }

    function percent(count, total) {
        return numberFormat.format(Math.round((count / total) * 1000) / 10) + '%';
    }

    function resourceRow(label, resources, signed) {
        const cls = (value) => (signed ? (value > 0 ? 'pos' : value < 0 ? 'neg' : '') : '');
        return '<tr><td>' + escapeHtml(label) + '</td>'
            + RESOURCES.map((r) => compactCell(resources[r], cls(resources[r]))).join('')
            + compactCell(resourceTotal(resources), cls(resourceTotal(resources))) + '</tr>';
    }

    function resourceHeader() {
        return '<tr><th></th><th style="color:var(--metal)">M</th><th style="color:var(--crystal)">C</th><th style="color:var(--deut)">D</th><th>'
            + escapeHtml(t('total')) + '</th></tr>';
    }

    function abbr(machineName) {
        return escapeHtml((text.abbr || {})[machineName] || '');
    }

    function renderResult(scenario, summary, flight, workerCount, seconds) {
        const total = summary.total;
        const share = (count) => (count / total) * 100;
        const fuel = flight ? flight.consumption : 0;
        const debrisTotal = resourceTotal(summary.debris);
        let html = '';

        // Who wins.
        html += '<div><div class="bar">'
            + '<span class="a" style="width:' + share(summary.wins.attacker) + '%"></span>'
            + '<span class="d" style="width:' + share(summary.wins.draw) + '%"></span>'
            + '<span class="v" style="width:' + share(summary.wins.defender) + '%"></span></div>'
            + '<div class="legend">'
            + '<span><i style="background:var(--atk)"></i>' + escapeHtml(t('attacker_wins')) + ' <b>' + percent(summary.wins.attacker, total) + '</b></span>'
            + '<span><i style="background:var(--warn)"></i>' + escapeHtml(t('draw')) + ' <b>' + percent(summary.wins.draw, total) + '</b></span>'
            + '<span><i style="background:var(--def)"></i>' + escapeHtml(t('defender_wins')) + ' <b>' + percent(summary.wins.defender, total) + '</b></span>'
            + '</div></div>';

        // Key figures.
        const tile = (label, value, title) => '<div class="tile"' + (title ? ' title="' + escapeHtml(title) + '"' : '') + '><div class="label">'
            + escapeHtml(label) + '</div><b>' + value + '</b></div>';
        html += '<div class="tiles">'
            + tile(t('rounds'), numberFormat.format(Math.round(summary.rounds * 10) / 10))
            + tile(t('moon_chance'), scenario.moonExists ? '-' : numberFormat.format(Math.round(summary.moonChance * 10) / 10) + '%')
            + tile(t('debris'), compact(debrisTotal), fmt(debrisTotal))
            + tile(t('plunder'), compact(resourceTotal(summary.plunder)), fmt(resourceTotal(summary.plunder)))
            + '</div>';

        // Losses and profit.
        const attackerProfit = {};
        const defenderProfit = {};
        RESOURCES.forEach((r) => {
            attackerProfit[r] = summary.plunder[r] + summary.debris[r] - summary.attackerLosses[r] - (r === 'deuterium' ? fuel : 0);
            defenderProfit[r] = summary.debris[r] - summary.defenderLosses[r] - summary.plunder[r];
        });
        html += '<div><div class="label" title="' + escapeHtml(t('profit_hint')) + '">' + escapeHtml(t('losses_profit')) + ' &#9432;</div>'
            + '<table class="table">' + resourceHeader()
            + resourceRow(t('attackers_losses'), summary.attackerLosses)
            + resourceRow(t('defenders_losses'), summary.defenderLosses)
            + (scenario.anomaly ? '' : resourceRow(t('attackers_profit'), attackerProfit, true))
            + resourceRow(t('defenders_profit'), defenderProfit, true)
            + '</table></div>';

        // Debris field.
        const recycler = unitsByMachine.recycler;
        html += '<div><div class="label">' + escapeHtml(t('debris')) + '</div><table class="table">' + resourceHeader()
            + resourceRow(t('created'), summary.debris) + '</table>'
            + (recycler && recycler.cargo > 0
                ? '<div class="cargo-chips" style="margin-top:4px"><span class="muted">' + escapeHtml(t('recyclers')) + '</span> <b class="mono">'
                    + fmt(Math.ceil(debrisTotal / recycler.cargo)) + '</b></div>'
                : '')
            + '</div>';

        // Plunder (none at an anomaly).
        const available = availableLoot(scenario);
        html += scenario.anomaly ? '' : '<div><div class="label">' + escapeHtml(t('plunder')) + ' ' + scenario.lootPercent + '%</div><table class="table">' + resourceHeader()
            + resourceRow(t('available'), available) + resourceRow(t('captured'), summary.plunder) + '</table>'
            + '<div class="cargo-chips" style="margin-top:4px"><span class="muted">' + escapeHtml(t('cargo_full_plunder')) + '</span>';
        ['small_cargo', 'large_cargo', 'pathfinder'].forEach((machineName) => {
            const ship = unitsByMachine[machineName];
            if (ship && ship.cargo > 0) {
                html += scenario.anomaly ? '' : '<span class="badge atk" style="padding:1px 5px">' + abbr(machineName) + '</span><b class="mono">'
                    + fmt(Math.ceil(resourceTotal(available) / ship.cargo)) + '</b>';
            }
        });
        html += scenario.anomaly ? '' : '</div></div>';

        // Repaired defence.
        const repairedIds = Object.keys(summary.repaired).filter((unitId) => summary.repaired[unitId] > 0);
        if (repairedIds.length > 0) {
            html += '<div><div class="label">' + escapeHtml(t('repaired')) + '</div><div class="cargo-chips">'
                + repairedIds.map((unitId) => '<span class="badge def" style="padding:1px 5px">' + abbr(unitsById[unitId].machine_name)
                    + '</span><b class="mono" title="' + escapeHtml(unitsById[unitId].title) + '">' + fmt(summary.repaired[unitId]) + '</b>').join('')
                + '</div></div>';
        }

        // Round by round.
        if (summary.perRound.length > 0) {
            html += '<div><div class="label">' + escapeHtml(t('round_by_round')) + '</div><table class="table"><tr><th>' + escapeHtml(t('round')) + '</th>'
                + '<th class="atk-c">' + escapeHtml(t('attacker')) + '</th><th class="def-c">' + escapeHtml(t('defender')) + '</th>'
                + '<th class="atk-c">' + escapeHtml(t('damage')) + '</th><th class="def-c">' + escapeHtml(t('damage')) + '</th>'
                + '<th class="atk-c">' + escapeHtml(t('absorbed')) + '</th><th class="def-c">' + escapeHtml(t('absorbed')) + '</th></tr>';
            summary.perRound.forEach((row, index) => {
                html += '<tr><td>' + (index + 1) + '</td>' + row.values.map((value) => compactCell(value / row.count)).join('') + '</tr>';
            });
            html += '</table></div>';
        }

        root.querySelector('#sim-result').innerHTML = html;
        root.querySelector('#sim-meta').textContent = t('meta', { count: fmt(total), workers: workerCount, seconds: numberFormat.format(Math.round(seconds * 100) / 100) });

        root.querySelector('#sim-flight-time').textContent = flight ? formatDuration(flight.duration) : '-';
        root.querySelector('#sim-flight-fuel').textContent = flight ? compact(flight.consumption) : '-';
        showSurvivors(scenario, summary);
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
            anomaly: anomaly !== null,
            lootPercent: anomaly ? 0 : Math.min(100, readInt(field('plunder'))),
            // No moon forms at an anomaly.
            moonExists: anomaly !== null || field('target_moon').checked || field('moon_exists').checked,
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
            setStatus('#sim-run-status', t('error_no_attacker'), true);
            return;
        }
        const total = Math.max(1, Math.min(readInt(field('simulations')) || data.settings.default_simulations, data.settings.max_simulations));
        writeInt(field('simulations'), total);

        const input = {
            attacker_fleets: [fleetInput(scenario.attacker, 1, 1)],
            defender_fleets: [fleetInput(scenario.defender, 0, 2)],
        };

        running = true;
        const button = root.querySelector('#sim-run');
        button.disabled = true;
        setStatus('#sim-run-status', t('running', { done: 0, total: total }), false);
        const started = performance.now();
        try {
            const flightPromise = scenario.anomaly ? Promise.resolve(null) : fetchFlight(scenario);
            const run = await runBattles(input, total, (done) => setStatus('#sim-run-status', t('running', { done: done, total: total }), false));
            const summary = aggregate(scenario, run.results);
            renderResult(scenario, summary, await flightPromise, run.workers, (performance.now() - started) / 1000);
            setStatus('#sim-run-status', '', false);
        } catch (error) {
            setStatus('#sim-run-status', t('error_engine', { error: error.message }), true);
        } finally {
            running = false;
            button.disabled = false;
        }
    }

    // ---------------------------------------------------------------------------------------------------------------
    // Wiring
    // ---------------------------------------------------------------------------------------------------------------

    root.querySelector('#sim-load').addEventListener('click', () => loadReport(field('api_key').value));
    field('api_key').addEventListener('keydown', (event) => {
        if (event.key === 'Enter') {
            event.preventDefault();
            event.stopPropagation();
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
    root.querySelector('#sim-new').addEventListener('click', newSimulation);
    root.querySelectorAll('[data-clear]').forEach((button) => button.addEventListener('click', () => clearSide(button.dataset.clear, button.dataset.clearType)));
    root.addEventListener('change', (event) => {
        if (event.target.matches('input[type="radio"]')) {
            refreshTotals();
        }
    });
    root.querySelectorAll('[data-own-lifeform]').forEach((button) => button.addEventListener('click', () => {
        setLifeform(button.dataset.ownLifeform, data.own.lifeform);
        refreshTotals();
    }));
    root.querySelectorAll('[data-clear-lifeform]').forEach((button) => button.addEventListener('click', () => {
        setLifeform(button.dataset.clearLifeform, null);
        refreshTotals();
    }));
    const wavePicker = field('anomaly_wave');
    if (wavePicker) {
        wavePicker.addEventListener('change', () => {
            if (wavePicker.value !== '') {
                applyWave(data.waves[Number(wavePicker.value)]);
            }
        });
    }
    root.querySelectorAll('[name="plunder_preset"]').forEach((radio) => radio.addEventListener('change', () => setPlunder(Number(radio.value))));
    field('plunder').addEventListener('input', () => {
        const value = readInt(field('plunder'));
        root.querySelectorAll('[name="plunder_preset"]').forEach((radio) => {
            radio.checked = Number(radio.value) === value;
        });
    });
    root.addEventListener('input', (event) => {
        if (event.target.matches('input[data-percent]')) {
            // Typed by the player: read the percent from now on.
            delete event.target.dataset.fraction;
        }
        if (event.target.matches('input[type="text"]')) {
            refreshTotals();
        }
    });
    root.querySelector('#sim-run').addEventListener('click', simulate);
    // Enter in a number field runs the simulation (the API key field loads its report instead).
    root.addEventListener('keydown', (event) => {
        if (event.key === 'Enter' && event.target.matches('input.field')) {
            event.preventDefault();
            simulate();
        }
    });

    loadOwnSide();
    if (data.initial_key) {
        field('api_key').value = data.initial_key;
        loadReport(data.initial_key);
    }
}());
