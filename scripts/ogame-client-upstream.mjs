#!/usr/bin/env node
/**
 * Shows where upstream changes to the original OGame client bundle belong in the split files.
 *
 * The client code used to be one file, resources/js/ingame/e7c74974620fa35b197315ebdbb8c2.js. It is now split by
 * feature into resources/js/ingame/ogame/*.js; split-map.json there records which lines of the original each file
 * holds. When an upstream branch still changes the original file, this lists every changed block with the split
 * file it belongs to, so the change can be carried over by hand.
 *
 *   node scripts/ogame-client-upstream.mjs upstream/main
 */
import { execFileSync } from 'node:child_process';
import { readFileSync } from 'node:fs';

const ref = process.argv[2];
if (!ref) {
    console.error('Usage: node scripts/ogame-client-upstream.mjs <git ref, e.g. upstream/main>');
    process.exit(2);
}

const map = JSON.parse(readFileSync(new URL('../resources/js/ingame/ogame/split-map.json', import.meta.url), 'utf8'));
const git = (...args) => execFileSync('git', args, { encoding: 'utf8', maxBuffer: 256 * 1024 * 1024 });

let diff;
try {
    // Three dots: only what the other branch changed since it and this branch last shared history.
    diff = git('diff', '--unified=0', `${map.sourceCommit}...${ref}`, '--', map.source);
} catch (e) {
    console.error(`Could not diff ${map.source} between ${map.sourceCommit} and ${ref}: ${e.message}`);
    process.exit(2);
}
if (diff.trim() === '') {
    console.log(`${ref} has no changes to ${map.source} since the split.`);
    process.exit(0);
}

const partFor = (line) => map.parts.find(p => line >= p.firstLine && line <= p.lastLine)?.file ?? '(end of file)';
const hunks = diff.split('\n@@').slice(1).map(h => '@@' + h);
const byFile = new Map();
for (const hunk of hunks) {
    const m = hunk.match(/^@@ -(\d+)(?:,(\d+))? \+(\d+)(?:,(\d+))? @@/);
    if (!m) {
        continue;
    }
    const oldStart = Number(m[1]);
    const oldCount = m[2] === undefined ? 1 : Number(m[2]);
    // A pure insertion (count 0) belongs after line oldStart.
    const first = oldStart;
    const last = oldCount === 0 ? oldStart : oldStart + oldCount - 1;
    const files = new Set([partFor(Math.max(1, first)), partFor(Math.max(1, last))]);
    for (const file of files) {
        if (!byFile.has(file)) {
            byFile.set(file, []);
        }
        byFile.get(file).push(hunk);
    }
}

for (const [file, list] of [...byFile.entries()].sort()) {
    console.log(`\n=== resources/js/ingame/ogame/${file} (${list.length} change${list.length === 1 ? '' : 's'})`);
    for (const hunk of list) {
        console.log(hunk.trimEnd());
    }
}
console.log(`\n${hunks.length} changed block(s) in ${byFile.size} file(s). Line numbers refer to the original single file as both branches last shared it.`);
