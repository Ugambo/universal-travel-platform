import { screen, waitFor } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { beforeEach, describe, expect, it } from 'vitest'
import type { AgencyContext, Booking, Session } from '../lib/types'
import { agencySite, customerSession, fakeServer } from './server'
import { renderApp } from './renderApp'

beforeEach(() => {
  localStorage.clear()
  sessionStorage.clear()
})

const REF = 'BK-2612-CONF01'

function booking(overrides: Partial<Booking> = {}): Booking {
  return {
    reference: REF, status: 'confirmed', status_label: 'Confirmed', payment_status: 'paid', service_key: 'tour_packages', package_title: 'Dubai City Break',
    destination_text: 'Dubai', travel_date: '2027-02-01', return_date: null, adults: 2, children: 0, infants: 0, special_requests: null, currency: 'NGN', subtotal: '1000.00', taxes: '0.00',
    fees: '0.00', discount: '0.00', total: '1000.00', amount_paid: '1000.00', amount_refunded: '0.00', outstanding: '0.00', deposit_amount: null, deposit_met: true, invoice_number: null,
    contact_name: 'Ada Customer', contact_email: 'ada@example.test', contact_phone: null, can_edit_travellers: false, confirmed_at: '2026-12-20T09:00:00Z', cancelled_at: null, cancellation_reason: null,
    created_at: '2026-12-18T09:00:00Z', updated_at: '2026-12-18T09:00:00Z', travellers: [], history: [], quotations: [], payments: [], refunds: [],
    supplier_references: [], has_confirmation: true, allowed_transitions: [],
    ...overrides,
  }
}

const permissions = ['dashboard.view', 'bookings.view', 'bookings.update']
const staffSession: Session = {
  user: { id: 3, type: 'staff', name: 'Sam Staff', email: 'sam@alpha.test', phone: null, status: 'active', email_verified: true, last_login_at: null, created_at: '' },
  platform_permissions: [], customer_agency: null,
  memberships: [{ agency: { uuid: 'agency-a', name: 'Alpha Travel', slug: 'alpha', status: 'active' }, role: { key: 'booking_officer', name: 'Booking Officer' }, permissions }],
}
const context = {
  agency: { uuid: 'agency-a', slug: 'alpha', name: 'Alpha Travel', status: 'active', default_currency: 'NGN', timezone: 'Africa/Lagos', country_code: 'NG' },
  role: { key: 'booking_officer', name: 'Booking Officer' }, permissions,
  subscription: { status: 'active', billing_cycle: 'monthly', starts_at: null, ends_at: null, plan: null }, services: agencySite.kind === 'agency' ? agencySite.services : [],
  settings: agencySite.kind === 'agency' ? agencySite.settings : undefined,
} as unknown as AgencyContext

describe('booking confirmation', () => {
  it('lets staff record supplier references and download the confirmation', async () => {
    let current = booking()
    const server = fakeServer().on('GET /site', [200, { data: agencySite }]).on('GET /auth/me', [200, { data: staffSession }]).on('GET /agency/context', [200, { data: context }])
      .on(`GET /agency/bookings/${REF}`, () => [200, { data: current }])
      .on('GET /agency/staff', [200, { data: [] }])
      .on(`PUT /agency/bookings/${REF}/supplier-references`, (req) => {
        current = booking({ supplier_references: (req.body as { references: Booking['supplier_references'] }).references })
        return [200, { data: current }]
      })
    renderApp(`/admin/bookings/${REF}`)

    expect(await screen.findByRole('heading', { name: 'Supplier references' })).toBeInTheDocument()
    expect(screen.getByRole('button', { name: 'Confirmation' })).toBeInTheDocument()
    await userEvent.click(screen.getByRole('button', { name: 'Edit' }))
    await userEvent.type(screen.getByLabelText('For (row 1)'), 'Emirates EK 784')
    await userEvent.type(screen.getByLabelText('Reference (row 1)'), 'XK7Q2B')
    await userEvent.click(screen.getByRole('button', { name: 'Add reference' }))
    await userEvent.click(screen.getByRole('button', { name: 'Save' }))

    expect(await screen.findByText('XK7Q2B')).toBeInTheDocument()
    const put = server.calls.find((c) => c.method === 'PUT' && c.url === `/agency/bookings/${REF}/supplier-references`)!
    expect(put.body).toEqual({ references: [{ label: 'Emirates EK 784', reference: 'XK7Q2B' }] }) // the empty second row is dropped
  })

  it('gives the customer the confirmation once the agency has confirmed', async () => {
    fakeServer().on('GET /site', [200, { data: agencySite }]).on('GET /auth/me', [200, { data: customerSession() }])
      .on(`GET /customer/bookings/${REF}`, [200, { data: booking({ supplier_references: [{ label: 'Hotel', reference: 'HTL-55821', note: 'Breakfast included' }] }) }])
      .on(`GET /customer/bookings/${REF}/payment-options`, [200, { data: { payable: false, in_progress: false, currency: 'NGN', outstanding: '0.00', options: [], gateways: [], bank_transfer_instructions: null } }])
    renderApp(`/account/bookings/${REF}`)

    expect(await screen.findByRole('button', { name: 'Download confirmation' })).toBeInTheDocument()
    expect(screen.getByText('HTL-55821')).toBeInTheDocument()
    expect(screen.getByText('Breakfast included')).toBeInTheDocument()
  })

  it('shows no confirmation before the booking is confirmed', async () => {
    fakeServer().on('GET /site', [200, { data: agencySite }]).on('GET /auth/me', [200, { data: customerSession() }])
      .on(`GET /customer/bookings/${REF}`, [200, { data: booking({ status: 'paid', status_label: 'Paid', has_confirmation: false }) }])
      .on(`GET /customer/bookings/${REF}/payment-options`, [200, { data: { payable: false, in_progress: false, currency: 'NGN', outstanding: '0.00', options: [], gateways: [], bank_transfer_instructions: null } }])
    renderApp(`/account/bookings/${REF}`)
    expect(await screen.findByText(/Until then your booking is not confirmed/)).toBeInTheDocument()
    await waitFor(() => expect(screen.queryByRole('button', { name: 'Download confirmation' })).toBeNull())
  })
})
