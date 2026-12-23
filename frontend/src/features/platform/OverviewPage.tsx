import { Building2, CheckCircle2, Hourglass, Luggage, Sparkles, Timer, UserCog, UsersRound, type LucideIcon } from 'lucide-react'
import { keepPreviousData, useQuery } from '@tanstack/react-query'
import { useState } from 'react'
import { Link } from 'react-router'
import { Alert, Badge, Card, Field, PageHeader, Select, Spinner, cx, statusTone } from '../../components/ui'
import { ColumnChart, type Column } from '../../components/charts/ColumnChart'
import { get, toApiError } from '../../lib/api'
import { formatDate, formatMoney, plural } from '../../lib/format'

type Money = { currency: string; amount: string; payments: number }
interface Overview {
  range: { key: string; from: string; to: string; timezone: string; bucket: 'day' | 'week' | 'month' }
  agencies: { total: number; active: number; pending_verification: number; suspended: number; trialing: number; new: number }
  subscriptions: {
    by_plan: { plan_key: string; plan: string; trialing: number; active: number; past_due: number; total: number }[]
    renewals_due: number; trials_ending: number; ending_within_days: number; past_due: number; cancelling: number
    recorded_monthly_value: { currency: string; monthly_equivalent: string; subscriptions: number }[]
  }
  customers: { total: number; new: number }
  staff_total: number
  bookings: { total: number; new: number; confirmed: number; cancelled: number; by_service: { service_key: string; label: string; count: number }[]; trend: { start: string; count: number }[] }
  payments: { collected: Money[]; refunded: Money[]; by_gateway: (Money & { gateway: string })[]; test_mode: Money[] }
  top_agencies: { uuid: string; name: string; status: string; bookings: number; collected: { currency: string; amount: string }[] }[]
  attention: { pending_verification: number; subscription_requests: number; support_unassigned: number; support_urgent: number; domains_unverified: number; payments_needing_review: number }
  recent_agencies: { uuid: string; name: string; slug: string; status: string; created_at: string }[]
}

const RANGES = { '7d': 'Last 7 days', '30d': 'Last 30 days', '90d': 'Last 90 days', '12m': 'Last 12 months' } as const
const BUCKET = { day: 'Bookings per day', week: 'Bookings per week', month: 'Bookings per month' }
const GATEWAYS: Record<string, string> = { paystack: 'Paystack', flutterwave: 'Flutterwave', stripe: 'Stripe', manual: 'Recorded by agencies' }

function bucketLabel(start: string, bucket: Overview['range']['bucket']): string {
  if (bucket === 'month') return formatDate(start, { month: 'short', year: 'numeric' })
  if (bucket === 'week') return `Week of ${formatDate(start, { day: 'numeric', month: 'short' })}`
  return formatDate(start, { day: 'numeric', month: 'short' })
}

const money = (rows: { currency: string; amount: string }[]) => rows.map((r) => formatMoney(r.amount, r.currency)).join(' + ')

function Stat({ label, value, detail, to, icon: Icon, tone }: { label: string; value: number; detail?: string; to?: string; icon: LucideIcon; tone: 1 | 2 | 3 | 4 }) {
  return (
    <Card className="h-full">
      <div className="flex items-start justify-between gap-3">
        <p className="text-sm text-slate-500">{label}</p>
        <span className={`stat-chip-${tone} shrink-0 rounded-lg p-2`}><Icon className="size-4" aria-hidden /></span>
      </div>
      <p className="mt-1 text-3xl font-semibold tabular-nums text-slate-900">{value.toLocaleString()}</p>
      {detail && <p className="mt-1 text-sm text-slate-500">{detail}</p>}
      {to && value > 0 && <Link to={to} className="mt-2 inline-block text-sm font-medium text-brand-ink hover:underline">Review →</Link>}
    </Card>
  )
}

/** Platform analytics. Every figure is read from live records through the API; nothing is estimated. */
export default function OverviewPage() {
  const [range, setRange] = useState<keyof typeof RANGES>('30d')
  const q = useQuery({ queryKey: ['platform-overview', range], queryFn: () => get<Overview>('/admin/overview', { range }), placeholderData: keepPreviousData })
  if (q.isPending) return <Spinner />
  if (q.isError) return <Alert>{toApiError(q.error).message}</Alert>
  const d = q.data
  const a = d.attention
  const attention = [
    { n: a.pending_verification, text: (n: number) => `${plural(n, 'agency', 'agencies')} awaiting verification`, to: '/platform/agencies?status=pending_verification' },
    { n: a.subscription_requests, text: (n: number) => `${plural(n, 'plan request')} waiting for approval`, to: '/platform/subscriptions' },
    { n: a.support_urgent, text: (n: number) => `${plural(n, 'urgent support request')}`, to: '/platform/support?priority=urgent' },
    { n: a.support_unassigned, text: (n: number) => `${plural(n, 'support request')} not assigned`, to: '/platform/support?assigned=none' },
    { n: a.domains_unverified, text: (n: number) => `${plural(n, 'custom domain')} failing DNS verification`, to: '/platform/domains?status=unverified' },
    { n: a.payments_needing_review, text: (n: number) => `${plural(n, 'agency payment')} flagged for review by the agency`, to: undefined },
  ].filter((x) => x.n > 0)
  const columns: Column[] = d.bookings.trend.map((t) => ({ key: t.start, label: bucketLabel(t.start, d.range.bucket), value: t.count }))
  const serviceMax = Math.max(1, ...d.bookings.by_service.map((s) => s.count))
  const s = d.subscriptions

  return (
    <>
      <PageHeader title="Overview" description="Live figures across all agencies on the platform." />
      <div className="mb-6 flex flex-wrap items-end gap-3">
        <div className="w-48">
          <Field label="Period">{(p) => (
            <Select {...p} value={range} onChange={(e) => setRange(e.target.value as keyof typeof RANGES)}>
              {Object.entries(RANGES).map(([k, v]) => <option key={k} value={k}>{v}</option>)}
            </Select>
          )}</Field>
        </div>
        <p className="pb-2 text-sm text-slate-500">{formatDate(d.range.from)} – {formatDate(d.range.to)} · {d.range.timezone}</p>
      </div>

      <div className={cx('space-y-6 transition-opacity', q.isPlaceholderData && 'opacity-60')} aria-busy={q.isFetching}>
        <Card title="Needs attention">
          {attention.length === 0 ? <p className="text-sm text-slate-500">Nothing is waiting for the platform team.</p> : (
            <ul className="space-y-1.5 text-sm" aria-label="Needs attention">{attention.map((x) => (
              <li key={x.text(x.n)}>{x.to ? <Link to={x.to} className="font-medium text-slate-900 hover:text-brand-ink hover:underline">{x.text(x.n)}</Link> : <span className="text-slate-700">{x.text(x.n)}</span>}</li>
            ))}</ul>
          )}
        </Card>

        <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
          <Stat label="Agencies" icon={Building2} tone={1} value={d.agencies.total} detail={`${d.agencies.active} active · ${d.agencies.suspended} suspended`} />
          <Stat label="Awaiting verification" icon={Hourglass} tone={4} value={d.agencies.pending_verification} to="/platform/agencies?status=pending_verification" />
          <Stat label="On trial" icon={Timer} tone={2} value={d.agencies.trialing} detail={`${plural(s.trials_ending, 'trial')} ending within ${s.ending_within_days} days`} />
          <Stat label="New agencies" icon={Sparkles} tone={3} value={d.agencies.new} detail={RANGES[range]} />
          <Stat label="Bookings" icon={Luggage} tone={1} value={d.bookings.new} detail={`${RANGES[range]} · ${d.bookings.total.toLocaleString()} all time`} />
          <Stat label="Confirmed bookings" icon={CheckCircle2} tone={3} value={d.bookings.confirmed} detail={`${d.bookings.cancelled} cancelled · ${RANGES[range].toLowerCase()}`} />
          <Stat label="Customers" icon={UsersRound} tone={2} value={d.customers.total} detail={`${d.customers.new.toLocaleString()} new · ${RANGES[range].toLowerCase()}`} />
          <Stat label="Agency staff accounts" icon={UserCog} tone={4} value={d.staff_total} />
        </div>

        <div className="grid gap-6 xl:grid-cols-3">
          <Card title={BUCKET[d.range.bucket]} className="xl:col-span-2">
            <ColumnChart columns={columns} unit={['booking', 'bookings']} caption={`${BUCKET[d.range.bucket]}, ${RANGES[range].toLowerCase()}, all agencies`} />
          </Card>
          <Card title="Bookings by service">
            {d.bookings.by_service.length === 0 ? <p className="text-sm text-slate-500">No bookings in this period.</p> : (
              <table className="w-full text-sm">
                <caption className="sr-only">Bookings by service, {RANGES[range].toLowerCase()}</caption>
                <tbody>{d.bookings.by_service.map((r) => (
                  <tr key={r.service_key}>
                    <th scope="row" className="w-2/5 py-1.5 pr-3 text-left font-normal text-slate-700">{r.label}</th>
                    <td className="py-1.5" aria-hidden><div className="h-2.5 rounded-r-[4px] bg-chart-1" style={{ width: `${Math.max(2, (r.count / serviceMax) * 100)}%` }} /></td>
                    <td className="w-10 py-1.5 pl-3 text-right tabular-nums text-slate-900">{r.count}</td>
                  </tr>
                ))}</tbody>
              </table>
            )}
          </Card>
        </div>

        <div className="grid gap-6 xl:grid-cols-2">
          <Card title="Payments received by agencies">
            <p className="text-sm text-slate-500">Payments verified with a gateway in live mode, plus payments agencies recorded themselves. Amounts are not converted between currencies. The platform takes no commission on them.</p>
            {d.payments.collected.length === 0 ? <p className="mt-3 text-sm text-slate-700">No payments received in this period.</p> : (
              <table className="mt-3 w-full text-sm">
                <caption className="sr-only">Payments received by currency</caption>
                <thead><tr className="text-left text-slate-500"><th scope="col" className="py-1 font-medium">Currency</th><th scope="col" className="py-1 text-right font-medium">Payments</th><th scope="col" className="py-1 text-right font-medium">Received</th><th scope="col" className="py-1 text-right font-medium">Refunded</th></tr></thead>
                <tbody className="divide-y divide-slate-100">{d.payments.collected.map((c) => {
                  const refund = d.payments.refunded.find((r) => r.currency === c.currency)
                  return <tr key={c.currency}><td className="py-1.5">{c.currency}</td><td className="py-1.5 text-right tabular-nums">{c.payments}</td><td className="py-1.5 text-right font-medium tabular-nums text-slate-900">{formatMoney(c.amount, c.currency)}</td><td className="py-1.5 text-right tabular-nums">{refund ? formatMoney(refund.amount, refund.currency) : '—'}</td></tr>
                })}</tbody>
              </table>
            )}
            {d.payments.by_gateway.length > 0 && (
              <ul className="mt-3 space-y-1 text-sm text-slate-600" aria-label="Received by gateway">{d.payments.by_gateway.map((g) => (
                <li key={`${g.gateway}-${g.currency}`} className="flex justify-between gap-3"><span>{GATEWAYS[g.gateway] ?? g.gateway} · {plural(g.payments, 'payment')}</span><span className="tabular-nums">{formatMoney(g.amount, g.currency)}</span></li>
              ))}</ul>
            )}
            {d.payments.test_mode.length > 0 && (
              <p className="mt-3 rounded-lg bg-slate-50 px-3 py-2 text-sm text-slate-600">Test mode, not real money and not counted above: {d.payments.test_mode.reduce((n, t) => n + t.payments, 0)} sandbox payment{d.payments.test_mode.reduce((n, t) => n + t.payments, 0) === 1 ? '' : 's'} ({money(d.payments.test_mode)}).</p>
            )}
          </Card>

          <Card title="Subscriptions" actions={<Link to="/platform/subscriptions" className="text-sm font-medium text-brand-ink hover:underline">Manage</Link>}>
            {s.by_plan.length === 0 ? <p className="text-sm text-slate-500">No running subscriptions.</p> : (
              <table className="w-full text-sm">
                <caption className="sr-only">Running subscriptions by plan</caption>
                <thead><tr className="text-left text-slate-500"><th scope="col" className="py-1 font-medium">Plan</th><th scope="col" className="py-1 text-right font-medium">Trial</th><th scope="col" className="py-1 text-right font-medium">Active</th><th scope="col" className="py-1 text-right font-medium">Past due</th><th scope="col" className="py-1 text-right font-medium">Total</th></tr></thead>
                <tbody className="divide-y divide-slate-100">{s.by_plan.map((p) => (
                  <tr key={p.plan_key}><th scope="row" className="py-1.5 text-left font-normal">{p.plan}</th><td className="py-1.5 text-right tabular-nums">{p.trialing}</td><td className="py-1.5 text-right tabular-nums">{p.active}</td><td className="py-1.5 text-right tabular-nums">{p.past_due}</td><td className="py-1.5 text-right font-medium tabular-nums text-slate-900">{p.total}</td></tr>
                ))}</tbody>
              </table>
            )}
            <ul className="mt-3 space-y-1 text-sm text-slate-700">
              <li>{plural(s.renewals_due, 'paid subscription')} ending within {s.ending_within_days} days</li>
              <li>{plural(s.past_due, 'subscription')} past due (in the grace period)</li>
              <li>{plural(s.cancelling, 'subscription')} set to end at the period end</li>
            </ul>
            <p className="mt-3 text-sm text-slate-500">
              {s.recorded_monthly_value.length === 0 ? 'No paid plans are running.' : <>Plan prices recorded on paid subscriptions, per month: <span className="font-medium text-slate-900">{s.recorded_monthly_value.map((r) => formatMoney(r.monthly_equivalent, r.currency)).join(' + ')}</span> ({plural(s.recorded_monthly_value.reduce((n, r) => n + r.subscriptions, 0), 'subscription')}). The platform does not take subscription payments; these are collected offline.</>}
            </p>
          </Card>
        </div>

        <div className="grid gap-6 xl:grid-cols-2">
          <Card title="Most bookings in this period">
            {d.top_agencies.length === 0 ? <p className="text-sm text-slate-500">No bookings in this period.</p> : (
              <table className="w-full text-sm">
                <caption className="sr-only">Agencies with the most bookings</caption>
                <thead><tr className="text-left text-slate-500"><th scope="col" className="py-1 font-medium">Agency</th><th scope="col" className="py-1 text-right font-medium">Bookings</th><th scope="col" className="py-1 text-right font-medium">Received</th></tr></thead>
                <tbody className="divide-y divide-slate-100">{d.top_agencies.map((t) => (
                  <tr key={t.uuid}><th scope="row" className="py-1.5 text-left font-normal"><Link to={`/platform/agencies/${t.uuid}`} className="font-medium text-slate-900 hover:text-brand-ink">{t.name}</Link></th><td className="py-1.5 text-right tabular-nums">{t.bookings}</td><td className="py-1.5 text-right tabular-nums">{money(t.collected) || '—'}</td></tr>
                ))}</tbody>
              </table>
            )}
          </Card>
          <Card title="Newest agencies">
            {d.recent_agencies.length === 0 ? <p className="text-sm text-slate-500">No agencies yet.</p> : (
              <ul className="divide-y divide-slate-100 text-sm">{d.recent_agencies.map((r) => (
                <li key={r.uuid} className="flex items-center justify-between py-2"><Link to={`/platform/agencies/${r.uuid}`} className="font-medium text-slate-900 hover:text-brand-ink">{r.name}</Link><span className="flex items-center gap-2"><Badge tone={statusTone(r.status)}>{r.status.replace('_', ' ')}</Badge><span className="text-slate-500">{formatDate(r.created_at)}</span></span></li>
              ))}</ul>
            )}
          </Card>
        </div>
      </div>
    </>
  )
}
