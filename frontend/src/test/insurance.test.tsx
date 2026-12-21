import { screen, waitFor, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import type { AgencyContext, Booking, InsuranceMeta, InsuranceOptions, InsurancePlan, Session, Site } from '../lib/types'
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
  services: [...base.services, { key: 'travel_insurance', name: 'Travel insurance', default_name: 'Travel insurance', description: 'Cover for your trip.', enabled: true, booking_mode: 'enquiry', instant_capable: false, allowed_by_plan: true }],
}
const regions = { worldwide: 'Worldwide', europe: 'Europe', schengen: 'Schengen area' }
const disclaimer = 'Travel insurance is underwritten by the insurer named on each plan, not by Alpha Travel.'
const meta: InsuranceMeta = { plan_types: { single_trip: 'Single trip', annual_multi_trip: 'Annual multi-trip' }, regions, max_travellers: 9, disclaimer, mode: 'plans' }
const plan = (overrides: Partial<InsurancePlan> = {}): InsurancePlan => ({
  id: 4, name: 'Schengen Essential', slug: 'schengen-essential', insurer_name: 'Example Assurance plc', plan_type: 'single_trip', plan_type_label: 'Single trip',
  regions: ['schengen'], summary: 'Meets Schengen visa cover rules.', description: null,
  benefits: [{ label: 'Emergency medical expenses', limit: 'Up to €30,000' }, { label: 'Baggage', limit: 'Up to €1,000' }],
  excess: '€50 per claim', exclusions: 'Extreme sports.', max_trip_days: 90, min_age: 0, max_age: 69, price: '12.50', price_basis: 'per_traveller_per_day',
  price_basis_label: 'Per traveller per day', currency: 'EUR', policy_wording_url: 'https://insurer.example/wording.pdf', is_featured: true,
  ...overrides,
})
const publicSite = () => fakeServer().on('GET /site', [200, { data: site }]).on('GET /auth/me', [401, { message: 'Unauthenticated.' }])
const fill = async (form: HTMLElement, label: RegExp, value: string) => { const el = within(form).getByLabelText(label); await userEvent.clear(el); await userEvent.type(el, value) }

describe('public travel insurance', () => {
  it('shows plans with the insurer and disclaimer, and requests a quote for the chosen plan', async () => {
    const server = publicSite().on('GET /insurance-plans', [200, { data: [plan(), plan({ id: 5, name: 'Annual Worldwide', slug: 'annual-worldwide', plan_type: 'annual_multi_trip', plan_type_label: 'Annual multi-trip', price: null, policy_wording_url: null })], meta }])
      .on('POST /bookings', [201, { message: 'Thank you.', data: { reference: 'BK-2612-INS001' } }])
    renderApp('/insurance')

    const card = await screen.findByRole('article', { name: 'Schengen Essential' })
    expect(within(card).getByText('Insurer: Example Assurance plc')).toBeInTheDocument()
    expect(within(card).getByRole('row', { name: /Emergency medical expenses Up to €30,000/ })).toBeInTheDocument()
    expect(within(card).getByRole('link', { name: /Policy wording/ })).toHaveAttribute('href', 'https://insurer.example/wording.pdf')
    expect(within(screen.getByRole('article', { name: 'Annual Worldwide' })).getByText('Price on request')).toBeInTheDocument()
    expect(screen.getByRole('note', { name: 'Who provides the cover' })).toHaveTextContent(disclaimer)

    await userEvent.click(within(card).getByRole('button', { name: 'Request a quote' }))
    const form = screen.getByRole('form', { name: 'Insurance quote request' })
    expect(within(form).getByLabelText('Plan')).toHaveValue('schengen-essential')
    await fill(form, /Where are you travelling/, 'France and Italy')
    await userEvent.selectOptions(within(form).getByLabelText('Area of cover'), 'schengen')
    await fill(form, /Cover starts/, '2027-05-01')
    await fill(form, /Cover ends/, '2027-05-10')
    await fill(form, /^Adults/, '2')
    await fill(form, /^Children/, '1')
    await fill(form, /Traveller 1/, '41')
    await fill(form, /Traveller 2/, '38')
    await fill(form, /Traveller 3/, '9')
    expect(within(form).getByText(/10 days of cover/)).toBeInTheDocument()
    expect(within(form).getByText(/375\.00/)).toBeInTheDocument()
    expect(within(form).getByText(/the insurer sets the final premium/)).toBeInTheDocument()
    await userEvent.click(within(form).getByRole('checkbox', { name: /pre-existing medical condition/ }))
    await fill(form, /First name/, 'Musa')
    await fill(form, /Last name/, 'Ibrahim')
    await fill(form, /E-mail/, 'musa@example.test')
    await userEvent.click(within(form).getByRole('button', { name: 'Request a quote' }))

    expect(await screen.findByText('BK-2612-INS001')).toBeInTheDocument()
    expect(screen.getByText(/You are not insured yet/)).toBeInTheDocument()
    const body = server.calls.find((c) => c.method === 'POST' && c.url === '/bookings')!.body as Record<string, unknown>
    expect(body).toMatchObject({ service_key: 'travel_insurance', adults: 2, children: 1, infants: 0, first_name: 'Musa' })
    expect(body.details).toEqual({ plan_slug: 'schengen-essential', destination: 'France and Italy', region: 'schengen', start_date: '2027-05-01', end_date: '2027-05-10', traveller_ages: [41, 38, 9], pre_existing_conditions: true })
    expect(body).not.toHaveProperty('total')
  })

  it('warns when a traveller is outside the plan ages and shows server errors on the cover fields', async () => {
    publicSite().on('GET /insurance-plans', [200, { data: [plan()], meta }])
      .on('POST /bookings', [422, { message: 'Invalid.', errors: { 'details.traveller_ages': ['Schengen Essential accepts travellers aged 0–69. Choose another plan or ask the agency to recommend one.'], 'details.end_date': ['Schengen Essential covers trips of up to 90 days.'] } }])
    renderApp('/insurance?plan=schengen-essential')
    const form = await screen.findByRole('form', { name: 'Insurance quote request' })
    await fill(form, /Cover starts/, '2027-05-01')
    await fill(form, /Cover ends/, '2027-05-10')
    await fill(form, /Traveller 1/, '72')
    expect(within(form).getByText(/accepts travellers aged 0–69\. Choose another plan/)).toBeInTheDocument()
    await userEvent.click(within(form).getByRole('button', { name: 'Request a quote' }))
    expect(await within(form).findByText(/accepts travellers aged 0–69\. Choose another plan or ask the agency/)).toBeInTheDocument()
    expect(within(form).getByText('Schengen Essential covers trips of up to 90 days.')).toBeInTheDocument()
    expect(within(form).getByLabelText(/Cover ends/)).toHaveAttribute('aria-invalid', 'true')
    await fill(form, /Traveller 1/, '45')
    expect(within(form).queryByText(/accepts travellers aged/)).toBeNull()
  })

  it('lets customers ask for a recommendation when no plans are listed, and sends the generic booking link here', async () => {
    publicSite().on('GET /insurance-plans', [200, { data: [], meta }])
    renderApp('/book?service=travel_insurance')
    expect(await screen.findByText('No plans listed yet')).toBeInTheDocument()
    expect(within(screen.getByRole('form', { name: 'Insurance quote request' })).getByLabelText('Plan')).toHaveValue('')
  })

  it('is not found when the agency does not offer insurance', async () => {
    fakeServer().on('GET /site', [200, { data: base }]).on('GET /auth/me', [401, { message: 'Unauthenticated.' }])
    renderApp('/insurance')
    expect(await screen.findByText(/not found/i)).toBeInTheDocument()
  })
})

describe('agency insurance administration', () => {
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
  const options: InsuranceOptions = { plan_types: meta.plan_types, regions, price_basis: { per_traveller: 'Per traveller', per_traveller_per_day: 'Per traveller per day', per_policy: 'Per policy' }, disclaimer, mode: 'plans', provider: null }
  const staff = () => fakeServer().on('GET /site', [200, { data: site }]).on('GET /auth/me', [200, { data: staffSession }]).on('GET /agency/context', [200, { data: context }])
    .on('GET /agency/insurance-options', [200, { data: options }])

  it('creates a plan with cover limits and areas, checking the age range first', async () => {
    const server = staff().on('POST /agency/insurance-plans', (req) => [201, { data: { ...plan(), ...(req.body as object), id: 9, status: 'draft', updated_at: '2026-12-21T10:00:00Z' } }])
      .on('GET /agency/insurance-plans/9', [200, { data: { ...plan(), id: 9, status: 'draft', updated_at: '2026-12-21T10:00:00Z' } }])
    renderApp('/admin/insurance/new')
    const form = await screen.findByRole('form', { name: 'Insurance plan' })
    expect(within(form).getByRole('note', { name: 'Who provides the cover' })).toHaveTextContent(disclaimer)
    await fill(form, /Plan name/, 'Schengen Essential')
    await fill(form, /^Insurer/, 'Example Assurance plc')
    await userEvent.click(within(form).getByRole('checkbox', { name: 'Schengen area' }))
    const first = within(form).getByRole('listitem', { name: 'Benefit 1' })
    await fill(first, /^Limit/, 'Up to €30,000')
    await userEvent.click(within(form).getByRole('button', { name: 'Remove benefit 2' }))
    await fill(form, /Minimum age/, '18')
    await fill(form, /Maximum age/, '10')
    await fill(form, /Price from/, '12.50')
    await userEvent.click(within(form).getByRole('button', { name: 'Create plan' }))
    expect(await within(form).findByText('Must be at least the minimum age')).toBeInTheDocument()
    expect(server.calls.some((c) => c.method === 'POST')).toBe(false)

    await fill(form, /Maximum age/, '69')
    await userEvent.click(within(form).getByRole('button', { name: 'Create plan' }))
    await waitFor(() => expect(server.calls.some((c) => c.method === 'POST')).toBe(true))
    const body = server.calls.find((c) => c.method === 'POST')!.body as Record<string, unknown>
    expect(body).toMatchObject({ name: 'Schengen Essential', insurer_name: 'Example Assurance plc', regions: ['schengen'], min_age: 18, max_age: 69, max_trip_days: null, price: '12.50', price_basis: 'per_traveller', currency: 'USD', status: 'draft', policy_wording_url: null })
    expect(body.benefits).toEqual([{ label: 'Emergency medical expenses', limit: 'Up to €30,000' }])
  })

  it('shows the requested cover on the booking, flagging conditions to declare and the price as unconfirmed', async () => {
    const b = {
      reference: 'BK-2612-INS002', status: 'enquiry', status_label: 'Enquiry', payment_status: 'unpaid', service_key: 'travel_insurance', package_title: null, destination_text: 'France',
      travel_date: '2027-05-01', return_date: '2027-05-10', adults: 2, children: 0, infants: 0, special_requests: null, currency: 'USD', subtotal: '0.00', taxes: '0.00', fees: '0.00',
      discount: '0.00', total: '0.00', amount_paid: '0.00', amount_refunded: '0.00', outstanding: '0.00', deposit_amount: null, deposit_met: false, invoice_number: null,
      contact_name: 'Musa Ibrahim', contact_email: 'musa@example.test', contact_phone: null, can_edit_travellers: true, confirmed_at: null, cancelled_at: null, cancellation_reason: null,
      created_at: '2026-12-18T09:00:00Z', updated_at: '2026-12-18T09:00:00Z', travellers: [], history: [], quotations: [], payments: [], refunds: [], allowed_transitions: [],
      service_details: {
        plan: { id: 4, slug: 'schengen-essential', name: 'Schengen Essential', insurer_name: 'Example Assurance plc', plan_type: 'single_trip' },
        destination: 'France', region: 'schengen', start_date: '2027-05-01', end_date: '2027-05-10', days: 10, traveller_ages: [41, 38], pre_existing_conditions: true,
        indicative: { currency: 'EUR', price: '12.50', price_basis: 'per_traveller_per_day', total: '250.00' },
      },
    } as unknown as Booking
    staff().on('GET /agency/bookings/BK-2612-INS002', [200, { data: b }]).on('GET /agency/staff', [200, { data: [] }])
    renderApp('/admin/bookings/BK-2612-INS002')
    expect(await screen.findByRole('heading', { name: 'Insurance cover' })).toBeInTheDocument()
    expect(screen.getByText(/insurer Example Assurance plc/)).toBeInTheDocument()
    expect(screen.getByText('41, 38')).toBeInTheDocument()
    expect(screen.getByText(/The insurer must screen them before quoting/)).toBeInTheDocument()
    expect(screen.getByText(/get the insurer's quote before quoting the customer/)).toBeInTheDocument()
  })
})
