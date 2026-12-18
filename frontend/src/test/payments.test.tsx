import { screen, waitFor, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import type { AgencyContext, Booking, CheckoutOptions, GatewaySetting, Payment, Session } from '../lib/types'
import { browser } from '../lib/redirect'
import { agencySite, customerSession, fakeServer } from './server'
import { renderApp } from './renderApp'

beforeEach(() => {
  localStorage.clear()
  sessionStorage.clear()
})
afterEach(() => vi.restoreAllMocks())

const REF = 'BK-2612-ABCDEF'

function booking(overrides: Partial<Booking> = {}): Booking {
  return {
    reference: REF, status: 'awaiting_payment', status_label: 'Awaiting payment', payment_status: 'unpaid', service_key: 'tour_packages', package_title: 'Dubai City Break',
    destination_text: 'Dubai', travel_date: '2027-02-01', return_date: null, adults: 2, children: 0, infants: 0, special_requests: null, currency: 'NGN', subtotal: '1000.00', taxes: '0.00',
    fees: '0.00', discount: '0.00', total: '1000.00', amount_paid: '0.00', amount_refunded: '0.00', outstanding: '1000.00', deposit_amount: null, deposit_met: false, invoice_number: null,
    contact_name: 'Ada Customer', contact_email: 'ada@example.test', contact_phone: null, can_edit_travellers: true, confirmed_at: null, cancelled_at: null, cancellation_reason: null,
    created_at: '2026-12-18T09:00:00Z', updated_at: '2026-12-18T09:00:00Z', travellers: [], history: [], quotations: [], payments: [], refunds: [],
    ...overrides,
  }
}

function payment(overrides: Partial<Payment> = {}): Payment {
  return {
    reference: 'PAY-ABC123', gateway: 'paystack', gateway_label: 'Paystack', method: null, purpose: 'full', currency: 'NGN', amount: '1000.00', refunded_amount: '0.00',
    status: 'succeeded', receipt_number: 'RCT-2026-000001', paid_at: '2026-12-18T10:00:00Z', created_at: '2026-12-18T09:59:00Z', ...overrides,
  }
}

const options: CheckoutOptions = {
  payable: true, in_progress: false, currency: 'NGN', outstanding: '1000.00',
  options: [{ purpose: 'deposit', amount: '300.00' }, { purpose: 'full', amount: '1000.00' }],
  gateways: [{ key: 'paystack', label: 'Paystack', test_mode: false }, { key: 'stripe', label: 'Stripe', test_mode: true }],
  bank_transfer_instructions: 'Alpha Bank 0123456789',
}

const customer = () => fakeServer().on('GET /site', [200, { data: agencySite }]).on('GET /auth/me', [200, { data: customerSession() }])

describe('customer payments', () => {
  it('starts a hosted checkout for the chosen amount and gateway, and never marks anything paid itself', async () => {
    const leave = vi.spyOn(browser, 'leaveTo').mockImplementation(() => {})
    const server = customer()
      .on(`GET /customer/bookings/${REF}`, [200, { data: booking({ deposit_amount: '300.00' }) }])
      .on(`GET /customer/bookings/${REF}/payment-options`, [200, { data: options }])
      .on(`POST /customer/bookings/${REF}/payments`, [201, { data: { reference: 'PAY-NEW001', checkout_url: 'https://checkout.stripe.test/c/pay_123' } }])
    renderApp(`/account/bookings/${REF}`)

    expect(await screen.findByText('Alpha Bank 0123456789')).toBeInTheDocument()
    await userEvent.click(screen.getByRole('radio', { name: /Full payment/ }))
    await userEvent.click(screen.getByRole('radio', { name: /Deposit/ }))
    await userEvent.click(screen.getByRole('radio', { name: 'Stripe' }))
    expect(screen.getByText(/No real money is taken/)).toBeInTheDocument() // Stripe is in test mode
    await userEvent.click(screen.getByRole('button', { name: /^Pay .*300/ }))

    await waitFor(() => expect(leave).toHaveBeenCalledWith('https://checkout.stripe.test/c/pay_123'))
    expect(server.calls.find((c) => c.method === 'POST' && c.url.endsWith('/payments'))!.body).toEqual({ purpose: 'deposit', gateway: 'stripe' })
  })

  it('tells the customer when an earlier payment is still being processed instead of offering to pay again', async () => {
    customer()
      .on(`GET /customer/bookings/${REF}`, [200, { data: booking({ status: 'payment_processing', status_label: 'Payment processing' }) }])
      .on(`GET /customer/bookings/${REF}/payment-options`, [200, { data: { ...options, in_progress: true } }])
    renderApp(`/account/bookings/${REF}`)
    expect(await screen.findByText('A payment is being processed')).toBeInTheDocument()
    expect(screen.queryByRole('button', { name: /^Pay / })).toBeNull()
  })

  it('verifies the payment with the server when the customer returns from the gateway', async () => {
    let checks = 0
    const server = customer()
      .on(`POST /customer/bookings/${REF}/payments/PAY-ABC123/verify`, () => {
        checks += 1
        const p = checks === 1 ? payment({ status: 'processing', receipt_number: null, paid_at: null }) : payment()
        return [200, { data: { payment: p, booking: booking({ status: checks === 1 ? 'payment_processing' : 'paid' }) } }]
      })
    renderApp(`/account/bookings/${REF}/payment?payment=PAY-ABC123&reference=forged&status=success`)

    expect(await screen.findByText('Waiting for confirmation')).toBeInTheDocument()
    expect(screen.queryByText('Payment received')).toBeNull()
    await userEvent.click(screen.getByRole('button', { name: 'Check again' }))
    expect(await screen.findByText('Payment received')).toBeInTheDocument()
    expect(screen.getByText(/Your booking is not confirmed yet/)).toBeInTheDocument()
    expect(screen.getByRole('button', { name: 'Download receipt' })).toBeInTheDocument()
    expect(server.calls.filter((c) => c.url.endsWith('/verify'))).toHaveLength(2)
  })

  it('reports a failed payment without claiming success', async () => {
    customer().on(`POST /customer/bookings/${REF}/payments/PAY-ABC123/verify`, [200, { data: { payment: payment({ status: 'failed', receipt_number: null }), booking: booking() } }])
    renderApp(`/account/bookings/${REF}/payment?payment=PAY-ABC123`)
    expect(await screen.findByText('Payment not completed')).toBeInTheDocument()
    expect(screen.getByText(/did not go through/)).toBeInTheDocument()
  })

  it('shows payment history and sends a refund request', async () => {
    const paid = booking({ status: 'paid', status_label: 'Paid', payment_status: 'paid', amount_paid: '1000.00', outstanding: '0.00', payments: [payment()] })
    const server = customer()
      .on(`GET /customer/bookings/${REF}`, [200, { data: paid }])
      .on(`POST /customer/bookings/${REF}/refund-requests`, [201, { data: { id: 4, reference: 'RF-1', status: 'requested' } }])
    renderApp(`/account/bookings/${REF}`)
    expect(await screen.findByText('RCT-2026-000001', { exact: false })).toBeInTheDocument()
    expect(screen.queryByRole('button', { name: /^Pay / })).toBeNull()
    await userEvent.click(screen.getByRole('button', { name: 'Request a refund' }))
    const dialog = await screen.findByRole('dialog')
    await userEvent.type(within(dialog).getByLabelText(/Why are you asking/), 'Change of plans')
    await userEvent.click(within(dialog).getByRole('button', { name: 'Send request' }))
    await waitFor(() => expect(server.calls.find((c) => c.url.endsWith('/refund-requests'))?.body).toEqual({ reason: 'Change of plans' }))
  })
})

describe('agency payment administration', () => {
  const permissions = ['bookings.view', 'payments.view', 'payments.record', 'refunds.process', 'invoices.manage', 'payment_gateways.manage']
  const staffSession: Session = {
    user: { id: 3, type: 'staff', name: 'Fola Finance', email: 'fola@alpha.test', phone: null, status: 'active', email_verified: true, last_login_at: null, created_at: '' },
    platform_permissions: [], customer_agency: null,
    memberships: [{ agency: { uuid: 'agency-a', name: 'Alpha Travel', slug: 'alpha', status: 'active' }, role: { key: 'finance_officer', name: 'Finance Officer' }, permissions }],
  }
  const context = (perms = permissions) => ({
    agency: { uuid: 'agency-a', slug: 'alpha', name: 'Alpha Travel', status: 'active', default_currency: 'NGN', timezone: 'Africa/Lagos', country_code: 'NG' },
    role: { key: 'finance_officer', name: 'Finance Officer' }, permissions: perms,
    subscription: { status: 'active', billing_cycle: 'monthly', starts_at: null, ends_at: null, plan: null }, services: agencySite.kind === 'agency' ? agencySite.services : [],
    settings: agencySite.kind === 'agency' ? { ...agencySite.settings, payments: { bank_transfer_instructions: null, invoice_terms: null } } : undefined,
  }) as unknown as AgencyContext
  const staff = (perms?: string[]) => fakeServer().on('GET /site', [200, { data: agencySite }]).on('GET /auth/me', [200, { data: staffSession }]).on('GET /agency/context', [200, { data: context(perms) }])

  it('records a bank transfer against a booking and offers a receipt', async () => {
    let current = booking({ accepted_quotation_id: 9, allowed_transitions: ['cancelled'] })
    const server = staff()
      .on(`GET /agency/bookings/${REF}`, () => [200, { data: current }])
      .on(`POST /agency/bookings/${REF}/payments`, (req) => {
        current = booking({ status: 'paid', status_label: 'Paid', payment_status: 'paid', amount_paid: '1000.00', outstanding: '0.00', accepted_quotation_id: 9,
          payments: [payment({ gateway: 'manual', gateway_label: 'Recorded by the agency', method: 'bank_transfer', purpose: 'manual', external_reference: (req.body as { external_reference: string }).external_reference, refundable: '1000.00' })] })
        return [201, { data: current.payments![0] }]
      })
    renderApp(`/admin/bookings/${REF}`)
    expect(await screen.findByRole('button', { name: 'Invoice' })).toBeInTheDocument()
    await userEvent.click(screen.getByRole('button', { name: 'Record payment' }))
    const dialog = await screen.findByRole('dialog')
    expect(within(dialog).getByLabelText(/Amount/)).toHaveValue('1000.00')
    await userEvent.type(within(dialog).getByLabelText(/Bank or teller reference/), 'TRF-778')
    await userEvent.click(within(dialog).getByRole('button', { name: 'Record payment' }))

    expect(await screen.findByText(/Bank transfer · recorded by the agency/)).toBeInTheDocument()
    expect(screen.getByRole('button', { name: 'Receipt' })).toBeInTheDocument()
    expect(screen.getByRole('button', { name: 'Void' })).toBeInTheDocument()
    expect(server.calls.find((c) => c.method === 'POST' && c.url.endsWith('/payments'))!.body).toMatchObject({ amount: '1000.00', method: 'bank_transfer', external_reference: 'TRF-778' })
  })

  it('hides money actions from staff without payment permissions', async () => {
    staff(['bookings.view', 'payments.view']).on(`GET /agency/bookings/${REF}`, [200, { data: booking({ payments: [payment({ refundable: '1000.00' })] }) }])
    renderApp(`/admin/bookings/${REF}`)
    expect(await screen.findByText('PAY-ABC123')).toBeInTheDocument()
    expect(screen.queryByRole('button', { name: 'Record payment' })).toBeNull()
    expect(screen.queryByRole('button', { name: 'Refund' })).toBeNull()
    expect(screen.getByRole('button', { name: 'Receipt' })).toBeInTheDocument()
  })

  it('saves gateway keys write-only and never displays a stored secret', async () => {
    const gateway: GatewaySetting = {
      gateway: 'paystack', label: 'Paystack', configured: true, is_enabled: false, mode: 'test', public_key: null, secret_key_hint: '…1234', webhook_secret_hint: null, webhook_secret_label: null,
      currencies: [], supported_currencies: ['NGN', 'GHS', 'ZAR', 'KES', 'USD'], webhook_url: 'https://api.example.test/api/v1/webhooks/payments/paystack/agency-a',
      last_checked_at: null, last_check_ok: null, last_check_message: null,
    }
    const server = staff()
      .on('GET /agency/payment-gateways', [200, { data: [gateway] }])
      .on('PUT /agency/payment-gateways/paystack', (req) => [200, { data: { ...gateway, is_enabled: (req.body as { is_enabled: boolean }).is_enabled } }])
    renderApp('/admin/payment-settings')
    expect(await screen.findByDisplayValue(gateway.webhook_url)).toBeInTheDocument()
    expect(screen.getByText(/Saved key ends …1234/)).toBeInTheDocument()
    expect(screen.getByLabelText('Secret key')).toHaveValue('')
    await userEvent.click(screen.getByLabelText(/Offer this gateway to customers/))
    await userEvent.click(screen.getByRole('button', { name: 'Save Paystack' }))
    await waitFor(() => expect(server.calls.some((c) => c.method === 'PUT')).toBe(true))
    const body = server.calls.find((c) => c.method === 'PUT')!.body as Record<string, unknown>
    expect(body).toMatchObject({ is_enabled: true, mode: 'test', currencies: [] })
    expect(body).not.toHaveProperty('secret_key') // empty field keeps the stored key
  })
})
