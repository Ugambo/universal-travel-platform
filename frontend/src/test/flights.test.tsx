import { screen, waitFor, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import type { AgencyContext, Booking, FlightAvailability, FlightOffer, Integration, Session, Site } from '../lib/types'
import { agencySite, fakeServer } from './server'
import { renderApp } from './renderApp'

beforeEach(() => {
  localStorage.clear()
  sessionStorage.clear()
})
afterEach(() => vi.restoreAllMocks())

const base = agencySite as Extract<Site, { kind: 'agency' }>
const site: Site = {
  ...base,
  services: [...base.services, { key: 'flights', name: 'Flights', default_name: 'Flights', description: 'Flight bookings and enquiries.', enabled: true, booking_mode: 'enquiry', instant_capable: true, allowed_by_plan: true }],
}
const availability = (mode: FlightAvailability['mode'], provider: string | null = null): FlightAvailability => ({ mode, provider, cabins: { economy: 'Economy', premium_economy: 'Premium economy', business: 'Business', first: 'First' }, max_passengers: 9 })
const airports = [
  { iata: 'LOS', name: 'Murtala Muhammed International Airport', city: 'Lagos', country_code: 'NG' },
  { iata: 'DXB', name: 'Dubai International Airport', city: 'Dubai', country_code: 'AE' },
]
const offer = (id: string, total: string, live = true): FlightOffer => ({
  id, provider: 'duffel', total_amount: total, currency: 'USD', base_amount: null, tax_amount: null, airline: 'Example Air', airline_code: 'ZZ', cabin_class: 'Economy',
  slices: [{ origin: 'LOS', destination: 'DXB', departing_at: '2027-03-01T09:15:00', arriving_at: '2027-03-01T18:40:00', duration: 'PT6H25M', stops: 0, segments: [{ origin: 'LOS', destination: 'DXB', departing_at: null, arriving_at: null, carrier: 'ZZ', carrier_name: 'Example Air', flight_number: 'ZZ123', operating_carrier: null }] }],
  expires_at: null, live, refundable: false, changeable: true,
})
const publicSite = () => fakeServer().on('GET /site', [200, { data: site }]).on('GET /auth/me', [401, { message: 'Unauthenticated.' }])
  .on('GET /airports', [200, { data: airports }])

async function fillRoundTrip() {
  const from = screen.getByRole('combobox', { name: /From/ })
  await userEvent.type(from, 'Lag')
  await userEvent.click(await screen.findByRole('option', { name: /LOS Lagos/ }))
  expect(from).toHaveValue('Lagos (LOS)')
  await userEvent.type(screen.getByRole('combobox', { name: /To/ }), 'dxb') // a typed IATA code is accepted
  await userEvent.type(screen.getByLabelText(/Depart/), '2027-03-01')
  await userEvent.type(screen.getByLabelText(/Return/), '2027-03-10')
  await userEvent.clear(screen.getByLabelText(/Adults/))
  await userEvent.type(screen.getByLabelText(/Adults/), '2')
  await userEvent.selectOptions(screen.getByLabelText(/Class/), 'business')
}

async function fillContact() {
  await userEvent.type(screen.getByLabelText(/First name/), 'Amina')
  await userEvent.type(screen.getByLabelText(/Last name/), 'Bello')
  await userEvent.type(screen.getByLabelText(/E-mail/), 'amina@example.test')
}

describe('public flight requests', () => {
  it('sends an itinerary as an enquiry when no flight provider is connected, without showing fares', async () => {
    const server = publicSite().on('GET /flights/availability', [200, { data: availability('enquiry') }])
      .on('POST /bookings', [201, { message: 'Thank you. We will reply with a quotation.', data: { reference: 'BK-2612-FLY001' } }])
    renderApp('/flights')

    expect(await screen.findByText('Flight enquiry')).toBeInTheDocument()
    expect(screen.queryByRole('button', { name: 'Search fares' })).toBeNull()
    await fillRoundTrip()
    await userEvent.click(screen.getByText('My dates are flexible'))
    await fillContact()
    await userEvent.click(screen.getByRole('button', { name: 'Send flight request' }))

    expect(await screen.findByText('BK-2612-FLY001')).toBeInTheDocument()
    expect(screen.getByText(/No seats have been reserved/)).toBeInTheDocument()
    const body = server.calls.find((c) => c.method === 'POST' && c.url === '/bookings')!.body as Record<string, unknown>
    expect(body).toMatchObject({ service_key: 'flights', adults: 2, children: 0, infants: 0, first_name: 'Amina', email: 'amina@example.test' })
    expect(body.details).toEqual({
      trip_type: 'round_trip', cabin_class: 'business', segments: [{ origin: 'LOS', destination: 'DXB', date: '2027-03-01' }], return_date: '2027-03-10',
      flexible_dates: true, preferred_airline: null,
    })
  })

  it('shows server validation errors next to the itinerary fields', async () => {
    publicSite().on('GET /flights/availability', [200, { data: availability('enquiry') }])
      .on('POST /bookings', [422, { message: 'The given data was invalid.', code: 'validation_failed', errors: { 'details.segments.0.date': ['The departure date must be today or later.'], 'details.passengers': ['No more than 9 passengers can travel on one booking.'] } }])
    renderApp('/flights')
    await screen.findByText('Flight enquiry')
    await fillRoundTrip()
    await fillContact()
    await userEvent.click(screen.getByRole('button', { name: 'Send flight request' }))
    expect(await screen.findByText('The departure date must be today or later.')).toBeInTheDocument()
    expect(screen.getByText('No more than 9 passengers can travel on one booking.')).toBeInTheDocument()
    expect(screen.getByLabelText(/Depart/)).toHaveAttribute('aria-invalid', 'true')
  })

  it('lets the customer attach a live fare, sending only its id so the server re-prices it', async () => {
    const server = publicSite().on('GET /flights/availability', [200, { data: availability('live', 'Duffel') }])
      .on('POST /flights/search', [200, { data: { provider: 'Duffel', sandbox: false, searched_at: '2026-12-18T10:00:00Z', offers: [offer('off_cheap', '920.50'), offer('off_dear', '1200.00')] } }])
      .on('POST /bookings', [201, { message: 'Received.', data: { reference: 'BK-2612-FLY002' } }])
    renderApp('/flights')

    expect(await screen.findByText('Live fares available')).toBeInTheDocument()
    await fillRoundTrip()
    await userEvent.click(screen.getByRole('button', { name: 'Search fares' }))
    const fares = await screen.findByRole('region', { name: 'Fares' })
    expect(within(fares).getByText('2 fares from Duffel')).toBeInTheDocument()
    const cheap = within(fares).getAllByRole('article')[0]
    await userEvent.click(within(cheap).getByRole('button', { name: 'Choose this fare' }))
    expect(within(cheap).getByRole('button', { name: 'Selected' })).toHaveAttribute('aria-pressed', 'true')
    await fillContact()
    await userEvent.click(screen.getByRole('button', { name: 'Send flight request' }))

    expect(await screen.findByText('BK-2612-FLY002')).toBeInTheDocument()
    const search = server.calls.find((c) => c.url === '/flights/search')!.body as Record<string, unknown>
    expect(search).toMatchObject({ trip_type: 'round_trip', adults: 2, segments: [{ origin: 'LOS', destination: 'DXB', date: '2027-03-01' }] })
    const details = (server.calls.find((c) => c.url === '/bookings')!.body as { details: Record<string, unknown> }).details
    expect(details.offer_id).toBe('off_cheap')
    expect(JSON.stringify(details)).not.toContain('920.50')
  })

  it('sends flight requests from the generic booking page to the flight form', async () => {
    publicSite().on('GET /flights/availability', [200, { data: availability('enquiry') }])
    renderApp('/book?service=flights')
    expect(await screen.findByRole('form', { name: 'Flight request' })).toBeInTheDocument()
  })
})

describe('agency flight administration', () => {
  const permissions = ['bookings.view', 'bookings.update', 'quotations.manage', 'integrations.manage']
  const staffSession: Session = {
    user: { id: 3, type: 'staff', name: 'Tunde Travel', email: 'tunde@alpha.test', phone: null, status: 'active', email_verified: true, last_login_at: null, created_at: '' },
    platform_permissions: [], customer_agency: null,
    memberships: [{ agency: { uuid: 'agency-a', name: 'Alpha Travel', slug: 'alpha', status: 'active' }, role: { key: 'travel_manager', name: 'Travel Manager' }, permissions }],
  }
  const context = (perms = permissions) => ({
    agency: { uuid: 'agency-a', slug: 'alpha', name: 'Alpha Travel', status: 'active', default_currency: 'NGN', timezone: 'Africa/Lagos', country_code: 'NG' },
    role: { key: 'travel_manager', name: 'Travel Manager' }, permissions: perms,
    subscription: { status: 'active', billing_cycle: 'monthly', starts_at: null, ends_at: null, plan: null }, services: site.kind === 'agency' ? site.services : [],
    settings: base.settings,
  }) as unknown as AgencyContext
  const staff = (perms?: string[]) => fakeServer().on('GET /site', [200, { data: site }]).on('GET /auth/me', [200, { data: staffSession }]).on('GET /agency/context', [200, { data: context(perms) }])

  const duffel = (overrides: Partial<Integration> = {}): Integration => ({
    provider: 'duffel', label: 'Duffel', category: 'flights', category_label: 'Flights', description: 'Flight search through your own Duffel account.',
    configured: true, is_enabled: true, mode: 'sandbox', last_checked_at: null, last_check_ok: null, last_check_message: null,
    fields: [{ name: 'access_token', label: 'Access token', secret: true, required: true, hint: 'duffel_test_… for sandbox', value: null, saved_hint: '…abcd' }],
    ...overrides,
  })

  it('never shows a stored token and only sends a secret when a new one is typed', async () => {
    const server = staff().on('GET /agency/integrations', [200, { data: [duffel()] }])
      .on('PUT /agency/integrations/duffel', (req) => [200, { data: duffel({ is_enabled: (req.body as { is_enabled: boolean }).is_enabled }) }])
    renderApp('/admin/integrations')

    const card = await screen.findByRole('form', { name: 'Duffel settings' })
    const token = within(card).getByLabelText(/Access token/)
    expect(token).toHaveValue('')
    expect(token).toHaveAttribute('type', 'password')
    expect(within(card).getByText(/Saved \(…abcd\)/)).toBeInTheDocument()
    await userEvent.click(within(card).getByRole('button', { name: 'Save' }))
    await waitFor(() => expect(server.calls.find((c) => c.method === 'PUT')?.body).toEqual({ mode: 'sandbox', is_enabled: true, credentials: {} }))

    await userEvent.type(token, 'duffel_test_new')
    await userEvent.click(within(card).getByRole('button', { name: 'Save' }))
    await waitFor(() => expect(server.calls.filter((c) => c.method === 'PUT')[1]?.body).toEqual({ mode: 'sandbox', is_enabled: true, credentials: { access_token: 'duffel_test_new' } }))
  })

  it('sets up SMS / WhatsApp with a channel choice and shows sandbox messages as not sent', async () => {
    const termii: Integration = {
      provider: 'termii', label: 'Termii', category: 'messaging', category_label: 'SMS & WhatsApp', description: 'Booking updates by SMS or WhatsApp.',
      configured: true, is_enabled: true, mode: 'sandbox', last_checked_at: null, last_check_ok: null, last_check_message: null,
      fields: [
        { name: 'api_key', label: 'API key', secret: true, required: true, hint: null, value: null, saved_hint: '…1234' },
        { name: 'sender_id', label: 'Sender ID', secret: false, required: true, hint: null, value: 'ALPHA', saved_hint: null },
        { name: 'channel', label: 'Send by', secret: false, required: false, hint: null, value: null, saved_hint: null, options: [{ value: 'sms', label: 'SMS' }, { value: 'whatsapp', label: 'WhatsApp' }] },
      ],
    }
    const server = staff().on('GET /agency/integrations', [200, { data: [duffel(), termii] }])
      .on('PUT /agency/integrations/termii', [200, { data: termii }])
      .on('GET /agency/text-messages', [200, { data: [{ id: 1, provider: 'termii', channel: 'sms', mode: 'sandbox', to: '2348••••••567', event: 'booking.cancelled', body: 'Alpha Travel: Booking BK-1: Cancelled.', status: 'sandbox', error: null, sent_at: null, created_at: '2026-12-23T09:00:00Z' }] }])
    renderApp('/admin/integrations')

    const card = await screen.findByRole('form', { name: 'Termii settings' })
    expect(within(card).getByText(/Nothing is sent/)).toBeInTheDocument()
    await userEvent.selectOptions(within(card).getByLabelText('Send by'), 'WhatsApp')
    await userEvent.click(within(card).getByRole('button', { name: 'Save' }))
    await waitFor(() => expect(server.calls.find((c) => c.url === '/agency/integrations/termii')?.body).toEqual({ mode: 'sandbox', is_enabled: true, credentials: { sender_id: 'ALPHA', channel: 'whatsapp' } }))

    expect(await screen.findByText('Sandbox: not sent')).toBeInTheDocument()
    expect(screen.getByText(/SMS to 2348••••••567/)).toBeInTheDocument()
  })

  it('labels sandbox fares as test data in staff fare search', async () => {
    staff().on('GET /agency/flights/availability', [200, { data: availability('sandbox', 'Duffel') }])
      .on('GET /agency/bookings', [200, { data: [], meta: { current_page: 1, last_page: 1, per_page: 20, total: 0, statuses: {} } }])
      .on('GET /agency/airports', [200, { data: airports }])
      .on('POST /agency/flights/search', [200, { data: { provider: 'Duffel', sandbox: true, searched_at: '2026-12-18T10:00:00Z', offers: [offer('off_test', '100.00', false)] } }])
    renderApp('/admin/flights')
    await userEvent.click(await screen.findByRole('tab', { name: 'Fare search' }))
    expect(await screen.findByText('Duffel sandbox')).toBeInTheDocument()
    await fillRoundTrip()
    await userEvent.click(screen.getByRole('button', { name: 'Search fares' }))
    expect(await screen.findByText('1 fares (sandbox)')).toBeInTheDocument()
    expect(screen.getByText('Sandbox / test fare')).toBeInTheDocument()
  })

  it('shows the requested itinerary and the chosen fare on the booking, marked as not reserved', async () => {
    const b = {
      reference: 'BK-2612-FLY003', status: 'enquiry', status_label: 'Enquiry', payment_status: 'unpaid', service_key: 'flights', package_title: null, destination_text: 'LOS ⇄ DXB',
      travel_date: '2027-03-01', return_date: '2027-03-10', adults: 2, children: 0, infants: 0, special_requests: null, currency: 'NGN', subtotal: '0.00', taxes: '0.00', fees: '0.00',
      discount: '0.00', total: '0.00', amount_paid: '0.00', amount_refunded: '0.00', outstanding: '0.00', deposit_amount: null, deposit_met: false, invoice_number: null,
      contact_name: 'Amina Bello', contact_email: 'amina@example.test', contact_phone: null, can_edit_travellers: true, confirmed_at: null, cancelled_at: null, cancellation_reason: null,
      created_at: '2026-12-18T09:00:00Z', updated_at: '2026-12-18T09:00:00Z', travellers: [], history: [], quotations: [], payments: [], refunds: [], allowed_transitions: [],
      service_details: {
        trip_type: 'round_trip', cabin_class: 'business', flexible_dates: true, preferred_airline: null,
        segments: [{ origin: 'LOS', destination: 'DXB', date: '2027-03-01', origin_name: 'Lagos (LOS)', destination_name: 'Dubai (DXB)' }, { origin: 'DXB', destination: 'LOS', date: '2027-03-10', origin_name: 'Dubai (DXB)', destination_name: 'Lagos (LOS)' }],
        offer: { ...offer('off_live1', '975.25'), provider_label: 'Duffel', sandbox: false, fetched_at: '2026-12-18T10:05:00Z' },
      },
    } as unknown as Booking
    staff().on('GET /agency/bookings/BK-2612-FLY003', [200, { data: b }]).on('GET /agency/staff', [200, { data: [] }])
    renderApp('/admin/bookings/BK-2612-FLY003')
    const card = (await screen.findByRole('heading', { name: 'Flight itinerary' })).closest('section') ?? document.body
    expect(within(card as HTMLElement).getAllByText('Lagos (LOS)')).toHaveLength(2)
    expect(within(card as HTMLElement).getByText(/Round trip · Business · flexible dates/)).toBeInTheDocument()
    expect(within(card as HTMLElement).getByText(/Nothing has been reserved or ticketed/)).toBeInTheDocument()
    expect(within(card as HTMLElement).getByText(/975\.25/)).toBeInTheDocument()
  })
})
