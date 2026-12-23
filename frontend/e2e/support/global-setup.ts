import { execFileSync } from 'node:child_process'
import { existsSync } from 'node:fs'
import { fileURLToPath } from 'node:url'
import { E2E, backendEnv } from '../../playwright.config.ts'

const backendDir = fileURLToPath(new URL('../../../backend', import.meta.url))

function artisan(...args: string[]): string {
  return execFileSync('php', ['-d', 'variables_order=EGPCS', 'artisan', ...args], {
    cwd: backendDir,
    env: { ...process.env, ...backendEnv },
    encoding: 'utf8',
  })
}

/**
 * Rebuilds the browser-test database from scratch and seeds one test agency.
 * Refuses unless the backend is really connected to the test database: this step
 * wipes it, so it must never reach a development or production database.
 */
export default function globalSetup() {
  if (existsSync(`${backendDir}/bootstrap/cache/config.php`)) {
    throw new Error('backend/bootstrap/cache/config.php exists: cached settings would ignore the test database. Run `php artisan config:clear` first.')
  }
  const info = JSON.parse(artisan('db:show', '--json').replace(/^[^{]*/, '')) as { platform?: { config?: { database?: string } } }
  const database = info.platform?.config?.database
  if (database !== E2E.database || !/(_e2e|_testing)$/.test(database)) {
    throw new Error(`Refusing to reset "${database}": the browser tests only use a database named like "utp_e2e".`)
  }
  artisan('migrate:fresh', '--force', '--no-interaction')
  artisan('db:seed', '--class=Database\\Seeders\\EndToEndSeeder', '--force', '--no-interaction')
}
