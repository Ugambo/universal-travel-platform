import axios from 'axios'
import { send } from './api'

/**
 * Reports crashes in the visitor's browser to this site's own API
 * (POST /client-errors), which scrubs, logs and, if configured, forwards them
 * to Sentry. No third-party script runs in the page and no form values,
 * cookies or query strings are sent.
 */
export type ErrorKind = 'error' | 'unhandledrejection' | 'render'

const MAX_REPORTS_PER_PAGE = 5
let sent = 0
const seen = new Set<string>()

/** Old tabs after a deployment ask for script files that no longer exist. */
export function isChunkLoadError(error: unknown): boolean {
  const message = error instanceof Error ? error.message : String(error ?? '')
  return /Failed to fetch dynamically imported module|Importing a module script failed|error loading dynamically imported module|ChunkLoadError/i.test(message)
}

function describe(error: unknown): { message: string; stack?: string } {
  if (error instanceof Error) return { message: `${error.name}: ${error.message}`, stack: error.stack }
  if (typeof error === 'string') return { message: error }
  try {
    return { message: `Non-error value: ${JSON.stringify(error)?.slice(0, 200)}` }
  } catch {
    return { message: 'Non-error value' }
  }
}

export function reportError(error: unknown, kind: ErrorKind, componentStack?: string): void {
  // Failed API calls are already logged by the server, and the screen shows their message.
  if (axios.isAxiosError(error) || isChunkLoadError(error)) return
  const { message, stack } = describe(error)
  if (/ResizeObserver loop|^Script error\.?$/i.test(message)) return
  if (stack && /(chrome|moz|safari(-web)?)-extension:\/\//.test(stack)) return
  const key = `${message}|${stack?.split('\n')[1] ?? ''}`
  if (seen.has(key) || sent >= MAX_REPORTS_PER_PAGE) return
  seen.add(key)
  sent++
  send('post', '/client-errors', {
    kind,
    message: message.slice(0, 1000),
    url: window.location.origin + window.location.pathname,
    stack: stack?.slice(0, 8000),
    component_stack: componentStack?.slice(0, 4000),
    release: import.meta.env.VITE_APP_VERSION || undefined,
  }).catch(() => undefined)
}

export function installErrorReporting(): void {
  window.addEventListener('error', (event) => reportError(event.error ?? event.message, 'error'))
  window.addEventListener('unhandledrejection', (event) => reportError(event.reason, 'unhandledrejection'))
}

/** Test helper. */
export function resetErrorReporting(): void {
  sent = 0
  seen.clear()
}
