import { defineConfig, devices } from '@playwright/test';
import { browserOrigin, browserPort } from './tests/Browser/origin.ts';

const returnProject = 'navigation-return';
const args = process.argv.slice(2);
// The web server is shared by all selected projects. Opt in only to a standalone CLI run.
const seedNavigationReturn = args[0] === 'test' && (
  (args.length === 2 && args[1] === `--project=${returnProject}`)
  || (args.length === 3 && args[1] === '--project' && args[2] === returnProject)
);

const timezoneProject = 'timezone';
// The focused wrapper supplies only its reporter and this project selection.
const seedTimezone = args.length === 3 && args[0] === 'test'
  && args[1] === '--reporter=failures' && args[2] === `--project=${timezoneProject}`;

export default defineConfig({
  testDir: './tests/Browser',
  workers: 1,
  retries: 0,
  outputDir: 'test-results/browser',
  snapshotPathTemplate: 'tests/Browser/__screenshots__/{platform}/{projectName}/{testFilePath}/{arg}{ext}',
  use: {
    baseURL: browserOrigin,
    trace: 'retain-on-failure',
    screenshot: 'only-on-failure',
  },
  projects: [
    { name: 'smoke', testMatch: /smoke\.spec\.ts/, use: { ...devices['Desktop Chrome'] } },
    { name: 'visual', default: false, testMatch: /visual\.spec\.ts/, use: { ...devices['Desktop Chrome'] } },
    { name: 'audit', default: false, testMatch: /audit\.spec\.ts/, use: { ...devices['Desktop Chrome'] } },
    {
      name: timezoneProject,
      default: false,
      testMatch: seedTimezone ? '**/timezone.spec.ts' : [],
      use: { ...devices['Desktop Chrome'], timezoneId: 'Asia/Tokyo' },
    },
    {
      name: returnProject,
      default: false,
      // Keep the project ID stable when a worker reloads config and runs the file already selected by the runner.
      testMatch: seedNavigationReturn ? '**/navigation-return.spec.ts' : [],
      use: { ...devices['Desktop Chrome'] },
    },
  ],
  webServer: {
    command: 'node tests/Browser/serve.mjs',
    env: {
      PW_NAVIGATION_RETURN_FIXTURE: seedNavigationReturn ? '1' : '0',
      PW_TIMEZONE_FIXTURE: seedTimezone ? '1' : '0',
    },
    port: browserPort,
    gracefulShutdown: { signal: 'SIGTERM', timeout: 5000 },
    reuseExistingServer: false,
    timeout: 120_000,
  },
});
