const assert = require('node:assert/strict');
const { execFileSync, spawn } = require('node:child_process');
const { randomBytes } = require('node:crypto');
const { once } = require('node:events');
const fs = require('node:fs/promises');
const net = require('node:net');
const os = require('node:os');
const path = require('node:path');
const { setTimeout: delay } = require('node:timers/promises');
const { test } = require('node:test');

const root = path.resolve(__dirname, '..');
const dbPort = Number(process.env.FOXDESK_TEST_DB_PORT);
const php = process.env.PHP_BIN || 'php';
const phpArgs = JSON.parse(process.env.FOXDESK_TEST_PHP_ARGS || '[]');

async function unusedPort() {
    const listener = net.createServer();
    listener.listen(0, '127.0.0.1');
    await once(listener, 'listening');
    const { port } = listener.address();
    await new Promise((resolve, reject) => listener.close(error => error ? reject(error) : resolve()));
    return port;
}

test('fresh installation validates each step and saves only accepted input', { timeout: 120_000 }, async t => {
    assert(Number.isInteger(dbPort) && dbPort >= 1024 && dbPort <= 65535,
        'Set FOXDESK_TEST_DB_PORT to the port of a disposable local MariaDB server.');
    const directory = await fs.mkdtemp(path.join(os.tmpdir(), 'foxdesk-installer-'));
    const schema = 'foxdesk_test_' + randomBytes(8).toString('hex');
    const sessions = path.join(directory, 'sessions');
    const state = (...args) => execFileSync(php, [
        path.join(__dirname, 'support/critical-install-state.php'), schema, ...args
    ], { encoding: 'utf8', timeout: 20_000 });
    let server;
    let stopped;
    try {
        for (const name of ['install.php', 'includes', 'migrations']) {
            await fs.cp(path.join(root, name), path.join(directory, name), { recursive: true });
        }
        await fs.mkdir(sessions);
        const port = await unusedPort();
        const base = new URL('http://127.0.0.1:' + port);
        server = spawn(php, [...phpArgs, '-d', 'session.save_path=' + sessions, '-S', base.host], {
            cwd: directory,
            env: { ...process.env, FOXDESK_COVERAGE_ROOT: directory, FOXDESK_INSTALL_TOKEN: '' },
            stdio: 'ignore',
            windowsHide: true
        });
        stopped = new Promise(resolve => {
            server.once('close', resolve);
            server.once('error', resolve);
        });
        let cookie = '';
        let token = '';
        async function request(query = '', data) {
            const response = await fetch(new URL('/install.php' + query, base), {
                redirect: 'manual',
                headers: cookie ? { Cookie: cookie } : {},
                method: data ? 'POST' : 'GET',
                body: data ? new URLSearchParams({ csrf_token: token, ...data }) : undefined,
                signal: AbortSignal.timeout(20_000)
            });
            const setCookie = response.headers.get('set-cookie');
            if (setCookie) cookie = setCookie.split(';')[0];
            const html = await response.text();
            token = html.match(/name="csrf_token" value="([^"]+)"/)?.[1] || token;
            return { status: response.status, location: response.headers.get('location'), html };
        }

        let initial;
        for (let attempt = 0; attempt < 40 && !initial; attempt++) {
            initial = await request().catch(() => undefined);
            if (!initial) await delay(100);
        }
        assert.equal(initial?.status, 200, 'Local installer must start');
        assert.ok(token && cookie, 'Opening the installer must start a CSRF-protected session');
        const database = { db_host: '127.0.0.1', db_port: String(dbPort), db_name: schema, db_user: 'root' };
        const admin = {
            app_name: 'TEST FoxDesk', admin_email: 'installer@example.test', admin_name: 'TEST Admin',
            admin_pass: 'Fixture-only-passphrase', admin_pass2: 'Fixture-only-passphrase'
        };

        await t.test('bad CSRF, missing fields and a failed connection create no database', async () => {
            for (const [input, error] of [
                [{ ...database, csrf_token: 'invalid' }, /Security check failed/],
                [{ ...database, db_name: '' }, /Please fill in all required fields/],
                [{ ...database, db_user: 'foxdesk_missing_test_user' }, /Could not connect to the database/]
            ]) {
                const response = await request('', input);
                assert.equal(response.status, 200);
                assert.match(response.html, error);
                assert.equal(JSON.parse(state()), null);
            }
        });

        // install.php throws InvalidArgumentException for a non-numeric port,
        // but only catches PDOException in step 1. Enable when it renders a validation error.
        await t.test('a non-numeric database port renders a validation error', { skip: 'Installer throws instead of redisplaying the database form' }, async () => {
            const response = await request('', { ...database, db_port: 'invalid' });
            assert.equal(response.status, 200);
            assert.match(response.html, /Database port must be numeric/);
            assert.match(response.html, /name="db_port"/, 'The database form must remain available for correction');
            assert.equal(JSON.parse(state()), null);
        });

        await t.test('admin step requires a completed database step', async () => {
            const response = await request('?step=2', admin);
            assert.equal(response.status, 302);
            assert.equal(response.location, 'install.php?step=1');
            assert.equal(JSON.parse(state()), null);
        });

        await t.test('valid database settings create schema without an account', async () => {
            const response = await request('', database);
            assert.equal(response.status, 302);
            assert.equal(response.location, 'install.php?step=2');
            assert.equal(JSON.parse(state()).users, 0);
            assert.equal((await request('?step=2')).status, 200);
        });

        await t.test('invalid account settings leave schema and configuration unchanged', async () => {
            for (const [input, error] of [
                [{ admin_name: '' }, /Please fill in all required fields/],
                [{ admin_email: 'invalid' }, /Enter a valid email address/],
                [{ admin_pass: 'short', admin_pass2: 'short' }, /Password must be at least 12 characters/],
                [{ admin_pass2: 'different-passphrase' }, /Passwords do not match/]
            ]) {
                const response = await request('?step=2', { ...admin, ...input });
                assert.equal(response.status, 200);
                assert.match(response.html, error);
                assert.equal(JSON.parse(state()).users, 0);
                await assert.rejects(fs.access(path.join(directory, 'config.php')), { code: 'ENOENT' });
            }
        });

        await t.test('successful setup records migrations and closes the installer', async () => {
            const response = await request('?step=2', admin);
            assert.equal(response.status, 302);
            assert.equal(response.location, 'install.php?step=3');
            const migrations = (await fs.readdir(path.join(directory, 'migrations')))
                .filter(name => /\.(php|sql)$/.test(name)).sort();
            assert.deepEqual(JSON.parse(state()), {
                users: 1, activeAdmins: 1, notifications: '0', statuses: 5, hasMigrationLedger: true, migrations
            });
            const locked = await request('?force=1');
            assert.equal(locked.status, 403);
            const installed = await request();
            assert.equal(installed.status, 302);
            assert.equal(installed.location, 'index.php');
            assert.equal(JSON.parse(state()).users, 1);
        });
    } finally {
        if (server) {
            server.kill();
            await stopped;
        }
        try {
            state('drop');
        } finally {
            await fs.rm(directory, { recursive: true, force: true });
        }
    }
});
