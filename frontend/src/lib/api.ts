import axios, { AxiosError, type AxiosRequestConfig } from 'axios'

/**
 * Same-origin API client (Sanctum SPA cookie auth + CSRF).
 * Tenant selection is done by the server from the Host. Two optional headers:
 *  - X-Agency-Id: on the central host, which agency an admin is managing
 *    (the server verifies membership; the header alone grants nothing).
 *  - X-Tenant-Domain: development only, to preview an agency site from localhost
 *    (only honoured when the backend sets TENANCY_TRUST_TENANT_HEADER=true).
 */
export const api = axios.create({
  baseURL: '/api/v1',
  withCredentials: true,
  withXSRFToken: true,
  xsrfCookieName: 'XSRF-TOKEN',
  xsrfHeaderName: 'X-XSRF-TOKEN',
  headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
})

const AGENCY_KEY = 'utp.activeAgency'
const DEV_TENANT_KEY = 'utp.devTenant'

export const activeAgency = {
  get: (): string | null => localStorage.getItem(AGENCY_KEY),
  set: (uuid: string | null) => (uuid ? localStorage.setItem(AGENCY_KEY, uuid) : localStorage.removeItem(AGENCY_KEY)),
}

export const devTenant = {
  get: (): string | null => (import.meta.env.DEV ? sessionStorage.getItem(DEV_TENANT_KEY) : null),
  init() {
    if (!import.meta.env.DEV) return
    const param = new URLSearchParams(window.location.search).get('tenant')
    if (param === null) return
    if (param) sessionStorage.setItem(DEV_TENANT_KEY, param)
    else sessionStorage.removeItem(DEV_TENANT_KEY)
  },
}

api.interceptors.request.use((config) => {
  const tenant = devTenant.get()
  if (tenant) config.headers.set('X-Tenant-Domain', tenant)
  const agency = activeAgency.get()
  if (agency && config.url?.startsWith('/agency')) config.headers.set('X-Agency-Id', agency)
  return config
})

let csrfReady: Promise<unknown> | null = null
export function ensureCsrf(force = false) {
  if (!csrfReady || force) csrfReady = axios.get('/sanctum/csrf-cookie', { withCredentials: true })
  return csrfReady
}

// Retry once on CSRF token mismatch (expired session).
api.interceptors.response.use(undefined, async (error: AxiosError) => {
  const config = error.config as (AxiosRequestConfig & { _retried?: boolean }) | undefined
  if (error.response?.status === 419 && config && !config._retried) {
    config._retried = true
    await ensureCsrf(true)
    return api.request(config)
  }
  return Promise.reject(error)
})

export interface ApiErrorShape {
  status: number
  message: string
  code?: string
  details?: Record<string, unknown>
  fieldErrors: Record<string, string[]>
}

export function toApiError(error: unknown): ApiErrorShape {
  if (axios.isAxiosError(error)) {
    const data = (error.response?.data ?? {}) as { message?: string; code?: string; details?: Record<string, unknown>; errors?: Record<string, string[]> }
    if (!error.response) return { status: 0, message: 'Network error. Check your connection and try again.', fieldErrors: {} }
    return {
      status: error.response.status,
      message: data.message || (error.response.status === 429 ? 'Too many attempts. Please wait a minute.' : 'Something went wrong. Please try again.'),
      code: data.code,
      details: data.details,
      fieldErrors: data.errors ?? {},
    }
  }
  return { status: 0, message: 'Unexpected error.', fieldErrors: {} }
}

/** Unwraps Laravel's {data: ...} envelope. */
export async function get<T>(url: string, params?: Record<string, unknown>): Promise<T> {
  return (await api.get<{ data: T }>(url, { params })).data.data
}
export async function send<T>(method: 'post' | 'put' | 'patch' | 'delete', url: string, body?: unknown): Promise<T> {
  await ensureCsrf()
  const res = await api.request<{ data: T }>({ method, url, data: body })
  return res.data.data
}

export interface PageMeta { current_page: number; last_page: number; per_page: number; total: number }
export interface Paginated<T, M = object> {
  data: T[]
  meta: PageMeta & M
}
export async function getPage<T, M = object>(url: string, params?: Record<string, unknown>): Promise<Paginated<T, M>> {
  return (await api.get<Paginated<T, M>>(url, { params })).data
}
