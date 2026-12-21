import { screen, waitFor, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import type { AgencyContext, AgencySubscriptionState, Plan, PlanOption, Session, SubscriptionChange, SubscriptionRules } from '../lib/types'
import { agencySite, fakeServer, platformSite } from './server'
import { renderApp } from './renderApp'

beforeEach(() => {
  localStorage.clear()
  sessionStorage.clear()
})
afterEach(() => vi.restoreAllMocks())

const features = [
  { key: 'online_payments', name: 'Online payments', description: 'Card payments through the agency’s own gateway.' },
  { key: 'integrations', name: 'Provider integrations', description: 'Live flight search.' },
]
const plan = (o: Partial<Plan> = {}): Plan => ({
  id: 2, key: 'starter', name: 'Starter', description: null, price_monthly: '29.00', price_annual: '290.00', currency: 'USD', trial_days: 0,
  max_staff: 3, max_bookings_per_month: 100, storage_mb: 1024, custom_domain_allowed: false, services: ['tour_packages', 'visa_assistance'],
  features: { online_payments: true, integrations: false }, is_public: true, is_active: true, ...o,
})
const starter = plan()
const pro = plan({ id: 3, key: 'professional', name: 'Professional', price_monthly: '79.00', price_annual: '790.00', max_staff: 10, storage_mb: 10240, custom_domain_allowed: true, services: null, features: { online_payments: true, integrations: true } })
const usage = { staff: { used: 2, limit: 3 }, bookings_this_month: { used: 40, limit: 100 }, storage_mb: { used: 120.5, limit: 1024 }, custom_domains: { used: 0, allowed: false }, features_in_use: { online_payments: 1 } }

const option = (p: Plan, o: Partial<PlanOption> = {}): PlanOption => ({
  plan: p, conflicts: [],
  cycles: { monthly: { kind: 'upgrade', mode: 'request', price: p.price_monthly }, annual: { kind: 'upgrade', mode: 'request', price: p.price_annual } }, ...o,
})
const state = (o: Partial<AgencySubscriptionState> = {}): AgencySubscriptionState => ({
  subscription: { status: 'active', billing_cycle: 'monthly', starts_at: '2026-12-01T00:00:00Z', ends_at: '2027-01-01T00:00:00Z', price: '29.00', currency: 'USD', grace_ends_at: null, cancel_requested_at: null, plan: { key: 'starter', name: 'Starter', features: starter.features } } as AgencySubscriptionState['subscription'],
  usage,
  options: [
    option(starter, { cycles: { monthly: null, annual: { kind: 'change', mode: 'request', price: '290.00' } } }),
    option(pro),
    option(plan({ id: 4, key: 'mini', name: 'Mini', price_monthly: '9.00', price_annual: '90.00', max_staff: 1 }), {
      cycles: { monthly: { kind: 'downgrade', mode: 'period_end', price: '9.00' }, annual: { kind: 'downgrade', mode: 'period_end', price: '90.00' } },
      conflicts: [{ code: 'staff', key: null, message: 'Mini allows 1 staff account; you have 2.' }],
    }),
  ],
  open_change: null,
  rules: { allow_cancel: true, renewal_mode: 'request', grace_days: 7 },
  features,
  history: [{ id: 1, event: 'started', label: 'Subscription started', plan: 'Starter', data: {}, actor_type: 'platform', actor: 'Platform', created_at: '2026-12-01T00:00:00Z' }],
  ...o,
})
const pending: SubscriptionChange = {
  id: 7, kind: 'upgrade', billing_cycle: 'monthly', status: 'pending', effective_at: null, note: 'Growing team', decision_note: null,
  from_plan: { key: 'starter', name: 'Starter' }, to_plan: { key: 'professional', name: 'Professional', price: '79.00', currency: 'USD' },
  requested_at: '2026-12-20T09:00:00Z', decided_at: null,
}

describe('agency subscription page', () => {
  const permissions = ['subscription.manage', 'settings.manage']
  const session: Session = {
    user: { id: 3, type: 'staff', name: 'Ada Owner', email: 'ada@alpha.test', phone: null, status: 'active', email_verified: true, last_login_at: null, created_at: '' },
    platform_permissions: [], customer_agency: null,
    memberships: [{ agency: { uuid: 'agency-a', name: 'Alpha Travel', slug: 'alpha', status: 'active' }, role: { key: 'agency_owner', name: 'Agency Owner' }, permissions }],
  }
  const context = {
    agency: { uuid: 'agency-a', slug: 'alpha', name: 'Alpha Travel', status: 'active', default_currency: 'USD', timezone: 'Africa/Lagos', country_code: 'NG' },
    role: { key: 'agency_owner', name: 'Agency Owner' }, permissions,
    subscription: state().subscription, services: agencySite.kind === 'agency' ? agencySite.services : [], settings: agencySite.kind === 'agency' ? agencySite.settings : {},
  } as unknown as AgencyContext
  const staff = () => fakeServer().on('GET /site', [200, { data: agencySite }]).on('GET /auth/me', [200, { data: session }]).on('GET /agency/context', [200, { data: context }])

  it('shows usage and plans, blocks plans the agency does not fit, and sends an upgrade request', async () => {
    const after = state({ open_change: pending })
    const server = staff().on('GET /agency/subscription', [200, { data: state() }])
      .on('POST /agency/subscription/change', [200, { message: 'Your request was sent to the platform.', data: after }])
    renderApp('/admin/subscription')

    expect(await screen.findByRole('meter', { name: /Staff/ })).toBeInTheDocument()
    expect(screen.getByText(/Subscription fees are not taken online/)).toBeInTheDocument()
    const mini = screen.getByRole('article', { name: 'Mini' })
    expect(within(mini).getByText('Mini allows 1 staff account; you have 2.')).toBeInTheDocument()
    expect(within(mini).getByRole('button', { name: 'Downgrade · monthly' })).toBeDisabled()
    expect(within(screen.getByRole('article', { name: 'Starter' })).getByText('Current plan')).toBeInTheDocument()

    await userEvent.click(within(screen.getByRole('article', { name: 'Professional' })).getByRole('button', { name: 'Upgrade · annual' }))
    const dialog = screen.getByRole('dialog', { name: 'Upgrade to Professional' })
    expect(within(dialog).getByText(/Sent to the platform for confirmation/)).toBeInTheDocument()
    await userEvent.type(within(dialog).getByLabelText(/Note for the platform/), 'Growing team')
    await userEvent.click(within(dialog).getByRole('button', { name: 'Send request' }))

    await waitFor(() => expect(server.calls.some((c) => c.method === 'POST' && c.url === '/agency/subscription/change')).toBe(true))
    expect(server.calls.find((c) => c.url === '/agency/subscription/change')!.body).toEqual({ plan_key: 'professional', billing_cycle: 'annual', note: 'Growing team' })
    expect(await screen.findByRole('button', { name: 'Withdraw' })).toBeInTheDocument()
    expect(within(screen.getByRole('article', { name: 'Professional' })).getByRole('button', { name: 'Upgrade · monthly' })).toBeDisabled()
  })

  it('schedules a cancellation and lets the owner keep the subscription', async () => {
    const cancelled = state({ subscription: { ...state().subscription, cancel_requested_at: '2026-12-21T10:00:00Z' } })
    const server = staff().on('GET /agency/subscription', [200, { data: state() }])
      .on('POST /agency/subscription/cancel', [200, { message: 'Cancellation scheduled.', data: cancelled }])
      .on('POST /agency/subscription/resume', [200, { message: 'Your subscription will continue.', data: state() }])
    renderApp('/admin/subscription')
    await userEvent.click(await screen.findByRole('button', { name: 'Cancel subscription' }))
    await userEvent.click(within(screen.getByRole('dialog')).getByRole('button', { name: 'Cancel subscription' }))
    expect(await screen.findByText('Cancellation scheduled')).toBeInTheDocument()
    await userEvent.click(screen.getByRole('button', { name: 'Keep my subscription' }))
    await waitFor(() => expect(server.calls.some((c) => c.url === '/agency/subscription/resume')).toBe(true))
  })
})

describe('platform subscriptions', () => {
  const session: Session = {
    user: { id: 1, type: 'platform', name: 'Pat Platform', email: 'pat@platform.test', phone: null, status: 'active', email_verified: true, last_login_at: null, created_at: '' },
    platform_permissions: ['platform.dashboard.view', 'platform.agencies.view', 'platform.agencies.manage', 'platform.subscriptions.manage', 'platform.plans.manage'],
    memberships: [], customer_agency: null,
  }
  const rules: SubscriptionRules = { upgrade_mode: 'request', downgrade_mode: 'period_end', renewal_mode: 'request', allow_cancel: true, grace_days: 7, reminder_days: 14 }
  const page = (rows: SubscriptionChange[]) => [200, { data: rows, meta: { current_page: 1, last_page: 1, per_page: 20, total: rows.length } }] as [number, unknown]
  const platform = () => fakeServer().on('GET /site', [200, { data: platformSite }]).on('GET /auth/me', [200, { data: session }])
    .on('GET /admin/subscription-rules', [200, { data: rules }])
  const withAgency = { ...pending, agency: { uuid: 'agency-a', name: 'Alpha Travel', slug: 'alpha', status: 'active' }, requested_by: { id: 3, name: 'Ada Owner', email: 'ada@alpha.test' } }

  it('approves a request, confirming again when the agency does not fit the plan', async () => {
    let attempts = 0
    const server = platform().on('GET /admin/subscription-changes', page([withAgency]))
      .on('POST /admin/subscription-changes/7/approve', (req) => {
        attempts++
        return (req.body as { force: boolean }).force ? [200, { message: 'Approved.', data: { ...withAgency, status: 'applied' } }]
          : [422, { message: 'The agency uses more than the plan allows.', code: 'plan_change_blocked', details: { conflicts: [{ code: 'storage', key: null, message: 'Uses 2 GB of 1 GB storage.' }] } }]
      })
    renderApp('/platform/subscriptions')
    expect(await screen.findByRole('link', { name: 'Subscriptions' })).toBeInTheDocument()
    const row = await screen.findByRole('row', { name: /Alpha Travel/ })
    expect(within(row).getByText(/Starter → Professional/)).toBeInTheDocument()
    await userEvent.click(within(row).getByRole('button', { name: 'Approve' }))
    const dialog = screen.getByRole('dialog', { name: 'Approve request' })
    await userEvent.selectOptions(within(dialog).getByLabelText('Billing cycle'), 'annual')
    await userEvent.click(within(dialog).getByRole('button', { name: 'Approve' }))
    expect(await within(dialog).findByText('Uses 2 GB of 1 GB storage.')).toBeInTheDocument()
    await userEvent.click(within(dialog).getByRole('button', { name: 'Approve anyway' }))
    await waitFor(() => expect(attempts).toBe(2))
    const bodies = server.calls.filter((c) => c.url === '/admin/subscription-changes/7/approve').map((c) => c.body)
    expect(bodies).toEqual([{ billing_cycle: 'annual', note: null, force: false }, { billing_cycle: 'annual', note: null, force: true }])
  })

  it('needs a reason to decline, and saves the rules', async () => {
    const server = platform().on('GET /admin/subscription-changes', page([withAgency]))
      .on('POST /admin/subscription-changes/7/reject', [200, { message: 'Declined.', data: { ...withAgency, status: 'rejected' } }])
      .on('PUT /admin/subscription-rules', (req) => [200, { data: req.body }])
    renderApp('/platform/subscriptions')
    await userEvent.click(within(await screen.findByRole('row', { name: /Alpha Travel/ })).getByRole('button', { name: 'Decline' }))
    const dialog = screen.getByRole('dialog', { name: 'Decline request' })
    expect(within(dialog).getByRole('button', { name: 'Decline' })).toBeDisabled()
    await userEvent.type(within(dialog).getByLabelText(/Reason/), 'Payment not received')
    await userEvent.click(within(dialog).getByRole('button', { name: 'Decline' }))
    await waitFor(() => expect(server.calls.find((c) => c.url === '/admin/subscription-changes/7/reject')?.body).toEqual({ note: 'Payment not received' }))

    const form = screen.getByRole('form', { name: 'Subscription rules' })
    expect(within(form).getByRole('button', { name: 'Save rules' })).toBeDisabled()
    await userEvent.selectOptions(within(form).getByLabelText('Upgrades'), 'immediate')
    await userEvent.click(within(form).getByRole('checkbox', { name: /Agencies may cancel/ }))
    await userEvent.click(within(form).getByRole('button', { name: 'Save rules' }))
    await waitFor(() => expect(server.calls.find((c) => c.method === 'PUT')?.body).toEqual({ ...rules, upgrade_mode: 'immediate', allow_cancel: false }))
  })

  it('lets a platform admin force a plan change past the agency’s usage', async () => {
    const detail = {
      agency: { uuid: 'agency-a', name: 'Alpha Travel', slug: 'alpha', status: 'active', email: 'hello@alpha.test', phone: null, country_code: 'NG', default_currency: 'USD', timezone: 'Africa/Lagos', locale: 'en', verified_at: null, created_at: '2026-12-01T00:00:00Z' },
      subscription: state().subscription, usage, open_change: null, subscription_history: [], services: [], domains: [], owners: [], stats: { customers: 0, staff: 2, domains: 0 },
    }
    const server = fakeServer().on('GET /site', [200, { data: platformSite }]).on('GET /auth/me', [200, { data: session }])
      .on('GET /admin/agencies/agency-a', [200, { data: detail }])
      .on('GET /admin/plans', [200, { data: [starter, pro, plan({ id: 4, key: 'mini', name: 'Mini' })], meta: { services: [], features } }])
      .on('PUT /admin/agencies/agency-a/subscription', (req) => (req.body as { force: boolean }).force ? [200, { message: 'Changed.', data: detail.subscription }]
        : [422, { message: 'The agency uses more than the plan allows.', code: 'plan_change_blocked', details: { conflicts: [{ code: 'staff', key: null, message: 'Mini allows 1 staff account; it has 2.' }] } }])
    renderApp('/platform/agencies/agency-a')
    await userEvent.click(await screen.findByRole('button', { name: 'Change' }))
    const dialog = screen.getByRole('dialog', { name: 'Change subscription' })
    await userEvent.selectOptions(within(dialog).getByLabelText('Plan'), 'mini')
    await userEvent.click(within(dialog).getByRole('button', { name: 'Save' }))
    expect(await within(dialog).findByText('Mini allows 1 staff account; it has 2.')).toBeInTheDocument()
    await userEvent.click(within(dialog).getByRole('button', { name: 'Change anyway' }))
    await waitFor(() => expect(server.calls.filter((c) => c.method === 'PUT').map((c) => (c.body as { force: boolean }).force)).toEqual([false, true]))
  })
})
