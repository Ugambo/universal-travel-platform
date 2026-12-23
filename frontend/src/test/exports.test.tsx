import { screen, waitFor } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import type { AgencyContext, Session } from '../lib/types'
import { agencySite, fakeServer } from './server'
import { renderApp } from './renderApp'

beforeEach(() => {
  localStorage.clear()
  sessionStorage.clear()
  URL.createObjectURL = vi.fn(() => 'blob:export')
  URL.revokeObjectURL = vi.fn()
})
afterEach(() => vi.restoreAllMocks())

function setup(permissions: string[]) {
  const session: Session = {
    user: { id: 3, type: 'staff', name: 'Fatima Finance', email: 'fatima@alpha.test', phone: null, status: 'active', email_verified: true, last_login_at: null, created_at: '' },
    platform_permissions: [], customer_agency: null, two_factor: { enabled: true, required_by_platform: false },
    memberships: [{ agency: { uuid: 'agency-a', name: 'Alpha Travel', slug: 'alpha', status: 'active' }, role: { key: 'finance_officer', name: 'Finance Officer' }, permissions }],
  }
  const context = {
    agency: { uuid: 'agency-a', slug: 'alpha', name: 'Alpha Travel', status: 'active', default_currency: 'NGN', timezone: 'Africa/Lagos', country_code: 'NG' },
    role: { key: 'finance_officer', name: 'Finance Officer' }, permissions,
    subscription: { status: 'active', billing_cycle: 'monthly', starts_at: null, ends_at: null, plan: null }, services: agencySite.kind === 'agency' ? agencySite.services : [],
    settings: agencySite.kind === 'agency' ? agencySite.settings : undefined,
  } as unknown as AgencyContext
  return fakeServer().on('GET /site', [200, { data: agencySite }]).on('GET /auth/me', [200, { data: session }]).on('GET /agency/context', [200, { data: context }])
}

describe('finance exports', () => {
  it('offers only the exports the role allows and downloads the chosen period', async () => {
    const server = setup(['dashboard.view', 'reports.view', 'payments.view'])
      .on('GET /agency/exports/payments', [200, new Blob(['\uFEFFReference\n'], { type: 'text/csv' })])
    renderApp('/admin/exports')

    expect(await screen.findByRole('heading', { name: 'Exports' })).toBeInTheDocument()
    expect(screen.getByText(/Dates are in Africa\/Lagos/)).toBeInTheDocument()
    expect(screen.queryByRole('button', { name: /Download bookings/ })).toBeNull() // no bookings.view
    expect(screen.getByRole('link', { name: 'Exports' })).toBeInTheDocument()

    await userEvent.click(screen.getByRole('button', { name: 'Last year' }))
    await userEvent.click(screen.getByRole('button', { name: /Download payments/ }))
    await waitFor(() => expect(server.calls.some((c) => c.url === '/agency/exports/payments')).toBe(true))
    const year = new Date().getFullYear() - 1
    const call = server.calls.find((c) => c.url === '/agency/exports/payments')!
    expect([call.query.get('from'), call.query.get('to')]).toEqual([`${year}-01-01`, `${year}-12-31`])
    expect(call.headers.get('Accept')).toContain('text/csv')
    await waitFor(() => expect(URL.createObjectURL).toHaveBeenCalled())
  })

  it('shows the server message when an export is refused', async () => {
    setup(['dashboard.view', 'reports.view', 'bookings.view'])
      .on('GET /agency/exports/bookings', [422, new Blob([JSON.stringify({ message: 'Export at most one year at a time.' })], { type: 'application/json' })])
    renderApp('/admin/exports')
    await userEvent.click(await screen.findByRole('button', { name: /Download bookings/ }))
    expect(await screen.findByText('Export at most one year at a time.')).toBeInTheDocument()
  })

  it('hides the menu entry from roles without reports', async () => {
    setup(['dashboard.view', 'bookings.view'])
    renderApp('/admin')
    expect(await screen.findByRole('link', { name: 'Bookings' })).toBeInTheDocument()
    expect(screen.queryByRole('link', { name: 'Exports' })).toBeNull()
  })
})
