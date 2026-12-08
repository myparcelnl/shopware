import {defineConfig} from '@playwright/test';

// bin/smoke-test.sh --e2e starts the shop and the API mock, and sets SHOP_URL
// and MOCK_URL. The tests build on each other, so they run in one worker, in
// file order.
export default defineConfig({
  testDir: '.',
  outputDir: '../../test-results/e2e',
  fullyParallel: false,
  workers: 1,
  retries: 0,
  forbidOnly: Boolean(process.env.CI),
  timeout: 120_000,
  expect: {timeout: 15_000},
  reporter: process.env.CI ? [['github'], ['list']] : 'list',
  use: {
    baseURL: process.env.SHOP_URL ?? 'http://localhost:8100',
    browserName: 'chromium',
    ignoreHTTPSErrors: true,
    // The admin and the shop show English, so the tests look for English labels.
    locale: 'en-GB',
    trace: 'retain-on-failure',
    screenshot: 'only-on-failure',
  },
});
