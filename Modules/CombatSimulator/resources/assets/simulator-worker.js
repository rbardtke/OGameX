/*
 * Combat simulator Web Worker: fights battles with the game's battle engine compiled to WebAssembly
 * (Modules/CombatSimulator/wasm). Each worker has its own engine instance.
 *
 * Messages in:  {id, wasmUrl, input, count}  input is the battle input JSON exactly as the server sends it to the
 *               engine (see RustBattleEngine::prepareBattleInput).
 * Messages out: {id, done, results}           results: [{rounds, attacker: {unitId: left}, defender: {unitId: left},
 *                                             perRound: [[attacker units, defender units, attacker damage,
 *                                             defender damage, absorbed by attacker, absorbed by defender], ...]}]
 *               {id, error}
 */
'use strict';

let enginePromise = null;

function loadEngine(wasmUrl) {
    if (enginePromise === null) {
        enginePromise = (async () => {
            // fetch + instantiate rather than instantiateStreaming: works whatever content type the server sends.
            const bytes = await (await fetch(wasmUrl, { credentials: 'same-origin' })).arrayBuffer();
            let exports = null;
            const imports = {
                env: {
                    // Entropy for the engine's random number generator.
                    random_fill(ptr, len) {
                        // getRandomValues fills at most 65536 bytes per call.
                        for (let offset = 0; offset < len; offset += 65536) {
                            const size = Math.min(65536, len - offset);
                            crypto.getRandomValues(new Uint8Array(exports.memory.buffer, ptr + offset, size));
                        }
                    },
                },
            };
            const { instance } = await WebAssembly.instantiate(bytes, imports);
            exports = instance.exports;
            return exports;
        })();
    }
    return enginePromise;
}

function unitCount(map) {
    let count = 0;
    for (const unitId in map) {
        count += map[unitId].amount;
    }
    return count;
}

function survivors(map) {
    const left = {};
    for (const unitId in map) {
        if (map[unitId].amount > 0) {
            left[unitId] = map[unitId].amount;
        }
    }
    return left;
}

self.onmessage = async (event) => {
    const { id, wasmUrl, input, count } = event.data;
    try {
        const engine = await loadEngine(wasmUrl);
        const bytes = new TextEncoder().encode(input);
        const decoder = new TextDecoder();
        const results = [];
        for (let i = 0; i < count; i++) {
            const pointer = engine.input_buffer(bytes.length);
            new Uint8Array(engine.memory.buffer, pointer, bytes.length).set(bytes);
            const length = engine.fight(bytes.length);
            const output = JSON.parse(decoder.decode(new Uint8Array(engine.memory.buffer, engine.output_buffer(), length)));
            const last = output.rounds[output.rounds.length - 1];
            results.push({
                rounds: output.rounds.length,
                attacker: last ? survivors(last.attacker_ships) : null,
                defender: last ? survivors(last.defender_ships) : null,
                perRound: output.rounds.map((round) => [
                    unitCount(round.attacker_ships),
                    unitCount(round.defender_ships),
                    round.full_strength_attacker,
                    round.full_strength_defender,
                    round.absorbed_damage_attacker,
                    round.absorbed_damage_defender,
                ]),
            });
        }
        self.postMessage({ id, done: true, results });
    } catch (error) {
        self.postMessage({ id, error: String(error && error.message ? error.message : error) });
    }
};
