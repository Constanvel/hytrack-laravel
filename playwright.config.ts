import { defineConfig, devices } from '@playwright/test';
import { resolve } from 'node:path';

const port = 8010;

// Satu database bersama yang direset sebelum setiap tes, jadi tes berjalan satu per satu.
export default defineConfig({
  testDir: './tests/e2e',
  // Berjalan dengan MySQL dan config tersendiri: playwright.operational.config.ts.
  testIgnore: 'operational.spec.ts',
  fullyParallel: false,
  workers: 1,
  retries: 0,
  timeout: 60000,
  reporter: [['list'], ['html', { open: 'never' }]],
  use: {
    baseURL: `http://127.0.0.1:${port}`,
    trace: 'retain-on-failure',
    screenshot: 'only-on-failure',
  },
  // PW_CHANNEL=chrome atau msedge memakai browser yang sudah terpasang, bukan yang diunduh.
  projects: [
    { name: 'chromium', use: { ...devices['Desktop Chrome'], channel: process.env.PW_CHANNEL } },
  ],
  webServer: {
    command: 'node tests/e2e/server.mjs',
    url: `http://127.0.0.1:${port}/masuk`,
    reuseExistingServer: false,
    timeout: 120000,
    env: {
      APP_ENV: 'local',
      APP_URL: `http://127.0.0.1:${port}`,
      DB_CONNECTION: 'sqlite',
      DB_DATABASE: resolve('database/e2e.sqlite'),
      E2E_PORT: String(port),
      CACHE_STORE: 'array',
      // Pendaftaran yang tertunda harus bertahan lebih dari satu request di server bawaan PHP.
      HYTRACK_SIGNUP_STORE: 'database',
      BCRYPT_ROUNDS: '4', // login cepat untuk akun tes hasil seeding
      HYTRACK_DEMO_CONTROLS: 'true',
    },
  },
});
