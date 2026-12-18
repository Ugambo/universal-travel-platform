import { screen, waitFor, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import type { AgencyContext, Booking, Hotel, HotelOptions, Session, Site } from '../lib/types'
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
  services: [...base.services, { key: 'hotels', name: 'Hotels', default_name: 'Hotels', description: 'Hotel reservations.', enabled: true, booking_mode: 'enquiry', instant_capable: true, allowed_by_plan: true }],
}
const amenities = { wifi: 'Free Wi-Fi', pool: 'Swimming pool', tv: 'TV' }
const hotel = (overrides: Partial<Hotel> = {}): Hotel => ({
  id: 7, name: 'Palm Court Hotel', slug: 'palm-court', property_type: 'hotel', property_type_label: 'Hotel', star_rating: 4, address: '1 Creek Road', city: 'Dubai', country_code: 'AE',
  destination: null, short_description: 'Near the creek.', description: 'A calm hotel.', featured_image_url: null, gallery: [], amenities: ['wifi', 'pool'],
  check_in_time: '14:00', check_out_time: '12:00', policies: null, cancellation_policy: null, currency: 'USD', price_from: '120.00', is_featured: false, seo_title: null, seo_description: null,
  rooms: [
    { id: 11, name: 'Deluxe King', description: null, max_adults: 2, max_children: 1, bed_type: '1 king', size_sqm: 32, board_basis: 'breakfast', board_basis_label: 'Bed & breakfast', amenities: ['tv'], images: [], price_per_night: '120.00', availability: 'available', availability_label: 'Available', is_active: true },
    { id: 12, name: 'Penthouse', description: null, max_adults: 2, max_children: 0, bed_type: null, size_sqm: null, board_basis: 'room_only', board_basis_label: 'Room only', amenities: [], images: [], price_per_night: '900.00', availability: 'sold_out', availability_label: 'Not available', is_active: true },
  ],
  ...overrides,
})
const publicSite = () => fakeServer().on('GET /site', [200, { data: site }]).on('GET /auth/me', [401, { message: 'Unauthenticated.' }])

describe('public hotels', () => {
  it('lists hotels with their indicative rate and links the search to the hotel page', async () => {
    publicSite().on('GET /hotels', [200, { data: [hotel({ rooms: undefined })], meta: { current_page: 1, last_page: 1, per_page: 12, total: 1, amenities, mode: 'listings' } }])
    renderApp('/hotels?check_in=2027-03-01&check_out=2027-03-04&adults=2')
    const card = await screen.findByRole('link', { name: /Palm Court Hotel/ })
    expect(card).toHaveAttribute('href', '/hotels/palm-court?check_in=2027-03-01&check_out=2027-03-04&adults=2')
    expect(within(card).getByText(/120\.00/)).toBeInTheDocument()
    expect(screen.getByText(/indicative rates/)).toBeInTheDocument()
    expect(screen.getByRole('heading', { name: 'Request any hotel' })).toBeInTheDocument()
  })

  it('requests a chosen room with the stay, sending no price, and shows the estimate as indicative', async () => {
    const server = publicSite().on('GET /hotels/palm-court', [200, { data: hotel(), meta: { amenities } }])
      .on('POST /bookings', [201, { message: 'Thank you.', data: { reference: 'BK-2612-HTL001' } }])
    renderApp('/hotels/palm-court?check_in=2027-03-01&check_out=2027-03-04&adults=2&children=1')

    const deluxe = await screen.findByRole('article', { name: 'Deluxe King' })
    expect(screen.getByText('Swimming pool')).toBeInTheDocument()
    expect(within(screen.getByRole('article', { name: 'Penthouse' })).queryByRole('button')).toBeNull()
    await userEvent.click(within(deluxe).getByRole('button', { name: 'Request this room' }))
    const form = screen.getByRole('form', { name: 'Hotel request' })
    expect(within(form).getByLabelText(/^Room(?!s)/)).toHaveValue('11')
    expect(within(form).getByText(/360\.00/)).toBeInTheDocument()
    expect(within(form).getByText(/Indicative only/)).toBeInTheDocument()
    await userEvent.type(within(form).getByLabelText(/First name/), 'Musa')
    await userEvent.type(within(form).getByLabelText(/Last name/), 'Ibrahim')
    await userEvent.type(within(form).getByLabelText(/E-mail/), 'musa@example.test')
    await userEvent.click(within(form).getByRole('button', { name: 'Send hotel request' }))

    expect(await screen.findByText('BK-2612-HTL001')).toBeInTheDocument()
    const body = server.calls.find((c) => c.method === 'POST' && c.url === '/bookings')!.body as Record<string, unknown>
    expect(body).toMatchObject({ service_key: 'hotels', adults: 2, children: 1 })
    expect(body.details).toEqual({ check_in: '2027-03-01', check_out: '2027-03-04', rooms: 1, hotel_slug: 'palm-court', room_id: 11 })
  })

  it('warns when the chosen room cannot sleep the party and shows server errors on the stay fields', async () => {
    publicSite().on('GET /hotels/palm-court', [200, { data: hotel(), meta: { amenities } }])
      .on('POST /bookings', [422, { message: 'Invalid.', errors: { 'details.rooms': ['Deluxe King sleeps up to 2 adults and 1 children per room. Add rooms or choose another room.'] } }])
    renderApp('/hotels/palm-court?adults=3')
    const form = await screen.findByRole('form', { name: 'Hotel request' })
    await userEvent.selectOptions(within(form).getByLabelText(/^Room(?!s)/), '11')
    expect(within(form).getByText(/sleeps up to 2 adults and 1 children per room/)).toBeInTheDocument()
    await userEvent.click(within(form).getByRole('button', { name: 'Send hotel request' }))
    expect(await within(form).findAllByText(/Add rooms or choose another room/)).toHaveLength(2)
    expect(within(form).getByLabelText(/^Rooms/)).toHaveAttribute('aria-invalid', 'true')
  })

  it('sends hotel requests from the generic booking page to the hotels page', async () => {
    publicSite().on('GET /hotels', [200, { data: [], meta: { current_page: 1, last_page: 1, per_page: 12, total: 0, amenities, mode: 'listings' } }])
    renderApp('/book?service=hotels')
    expect(await screen.findByText('No hotels listed yet')).toBeInTheDocument()
  })
})

describe('agency hotel administration', () => {
  const permissions = ['services.manage', 'bookings.view']
  const staffSession: Session = {
    user: { id: 3, type: 'staff', name: 'Tunde Travel', email: 'tunde@alpha.test', phone: null, status: 'active', email_verified: true, last_login_at: null, created_at: '' },
    platform_permissions: [], customer_agency: null,
    memberships: [{ agency: { uuid: 'agency-a', name: 'Alpha Travel', slug: 'alpha', status: 'active' }, role: { key: 'travel_manager', name: 'Travel Manager' }, permissions }],
  }
  const context = {
    agency: { uuid: 'agency-a', slug: 'alpha', name: 'Alpha Travel', status: 'active', default_currency: 'USD', timezone: 'Africa/Lagos', country_code: 'NG' },
    role: { key: 'travel_manager', name: 'Travel Manager' }, permissions,
    subscription: { status: 'active', billing_cycle: 'monthly', starts_at: null, ends_at: null, plan: null }, services: site.kind === 'agency' ? site.services : [], settings: base.settings,
  } as unknown as AgencyContext
  const options: HotelOptions = {
    property_types: { hotel: 'Hotel', resort: 'Resort' }, board_basis: { room_only: 'Room only', breakfast: 'Bed & breakfast' },
    availability: { available: 'Available', limited: 'Limited availability', on_request: 'On request', sold_out: 'Not available' }, amenities, mode: 'listings',
  }
  const staff = () => fakeServer().on('GET /site', [200, { data: site }]).on('GET /auth/me', [200, { data: staffSession }]).on('GET /agency/context', [200, { data: context }])
    .on('GET /agency/hotel-options', [200, { data: options }]).on('GET /agency/destination-options', [200, { data: [] }])

  it('saves room types keeping the ids of existing ones', async () => {
    const existing = { ...hotel(), status: 'published' as const, updated_at: '2026-12-18T10:00:00Z' }
    const server = staff().on('GET /agency/hotels/7', [200, { data: existing }])
      .on('PUT /agency/hotels/7', (req) => [200, { data: { ...existing, ...(req.body as object) } }])
    renderApp('/admin/hotels/7')
    expect(await screen.findByDisplayValue('Palm Court Hotel')).toBeInTheDocument()
    await userEvent.click(screen.getByRole('button', { name: 'Add room type' }))
    const added = screen.getByRole('listitem', { name: 'Room type 3' })
    await userEvent.type(within(added).getByLabelText(/^Name/), 'Studio')
    await userEvent.click(screen.getByRole('button', { name: 'Remove room type 2' }))
    await userEvent.click(screen.getByRole('button', { name: 'Save hotel' }))

    await waitFor(() => expect(server.calls.some((c) => c.method === 'PUT')).toBe(true))
    const body = server.calls.find((c) => c.method === 'PUT')!.body as { rooms: Array<Record<string, unknown>>; amenities: string[] }
    expect(body.rooms.map((r) => [r.id, r.name])).toEqual([[11, 'Deluxe King'], [undefined, 'Studio']])
    expect(body.rooms[0]).toMatchObject({ max_adults: 2, max_children: 1, price_per_night: '120.00', size_sqm: 32 })
    expect(body.rooms[1]).toMatchObject({ price_per_night: null, availability: 'on_request' })
    expect(body.amenities).toEqual(['wifi', 'pool'])
  })

  it('shows the requested stay on the booking with the listed rate marked for confirmation', async () => {
    const b = {
      reference: 'BK-2612-HTL002', status: 'enquiry', status_label: 'Enquiry', payment_status: 'unpaid', service_key: 'hotels', package_title: null, destination_text: 'Palm Court Hotel, Dubai',
      travel_date: '2027-03-01', return_date: '2027-03-04', adults: 2, children: 0, infants: 0, special_requests: null, currency: 'USD', subtotal: '0.00', taxes: '0.00', fees: '0.00',
      discount: '0.00', total: '0.00', amount_paid: '0.00', amount_refunded: '0.00', outstanding: '0.00', deposit_amount: null, deposit_met: false, invoice_number: null,
      contact_name: 'Musa Ibrahim', contact_email: 'musa@example.test', contact_phone: null, can_edit_travellers: true, confirmed_at: null, cancelled_at: null, cancellation_reason: null,
      created_at: '2026-12-18T09:00:00Z', updated_at: '2026-12-18T09:00:00Z', travellers: [], history: [], quotations: [], payments: [], refunds: [], allowed_transitions: [],
      service_details: {
        check_in: '2027-03-01', check_out: '2027-03-04', nights: 3, rooms: 1, destination: null, star_rating: null, board_basis: 'breakfast',
        hotel: { id: 7, slug: 'palm-court', name: 'Palm Court Hotel', city: 'Dubai', country_code: 'AE', star_rating: 4 }, room: { id: 11, name: 'Deluxe King', board_basis: 'breakfast' },
        indicative: { currency: 'USD', price_per_night: '120.00', total: '360.00' },
      },
    } as unknown as Booking
    staff().on('GET /agency/bookings/BK-2612-HTL002', [200, { data: b }]).on('GET /agency/staff', [200, { data: [] }])
    renderApp('/admin/bookings/BK-2612-HTL002')
    expect(await screen.findByRole('heading', { name: 'Hotel stay' })).toBeInTheDocument()
    expect(screen.getByText(/1 × Deluxe King/)).toBeInTheDocument()
    expect(screen.getByText(/\(3 nights\)/)).toBeInTheDocument()
    expect(screen.getByText(/confirm with the hotel before quoting/)).toBeInTheDocument()
  })
})
