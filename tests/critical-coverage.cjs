const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');

const targets = {
    'Installation and migrations': [
        'install.php',
        'includes/upgrade-functions.php',
        'includes/schema-migration-runner.php'
    ],
    Tickets: ['includes/ticket-crud-functions.php'],
    'Time tracking': ['includes/ticket-time-functions.php'],
    Permissions: ['includes/ticket-access-functions.php', 'includes/user-functions.php']
};

const baseline = process.argv[2];
const additions = process.argv[3];
assert(baseline && additions, 'Usage: node tests/critical-coverage.cjs BASELINE_DIR ADDED_TESTS_DIR');

const files = Object.values(targets).flat();
const coverage = new Map(files.map(file => [file, { executable: new Set(), covered: new Set() }]));

function readSnapshots(directory) {
    const snapshots = fs.readdirSync(directory).filter(name => /^coverage-[0-9a-f]+\.json$/.test(name));
    assert(snapshots.length > 0, `No coverage snapshots in ${directory}`);
    for (const name of snapshots) {
        const snapshot = JSON.parse(fs.readFileSync(path.join(directory, name), 'utf8'));
        for (const [file, record] of coverage) {
            for (const [line, status] of Object.entries(snapshot[file] ?? {})) {
                if (status !== -2) record.executable.add(line);
                if (status > 0) record.covered.add(line);
            }
        }
    }
}

function summarize(group) {
    const lines = group.map(file => coverage.get(file));
    const executable = lines.reduce((sum, row) => sum + row.executable.size, 0);
    const covered = lines.reduce((sum, row) => sum + row.covered.size, 0);
    return { covered, executable, percent: 100 * covered / executable };
}

readSnapshots(baseline);
const previousCovered = new Map(files.map(file => [file, coverage.get(file).covered.size]));
readSnapshots(additions);

console.log('PHP executable-line coverage (baseline + added tests)');
for (const [name, group] of [...Object.entries(targets), ['Total', files]]) {
    for (const file of group) {
        assert(coverage.get(file).executable.size > 0, `No executable lines measured in ${file}`);
    }
    const after = summarize(group);
    const beforeCovered = group.reduce((sum, file) => sum + previousCovered.get(file), 0);
    const beforePercent = 100 * beforeCovered / after.executable;
    const delta = after.percent - beforePercent;
    console.log(`${name}: ${beforeCovered}/${after.executable} (${beforePercent.toFixed(2)}%) -> `
        + `${after.covered}/${after.executable} (${after.percent.toFixed(2)}%), +${delta.toFixed(2)} pp`);
    if (name === 'Total' && delta < 10) process.exitCode = 1;
}
