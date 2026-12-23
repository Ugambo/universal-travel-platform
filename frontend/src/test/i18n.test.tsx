import { screen, waitFor, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { beforeEach, describe, expect, it } from 'vitest'
import type { AgencyContext, Session, Site } from '../lib/types'
import { ha } from '../i18n/ha'
import { agencySite, customerSession, fakeServer } from './server'
import { renderApp } from './renderApp'

beforeEach(() => {
  localStorage.clear()
  sessionStorage.clear()
  document.documentElement.lang = 'en'
})

const base = agencySite as Extract<Site, { kind: 'agency' }>
const hausaSite: Site = { ...base, settings: { ...base.settings, localization: { ...base.settings.localization, supported_languages: ['en', 'ha'] } } }

describe('Hausa dictionary', () => {
  it('keeps every {placeholder} and has no empty entries', () => {
    for (const [english, hausa] of Object.entries(ha)) {
      const names = (s: string) => [...s.matchAll(/\{(\w+)\}/g)].map((m) => m[1]).sort()
      expect(names(hausa), english).toEqual(names(english))
      expect(hausa.trim(), english).not.toBe('')
    }
  })
})

describe('website language', () => {
  it('shows no switcher when the agency offers English only', async () => {
    fakeServer().on('GET /site', [200, { data: agencySite }]).on('GET /auth/me', [401, {}])
    renderApp('/')
    await screen.findByRole('navigation', { name: 'Main' })
    expect(screen.queryByRole('group', { name: /Language/ })).toBeNull()
  })

  it('switches the public site to Hausa, remembers it and registers the customer in Hausa', async () => {
    const server = fakeServer().on('GET /site', [200, { data: hausaSite }]).on('GET /auth/me', [401, {}])
      .on('POST /auth/register', [201, { data: customerSession() }])
    renderApp('/')
    const nav = await screen.findByRole('navigation', { name: 'Main' })
    await userEvent.click(within(nav).getByRole('button', { name: 'Hausa' }))

    expect(await within(nav).findByRole('link', { name: 'Gida' })).toBeInTheDocument()
    expect(await screen.findByRole('heading', { name: 'Yadda ajiya ke aiki' })).toBeInTheDocument()
    expect(document.documentElement.lang).toBe('ha')
    expect(localStorage.getItem('utp.lang')).toBe('ha')
    // Agency-written names are shown as written.
    expect(screen.getAllByText('Visa Assistance').length).toBeGreaterThan(0)

    await userEvent.click(within(nav).getByRole('link', { name: 'Shiga' }))
    await userEvent.click(await screen.findByRole('link', { name: 'Buɗe asusu' }))
    expect(await screen.findByRole('heading', { name: 'Buɗe asusunku' })).toBeInTheDocument()
    await userEvent.click(screen.getByRole('button', { name: 'Buɗe asusu' }))
    expect((await screen.findAllByText('Ana buƙata')).length).toBeGreaterThan(0) // validation in Hausa

    await userEvent.type(screen.getByLabelText(/^Suna\b/), 'Hauwa')
    await userEvent.type(screen.getByLabelText(/^Sunan iyali/), 'Idris')
    await userEvent.type(screen.getByLabelText(/^Imel/), 'hauwa@example.test')
    await userEvent.type(screen.getByLabelText(/^Kalmar sirri/, { selector: 'input[autocomplete="new-password"]:not([name="password_confirmation"])' }), 'Passw0rd-long')
    await userEvent.type(screen.getByLabelText(/^Tabbatar da kalmar sirri/), 'Passw0rd-long')
    await userEvent.click(screen.getByRole('button', { name: 'Buɗe asusu' }))
    await waitFor(() => expect(server.calls.find((c) => c.url === '/auth/register')?.body).toMatchObject({ email: 'hauwa@example.test', locale: 'ha' }))
  })

  it('keeps the language of a shared ?lang=ha link for the rest of the visit', async () => {
    fakeServer().on('GET /site', [200, { data: hausaSite }]).on('GET /auth/me', [401, {}])
    renderApp('/?lang=ha')
    expect(await within(await screen.findByRole('navigation', { name: 'Main' })).findByRole('link', { name: 'Gida' })).toBeInTheDocument()
    expect(localStorage.getItem('utp.lang')).toBe('ha')
  })

  it("starts a signed-in customer in the language saved on their profile, unless this browser chose one", async () => {
    const hausaCustomer = { ...customerSession(), locale: 'ha' }
    fakeServer().on('GET /site', [200, { data: hausaSite }]).on('GET /auth/me', [200, { data: hausaCustomer }]).on('GET /customer/bookings', [200, { data: [] }])
    const first = renderApp('/account/bookings')
    expect(await screen.findByText('Babu ajiya tukuna')).toBeInTheDocument()
    expect(localStorage.getItem('utp.lang')).toBe('ha')
    first.unmount()

    localStorage.setItem('utp.lang', 'en') // the visitor switched to English on this device
    fakeServer().on('GET /site', [200, { data: hausaSite }]).on('GET /auth/me', [200, { data: hausaCustomer }]).on('GET /customer/bookings', [200, { data: [] }])
    renderApp('/account/bookings')
    expect(await screen.findByText('No bookings yet')).toBeInTheDocument()
  })

  it('ignores a stored language the agency no longer offers', async () => {
    localStorage.setItem('utp.lang', 'ha')
    fakeServer().on('GET /site', [200, { data: agencySite }]).on('GET /auth/me', [401, {}])
    renderApp('/')
    const nav = await screen.findByRole('navigation', { name: 'Main' })
    expect(within(nav).getByRole('link', { name: 'Home' })).toBeInTheDocument()
    expect(document.documentElement.lang).toBe('en')
  })
})

describe('agency languages setting', () => {
  function setup(permissions: string[]) {
    const session: Session = {
      user: { id: 3, type: 'staff', name: 'Owner', email: 'owner@alpha.test', phone: null, status: 'active', email_verified: true, last_login_at: null, created_at: '' },
      platform_permissions: [], customer_agency: null, two_factor: { enabled: true, required_by_platform: false },
      memberships: [{ agency: { uuid: 'agency-a', name: 'Alpha Travel', slug: 'alpha', status: 'active' }, role: { key: 'agency_owner', name: 'Owner' }, permissions }],
    }
    const context = {
      agency: { uuid: 'agency-a', slug: 'alpha', name: 'Alpha Travel', status: 'active', default_currency: 'NGN', timezone: 'Africa/Lagos', country_code: 'NG' },
      role: { key: 'agency_owner', name: 'Owner' }, permissions,
      subscription: { status: 'active', billing_cycle: 'monthly', starts_at: null, ends_at: null, plan: null }, services: base.services, settings: base.settings,
    } as unknown as AgencyContext
    return fakeServer().on('GET /site', [200, { data: agencySite }]).on('GET /auth/me', [200, { data: session }]).on('GET /agency/context', [200, { data: context }])
  }

  it('lets settings managers offer Hausa', async () => {
    const server = setup(['dashboard.view', 'content.manage', 'settings.manage']).on('PUT /agency/settings', [200, { data: base.settings }])
    renderApp('/admin/website/content')
    const box = await screen.findByRole('checkbox', { name: /Offer the public website in Hausa/ })
    await userEvent.click(box)
    await userEvent.click(screen.getByRole('button', { name: 'Save languages' }))
    await waitFor(() => expect(server.calls.find((c) => c.method === 'PUT' && c.url === '/agency/settings')?.body).toEqual({ localization: { supported_languages: ['en', 'ha'] } }))
  })

  it('is read-only for content editors without settings access', async () => {
    setup(['dashboard.view', 'content.manage'])
    renderApp('/admin/website/content')
    expect(await screen.findByRole('checkbox', { name: /Offer the public website in Hausa/ })).toBeDisabled()
    expect(screen.getByText('Only staff who can manage settings can change this.')).toBeInTheDocument()
  })
})
