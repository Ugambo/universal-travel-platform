import { rmSync } from 'node:fs'
import { tmpdir } from 'node:os'

/** Removes this run's temporary backend storage (logs, sessions, cache). */
export default function globalTeardown() {
  const storage = process.env.E2E_STORAGE
  if (storage && storage.startsWith(tmpdir()) && storage.includes('utp-e2e-')) {
    rmSync(storage, { recursive: true, force: true })
  }
}
