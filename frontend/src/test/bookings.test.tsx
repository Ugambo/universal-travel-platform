import { screen, waitFor, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { beforeEach, describe, expect, it } from 'vitest'
import type { AgencyContext, Booking, Quotation, Session, Site, TourPackage } from '../lib/types'
import { agencySite, customerSession, fakeServer } from './server'
import { renderApp } from './renderApp'

beforeEach(() => {
  localStorage.clear()
  sessionStorage.clear()
})

const page = <T,>(data: T[]) => ({ data, meta: { current_page: 1, last_page: 1, per_page: 12, total: data.length } })

const pkg: TourPackage = {
  id: 1, title: 'Dubai City Break', slug: 'dubai-city-break', service_key: 'tour_packages', travel_type: 'family', short_description: 'Five days in Dubai',
  description: 'A relaxed city break.', featured_image_url: null, gallery: [], currency: 'NGN', price: '1500000.00', discounted_price: null, effective_price: '1500000.00',
  duration_days: 5, duration_nights: 4, departure_location: 'Kano', departure_date: null, return_date: null, min_group_size: null, max_group_size: null,
  accommodation: null, inclusions: ['Hotel', 'Breakfast'], exclusions: ['Visa fees'], important_info: null, cancellation_policy: null, booking_mode: 'enquiry',
  availability: 'available', seats_available: null, is_featured: true, status: 'published', seo_title: null, seo_description: null, destination_id: 2, category_id: null,
  destination: { id: 2, name: 'Dubai', slug: 'dubai', country_code: 'AE', city: 'Dubai' }, category: null,
  itinerary: [{ id: 1, day_number: 1, title: 'Arrival', description: null, meals: null, accommodation: null }, { id: 2, day_number: 2, title: 'Desert safari', description: null, meals: 'B, D', accommodation: null }],
  prices: [{ id: 1, price_type: 'adult', label: 'Adult sharing', amount: '1500000.00', min_travellers: null }], created_at: '', updated_at: '',
}

const quotation: Quotation = {
  id: 9, reference: 'BK-2612-ABCDEF-Q1', version: 1, status: 'sent', is_expired: false, currency: 'NGN', subtotal: '1050.09', taxes: '10.01', fees: '0.50', discount: '0.02', total: '1060.58',
  valid_until: '2099-01-01', notes: null, terms: null, sent_at: '2026-12-18T10:00:00Z', responded_at: null, response_note: null, created_at: '',
  items: [{ id: 1, description: 'Flights and hotel', quantity: 3, unit_price: '333.33', amount: '999.99' }, { id: 2, description: 'Transfer', quantity: 1, unit_price: '50.10', amount: '50.10' }],
}

const base = agencySite as Extract<Site, { kind: 'agency' }>
const hausaSite: Site = { ...base, settings: { ...base.settings, localization: { ...base.settings.localization, supported_languages: ['en', 'ha'] } } }

function booking(overrides: Partial<Booking> = {}): Booking {
  return {
    reference: 'BK-2612-ABCDEF', status: 'quotation_sent', status_label: 'Quotation sent', payment_status: 'unpaid', service_key: 'tour_packages', package_title: 'Dubai City Break',
    destination_text: 'Dubai', travel_date: '2027-02-01', return_date: null, adults: 2, children: 0, infants: 0, special_requests: null, currency: 'NGN', subtotal: '0.00', taxes: '0.00',
    fees: '0.00', discount: '0.00', total: '0.00', amount_paid: '0.00', amount_refunded: '0.00', outstanding: '0.00', deposit_amount: null, deposit_met: false, invoice_number: null, contact_name: 'Ada Customer', contact_email: 'ada@example.test', contact_phone: null,
    can_edit_travellers: true, confirmed_at: null, cancelled_at: null, cancellation_reason: null, created_at: '2026-12-18T09:00:00Z', updated_at: '2026-12-18T09:00:00Z',
    travellers: [], history: [{ to_status: 'enquiry', created_at: '2026-12-18T09:00:00Z' }, { to_status: 'quotation_sent', created_at: '2026-12-18T10:00:00Z' }], quotations: [quotation],
    ...overrides,
  }
}

describe('public catalogue and booking requests', () => {
  it('shows a package with its itinerary and sends a booking request for it', async () => {
    const server = fakeServer().on('GET /site', [200, { data: agencySite }]).on('GET /auth/me', [401, {}])
      .on(`GET /packages/${pkg.slug}`, [200, { data: pkg }])
      .on('POST /bookings', [201, { message: 'Thank you. Your request has been received; this is not yet a confirmed booking.', data: { reference: 'BK-2612-XYZ234', status: 'enquiry' } }])
    renderApp('/packages/dubai-city-break')
    expect(await screen.findByRole('heading', { name: 'Dubai City Break', level: 1 })).toBeInTheDocument()
    expect(screen.getByText('Desert safari')).toBeInTheDocument()
    expect(screen.getByText('Visa fees')).toBeInTheDocument()

    const form = screen.getByRole('form', { name: 'Booking request' })
    expect(within(form).queryByLabelText(/Service/)).toBeNull() // fixed by the package
    await userEvent.type(within(form).getByLabelText(/First name/), 'Ada')
    await userEvent.type(within(form).getByLabelText(/Last name/), 'Customer')
    await userEvent.type(within(form).getByLabelText(/E-mail/), 'ada@example.test')
    await userEvent.click(within(form).getByRole('button', { name: 'Send booking request' }))

    expect(await screen.findByText('BK-2612-XYZ234')).toBeInTheDocument()
    expect(screen.getByText(/not yet a confirmed booking/)).toBeInTheDocument()
    const body = server.calls.find((c) => c.url === '/bookings')!.body as Record<string, unknown>
    expect(body).toMatchObject({ package_slug: 'dubai-city-break', adults: 2, children: 0, first_name: 'Ada', email: 'ada@example.test' })
    expect(body.service_key).toBeUndefined()
  })

  it('validates traveller numbers before sending a general request', async () => {
    const server = fakeServer().on('GET /site', [200, { data: agencySite }]).on('GET /auth/me', [401, {}])
    renderApp('/book?service=tour_packages')
    const form = await screen.findByRole('form', { name: 'Booking request' })
    expect(within(form).getByLabelText(/Service/)).toHaveValue('tour_packages')
    await userEvent.clear(within(form).getByLabelText(/Adults/))
    await userEvent.type(within(form).getByLabelText(/Adults/), '1')
    await userEvent.clear(within(form).getByLabelText(/Infants/))
    await userEvent.type(within(form).getByLabelText(/Infants/), '2')
    await userEvent.click(within(form).getByRole('button', { name: 'Send booking request' }))
    expect(await screen.findByText('Each infant must travel with an adult')).toBeInTheDocument()
    expect(server.calls.some((c) => c.url === '/bookings')).toBe(false)
  })

  it('lists packages from the API with the chosen filters', async () => {
    const server = fakeServer().on('GET /site', [200, { data: agencySite }]).on('GET /auth/me', [401, {}])
      .on('GET /packages', [200, page([pkg])]).on('GET /destinations', [200, page([])]).on('GET /package-categories', [200, { data: [] }])
    renderApp('/packages?travel_type=family')
    expect(await screen.findByRole('heading', { name: 'Dubai City Break' })).toBeInTheDocument()
    await userEvent.selectOptions(screen.getByLabelText('Sort packages'), 'price')
    await waitFor(() => expect(server.calls.filter((c) => c.url === '/packages').length).toBeGreaterThan(1))
    expect(window.location.search).toContain('sort=price')
    expect(window.location.search).toContain('travel_type=family')
  })
})

describe('customer portal bookings', () => {
  it('lets the customer accept a quotation and explains that payment is still pending', async () => {
    const accepted = booking({ status: 'awaiting_payment', status_label: 'Awaiting payment', total: '1060.58', outstanding: '1060.58', quotations: [{ ...quotation, status: 'accepted' }] })
    const server = fakeServer().on('GET /site', [200, { data: agencySite }]).on('GET /auth/me', [200, { data: customerSession() }])
      .on('GET /customer/bookings/BK-2612-ABCDEF', [200, { data: booking() }])
      .on('POST /customer/bookings/BK-2612-ABCDEF/quotations/9/respond', [200, { data: accepted }])
    renderApp('/account/bookings/BK-2612-ABCDEF')
    expect(await screen.findByText('awaiting your answer')).toBeInTheDocument()
    expect(screen.getByText('Flights and hotel')).toBeInTheDocument()
    await userEvent.click(screen.getByRole('button', { name: 'Accept quotation' }))
    expect(await screen.findByText('Quotation accepted', { selector: 'p' })).toBeInTheDocument()
    expect(screen.getByText(/confirmed only after payment is verified/)).toBeInTheDocument()
    expect(server.calls.find((c) => c.url.endsWith('/respond'))!.body).toMatchObject({ accept: true })
  })

  it('shows the account area in Hausa when the customer chose it', async () => {
    localStorage.setItem('utp.lang', 'ha')
    fakeServer().on('GET /site', [200, { data: hausaSite }]).on('GET /auth/me', [200, { data: customerSession() }])
      .on('GET /customer/bookings/BK-2612-ABCDEF', [200, { data: booking() }])
    renderApp('/account/bookings/BK-2612-ABCDEF')
    expect(await screen.findByText('ana jiran amsarku')).toBeInTheDocument()
    expect(screen.getAllByText('An aika ƙiyasin farashi').length).toBeGreaterThan(0) // status sent by the server
    expect(screen.getByRole('button', { name: 'Karɓi ƙiyasin farashi' })).toBeInTheDocument()
    expect(screen.getByText(/manya 2/)).toBeInTheDocument()
    expect(screen.getByRole('link', { name: 'Ajiyoyi' })).toBeInTheDocument()
    expect(screen.getByText('Flights and hotel')).toBeInTheDocument() // the agency's own words stay as written
  })

  it('asks the customer to confirm their e-mail before showing bookings', async () => {
    const server = fakeServer().on('GET /site', [200, { data: agencySite }]).on('GET /auth/me', [200, { data: customerSession() }])
      .on('GET /customer/bookings', [403, { message: 'Confirm your e-mail address to see your bookings.', code: 'email_verification_required' }])
      .on('POST /auth/verify-email/resend', [200, { message: 'ok' }])
    renderApp('/account/bookings')
    expect(await screen.findByRole('heading', { name: 'Confirm your e-mail address' })).toBeInTheDocument()
    await userEvent.click(screen.getByRole('button', { name: 'Send a new link' }))
    expect(await screen.findByText(/new confirmation link is on its way/)).toBeInTheDocument()
    expect(server.calls.some((c) => c.method === 'POST' && c.url === '/auth/verify-email/resend')).toBe(true)
  })

  it('confirms the address from the e-mailed link', async () => {
    const server = fakeServer().on('GET /site', [200, { data: agencySite }]).on('GET /auth/me', [401, {}])
      .on('POST /auth/verify-email', [200, { data: { email: 'ada@example.test' } }])
    renderApp('/verify-email?token=7.123.abc')
    expect(await screen.findByText('ada@example.test')).toBeInTheDocument()
    expect(server.calls.find((c) => c.url === '/auth/verify-email')!.body).toEqual({ token: '7.123.abc' })
  })
})

describe('agency booking administration', () => {
  const staffSession: Session = {
    user: { id: 3, type: 'staff', name: 'Sam Staff', email: 'sam@alpha.test', phone: null, status: 'active', email_verified: true, last_login_at: null, created_at: '' },
    platform_permissions: [], customer_agency: null,
    memberships: [{ agency: { uuid: 'agency-a', name: 'Alpha Travel', slug: 'alpha', status: 'active' }, role: { key: 'booking_officer', name: 'Booking Officer' }, permissions: ['bookings.view', 'bookings.update', 'quotations.manage'] }],
  }
  const context = {
    agency: { uuid: 'agency-a', slug: 'alpha', name: 'Alpha Travel', status: 'active', default_currency: 'NGN', timezone: 'Africa/Lagos', country_code: 'NG' },
    role: { key: 'booking_officer', name: 'Booking Officer' }, permissions: ['bookings.view', 'bookings.update', 'quotations.manage'],
    subscription: { status: 'active', billing_cycle: 'monthly', starts_at: null, ends_at: null, plan: null }, services: agencySite.kind === 'agency' ? agencySite.services : [],
    settings: agencySite.kind === 'agency' ? agencySite.settings : undefined,
  } as unknown as AgencyContext

  it('keeps the staff console in English even after browsing the website in Hausa', async () => {
    localStorage.setItem('utp.lang', 'ha')
    fakeServer().on('GET /site', [200, { data: hausaSite }]).on('GET /auth/me', [200, { data: staffSession }]).on('GET /agency/context', [200, { data: context }])
      .on('GET /agency/bookings/BK-2612-ABCDEF', [200, { data: booking({ status: 'enquiry', status_label: 'Enquiry', allowed_transitions: ['awaiting_customer'] }) }])
    renderApp('/admin/bookings/BK-2612-ABCDEF')
    expect(await screen.findByRole('button', { name: 'Waiting on customer' })).toBeInTheDocument()
    expect(screen.getAllByText('Enquiry').length).toBeGreaterThan(0) // shared status badge, not "Tambaya"
    expect(screen.queryByText('Tambaya')).toBeNull()
    expect(document.documentElement.lang).toBe('en')
  })

  it('previews exact quotation totals and only offers transitions staff may perform', async () => {
    const draft: Quotation = { ...quotation, status: 'draft', sent_at: null }
    const server = fakeServer().on('GET /site', [200, { data: agencySite }]).on('GET /auth/me', [200, { data: staffSession }]).on('GET /agency/context', [200, { data: context }])
      .on('GET /agency/bookings/BK-2612-ABCDEF', [200, { data: booking({ status: 'enquiry', status_label: 'Enquiry', quotations: [draft], allowed_transitions: ['awaiting_customer', 'cancelled'] }) }])
      .on('POST /agency/quotations/9/send', [200, { data: { ...quotation } }])
    renderApp('/admin/bookings/BK-2612-ABCDEF')
    expect(await screen.findByRole('button', { name: 'Waiting on customer' })).toBeInTheDocument()
    expect(screen.queryByRole('button', { name: 'Cancel booking' })).toBeNull() // lacks bookings.cancel

    await userEvent.click(screen.getByRole('button', { name: 'New quotation' }))
    const dialog = await screen.findByRole('dialog')
    await userEvent.clear(within(dialog).getByLabelText('Qty'))
    await userEvent.type(within(dialog).getByLabelText('Qty'), '3')
    await userEvent.type(within(dialog).getByLabelText('Unit price'), '333.33')
    await userEvent.type(within(dialog).getByLabelText('Taxes'), '10.01')
    await userEvent.type(within(dialog).getByLabelText('Discount'), '0.02')
    expect(within(dialog).getByText(/999\.99/)).toBeInTheDocument()
    expect(within(dialog).getByText(/1,009\.98/)).toBeInTheDocument()
    await userEvent.click(within(dialog).getByRole('button', { name: 'Cancel' }))

    await userEvent.click(screen.getByRole('button', { name: 'Send to customer' }))
    await waitFor(() => expect(server.calls.some((c) => c.method === 'POST' && c.url === '/agency/quotations/9/send')).toBe(true))
  })
})
