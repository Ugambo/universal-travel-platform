import { screen, waitFor, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { beforeEach, describe, expect, it } from 'vitest'
import { agencySite, customerSession, fakeServer, platformSite } from './server'
import { renderApp } from './renderApp'

beforeEach(() => {
  localStorage.clear()
  sessionStorage.clear()
})

describe('site resolution', () => {
  it('renders the agency website with its own name, services and brand colour', async () => {
    fakeServer().on('GET /site', [200, { data: agencySite }]).on('GET /auth/me', [401, { message: 'Unauthenticated.' }])
    renderApp('/')
    expect(await screen.findAllByText('Alpha Travel')).not.toHaveLength(0)
    expect((await screen.findAllByText('Visa Assistance')).length).toBeGreaterThan(0)
    expect(document.documentElement.style.getPropertyValue('--brand-primary')).toBe('#0f766e')
  })

  it('shows a clear message when no agency matches the domain', async () => {
    fakeServer().on('GET /site', [404, { message: 'Not found', code: 'tenant_not_found' }])
    renderApp('/')
    expect(await screen.findByText('Site not found', {}, { timeout: 4000 })).toBeInTheDocument()
  })

  it('shows the unavailable page for suspended or unverified agencies', async () => {
    fakeServer().on('GET /site', [503, { data: { kind: 'agency_unavailable', agency: { name: 'Paused Travel', status: 'suspended' } } }]).on('GET /auth/me', [401, {}])
    renderApp('/')
    expect(await screen.findByText(/Paused Travel/)).toBeInTheDocument()
  })

  it('renders the platform landing page with live plans on the central domain', async () => {
    fakeServer().on('GET /site', [200, { data: platformSite }]).on('GET /auth/me', [401, {}])
      .on('GET /plans', [200, { data: [{ id: 1, key: 'starter', name: 'Starter', description: null, price_monthly: '10.00', price_annual: '100.00', currency: 'USD', trial_days: 0, max_staff: 5, max_bookings_per_month: null, storage_mb: null, custom_domain_allowed: false, services: ['visa_assistance'], is_public: true, is_active: true }] }])
    renderApp('/')
    expect(await screen.findByText('Starter')).toBeInTheDocument()
    expect(screen.getByText('Up to 5 staff accounts')).toBeInTheDocument()
    expect(screen.getAllByRole('link', { name: /register your agency/i }).length).toBeGreaterThan(0)
  })
})

describe('navigation', () => {
  it('navigates from the home page to the contact page', async () => {
    fakeServer().on('GET /site', [200, { data: agencySite }]).on('GET /auth/me', [401, {}])
    renderApp('/')
    const nav = await screen.findByRole('navigation', { name: 'Main' })
    await userEvent.click(within(nav).getByRole('link', { name: 'Contact' }))
    expect(await screen.findByRole('button', { name: 'Send enquiry' })).toBeInTheDocument()
  })

  it('redirects protected areas to sign-in when not authenticated', async () => {
    fakeServer().on('GET /site', [200, { data: agencySite }]).on('GET /auth/me', [401, {}])
    renderApp('/account/profile')
    expect(await screen.findByRole('heading', { name: 'Sign in' })).toBeInTheDocument()
    expect(window.location.search).toContain('next=%2Faccount%2Fprofile')
  })

  it('does not let a customer into the agency admin', async () => {
    fakeServer().on('GET /site', [200, { data: agencySite }]).on('GET /auth/me', [200, { data: customerSession() }])
    renderApp('/admin')
    expect(await screen.findByText('Access denied')).toBeInTheDocument()
  })
})

describe('authentication flow', () => {
  it('validates the login form before calling the API', async () => {
    const server = fakeServer().on('GET /site', [200, { data: agencySite }]).on('GET /auth/me', [401, {}])
    renderApp('/login')
    await userEvent.click(await screen.findByRole('button', { name: 'Sign in' }))
    expect(await screen.findByText('Enter a valid e-mail address')).toBeInTheDocument()
    expect(screen.getByText('Enter your password')).toBeInTheDocument()
    expect(server.calls.some((c) => c.url === '/auth/login')).toBe(false)
  })

  it('shows the server error for wrong credentials', async () => {
    fakeServer().on('GET /site', [200, { data: agencySite }]).on('GET /auth/me', [401, {}])
      .on('POST /auth/login', [422, { message: 'These credentials do not match our records.', errors: { email: ['These credentials do not match our records.'] } }])
    renderApp('/login')
    await userEvent.type(await screen.findByLabelText(/E-mail/), 'ada@example.test')
    await userEvent.type(screen.getByLabelText(/Password/), 'wrong-password1')
    await userEvent.click(screen.getByRole('button', { name: 'Sign in' }))
    expect(await screen.findByText('These credentials do not match our records.')).toBeInTheDocument()
  })

  it('signs a customer in on the agency portal and opens their account', async () => {
    const server = fakeServer().on('GET /site', [200, { data: agencySite }]).on('GET /auth/me', [401, {}])
      .on('POST /auth/login', [200, { data: customerSession() }])
      .on('GET /customer/bookings', [200, { data: [], meta: { current_page: 1, last_page: 1, per_page: 20, total: 0 } }])
      .on('GET /customer/profile', [200, { data: { first_name: 'Ada', last_name: 'Customer', email: 'ada@example.test', phone: null, reference: 'CUS-1', country_code: null, city: null, date_of_birth: null, nationality: null, marketing_opt_in: false } }])
    renderApp('/login')
    await userEvent.type(await screen.findByLabelText(/E-mail/), 'ada@example.test')
    await userEvent.type(screen.getByLabelText(/Password/), 'correct-horse1')
    await userEvent.click(screen.getByRole('button', { name: 'Sign in' }))
    await waitFor(() => expect(window.location.pathname).toBe('/account/bookings'))
    const login = server.calls.find((c) => c.url === '/auth/login')!
    expect(login.body).toMatchObject({ email: 'ada@example.test', portal: 'customer' })
  })

  it('lets a customer turn on booking updates by text', async () => {
    const profile = { first_name: 'Ada', last_name: 'Customer', email: 'ada@example.test', phone: '0803 123 4567', reference: 'CUS-1', country_code: null, city: null, date_of_birth: null, nationality: null, passport_number: null, passport_expiry: null, marketing_opt_in: false, text_updates: false }
    const server = fakeServer().on('GET /site', [200, { data: agencySite }]).on('GET /auth/me', [200, { data: customerSession() }])
      .on('GET /customer/profile', [200, { data: profile }])
      .on('PUT /customer/profile', (req) => [200, { data: { ...profile, ...(req.body as object) } }])
    renderApp('/account/profile')
    await userEvent.click(await screen.findByRole('checkbox', { name: /booking updates by SMS or WhatsApp/ }))
    await userEvent.click(screen.getByRole('button', { name: 'Save changes' }))
    await waitFor(() => expect(server.calls.find((c) => c.method === 'PUT')?.body).toMatchObject({ text_updates: true, marketing_opt_in: false }))
  })

  it('ignores off-site redirect targets after login', async () => {
    fakeServer().on('GET /site', [200, { data: agencySite }]).on('GET /auth/me', [401, {}])
      .on('POST /auth/login', [200, { data: customerSession() }]).on('GET /customer/profile', [200, { data: {} }]).on('GET /customer/bookings', [200, { data: [], meta: { current_page: 1, last_page: 1, per_page: 20, total: 0 } }])
    renderApp('/login?next=//evil.example/steal')
    await userEvent.type(await screen.findByLabelText(/E-mail/), 'ada@example.test')
    await userEvent.type(screen.getByLabelText(/Password/), 'correct-horse1')
    await userEvent.click(screen.getByRole('button', { name: 'Sign in' }))
    await waitFor(() => expect(window.location.pathname).toBe('/account/bookings'))
  })
})

describe('contact form', () => {
  it('validates, submits and shows the enquiry reference', async () => {
    const server = fakeServer().on('GET /site', [200, { data: agencySite }]).on('GET /auth/me', [401, {}])
      .on('POST /contact', [201, { data: { reference: 'ENQ-ABC123' } }])
    renderApp('/contact')
    await userEvent.click(await screen.findByRole('button', { name: 'Send enquiry' }))
    expect(server.calls.some((c) => c.url === '/contact')).toBe(false)

    await userEvent.type(screen.getByLabelText(/Full name/), 'Ada Customer')
    await userEvent.type(screen.getByLabelText(/E-mail/), 'ada@example.test')
    await userEvent.type(screen.getByLabelText(/Message/), 'I would like help with a visa application for next month.')
    await userEvent.click(screen.getByRole('button', { name: 'Send enquiry' }))
    expect(await screen.findByText('ENQ-ABC123')).toBeInTheDocument()
    expect(server.calls.find((c) => c.url === '/contact')!.body).toMatchObject({ name: 'Ada Customer', email: 'ada@example.test' })
  })

  it('maps server validation errors onto the fields', async () => {
    fakeServer().on('GET /site', [200, { data: agencySite }]).on('GET /auth/me', [401, {}])
      .on('POST /contact', [422, { message: 'Invalid.', errors: { email: ['This e-mail domain cannot receive mail.'] } }])
    renderApp('/contact')
    await userEvent.type(await screen.findByLabelText(/Full name/), 'Ada Customer')
    await userEvent.type(screen.getByLabelText(/E-mail/), 'ada@example.test')
    await userEvent.type(screen.getByLabelText(/Message/), 'Please call me about a tour package.')
    await userEvent.click(screen.getByRole('button', { name: 'Send enquiry' }))
    expect(await screen.findByText('This e-mail domain cannot receive mail.')).toBeInTheDocument()
  })
})
