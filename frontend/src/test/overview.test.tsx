import { screen, waitFor, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { describe, expect, it } from 'vitest'
import type { Session } from '../lib/types'
import { fakeServer, platformSite } from './server'
import { renderApp } from './renderApp'

const admin: Session = {
  user: { id: 1, type: 'platform', name: 'Pat Platform', email: 'pat@platform.test', phone: null, status: 'active', email_verified: true, last_login_at: null, created_at: '' },
  platform_permissions: ['platform.dashboard.view', 'platform.agencies.view', 'platform.support.manage', 'platform.subscriptions.manage'],
  memberships: [], customer_agency: null,
}

const overview = (range: string) => ({
  range: { key: range, from: '2026-11-22T00:00:00+00:00', to: '2026-12-21T23:59:59+00:00', timezone: 'UTC', bucket: range === '12m' ? 'month' : 'day' },
  agencies: { total: 3, active: 2, pending_verification: 1, suspended: 0, trialing: 1, new: 2 },
  subscriptions: {
    by_plan: [{ plan_key: 'starter', plan: 'Starter', trialing: 0, active: 2, past_due: 0, total: 2 }],
    renewals_due: 1, trials_ending: 1, ending_within_days: 14, past_due: 0, cancelling: 1,
    recorded_monthly_value: [{ currency: 'USD', monthly_equivalent: '59.00', subscriptions: 2 }],
  },
  customers: { total: 40, new: 5 }, staff_total: 7,
  bookings: {
    total: 12, new: range === '12m' ? 12 : 4, confirmed: 2, cancelled: 1,
    by_service: [{ service_key: 'flights', label: 'Flight Reservations', count: 3 }, { service_key: 'packages', label: 'Tour Packages', count: 1 }],
    trend: range === '12m'
      ? Array.from({ length: 12 }, (_, i) => ({ start: `2026-${String(i + 1).padStart(2, '0')}-01`, count: 1 }))
      : [{ start: '2026-12-19', count: 0 }, { start: '2026-12-20', count: 3 }, { start: '2026-12-21', count: 1 }],
  },
  payments: {
    collected: [{ currency: 'USD', amount: '150.00', payments: 2 }], refunded: [{ currency: 'USD', amount: '30.00', payments: 1 }],
    by_gateway: [{ gateway: 'manual', currency: 'USD', amount: '50.00', payments: 1 }, { gateway: 'paystack', currency: 'USD', amount: '100.00', payments: 1 }],
    test_mode: [{ currency: 'USD', amount: '999.00', payments: 1 }],
  },
  top_agencies: [{ uuid: 'a-1', name: 'Alpha Travel', status: 'active', bookings: 3, collected: [{ currency: 'USD', amount: '150.00' }] }],
  attention: { pending_verification: 1, subscription_requests: 0, support_unassigned: 2, support_urgent: 1, domains_unverified: 0, payments_needing_review: 0 },
  recent_agencies: [],
})

describe('platform overview', () => {
  it('shows live figures, keeps test payments apart and reads the chart without a mouse', async () => {
    const server = fakeServer().on('GET /site', [200, { data: platformSite }]).on('GET /auth/me', [200, { data: admin }])
      .on('GET /admin/overview', (req) => [200, { data: overview(String(req.params.range ?? '30d')) }])
    renderApp('/platform')

    const attention = await screen.findByRole('list', { name: 'Needs attention' })
    expect(within(attention).getByRole('link', { name: '1 agency awaiting verification' })).toHaveAttribute('href', '/platform/agencies?status=pending_verification')
    expect(within(attention).getByRole('link', { name: '1 urgent support request' })).toHaveAttribute('href', '/platform/support?priority=urgent')
    expect(within(attention).getByRole('link', { name: '2 support requests not assigned' })).toBeInTheDocument()
    expect(within(attention).queryByText(/plan request/)).not.toBeInTheDocument()

    const received = screen.getByRole('table', { name: 'Payments received by currency' })
    expect(within(received).getByRole('row', { name: /USD 2 \$150\.00 \$30\.00/ })).toBeInTheDocument()
    expect(screen.getByText(/Test mode, not real money and not counted above: 1 sandbox payment \(\$999\.00\)/)).toBeInTheDocument()
    expect(screen.getByText(/does not take subscription payments/)).toBeInTheDocument()

    // Keyboard readout over the chart, then the table view with every value.
    const chart = screen.getByRole('img', { name: /Bookings per day/ })
    const readout = screen.getByTestId('chart-readout')
    expect(readout).toHaveTextContent('Total 4 bookings')
    chart.focus()
    await userEvent.keyboard('{End}')
    expect(readout).toHaveTextContent('1 booking · Dec 21')
    await userEvent.keyboard('{ArrowLeft}')
    expect(readout).toHaveTextContent('3 bookings · Dec 20')
    await userEvent.click(screen.getByRole('button', { name: 'Show as table' }))
    const table = screen.getByRole('table', { name: /Bookings per day/ })
    expect(within(table).getAllByRole('row')).toHaveLength(4)

    await userEvent.selectOptions(screen.getByLabelText('Period'), '12m')
    await waitFor(() => expect(server.calls.filter((c) => c.url === '/admin/overview').at(-1)!.params).toEqual({ range: '12m' }))
    expect(await screen.findByText('Bookings per month')).toBeInTheDocument()
    expect(within(screen.getByRole('table', { name: /Bookings per month/ })).getAllByRole('row')).toHaveLength(13)
  })
})
