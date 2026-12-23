import { randomBytes } from 'node:crypto'
import { mkdirSync } from 'node:fs'
import { tmpdir } from 'node:os'
import { join } from 'node:path'
import { fileURLToPath } from 'node:url'
import { defineConfig, devices } from '@playwright/test'

/**
 * Browser tests of whole customer and staff journeys against the real backend
 * (docs/testing.md, "Browser tests"). Starts three servers of its own on
 * separate ports, so a running development setup is not touched:
 *   - a stand-in for Paystack's API (e2e/support/paystack-stub.mjs), port 4010
 *   - the Laravel backend on the `utp_e2e` database, port 8010
 *   - the Vite website, port 5174, proxying /api to that backend
 * Passwords and the test secret key are generated for each run.
 */
const backendDir = fileURLToPath(new URL('../backend', import.meta.url))
if (!process.env.E2E_RUN_ID) {
  // Set once in the main process; test workers inherit these values.
  process.env.E2E_RUN_ID = randomBytes(4).toString('hex')
  process.env.E2E_OWNER_EMAIL = 'owner@e2e-travel.test'
  process.env.E2E_OWNER_PASSWORD = `E2e-${randomBytes(9).toString('hex')}`
  process.env.E2E_PAYSTACK_SECRET = ['sk', 'test', randomBytes(20).toString('hex')].join('_')
  process.env.E2E_STORAGE = join(tmpdir(), `utp-e2e-${process.env.E2E_RUN_ID}`)
  process.env.E2E_APP_KEY = `base64:${randomBytes(32).toString('base64')}`
}
const storage = process.env.E2E_STORAGE!
for (const dir of ['app/public', 'framework/cache/data', 'framework/sessions', 'framework/views', 'logs']) {
  mkdirSync(join(storage, dir), { recursive: true })
}

export const E2E = {
  site: 'http://e2e-travel.localhost:5174',
  backend: 'http://127.0.0.1:8010',
  stub: 'http://127.0.0.1:4010',
  database: process.env.E2E_DB_DATABASE ?? 'utp_e2e',
}

/** The backend's settings for this run. They override backend/.env, which only fills the gaps (DB user and password locally). */
export const backendEnv: Record<string, string> = {
  APP_ENV: 'local',
  APP_KEY: process.env.E2E_APP_KEY!,
  APP_DEBUG: 'false',
  APP_URL: E2E.backend,
  FRONTEND_URL: 'http://localhost:5174',
  PLATFORM_BASE_DOMAIN: 'localhost',
  PLATFORM_CENTRAL_DOMAINS: 'localhost,127.0.0.1',
  SANCTUM_STATEFUL_DOMAINS: 'localhost:5174',
  SESSION_DRIVER: 'file',
  CACHE_STORE: 'file',
  QUEUE_CONNECTION: 'sync',
  MAIL_MAILER: 'log',
  LOG_CHANNEL: 'single',
  LOG_LEVEL: 'debug',
  LARAVEL_STORAGE_PATH: storage,
  DB_CONNECTION: 'mysql',
  DB_DATABASE: E2E.database,
  PAYSTACK_BASE_URL: E2E.stub,
  SENTRY_LARAVEL_DSN: '',
  PHP_CLI_SERVER_WORKERS: '4',
  E2E_OWNER_EMAIL: process.env.E2E_OWNER_EMAIL!,
  E2E_OWNER_PASSWORD: process.env.E2E_OWNER_PASSWORD!,
  E2E_PAYSTACK_SECRET: process.env.E2E_PAYSTACK_SECRET!,
}
for (const key of ['DB_HOST', 'DB_PORT', 'DB_USERNAME', 'DB_PASSWORD'] as const) {
  if (process.env[key]) backendEnv[key] = process.env[key]!
}

export default defineConfig({
  testDir: './e2e',
  globalSetup: './e2e/support/global-setup.ts',
  globalTeardown: './e2e/support/global-teardown.ts',
  // One agency and one database: journeys run one after another.
  workers: 1,
  fullyParallel: false,
  timeout: 60_000,
  expect: { timeout: 10_000 },
  retries: process.env.CI ? 1 : 0,
  reporter: process.env.CI ? [['list'], ['html', { open: 'never' }]] : 'list',
  use: {
    baseURL: E2E.site,
    trace: 'retain-on-failure',
    screenshot: 'only-on-failure',
    ...devices['Desktop Chrome'],
    ...(process.env.PW_CHROMIUM_PATH ? { launchOptions: { executablePath: process.env.PW_CHROMIUM_PATH } } : {}),
  },
  webServer: [
    {
      command: 'node e2e/support/paystack-stub.mjs',
      url: `${E2E.stub}/__e2e/health`,
      env: { E2E_PAYSTACK_SECRET: process.env.E2E_PAYSTACK_SECRET! },
      reuseExistingServer: false,
    },
    {
      // PHP's own server rather than `artisan serve`, which drops these settings and re-reads .env.
      // variables_order=EGPCS fills $_ENV, where Laravel reads LARAVEL_STORAGE_PATH.
      command: 'php -d variables_order=EGPCS -S 127.0.0.1:8010 ../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php',
      cwd: `${backendDir}/public`,
      url: `${E2E.backend}/up`,
      env: backendEnv,
      reuseExistingServer: false,
      stdout: 'ignore',
      stderr: 'ignore',
    },
    {
      command: 'npx vite --port 5174 --strictPort',
      url: 'http://localhost:5174',
      env: { VITE_API_PROXY_TARGET: E2E.backend },
      reuseExistingServer: false,
    },
  ],
})
