import { defineConfig } from '@playwright/test';

/**
 * The recorded acceptance run. One worker, in file order: the scenarios share one throwaway database, so they run
 * one after the other and each owns its accounts and its data. Videos are recorded per actor by lib/scenario.ts
 * (a scenario with two people records two videos), so the built-in video and trace stay off: a trace would keep
 * what was typed into the sign-in form.
 */
export default defineConfig({
  testDir: './scenarios',
  outputDir: './test-results',
  globalSetup: './lib/global-setup.ts',
  fullyParallel: false,
  workers: 1,
  // At most one retry; the reporter prints every retried scenario so a flaky one is never hidden.
  retries: 1,
  timeout: 240_000,
  expect: { timeout: 15_000 },
  reporter: [['list'], ['./reporters/evidence-reporter.ts']],
  use: {
    browserName: 'chromium',
    // The runner's Google Chrome, as the parity gate does: no browser download.
    channel: 'chrome',
    actionTimeout: 15_000,
    navigationTimeout: 45_000,
    trace: 'off',
    video: 'off',
    screenshot: 'off',
  },
});
