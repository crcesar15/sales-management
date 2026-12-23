import { spawn, spawnSync } from 'node:child_process';
import { copyFileSync, existsSync, mkdirSync, mkdtempSync, rmSync, symlinkSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import path from 'node:path';
import { randomBytes } from 'node:crypto';
import { browserHost, browserOrigin } from './origin.ts';

const root = process.cwd();
if (existsSync(path.join(root, 'public/hot')) || !existsSync(path.join(root, 'public/build/manifest.json'))) {
  throw new Error('Stop Vite and run npm run build before browser tests.');
}
const sandbox = mkdtempSync(path.join(tmpdir(), 'sales-browser-'));
let child;
try {
  for (const dir of ['bootstrap/cache', 'public', 'storage/framework/views', 'storage/framework/sessions', 'storage/framework/cache/data', 'storage/logs']) {
    mkdirSync(path.join(sandbox, dir), { recursive: true });
  }
  for (const dir of ['app', 'config', 'database', 'resources', 'routes', 'vendor']) {
    symlinkSync(path.join(root, dir), path.join(sandbox, dir), 'dir');
  }
  symlinkSync(path.join(root, 'public/build'), path.join(sandbox, 'public/build'), 'dir');
  for (const file of ['composer.json', 'bootstrap/app.php', 'public/index.php']) {
    copyFileSync(path.join(root, file), path.join(sandbox, file));
  }
  const database = path.join(sandbox, 'browser.sqlite');
  writeFileSync(database, '', { flag: 'wx' });
  const env = {
    PATH: process.env.PATH,
    HOME: sandbox,
    APP_BASE_PATH: sandbox,
    APP_ENV: 'testing',
    APP_KEY: `base64:${randomBytes(32).toString('base64')}`,
    APP_URL: browserOrigin,
    DB_CONNECTION: 'sqlite',
    DB_DATABASE: database,
    CACHE_DRIVER: 'array',
    CACHE_STORE: 'array',
    SESSION_DRIVER: 'file',
    LOG_CHANNEL: 'stderr',
    VIEW_COMPILED_PATH: path.join(sandbox, 'storage/framework/views'),
    MAIL_MAILER: 'array',
    QUEUE_CONNECTION: 'sync',
  };
  const setupEnv = { ...env };
  for (const flag of ['PW_NAVIGATION_RETURN_FIXTURE', 'PW_TIMEZONE_FIXTURE']) {
    if (process.env[flag] === '1') setupEnv[flag] = '1';
  }
  const setup = spawnSync('php', [path.join(root, 'tests/Browser/setup.php')], { cwd: sandbox, env: setupEnv, stdio: 'inherit' });
  if (setup.status !== 0) throw new Error(`Browser setup failed: ${setup.error ?? setup.status}`);
  // Own the server process directly so stopping the launcher cannot orphan an Artisan child.
  const router = path.join(root, 'vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php');
  child = spawn('php', ['-S', browserHost, router], { cwd: path.join(sandbox, 'public'), env, stdio: 'inherit' });
  for (const signal of ['SIGINT', 'SIGTERM']) process.on(signal, () => child.kill(signal));
  const exit = await new Promise((resolve, reject) => {
    child.on('error', reject);
    child.on('exit', (code, signal) => resolve(signal ? 1 : code));
  });
  process.exitCode = exit;
} finally {
  rmSync(sandbox, { recursive: true, force: true });
}
