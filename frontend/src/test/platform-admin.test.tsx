import { screen, waitFor, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import type { AgencyContext, Announcement, PlatformGatewayRow, PlatformSettingsState, PlatformUser, Session, SupportTicket } from '../lib/types'
import { agencySite, fakeServer, platformSite } from './server'
import { renderApp } from './renderApp'

beforeEach(() => {
  localStorage.clear()
  sessionStorage.clear()
})
afterEach(() => vi.restoreAllMocks())

const admin: Session = {
  user: { id: 1, type: 'platform', name: 'Pat Platform', email: 'pat@platform.test', phone: null, status: 'active', email_verified: true, last_login_at: null, created_at: '' },
  platform_permissions: ['platform.dashboard.view', 'platform.agencies.view', 'platform.agencies.manage', 'platform.settings.manage', 'platform.users.manage', 'platform.notifications.manage', 'platform.support.manage'],
  memberships: [], customer_agency: null,
}
const platform = () => fakeServer().on('GET /site', [200, { data: platformSite }]).on('GET /auth/me', [200, { data: admin }])
const settings: PlatformSettingsState = {
  general: { name: 'Test Platform', support_email: null, support_phone: null, default_timezone: 'UTC', default_currency: 'USD', allow_agency_self_registration: true },
  branding: { logo_url: null, favicon_url: null, primary_color: null, accent_color: null },
  payment_gateways: { flutterwave: true, paystack: true, stripe: true },
  meta: { currencies: ['USD', 'NGN'], gateways: [], base_domain: 'travel.test', central_domains: ['travel.test'] },
}
const ticket = (o: Partial<SupportTicket> = {}): SupportTicket => ({
  reference: 'SR-2612-ABC234', subject: 'Paystack webhook not arriving', category: 'payments', category_label: 'Payments and gateways', priority: 'high',
  status: 'open', status_label: 'Open', opened_by: 'Ada Owner', last_reply_by: 'agency', last_activity_at: '2026-12-21T09:00:00Z', resolved_at: null, closed_at: null,
  created_at: '2026-12-21T09:00:00Z',
  messages: [{ id: 1, author_type: 'agency', author: 'Ada Owner', body: 'Payments stay processing.', is_internal: false, created_at: '2026-12-21T09:00:00Z' }],
  ...o,
})
const supportMeta = { categories: { payments: 'Payments and gateways', technical: 'Technical problem' }, priorities: { normal: 'Normal', high: 'High' }, statuses: { open: 'Open', in_progress: 'In progress', waiting_on_agency: 'Waiting for your reply', resolved: 'Resolved', closed: 'Closed' } }

describe('platform console: settings, gateways, administrators', () => {
  it('saves general settings and shows server validation on the field', async () => {
    let attempts = 0
    const server = platform().on('GET /admin/settings', [200, { data: settings }])
      .on('PUT /admin/settings', (req) => ++attempts === 1
        ? [422, { message: 'Invalid.', errors: { 'general.support_email': ['The support e-mail must be a valid e-mail address.'] } }]
        : [200, { data: { ...settings, general: { ...settings.general, ...(req.body as { general: object }).general } } }])
    renderApp('/platform/settings')
    const form = await screen.findByRole('form', { name: 'Platform settings' })
    expect(within(form).getByRole('button', { name: 'Save settings' })).toBeDisabled()
    const name = within(form).getByLabelText(/Platform name/)
    await userEvent.clear(name)
    await userEvent.type(name, 'Bridge Cloud')
    await userEvent.type(within(form).getByLabelText(/Support e-mail/), 'help@bad')
    await userEvent.click(within(form).getByRole('checkbox', { name: /Agencies can register themselves/ }))
    await userEvent.click(within(form).getByRole('button', { name: 'Save settings' }))
    expect(await within(form).findByText('The support e-mail must be a valid e-mail address.')).toBeInTheDocument()
    const email = within(form).getByLabelText(/Support e-mail/)
    await userEvent.clear(email)
    await userEvent.type(email, 'help@platform.test')
    await userEvent.click(within(form).getByRole('button', { name: 'Save settings' }))
    await waitFor(() => expect(attempts).toBe(2))
    expect((server.calls.filter((c) => c.method === 'PUT').at(-1)!.body as { general: object }).general).toMatchObject({ name: 'Bridge Cloud', support_email: 'help@platform.test', allow_agency_self_registration: false })
  })

  it('withdraws a payment gateway from agencies', async () => {
    const rows: PlatformGatewayRow[] = [{ gateway: 'paystack', label: 'Paystack', offered: true, agencies_configured: 3, agencies_enabled_test: 2, agencies_enabled_live: 1, payments_30d: { succeeded: 7, total: 9 }, supported_currencies: ['NGN', 'GHS'] }]
    const server = platform().on('GET /admin/payment-gateways', [200, { data: rows }]).on('PUT /admin/settings', [200, { data: { ...settings, payment_gateways: { ...settings.payment_gateways, paystack: false } } }])
    renderApp('/platform/payment-gateways')
    const card = await screen.findByRole('article', { name: 'Paystack' })
    expect(within(card).getByText('7 succeeded of 9')).toBeInTheDocument()
    await userEvent.click(within(card).getByRole('button', { name: 'Stop offering' }))
    await waitFor(() => expect(server.calls.find((c) => c.method === 'PUT')?.body).toEqual({ payment_gateways: { paystack: false } }))
  })

  it('invites an administrator and suspends another', async () => {
    const users: PlatformUser[] = [
      { id: 1, name: 'Pat Platform', email: 'pat@platform.test', status: 'active', role: { key: 'platform_super_admin', name: 'Platform Super Admin' }, invitation_pending: false, last_login_at: null, created_at: '', is_you: true },
      { id: 2, name: 'Sam Support', email: 'sam@platform.test', status: 'active', role: { key: 'platform_support', name: 'Platform Support Administrator' }, invitation_pending: true, last_login_at: null, created_at: '', is_you: false },
    ]
    const roles = [{ key: 'platform_super_admin', name: 'Platform Super Admin', description: 'Full control.', permissions: ['platform.users.manage'] }, { key: 'platform_support', name: 'Platform Support Administrator', description: 'Support.', permissions: ['platform.support.manage'] }]
    let invites = 0
    const server = platform().on('GET /admin/users', [200, { data: users, meta: { roles } }])
      .on('POST /admin/users', () => ++invites === 1 ? [409, { message: 'An account with this e-mail already exists.', code: 'email_taken' }] : [201, { data: { ...users[1], id: 3, email: 'bola@platform.test' } }])
      .on('PUT /admin/users/2', [200, { data: { ...users[1], status: 'suspended' } }])
    renderApp('/platform/users')
    const me = await screen.findByRole('row', { name: /Pat Platform/ })
    expect(within(me).queryByRole('button', { name: 'Suspend' })).not.toBeInTheDocument()
    const sam = screen.getByRole('row', { name: /Sam Support/ })
    expect(within(sam).getByText('Invitation sent')).toBeInTheDocument()
    await userEvent.click(within(sam).getByRole('button', { name: 'Suspend' }))
    await waitFor(() => expect(server.calls.find((c) => c.url === '/admin/users/2')?.body).toEqual({ status: 'suspended' }))

    await userEvent.click(screen.getByRole('button', { name: 'Invite administrator' }))
    const form = screen.getByRole('form', { name: 'Invite administrator' })
    expect(within(form).getByLabelText(/Role/)).toHaveValue('platform_support')
    await userEvent.type(within(form).getByLabelText(/Name/), 'Bola')
    await userEvent.type(within(form).getByLabelText(/E-mail/), 'owner@alpha.test')
    await userEvent.click(screen.getByRole('button', { name: 'Send invitation' }))
    expect(await within(form).findByText('An account with this e-mail already exists.')).toBeInTheDocument()
    await userEvent.clear(within(form).getByLabelText(/E-mail/))
    await userEvent.type(within(form).getByLabelText(/E-mail/), 'bola@platform.test')
    await userEvent.click(screen.getByRole('button', { name: 'Send invitation' }))
    await waitFor(() => expect(invites).toBe(2))
    expect(server.calls.filter((c) => c.method === 'POST' && c.url === '/admin/users').at(-1)!.body).toEqual({ name: 'Bola', email: 'bola@platform.test', role: 'platform_support' })
  })
})

describe('notices and support requests', () => {
  it('drafts a notice for one plan and publishes it with e-mail', async () => {
    const draft: Announcement = { id: 5, title: 'Maintenance', body: 'Sunday 02:00 UTC.', level: 'warning', starts_at: null, ends_at: null, published_at: null, state: 'draft', plan_keys: ['professional'], emailed_at: null, emailed_count: 0, author: 'Pat Platform' }
    const meta = { current_page: 1, last_page: 1, per_page: 20, total: 1, plans: [{ key: 'starter', name: 'Starter' }, { key: 'professional', name: 'Professional' }] }
    const server = platform().on('GET /admin/announcements', [200, { data: [draft], meta }])
      .on('POST /admin/announcements', [201, { data: { ...draft, id: 6 } }])
      .on('POST /admin/announcements/5/publish', [200, { data: { ...draft, state: 'showing' } }])
    renderApp('/platform/notices')
    const item = await screen.findByRole('listitem', { name: 'Maintenance' })
    expect(within(item).getByText(/Agencies on Professional/)).toBeInTheDocument()
    await userEvent.click(within(item).getByRole('button', { name: 'Publish' }))
    const dialog = screen.getByRole('dialog', { name: 'Publish notice' })
    await userEvent.click(within(dialog).getByRole('checkbox', { name: /Also e-mail/ }))
    await userEvent.click(within(dialog).getByRole('button', { name: 'Publish' }))
    await waitFor(() => expect(server.calls.find((c) => c.url === '/admin/announcements/5/publish')?.body).toEqual({ send_email: true }))

    await userEvent.click(screen.getByRole('button', { name: 'New notice' }))
    const form = screen.getByRole('form', { name: 'Notice' })
    await userEvent.type(within(form).getByLabelText(/Title/), 'New feature')
    await userEvent.type(within(form).getByLabelText(/Message/), 'Hotels now support room photos.')
    await userEvent.click(within(form).getByRole('checkbox', { name: 'Starter agencies' }))
    await userEvent.click(screen.getByRole('button', { name: 'Save' }))
    await waitFor(() => expect(server.calls.find((c) => c.method === 'POST' && c.url === '/admin/announcements')?.body)
      .toEqual({ title: 'New feature', body: 'Hotels now support room photos.', level: 'info', plan_keys: ['starter'], starts_at: null, ends_at: null }))
  })

  it('platform adds an internal note and replies, then resolves the request', async () => {
    const t = ticket({ agency: { uuid: 'agency-a', name: 'Alpha Travel', slug: 'alpha', status: 'active' }, assigned_to: null })
    const server = platform().on('GET /admin/support-requests/SR-2612-ABC234', [200, { data: t, meta: { ...supportMeta, assignees: [{ id: 1, name: 'Pat Platform' }] } }])
      .on('POST /admin/support-requests/SR-2612-ABC234/messages', (req) => {
        const b = req.body as { body: string; internal?: boolean }
        return [200, { data: { ...t, assigned_to: { id: 1, name: 'Pat Platform' }, messages: [...t.messages!, { id: 2, author_type: 'platform', author: 'Pat Platform', body: b.body, is_internal: Boolean(b.internal), created_at: '2026-12-21T10:00:00Z' }] } }]
      })
      .on('PATCH /admin/support-requests/SR-2612-ABC234', [200, { data: { ...t, status: 'resolved', status_label: 'Resolved' } }])
    renderApp('/platform/support/SR-2612-ABC234')
    const reply = await screen.findByRole('form', { name: 'Reply' })
    await userEvent.click(within(reply).getByRole('checkbox', { name: 'Internal note' }))
    await userEvent.type(within(reply).getByRole('textbox', { name: 'Internal note' }), 'Signature mismatch in logs.')
    await userEvent.click(within(reply).getByRole('button', { name: 'Add note' }))
    expect(await screen.findByRole('listitem', { name: 'Internal note from Pat Platform' })).toBeInTheDocument()
    expect(server.calls.find((c) => c.method === 'POST')!.body).toEqual({ body: 'Signature mismatch in logs.', internal: true })

    await userEvent.selectOptions(screen.getByLabelText('Status'), 'resolved')
    await waitFor(() => expect(server.calls.find((c) => c.method === 'PATCH')?.body).toEqual({ status: 'resolved' }))
  })

  it('agency staff open a request, see platform notices and dismiss them', async () => {
    const permissions = ['support.request', 'dashboard.view']
    const session: Session = {
      user: { id: 3, type: 'staff', name: 'Ada Owner', email: 'ada@alpha.test', phone: null, status: 'active', email_verified: true, last_login_at: null, created_at: '' },
      platform_permissions: [], customer_agency: null,
      memberships: [{ agency: { uuid: 'agency-a', name: 'Alpha Travel', slug: 'alpha', status: 'active' }, role: { key: 'agency_owner', name: 'Agency Owner' }, permissions }],
    }
    const context = {
      agency: { uuid: 'agency-a', slug: 'alpha', name: 'Alpha Travel', status: 'active', default_currency: 'USD', timezone: 'Africa/Lagos', country_code: 'NG' },
      role: { key: 'agency_owner', name: 'Agency Owner' }, permissions,
      subscription: { status: 'active', billing_cycle: 'monthly', starts_at: null, ends_at: null, plan: null }, services: [], settings: agencySite.kind === 'agency' ? agencySite.settings : {},
    } as unknown as AgencyContext
    const notices: Announcement[] = [
      { id: 1, title: 'Scheduled maintenance', body: 'Sunday 02:00 UTC.', level: 'warning', starts_at: null, ends_at: null, published_at: '2026-12-20T00:00:00Z' },
      { id: 2, title: 'Security incident', body: 'Reset your password.', level: 'critical', starts_at: null, ends_at: null, published_at: '2026-12-20T00:00:00Z' },
    ]
    const server = fakeServer().on('GET /site', [200, { data: agencySite }]).on('GET /auth/me', [200, { data: session }]).on('GET /agency/context', [200, { data: context }])
      .on('GET /agency/announcements', [200, { data: notices }])
      .on('GET /agency/support-requests', [200, { data: [], meta: { current_page: 1, last_page: 1, per_page: 20, total: 0, ...supportMeta } }])
      .on('POST /agency/support-requests', [201, { data: ticket() }])
      .on('GET /agency/support-requests/SR-2612-ABC234', [200, { data: ticket(), meta: supportMeta }])
    renderApp('/admin/support')

    const warning = await screen.findByRole('region', { name: 'Platform notice: Scheduled maintenance' })
    expect(screen.queryByRole('button', { name: 'Dismiss notice Security incident' })).not.toBeInTheDocument()
    await userEvent.click(within(warning).getByRole('button', { name: 'Dismiss notice Scheduled maintenance' }))
    expect(screen.queryByRole('region', { name: 'Platform notice: Scheduled maintenance' })).not.toBeInTheDocument()
    expect(JSON.parse(localStorage.getItem('utp.dismissed-notices')!)).toEqual([1])

    await userEvent.click(await screen.findByRole('button', { name: 'New request' }))
    const form = screen.getByRole('form', { name: 'New support request' })
    await userEvent.type(within(form).getByLabelText(/Subject/), 'Paystack webhook not arriving')
    await userEvent.selectOptions(within(form).getByLabelText(/Topic/), 'payments')
    await userEvent.selectOptions(within(form).getByLabelText(/Priority/), 'high')
    await userEvent.type(within(form).getByLabelText(/What do you need help with/), 'Payments stay processing.')
    await userEvent.click(screen.getByRole('button', { name: 'Send request' }))
    expect(await screen.findByRole('listitem', { name: 'Message from Ada Owner' })).toBeInTheDocument()
    expect(server.calls.find((c) => c.method === 'POST')!.body).toEqual({ subject: 'Paystack webhook not arriving', category: 'payments', priority: 'high', message: 'Payments stay processing.' })
  })
})
