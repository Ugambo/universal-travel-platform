import { useQuery } from '@tanstack/react-query'
import { Link } from 'react-router'
import { CheckCircle2, Circle, Globe2, Inbox, Shapes, UsersRound } from 'lucide-react'
import { Badge, Card, PageHeader, Spinner, statusTone } from '../../components/ui'
import { get, getPage } from '../../lib/api'
import type { Customer, Domain } from '../../lib/types'
import { useAdmin } from './context'

interface EnquiryRow { id: number; reference: string; name: string; subject: string | null; status: string; created_at: string }

function Stat({ label, value, icon: Icon, to, loading }: { label: string; value: number | string | undefined; icon: typeof Inbox; to?: string; loading?: boolean }) {
  const body = (
    <div className="flex items-center gap-4 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
      <span className="rounded-xl bg-brand/10 p-3 text-brand"><Icon className="size-5" aria-hidden /></span>
      <div><p className="text-sm text-slate-500">{label}</p><p className="text-2xl font-semibold text-slate-900">{loading ? '—' : value ?? '—'}</p></div>
    </div>
  )
  return to ? <Link to={to} className="block transition hover:-translate-y-0.5">{body}</Link> : body
}

/** All figures are read from the agency's own records via the API. */
export default function DashboardPage() {
  const { agency, can, services, subscription, settings } = useAdmin()
  const canEnquiries = can('customers.view') || can('bookings.view')
  const customers = useQuery({ queryKey: ['customers', 'count'], queryFn: () => getPage<Customer>('/agency/customers', { per_page: 1 }), enabled: can('customers.view') })
  const enquiries = useQuery({ queryKey: ['enquiries', 'recent'], queryFn: () => getPage<EnquiryRow, { counts: Record<string, number> }>('/agency/enquiries', { per_page: 5 }), enabled: canEnquiries })
  const domains = useQuery({ queryKey: ['domains'], queryFn: () => get<Domain[]>('/agency/domains'), enabled: can('settings.manage') })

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
      <PageHeader title={`Welcome, ${agency.name}`} description="Overview of your agency." />
      <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        {canEnquiries && <Stat label="New enquiries" value={counts.new ?? 0} icon={Inbox} to="/admin/enquiries" loading={enquiries.isPending} />}
        {can('customers.view') && <Stat label="Customers" value={customers.data?.meta.total} icon={UsersRound} to="/admin/customers" loading={customers.isPending} />}
        <Stat label="Active services" value={enabled.length} icon={Shapes} to="/admin/services" />
        {can('settings.manage') && <Stat label="Domains" value={domains.data?.length} icon={Globe2} to="/admin/domains" loading={domains.isPending} />}
      </div>

      <div className="mt-6 grid gap-6 lg:grid-cols-3">
        {canEnquiries && (
          <Card title="Latest enquiries" className="lg:col-span-2" actions={<Link to="/admin/enquiries" className="text-sm font-medium text-brand hover:underline">View all</Link>}>
            {enquiries.isPending ? <Spinner /> : !enquiries.data?.data.length ? <p className="text-sm text-slate-500">No enquiries yet. Enquiries from your website's contact form appear here.</p> : (
              <ul className="divide-y divide-slate-100">
                {enquiries.data.data.map((e) => (
                  <li key={e.id} className="flex items-center justify-between gap-4 py-3 text-sm">
                    <div className="min-w-0"><p className="truncate font-medium text-slate-900">{e.name}</p><p className="truncate text-slate-500">{e.subject || e.reference}</p></div>
                    <div className="flex shrink-0 items-center gap-3"><Badge tone={e.status === 'new' ? 'blue' : statusTone(e.status)}>{e.status.replace('_', ' ')}</Badge><span className="text-xs text-slate-400">{new Date(e.created_at).toLocaleDateString()}</span></div>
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
            {subscription.ends_at && <p className="mt-2 text-sm text-slate-500">{subscription.status === 'trialing' ? 'Trial ends' : 'Renews'} {new Date(subscription.ends_at).toLocaleDateString()}</p>}
          </Card>
          <Card title="Getting started">
            <ul className="space-y-3 text-sm">
              {checklist.map((c) => (
                <li key={c.label}>
                  <Link to={c.to} className="flex items-center gap-2 hover:underline">
                    {c.done ? <CheckCircle2 className="size-4 text-emerald-600" aria-label="Done" /> : <Circle className="size-4 text-slate-300" aria-label="To do" />}
                    <span className={c.done ? 'text-slate-400 line-through' : 'text-slate-700'}>{c.label}</span>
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
