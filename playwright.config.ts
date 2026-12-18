import { defineConfig, devices } from '@playwright/test';

export default defineConfig({
  testDir: './tests/Browser',
  workers: 1,
  retries: 0,
  outputDir: 'test-results/browser',
  snapshotPathTemplate: 'tests/Browser/__screenshots__/{platform}/{projectName}/{testFilePath}/{arg}{ext}',
  use: {
    baseURL: 'http://127.0.0.1:31847',
    trace: 'retain-on-failure',
    screenshot: 'only-on-failure',
  },
  projects: [
    { name: 'smoke', testMatch: /smoke\.spec\.ts/, use: { ...devices['Desktop Chrome'] } },
    { name: 'visual', default: false, testMatch: /visual\.spec\.ts/, use: { ...devices['Desktop Chrome'] } },
    { name: 'audit', default: false, testMatch: /audit\.spec\.ts/, use: { ...devices['Desktop Chrome'] } },
  ],
  webServer: {
    command: 'node tests/Browser/serve.mjs',
    port: 31847,
    gracefulShutdown: { signal: 'SIGTERM', timeout: 5000 },
    reuseExistingServer: false,
    timeout: 120_000,
  },
});
