import { useState } from 'react'
import { useQuery } from '@tanstack/react-query'
import { Link } from 'react-router'
import { CheckCircle2, Circle, ClipboardList, FileCheck2, Globe2, Inbox, Luggage, Shapes, UsersRound, Wallet } from 'lucide-react'
import { Alert, Badge, Card, Input, PageHeader, Select, Spinner, statusTone } from '../../components/ui'
import { get, getPage, toApiError } from '../../lib/api'
import { formatDate, formatMoney } from '../../lib/format'
import { StatusBadge } from '../bookings/shared'
import type { Customer, Domain } from '../../lib/types'
import { useAdmin } from './context'
import { ColumnChart, type Column } from '../../components/charts/ColumnChart'

interface EnquiryRow { id: number; reference: string; name: string; subject: string | null; status: string; created_at: string }

function Stat({ label, value, icon: Icon, to, loading, tone = 1 }: { label: string; value: number | string | undefined; icon: typeof Inbox; to?: string; loading?: boolean; tone?: 1 | 2 | 3 | 4 }) {
  const body = (
    <div className="flex h-full items-center gap-4 rounded-2xl border border-slate-200 bg-surface p-5 shadow-sm transition group-hover:border-slate-300 group-hover:shadow-md">
      <span className={`stat-chip-${tone} shrink-0 rounded-xl p-3`}><Icon className="size-5" aria-hidden /></span>
      <div className="min-w-0"><p className="text-sm text-slate-500">{label}</p><p className={`${String(value ?? '').length > 14 ? 'text-lg' : String(value ?? '').length > 9 ? 'text-xl' : 'text-2xl'} font-semibold tabular-nums tracking-tight text-slate-900 [overflow-wrap:normal]`}>{loading ? '—' : value ?? '—'}</p></div>
    </div>
  )
  return to ? <Link to={to} className="group block rounded-2xl">{body}</Link> : body
}

interface Count { status: string; label: string; count: number }
interface DashboardData {
  range: { from: string; to: string; timezone: string }
  bookings: { total: number; by_status: Count[]; trend: { date: string; count: number }[] }
  pipeline: Count[]
  quotations: { sent: number; accepted: number; acceptance_rate: number | null }
  customers: { total: number; new: number }
  enquiries: { new: number; received: number }
  payments: {
    collected: { currency: string; amount: string; payments: number }[]
    refunded: { currency: string; amount: string }[]
    awaiting: { currency: string; amount: string; bookings: number }[]
    needs_attention: { refund_requests: number; payments_needing_review: number }
  }
  popular_destinations: { name: string; bookings: number }[]
  popular_packages: { name: string; bookings: number }[]
  upcoming_departures: { reference: string; contact_name: string; destination: string | null; travel_date: string; status: string; status_label: string }[]
}

const ranges = { today: 'Today', yesterday: 'Yesterday', '7d': 'Last 7 days', '30d': 'Last 30 days', this_month: 'This month', prev_month: 'Previous month', this_year: 'This year', custom: 'Custom range' }

/** Single-hue horizontal bars (magnitude), each labelled with its value; a table view is always available. */
function BarList({ rows, caption, empty }: { rows: { label: string; value: number; to?: string }[]; caption: string; empty: string }) {
  const max = Math.max(1, ...rows.map((r) => r.value))
  if (!rows.length || rows.every((r) => r.value === 0)) return <p className="text-sm text-slate-500">{empty}</p>
  return (
    <table className="w-full text-sm">
      <caption className="sr-only">{caption}</caption>
      <tbody>
        {rows.map((r) => (
          <tr key={r.label} className="group" title={`${r.label}: ${r.value}`}>
            <th scope="row" className="w-2/5 py-1.5 pr-3 text-left font-normal text-slate-700">{r.to ? <Link to={r.to} className="hover:underline">{r.label}</Link> : r.label}</th>
            <td className="py-1.5" aria-hidden><div className="h-2.5 rounded-r-[4px] bg-chart-1 transition group-hover:brightness-110" style={{ width: `${Math.max(r.value ? 2 : 0, (r.value / max) * 100)}%` }} /></td>
            <td className="w-10 py-1.5 pl-3 text-right tabular-nums text-slate-900">{r.value}</td>
          </tr>
        ))}
      </tbody>
    </table>
  )
}

/** Open bookings by stage. Each stage keeps its own colour (validated palette slots 1–4, in stage order), every stage is
 * named and counted beside its bar, and the whole is a table, so colour never carries the meaning alone. */
const STAGE = ['bg-chart-1', 'bg-chart-2', 'bg-chart-3', 'bg-chart-4']
function Pipeline({ rows }: { rows: { label: string; value: number; to?: string }[] }) {
  const total = rows.reduce((n, r) => n + r.value, 0)
  if (!total) return <p className="text-sm text-slate-500">No open requests.</p>
  const max = Math.max(1, ...rows.map((r) => r.value))
  return (
    <div>
      <div className="mb-4 flex h-3 gap-0.5 overflow-hidden rounded-full" aria-hidden>
        {rows.map((r, i) => r.value > 0 && <div key={r.label} className={STAGE[i % 4]} style={{ flexGrow: r.value }} title={`${r.label}: ${r.value}`} />)}
      </div>
      <table className="w-full text-sm">
        <caption className="sr-only">Open bookings by stage, {total} in total</caption>
        <tbody>
          {rows.map((r, i) => (
            <tr key={r.label} className="group" title={`${r.label}: ${r.value}`}>
              <th scope="row" className="py-1.5 pr-3 text-left font-normal text-slate-700">
                <span className="flex items-center gap-2"><span className={`size-2.5 shrink-0 rounded-full ${STAGE[i % 4]}`} aria-hidden />{r.to ? <Link to={r.to} className="hover:underline">{r.label}</Link> : r.label}</span>
              </th>
              <td className="w-2/5 py-1.5" aria-hidden><div className={`h-2 rounded-r-[4px] ${STAGE[i % 4]}`} style={{ width: `${Math.max(r.value ? 3 : 0, (r.value / max) * 100)}%` }} /></td>
              <td className="w-10 py-1.5 pl-3 text-right font-medium tabular-nums text-slate-900">{r.value}</td>
            </tr>
          ))}
        </tbody>
      </table>
    </div>
  )
}

/** Daily bookings, every day in the range (zeros included), drawn with the shared accessible column chart. */
function Trend({ data, from, to }: { data: { date: string; count: number }[]; from: string; to: string }) {
  const days: Column[] = []
  const byDay = new Map(data.map((d) => [d.date, d.count]))
  const start = new Date(from.slice(0, 10) + 'T00:00:00')
  const end = new Date(to.slice(0, 10) + 'T00:00:00')
  for (let d = start; d <= end && days.length < 366; d = new Date(d.getTime() + 86400000)) {
    const key = `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`
    days.push({ key, label: formatDate(key), value: byDay.get(key) ?? 0 })
  }
  return <ColumnChart columns={days} unit={['booking', 'bookings']} caption="Bookings per day" />
}

/** All figures are read from the agency's own records via the API. */
export default function DashboardPage() {
  const { agency, can, services, subscription, settings } = useAdmin()
  const canEnquiries = can('customers.view') || can('bookings.view')
  const customers = useQuery({ queryKey: ['customers', 'count'], queryFn: () => getPage<Customer>('/agency/customers', { per_page: 1 }), enabled: can('customers.view') })
  const enquiries = useQuery({ queryKey: ['enquiries', 'recent'], queryFn: () => getPage<EnquiryRow, { counts: Record<string, number> }>('/agency/enquiries', { per_page: 5 }), enabled: canEnquiries })
  const domains = useQuery({ queryKey: ['domains'], queryFn: () => get<Domain[]>('/agency/domains'), enabled: can('settings.manage') })
  const [range, setRange] = useState('30d')
  const [custom, setCustom] = useState({ from: '', to: '' })
  const params = range === 'custom' ? { range, ...custom } : { range }
  const stats = useQuery({ queryKey: ['dashboard', params], queryFn: () => get<DashboardData>('/agency/dashboard', params), enabled: can('dashboard.view') && (range !== 'custom' || (!!custom.from && !!custom.to)) })
  const d = stats.data

  const enabled = services.filter((s) => s.enabled)
  const checklist = [
    { done: !!settings.branding.logo_url, label: 'Upload your logo', to: '/admin/website/branding' },
    { done: !!agency.phone || !!agency.whatsapp, label: 'Add phone or WhatsApp contact', to: '/admin/settings' },
    { done: !!settings.website.about_summary, label: 'Write your company profile', to: '/admin/website/content' },
    { done: enabled.length > 0, label: 'Enable at least one service', to: '/admin/services' },
  ]
  const counts = enquiries.data?.meta.counts ?? {}

  return (
    <>
      <PageHeader title={`Welcome, ${agency.name}`} description="Overview of your agency."
        actions={can('dashboard.view') && (
          <div className="flex flex-wrap items-center gap-2">
            <Select aria-label="Date range" className="w-44" value={range} onChange={(e) => setRange(e.target.value)}>{Object.entries(ranges).map(([k, v]) => <option key={k} value={k}>{v}</option>)}</Select>
            {range === 'custom' && <><Input aria-label="From" type="date" className="w-40" value={custom.from} onChange={(e) => setCustom({ ...custom, from: e.target.value })} /><Input aria-label="To" type="date" className="w-40" value={custom.to} min={custom.from} onChange={(e) => setCustom({ ...custom, to: e.target.value })} /></>}
          </div>
        )} />

      {can('dashboard.view') && (stats.isError ? <div className="mb-6"><Alert>{toApiError(stats.error).message}</Alert></div> : (
        <section aria-label="Booking statistics" className="mb-6 space-y-6">
          <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <Stat label={`Bookings · ${ranges[range as keyof typeof ranges].toLowerCase()}`} value={d?.bookings.total} tone={1} icon={Luggage} to={can('bookings.view') ? '/admin/bookings' : undefined} loading={stats.isPending} />
            <Stat label="Open requests" value={d?.pipeline.reduce((n, p) => n + p.count, 0)} tone={2} icon={ClipboardList} loading={stats.isPending} />
            <Stat label="Quotations accepted" value={d ? `${d.quotations.accepted} / ${d.quotations.sent}` : undefined} tone={3} icon={FileCheck2} loading={stats.isPending} />
            <Stat label="Awaiting payment" value={d ? (d.payments.awaiting.map((a) => formatMoney(a.amount, a.currency)).join(' + ') || '0') : undefined} tone={4} icon={Wallet} loading={stats.isPending} />
          </div>
          {d && (
            <div className="grid gap-6 sm:grid-cols-2 xl:grid-cols-3">
              <Card title="Bookings per day" className="sm:col-span-2"><Trend data={d.bookings.trend} from={d.range.from} to={d.range.to} /></Card>
              <Card title="Open pipeline"><Pipeline rows={d.pipeline.map((p) => ({ label: p.label, value: p.count, to: `/admin/bookings?status=${p.status}` }))} /></Card>
              <Card title="Status of bookings in range"><BarList caption="Bookings in range by status" empty="No bookings in this period." rows={d.bookings.by_status.filter((s) => s.count > 0).map((s) => ({ label: s.label, value: s.count }))} /></Card>
              <Card title="Popular destinations"><BarList caption="Destinations by bookings" empty="No destination data yet." rows={d.popular_destinations.map((p) => ({ label: p.name, value: p.bookings }))} /></Card>
              <Card title="Popular packages"><BarList caption="Packages by bookings" empty="No package bookings yet." rows={d.popular_packages.map((p) => ({ label: p.name, value: p.bookings }))} /></Card>
              <Card title="Departures in the next 30 days" className="sm:col-span-2">
                {!d.upcoming_departures.length ? <p className="text-sm text-slate-500">No upcoming departures.</p> : (
                  <ul className="divide-y divide-slate-100 text-sm">{d.upcoming_departures.map((u) => (
                    <li key={u.reference} className="flex items-center justify-between gap-3 py-2"><Link to={`/admin/bookings/${u.reference}`} className="min-w-0 hover:underline"><span className="font-medium text-slate-900">{formatDate(u.travel_date)}</span> · {u.contact_name}{u.destination && ` · ${u.destination}`}</Link><StatusBadge status={u.status} label={u.status_label} /></li>
                  ))}</ul>
                )}
              </Card>
              <Card title="Payments collected" actions={(can('payments.view') || can('refunds.process')) && <Link to="/admin/payments" className="text-sm font-medium text-brand-ink hover:underline">View all</Link>}>
                <p className="text-2xl font-semibold tabular-nums text-slate-900 break-words">{d.payments.collected.map((c) => formatMoney(c.amount, c.currency)).join(' + ') || formatMoney(0, agency.default_currency)}</p>
                <p className="mt-1 text-sm text-slate-500">{d.payments.collected.reduce((n, c) => n + c.payments, 0)} payments{d.payments.refunded.length > 0 && <> · refunded {d.payments.refunded.map((r) => formatMoney(r.amount, r.currency)).join(' + ')}</>}</p>
                <p className="mt-2 text-xs text-slate-500">Only payments verified with the gateway, or recorded by your team, count here.</p>
                {(d.payments.needs_attention.refund_requests > 0 || d.payments.needs_attention.payments_needing_review > 0) && (
                  <ul className="mt-3 space-y-1 text-sm">
                    {d.payments.needs_attention.refund_requests > 0 && <li><Link to="/admin/payments?tab=refunds&status=requested" className="text-amber-800 hover:underline">{d.payments.needs_attention.refund_requests} refund request{d.payments.needs_attention.refund_requests === 1 ? '' : 's'} to answer</Link></li>}
                    {d.payments.needs_attention.payments_needing_review > 0 && <li><Link to="/admin/payments?status=needs_review" className="text-red-700 hover:underline">{d.payments.needs_attention.payments_needing_review} payment{d.payments.needs_attention.payments_needing_review === 1 ? '' : 's'} need review</Link></li>}
                  </ul>
                )}
              </Card>
            </div>
          )}
        </section>
      ))}

      <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        {canEnquiries && <Stat label="New enquiries" value={counts.new ?? 0} tone={1} icon={Inbox} to="/admin/enquiries" loading={enquiries.isPending} />}
        {can('customers.view') && <Stat label="Customers" value={customers.data?.meta.total} tone={3} icon={UsersRound} to="/admin/customers" loading={customers.isPending} />}
        <Stat label="Active services" value={enabled.length} tone={2} icon={Shapes} to="/admin/services" />
        {can('settings.manage') && <Stat label="Domains" value={domains.data?.length} tone={4} icon={Globe2} to="/admin/domains" loading={domains.isPending} />}
      </div>

      <div className="mt-6 grid gap-6 lg:grid-cols-3">
        {canEnquiries && (
          <Card title="Latest enquiries" className="lg:col-span-2" actions={<Link to="/admin/enquiries" className="text-sm font-medium text-brand-ink hover:underline">View all</Link>}>
            {enquiries.isPending ? <Spinner /> : !enquiries.data?.data.length ? <p className="text-sm text-slate-500">No enquiries yet. Enquiries from your website's contact form appear here.</p> : (
              <ul className="divide-y divide-slate-100">
                {enquiries.data.data.map((e) => (
                  <li key={e.id} className="flex items-center justify-between gap-4 py-3 text-sm">
                    <div className="min-w-0"><p className="truncate font-medium text-slate-900">{e.name}</p><p className="truncate text-slate-500">{e.subject || e.reference}</p></div>
                    <div className="flex shrink-0 items-center gap-3"><Badge tone={e.status === 'new' ? 'blue' : statusTone(e.status)}>{e.status.replace('_', ' ')}</Badge><span className="text-xs text-slate-500">{new Date(e.created_at).toLocaleDateString()}</span></div>
                  </li>
                ))}
              </ul>
            )}
          </Card>
        )}
        <div className="space-y-6">
          <Card title="Subscription">
            <p className="text-lg font-semibold text-slate-900">{subscription.plan?.name ?? 'No active plan'}</p>
            <div className="mt-1"><Badge tone={statusTone(subscription.status)}>{subscription.status}</Badge></div>
            {subscription.ends_at && <p className="mt-2 text-sm text-slate-500">{subscription.status === 'trialing' ? 'Trial ends' : 'Period ends'} {new Date(subscription.ends_at).toLocaleDateString()}</p>}
          </Card>
          <Card title="Getting started">
            <ul className="space-y-3 text-sm">
              {checklist.map((c) => (
                <li key={c.label}>
                  <Link to={c.to} className="flex items-center gap-2 hover:underline">
                    {c.done ? <CheckCircle2 className="size-4 text-emerald-600" aria-label="Done" /> : <Circle className="size-4 text-slate-300" aria-label="To do" />}
                    <span className={c.done ? 'text-slate-500 line-through' : 'text-slate-700'}>{c.label}</span>
                  </Link>
                </li>
              ))}
            </ul>
          </Card>
        </div>
      </div>
    </>
  )
}
