import axios, { AxiosError, AxiosHeaders, type AxiosAdapter, type InternalAxiosRequestConfig } from 'axios'
import { api } from '../lib/api'
import type { Session, Site } from '../lib/types'

type Reply = [status: number, body?: unknown]
type Req = { method: string; url: string; query: URLSearchParams; body: unknown; headers: AxiosHeaders; params: Record<string, unknown> }
type Handler = (req: Req) => Reply | Promise<Reply>

/**
 * In-memory HTTP fake: tests register handlers per "METHOD /path" and every
 * request made through axios is answered by them (unknown routes -> 404).
 */
export function fakeServer() {
  const routes = new Map<string, Handler>()
  const calls: Req[] = []

  const adapter: AxiosAdapter = async (config: InternalAxiosRequestConfig) => {
    const method = (config.method ?? 'get').toUpperCase()
    const path = (config.url ?? '').replace(/^\/api\/v1/, '').split('?')[0]
    const body = typeof config.data === 'string' ? JSON.parse(config.data) : config.data
    const req: Req = { method, url: path, query: new URLSearchParams((config.url ?? '').split('?')[1] ?? ''), body, headers: AxiosHeaders.from(config.headers), params: (config.params ?? {}) as Record<string, unknown> }
    calls.push(req)
    const handler = routes.get(`${method} ${path}`)
    const [status, data] = handler ? await handler(req) : [404, { message: 'Not found.', code: 'not_found' }]
    const response = { data, status, statusText: String(status), headers: {}, config, request: {} }
    if (status >= 400) throw new AxiosError(`Request failed with status code ${status}`, status >= 500 ? AxiosError.ERR_BAD_RESPONSE : AxiosError.ERR_BAD_REQUEST, config, {}, response)
    return response
  }
  api.defaults.adapter = adapter
  axios.defaults.adapter = adapter

  const server = {
    calls,
    on(route: string, handler: Handler | Reply) {
      routes.set(route, typeof handler === 'function' ? handler : () => handler)
      return server
    },
  }
  server.on('GET /sanctum/csrf-cookie', [204])
  return server
}

export const agencySite: Site = {
  kind: 'agency',
  agency: {
    uuid: 'agency-a', name: 'Alpha Travel', slug: 'alpha', country_code: 'NG', default_currency: 'NGN', timezone: 'Africa/Lagos', locale: 'en',
    contact: { email: 'hello@alpha.test', phone: '+234 800 000 0000', whatsapp: null, address: ['1 Example Street', 'Katsina'] },
  },
  settings: {
    branding: { logo_url: null, logo_dark_url: null, favicon_url: null, primary_color: '#0f766e', secondary_color: '#134e4a', accent_color: '#f59e0b', background_color: '#ffffff', text_color: '#0f172a', font_family: 'Inter' },
    website: { title: null, description: null, tagline: null, hero_headline: null, hero_subheadline: null, hero_image_url: null, about_summary: null, footer_text: null, office_hours: null, google_maps_embed_url: null },
    social: { facebook: null, instagram: null, x: null, linkedin: null, youtube: null, tiktok: null },
    seo: { meta_title: null, meta_description: null, og_image_url: null, allow_indexing: true },
    localization: { supported_currencies: ['NGN'], supported_languages: ['en'] },
  },
  services: [
    { key: 'visa_assistance', name: 'Visa Assistance', default_name: 'Visa Assistance', description: 'Help preparing visa applications.', enabled: true, booking_mode: 'enquiry', instant_capable: false, allowed_by_plan: true },
    { key: 'tour_packages', name: 'Tour Packages', default_name: 'Tour Packages', description: 'Guided and organised tours.', enabled: true, booking_mode: 'enquiry', instant_capable: true, allowed_by_plan: true },
  ],
}

export const platformSite: Site = { kind: 'platform', platform: { name: 'Test Platform', self_registration: true, installed: true } }

export function customerSession(): Session {
  return {
    user: { id: 7, type: 'customer', name: 'Ada Customer', email: 'ada@example.test', phone: null, status: 'active', email_verified: true, last_login_at: null, created_at: '2026-01-01T00:00:00Z' },
    platform_permissions: [], memberships: [], customer_agency: { uuid: 'agency-a', name: 'Alpha Travel', slug: 'alpha' },
  }
}
