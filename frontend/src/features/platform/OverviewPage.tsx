import { useQuery } from '@tanstack/react-query'
import { Link } from 'react-router'
import { Alert, Badge, Card, PageHeader, Spinner, statusTone } from '../../components/ui'
import { get, toApiError } from '../../lib/api'

interface Overview {
  agencies: { total: number; active: number; pending_verification: number; suspended: number; trialing: number }
  subscriptions: Array<{ plan: string; status: string; count: number }>
  customers_total: number
  staff_total: number
  recent_agencies: Array<{ uuid: string; name: string; slug: string; status: string; created_at: string }>
}

export default function OverviewPage() {
  const q = useQuery({ queryKey: ['platform-overview'], queryFn: () => get<Overview>('/admin/overview') })
  if (q.isPending) return <Spinner />
  if (q.isError) return <Alert>{toApiError(q.error).message}</Alert>
  const d = q.data
  const stats = [
    { label: 'Agencies', value: d.agencies.total },
    { label: 'Active', value: d.agencies.active },
    { label: 'Awaiting verification', value: d.agencies.pending_verification, to: '/platform/agencies?status=pending_verification' },
    { label: 'Suspended', value: d.agencies.suspended },
    { label: 'On trial', value: d.agencies.trialing },
    { label: 'Agency staff accounts', value: d.staff_total },
    { label: 'Customers (all agencies)', value: d.customers_total },
  ]
  return (
    <>
      <PageHeader title="Overview" description="Live figures across all agencies on the platform." />
      <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        {stats.map((s) => (
          <Card key={s.label}>
            <p className="text-sm text-slate-500">{s.label}</p>
            <p className="mt-1 text-3xl font-semibold text-slate-900">{s.value.toLocaleString()}</p>
            {s.to && s.value > 0 && <Link to={s.to} className="mt-2 inline-block text-sm font-medium text-brand">Review →</Link>}
          </Card>
        ))}
      </div>
      <div className="mt-6 grid gap-6 lg:grid-cols-2">
        <Card title="Subscriptions by plan">
          {d.subscriptions.length === 0 ? <p className="text-sm text-slate-500">No active subscriptions.</p> : (
            <ul className="divide-y divide-slate-100 text-sm">{d.subscriptions.map((s) => <li key={`${s.plan}-${s.status}`} className="flex items-center justify-between py-2"><span>{s.plan} <Badge tone={statusTone(s.status)}>{s.status}</Badge></span><span className="font-medium">{s.count}</span></li>)}</ul>
          )}
        </Card>
        <Card title="Newest agencies">
          {d.recent_agencies.length === 0 ? <p className="text-sm text-slate-500">No agencies yet.</p> : (
            <ul className="divide-y divide-slate-100 text-sm">{d.recent_agencies.map((a) => (
              <li key={a.uuid} className="flex items-center justify-between py-2"><Link to={`/platform/agencies/${a.uuid}`} className="font-medium text-slate-900 hover:text-brand">{a.name}</Link><span className="flex items-center gap-2"><Badge tone={statusTone(a.status)}>{a.status.replace('_', ' ')}</Badge><span className="text-slate-400">{new Date(a.created_at).toLocaleDateString()}</span></span></li>
            ))}</ul>
          )}
        </Card>
      </div>
    </>
  )
}
