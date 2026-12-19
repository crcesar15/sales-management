'use strict';

// Readiness lifecycle only: no migrations, fixtures or protected dispatch.
const fs = require('node:fs');
const path = require('node:path');
const crypto = require('node:crypto');
const net = require('node:net');
const http = require('node:http');
const { spawn } = require('node:child_process');

function regularFile(file) {
    const stat = fs.lstatSync(file);
    return stat.isFile() && !stat.isSymbolicLink() && stat.nlink === 1 && fs.realpathSync(file) === file;
}

function reservePort() {
    return new Promise((resolve, reject) => {
        const socket = net.createServer();
        socket.once('error', reject);
        socket.listen(0, '127.0.0.1', () => {
            const port = socket.address().port;
            socket.close((error) => error ? reject(error) : resolve(port));
        });
    });
}

function requestReadiness(port, challenge) {
    return new Promise((resolve, reject) => {
        const request = http.get({
            hostname: '127.0.0.1', port, path: '/__auth01_readiness',
            headers: { 'X-Auth01-Challenge': challenge },
            agent: false, timeout: 1000,
        }, (response) => {
            response.resume();
            response.once('end', () => resolve(response.statusCode === 204));
            response.once('error', reject);
        });
        request.once('timeout', () => request.destroy(new Error('timeout')));
        request.once('error', reject);
    });
}

function waitForOwnedServer(child) {
    return new Promise((resolve, reject) => {
        let output = '';
        const timer = setTimeout(() => finish(new Error('Server start timeout.')), 5000);
        function finish(error) {
            clearTimeout(timer);
            child.stderr.removeListener('data', onData);
            child.removeListener('exit', onExit);
            child.removeListener('error', onError);
            error ? reject(error) : resolve();
        }
        function onData(chunk) {
            output += chunk.toString();
            if (output.length > 8192) return finish(new Error('Unexpected server output.'));
            if (/Development Server .* started/.test(output)) finish();
        }
        function onExit() { finish(new Error('Server exited before binding.')); }
        function onError() { finish(new Error('Server could not start.')); }
        child.stderr.on('data', onData);
        child.once('exit', onExit);
        child.once('error', onError);
    });
}

function provisionFixtures(root, env, signal) {
    return new Promise((resolve, reject) => {
        const child = spawn('/usr/bin/php', [path.join(root, 'tests/Support/auth01-verified-router.php'), '--provision'], {
            cwd: root, env, stdio: ['ignore', 'ignore', 'ignore', 'pipe'], signal,
        });
        const timer = setTimeout(() => child.kill('SIGKILL'), 120000);
        const chunks = [];
        let size = 0;
        child.stdio[3].on('data', (chunk) => {
            size += chunk.length;
            if (size > 8192) child.kill('SIGKILL');
            else chunks.push(chunk);
        });
        child.once('error', () => {
            clearTimeout(timer);
            reject(new Error('Fixture provisioning unavailable.'));
        });
        child.once('close', (code) => {
            clearTimeout(timer);
            if (code !== 0 || size === 0 || size > 8192) return reject(new Error('Fixture provisioning unavailable.'));
            try {
                const fixtures = JSON.parse(Buffer.concat(chunks).toString('utf8'));
                for (const alias of ['affected', 'unchanged']) {
                    const account = fixtures[alias];
                    if (!account || !Number.isInteger(account.id) || typeof account.username !== 'string' ||
                        typeof account.password !== 'string') throw new Error();
                }
                if (fixtures.affected.id === fixtures.unchanged.id ||
                    fixtures.affected.username === fixtures.unchanged.username) throw new Error();
                resolve(fixtures);
            } catch {
                reject(new Error('Fixture provisioning unavailable.'));
            }
        });
    });
}

function accountStates(root, env, signal, operation) {
    const commands = Object.freeze({
        observe: '--observe-accounts',
        inactive: '--prepare-inactive-account',
        archived: '--prepare-archived-account',
        replacement: '--prepare-account-replacement',
        effects: '--observe-effects',
    });
    if (!Object.hasOwn(commands, operation)) throw new Error('Account fixture operation unavailable.');
    return new Promise((resolve, reject) => {
        const child = spawn('/usr/bin/php', [path.join(root, 'tests/Support/auth01-verified-router.php'), commands[operation]], {
            cwd: root, env, stdio: ['ignore', 'ignore', 'ignore', 'pipe'], signal,
        });
        const timer = setTimeout(() => child.kill('SIGKILL'), 30000);
        const chunks = [];
        let size = 0;
        child.stdio[3].on('data', (chunk) => {
            size += chunk.length;
            if (size > 1024) child.kill('SIGKILL');
            else chunks.push(chunk);
        });
        child.once('error', () => {
            clearTimeout(timer);
            reject(new Error('Account observation unavailable.'));
        });
        child.once('close', (code) => {
            clearTimeout(timer);
            if (code !== 0 || size === 0 || size > 1024 || signal.aborted) {
                return reject(new Error('Account observation unavailable.'));
            }
            try {
                const states = JSON.parse(Buffer.concat(chunks).toString('utf8'));
                if (operation === 'effects') {
                    const expected = [
                        'assigned_cashier', 'history_digest', 'history_present',
                        'preferences_digest', 'shift_digest', 'shift_open',
                    ];
                    if (!states || Array.isArray(states) || typeof states !== 'object' ||
                        Object.keys(states).sort().join(',') !== expected.join(',')) throw new Error();
                    for (const key of ['assigned_cashier', 'history_present', 'shift_open']) {
                        if (typeof states[key] !== 'boolean') throw new Error();
                    }
                    for (const key of ['history_digest', 'preferences_digest', 'shift_digest']) {
                        if (typeof states[key] !== 'string' || !/^[a-f0-9]{64}$/.test(states[key])) throw new Error();
                    }
                    return resolve(states);
                }
                if (operation === 'replacement') {
                    const expected = [
                        'current_credential_stored', 'generation_changed',
                        'other_credential_unchanged', 'other_generation_unchanged',
                    ];
                    if (!states || Array.isArray(states) || typeof states !== 'object' ||
                        Object.keys(states).sort().join(',') !== expected.join(',') ||
                        expected.some((key) => states[key] !== true)) throw new Error();
                    return resolve(states);
                }
                if (!states || Array.isArray(states) || typeof states !== 'object' ||
                    Object.keys(states).sort().join(',') !== 'affected,unchanged') throw new Error();
                for (const alias of ['affected', 'unchanged']) {
                    const state = states[alias];
                    if (!state || Array.isArray(state) || typeof state !== 'object' ||
                        Object.keys(state).sort().join(',') !== 'active,archived' ||
                        typeof state.active !== 'boolean' || typeof state.archived !== 'boolean') throw new Error();
                    if (state.active && state.archived) throw new Error();
                }
                if (!states.unchanged.active || states.unchanged.archived) throw new Error();
                if (operation === 'inactive' && (states.affected.active || states.affected.archived)) throw new Error();
                if (operation === 'archived' && (states.affected.active || !states.affected.archived)) throw new Error();
                resolve(states);
            } catch {
                reject(new Error('Account observation unavailable.'));
            }
        });
    });
}

function copyBuiltAssets(root, scratch) {
    const source = path.join(root, 'public/build');
    const build = path.join(scratch, 'public/build');
    if (fs.existsSync(path.join(root, 'public/hot')) || !fs.existsSync(path.join(source, 'manifest.json'))) {
        throw new Error('Stop Vite and run npm run build before browser tests.');
    }

    function copy(directory, destination) {
        const stat = fs.lstatSync(directory);
        if (!stat.isDirectory() || stat.isSymbolicLink() || fs.realpathSync(directory) !== directory) {
            throw new Error('Private assets unavailable.');
        }
        fs.mkdirSync(destination, { mode: 0o700 });
        for (const name of fs.readdirSync(directory)) {
            const file = path.join(directory, name);
            const target = path.join(destination, name);
            if (fs.lstatSync(file).isDirectory()) copy(file, target);
            else {
                if (!regularFile(file)) throw new Error('Private assets unavailable.');
                fs.copyFileSync(file, target, fs.constants.COPYFILE_EXCL);
            }
        }
    }
    copy(source, build);
    const manifestPath = path.join(build, 'manifest.json');
    if (!regularFile(manifestPath)) throw new Error('Private assets unavailable.');
    const manifest = JSON.parse(fs.readFileSync(manifestPath, 'utf8'));
    for (const entry of ['resources/js/login/index.js', 'resources/js/app.ts', 'resources/sass/app.scss', 'resources/css/app.css']) {
        const file = manifest[entry]?.file;
        if (typeof file !== 'string' || !/^assets\/[A-Za-z0-9._/-]+$/.test(file) ||
            file.includes('..') || !regularFile(path.join(build, file))) throw new Error('Private assets unavailable.');
    }
}

async function withIsolatedBrowserContexts(origin, challenge, signal, callback) {
    if (typeof callback !== 'function' || signal.aborted) throw new Error('Browser lease unavailable.');
    const { chromium } = require('@playwright/test');
    const allowed = new Set(['GET /login', 'POST /login', 'GET /home', 'GET /api/user', 'POST /logout']);
    let browser;
    const cancel = () => { if (browser) void browser.close().catch(() => {}); };
    signal.addEventListener('abort', cancel, { once: true });
    try {
        try {
            browser = await chromium.launch();
        } catch {
            throw new Error('Required Playwright Chromium is unavailable or could not start.');
        }
        if (signal.aborted) throw new Error('Browser lease unavailable.');
        const contexts = [];
        for (const alias of ['affected', 'unchanged']) {
            const context = await browser.newContext({ serviceWorkers: 'block', acceptDownloads: false });
            await context.route('**/*', async (route) => {
                try {
                    if (signal.aborted) return await route.abort();
                    const request = route.request();
                    const url = new URL(request.url());
                    const asset = request.method() === 'GET' &&
                        /^\/build\/assets\/[A-Za-z0-9._/-]+\.(js|css|woff2?|ttf|png|jpe?g|webp|gif|svg)$/.test(url.pathname) &&
                        !url.pathname.includes('..');
                    if (url.origin !== origin || url.username || url.password || url.search || url.hash ||
                        (!asset && !allowed.has(`${request.method()} ${url.pathname}`))) return await route.abort();
                    const headers = { ...request.headers(), 'x-auth01-challenge': challenge };
                    // Never let the injected header follow a redirect: each hop
                    // must pass this exact-origin and method/path check again.
                    const response = await route.fetch({ headers, maxRedirects: 0, maxRetries: 0 });
                    await route.fulfill({ response });
                } catch {
                    await route.abort().catch(() => {});
                }
            });
            contexts.push(Object.freeze({ alias, context }));
        }
        if (signal.aborted) throw new Error('Browser lease unavailable.');
        return await callback(Object.freeze(contexts));
    } finally {
        signal.removeEventListener('abort', cancel);
        if (browser) await browser.close().catch(() => {});
    }
}

async function runVerifiedServer(callback, mode) {
    if (typeof callback !== 'function' || typeof process.getuid !== 'function') throw new Error('Unsupported invocation.');
    const provision = mode !== 'readiness';
    const rememberedControl = mode === 'remembered-control';
    const root = path.resolve(__dirname, '../..');
    for (const name of ['app/Http/Middleware/EnsureAccountAccess.php', 'app/Services/AccountAccessService.php']) {
        const file = path.join(root, name);
        if (!fs.existsSync(file) || !regularFile(file)) {
            throw Object.assign(new Error('Missing or unsafe AUTH-01 source prerequisite.'), { code: 'AUTH01_SOURCE_NOT_READY' });
        }
    }
    let base = '/tmp/opencode';
    let preferredSafe = false;
    try {
        const baseStat = fs.lstatSync(base);
        preferredSafe = baseStat.isDirectory() && !baseStat.isSymbolicLink() && fs.realpathSync(base) === base &&
            baseStat.uid === process.getuid() && (baseStat.mode & 0o022) === 0;
    } catch { /* The preferred parent is unavailable. */ }
    if (!preferredSafe) {
        base = '/tmp';
        const baseStat = fs.lstatSync(base);
        if (process.platform !== 'linux' || !baseStat.isDirectory() || baseStat.isSymbolicLink() ||
            fs.realpathSync(base) !== base || baseStat.uid !== 0 ||
            (baseStat.mode & 0o7777) !== 0o1777) throw new Error('Unsafe scratch parent.');
    }

    const scratch = fs.mkdtempSync(path.join(base, 'auth01-browser-'));
    let child;
    let fd;
    let interrupted = false;
    const lifecycle = new AbortController();
    const interrupt = () => {
        interrupted = true;
        lifecycle.abort();
        if (child && child.pid && child.exitCode === null && child.signalCode === null) child.kill('SIGKILL');
    };
    process.once('SIGINT', interrupt);
    process.once('SIGTERM', interrupt);
    try {
        const scratchStat = fs.lstatSync(scratch);
        if (!/^auth01-browser-[A-Za-z0-9]{6}$/.test(path.basename(scratch)) ||
            path.dirname(scratch) !== base || !scratchStat.isDirectory() || scratchStat.isSymbolicLink() ||
            scratchStat.uid !== process.getuid() ||
            (scratchStat.mode & 0o7777) !== 0o700 || fs.realpathSync(scratch) !== scratch) throw new Error('Unsafe scratch.');
        for (const directory of ['environment', 'public', 'storage', 'storage/framework', 'storage/framework/sessions',
            'storage/framework/views', 'storage/logs']) {
            fs.mkdirSync(path.join(scratch, directory), { mode: 0o700 });
        }
        if (provision) copyBuiltAssets(root, scratch);
        const database = path.join(scratch, 'isolated.sqlite');
        fd = fs.openSync(database, 'wx', 0o600);
        const opened = fs.fstatSync(fd);
        const named = fs.lstatSync(database);
        if (!opened.isFile() || opened.size !== 0 || opened.nlink !== 1 || named.isSymbolicLink() ||
            named.dev !== opened.dev || named.ino !== opened.ino || fs.realpathSync(database) !== database) throw new Error('Unsafe database.');
        const port = await reservePort();
        const challenge = crypto.randomBytes(32).toString('hex');
        const env = {
            PATH: '/usr/bin:/bin', LANG: 'C', APP_ENV: 'testing', APP_DEBUG: 'false',
            APP_URL: `http://127.0.0.1:${port}`, APP_KEY: `base64:${crypto.randomBytes(32).toString('base64')}`,
            APP_CONFIG_CACHE: path.join(scratch, 'absent-config.php'),
            LARAVEL_STORAGE_PATH: path.join(scratch, 'storage'),
            DB_CONNECTION: 'sqlite', DB_DATABASE: database, DATABASE_URL: '',
            SESSION_DRIVER: 'file', CACHE_DRIVER: 'array', MAIL_MAILER: 'array', QUEUE_CONNECTION: 'sync',
            ...(rememberedControl ? { SESSION_LIFETIME: '1' } : {}),
            AUTH01_SCRATCH: scratch, AUTH01_DB_DEV: String(opened.dev), AUTH01_DB_INO: String(opened.ino),
            AUTH01_CHALLENGE: challenge,
        };
        if (interrupted) throw new Error('Verified server interrupted.');
        child = spawn('/usr/bin/php', ['-S', `127.0.0.1:${port}`, '-t', path.join(scratch, 'public'),
            path.join(root, 'tests/Support/auth01-verified-router.php')], {
            cwd: root, env, stdio: ['ignore', 'ignore', 'pipe'],
        });
        let exited = false;
        child.once('exit', () => { exited = true; });
        child.once('error', () => { exited = true; });
        await waitForOwnedServer(child);
        let ready = false;
        for (let attempt = 0; attempt < 30 && !exited && !ready; attempt++) {
            try { ready = await requestReadiness(port, challenge); } catch { /* Server may still be starting. */ }
            if (!ready) await new Promise((resolve) => setTimeout(resolve, 100));
        }
        if (!ready || exited || interrupted) throw new Error('Readiness not verified.');
        // Readiness is config-only. Do not hand off a database that was replaced
        // or acquired schema/data during bootstrap.
        const after = fs.fstatSync(fd);
        const current = fs.lstatSync(database);
        if (!after.isFile() || after.size !== 0 || after.nlink !== 1 ||
            current.isSymbolicLink() || !current.isFile() || current.nlink !== 1 ||
            current.dev !== opened.dev || current.ino !== opened.ino ||
            after.dev !== opened.dev || after.ino !== opened.ino ||
            fs.realpathSync(database) !== database) {
            throw new Error('Fresh database changed during readiness.');
        }
        let fixtures;
        if (provision) {
            fixtures = await provisionFixtures(root, env, lifecycle.signal);
            if (exited || interrupted) throw new Error('Verified server exited during provisioning.');
            const provisioned = fs.fstatSync(fd);
            const current = fs.lstatSync(database);
            if (!provisioned.isFile() || provisioned.nlink !== 1 || current.isSymbolicLink() ||
                !current.isFile() || current.nlink !== 1 || current.dev !== opened.dev ||
                current.ino !== opened.ino || provisioned.dev !== opened.dev || provisioned.ino !== opened.ino ||
                fs.realpathSync(database) !== database) throw new Error('Provisioned database changed.');
        }
        const leaseTimeout = setTimeout(() => lifecycle.abort(), rememberedControl ? 240000 : 120000);
        try {
            const accountAction = async (operation) => {
                const verifyTarget = () => {
                    if (lifecycle.signal.aborted || exited || interrupted) throw new Error('Account fixture operation unavailable.');
                    const held = fs.fstatSync(fd);
                    const current = fs.lstatSync(database);
                    if (!held.isFile() || held.nlink !== 1 || current.isSymbolicLink() ||
                        !current.isFile() || current.nlink !== 1 ||
                        held.dev !== opened.dev || held.ino !== opened.ino ||
                        current.dev !== opened.dev || current.ino !== opened.ino ||
                        fs.realpathSync(database) !== database) throw new Error('Account fixture operation unavailable.');
                };
                verifyTarget();
                const states = await accountStates(root, env, lifecycle.signal, operation);
                verifyTarget();
                return states;
            };
            const effectsBaseline = provision ? await accountAction('effects') : null;
            if (provision && (!effectsBaseline.shift_open || !effectsBaseline.assigned_cashier || !effectsBaseline.history_present)) {
                throw new Error('Open shift fixture unavailable.');
            }
            const serverFailure = new Promise((resolve, reject) => {
                child.once('exit', () => reject(new Error('Verified server exited.')));
                child.once('error', () => reject(new Error('Verified server failed.')));
                lifecycle.signal.addEventListener('abort', () => reject(new Error('Verified server interrupted.')), { once: true });
            });
            return await Promise.race([
                Promise.resolve().then(() => callback(Object.freeze({
                    origin: `http://127.0.0.1:${port}`,
                    signal: lifecycle.signal,
                    ...(provision ? {
                        fixtures,
                        observeAccounts: () => accountAction('observe'),
                        prepareInactiveAffected: () => accountAction('inactive'),
                        prepareArchivedAffected: () => accountAction('archived'),
                        prepareReplacementAffected: () => accountAction('replacement'),
                        observeEffects: async () => {
                            const current = await accountAction('effects');
                            return {
                                shift_open: current.shift_open,
                                assigned_cashier: current.assigned_cashier,
                                shift_unchanged: current.shift_digest === effectsBaseline.shift_digest,
                                history_present: current.history_present,
                                history_unchanged: current.history_digest === effectsBaseline.history_digest,
                                preferences_unchanged: current.preferences_digest === effectsBaseline.preferences_digest,
                            };
                        },
                        withBrowserContexts: (callback) => withIsolatedBrowserContexts(
                            `http://127.0.0.1:${port}`, challenge, lifecycle.signal, callback,
                        ),
                    } : {}),
                }))),
                serverFailure,
            ]);
        } finally {
            clearTimeout(leaseTimeout);
        }
    } finally {
        lifecycle.abort();
        if (child && child.pid && child.exitCode === null && child.signalCode === null) {
            child.kill('SIGKILL');
            await new Promise((resolve) => child.once('exit', resolve));
        }
        if (fd !== undefined) fs.closeSync(fd);
        fs.rmSync(scratch, { recursive: true, force: true });
        process.removeListener('SIGINT', interrupt);
        process.removeListener('SIGTERM', interrupt);
    }
}

function withVerifiedServer(callback) {
    return runVerifiedServer(callback, 'readiness');
}

function withProvisionedServer(callback) {
    return runVerifiedServer(callback, 'provisioned');
}

function withRememberedPositiveControl(callback) {
    return runVerifiedServer(callback, 'remembered-control');
}

module.exports = { withVerifiedServer, withProvisionedServer, withRememberedPositiveControl };

if (require.main === module) {
    if (process.argv.length !== 2) {
        process.stderr.write('Unsupported invocation.\n');
        process.exitCode = 1;
    } else {
        withVerifiedServer(async () => {
            process.stdout.write('AUTH-01 readiness inspection passed; protected dispatch remains disabled.\n');
        }).catch((error) => {
            if (error?.code === 'AUTH01_SOURCE_NOT_READY') {
                process.stderr.write('AUTH-01 source prerequisites are missing or unsafe. Verify EnsureAccountAccess.php and AccountAccessService.php.\n');
            }
            process.stderr.write('AUTH-01 readiness unavailable; no protected request was dispatched.\n');
            process.exitCode = 1;
        });
    }
}
