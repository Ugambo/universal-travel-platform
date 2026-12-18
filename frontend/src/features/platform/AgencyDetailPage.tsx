import { useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Link, useParams } from 'react-router'
import { ArrowLeft } from 'lucide-react'
import { Alert, Badge, Button, Card, ConfirmDialog, Field, Modal, PageHeader, Select, Spinner, Textarea, statusTone, useToast } from '../../components/ui'
import { get, send, toApiError } from '../../lib/api'
import type { Agency, Domain, ServiceItem, SubscriptionSummary } from '../../lib/types'
import { can, useSession } from '../auth/session'
import { useAdminPlans } from './shared'

interface Detail {
  agency: Agency
  subscription: SubscriptionSummary
  services: ServiceItem[]
  domains: Domain[]
  owners: Array<{ id: number; name: string; email: string }>
  stats: { customers: number; staff: number; domains: number }
}

export default function AgencyDetailPage() {
  const { uuid = '' } = useParams()
  const { data: session } = useSession()
  const qc = useQueryClient()
  const toast = useToast()
  const plans = useAdminPlans()
  const [suspending, setSuspending] = useState(false)
  const [reason, setReason] = useState('')
  const [confirm, setConfirm] = useState<'verify' | 'reactivate' | null>(null)
  const [plan, setPlan] = useState<{ plan_key: string; billing_cycle: string } | null>(null)
  const q = useQuery({ queryKey: ['platform-agency', uuid], queryFn: () => get<Detail>(`/admin/agencies/${uuid}`) })
  const refresh = () => { qc.invalidateQueries({ queryKey: ['platform-agency', uuid] }); qc.invalidateQueries({ queryKey: ['platform-agencies'] }) }

  const lifecycle = useMutation({
    mutationFn: (op: 'verify' | 'reactivate' | 'suspend') => send('post', `/admin/agencies/${uuid}/${op}`, op === 'suspend' ? { reason } : undefined),
    onSuccess: (_r, op) => { toast.success(op === 'verify' ? 'Agency verified' : op === 'suspend' ? 'Agency suspended' : 'Agency reactivated'); setConfirm(null); setSuspending(false); setReason(''); refresh() },
    onError: (e) => toast.error(toApiError(e).message),
  })
  const subscription = useMutation({
    mutationFn: () => send('put', `/admin/agencies/${uuid}/subscription`, plan),
    onSuccess: () => { toast.success('Subscription updated'); setPlan(null); refresh() },
    onError: (e) => toast.error(toApiError(e).message),
  })

  if (q.isPending) return <Spinner />
  if (q.isError) return <Alert>{toApiError(q.error).message}</Alert>
  const { agency, subscription: sub, services, domains, owners, stats } = q.data
  const manage = can(session, 'platform.agencies.manage')
  const address = [agency.address_line1, agency.address_line2, agency.city, agency.state, agency.postal_code, agency.country_code].filter(Boolean).join(', ')

  return (
    <>
      <Link to="/platform/agencies" className="mb-4 inline-flex items-center gap-1 text-sm text-slate-500 hover:text-slate-900"><ArrowLeft className="size-4" />Agencies</Link>
      <PageHeader title={agency.name} description={<span className="flex flex-wrap items-center gap-2"><Badge tone={statusTone(agency.status)}>{agency.status.replace('_', ' ')}</Badge>{agency.primary_domain}</span>}
        actions={manage && <div className="flex gap-2">
          {agency.status === 'pending_verification' && <Button onClick={() => setConfirm('verify')}>Verify agency</Button>}
          {agency.status === 'suspended' ? <Button onClick={() => setConfirm('reactivate')}>Reactivate</Button> : <Button variant="danger" onClick={() => setSuspending(true)}>Suspend</Button>}
        </div>} />
      {agency.status === 'suspended' && agency.suspension_reason && <div className="mb-6"><Alert tone="warning" title="Suspended">{agency.suspension_reason}</Alert></div>}
      <div className="grid gap-6 lg:grid-cols-3">
        <Card title="Profile" className="lg:col-span-2">
          <dl className="grid gap-x-6 gap-y-3 text-sm sm:grid-cols-2">
            {[
              ['Legal name', agency.legal_name], ['Registration number', agency.registration_number], ['E-mail', agency.email], ['Phone', agency.phone],
              ['WhatsApp', agency.whatsapp], ['Currency', agency.default_currency], ['Timezone', agency.timezone], ['Address', address || null],
              ['Created', new Date(agency.created_at).toLocaleString()], ['Verified', agency.verified_at ? new Date(agency.verified_at).toLocaleString() : null],
            ].map(([k, v]) => <div key={k}><dt className="text-slate-500">{k}</dt><dd className="font-medium text-slate-900">{v ?? '—'}</dd></div>)}
          </dl>
        </Card>
        <Card title="Subscription" actions={can(session, 'platform.subscriptions.manage') && <Button size="sm" variant="secondary" onClick={() => setPlan({ plan_key: sub.plan?.key ?? '', billing_cycle: sub.billing_cycle ?? 'monthly' })}>Change</Button>}>
          <p className="text-lg font-semibold">{sub.plan?.name ?? 'None'}</p>
          <Badge tone={statusTone(sub.status)}>{sub.status}</Badge>
          {sub.ends_at && <p className="mt-2 text-sm text-slate-500">{sub.status === 'trialing' ? 'Trial ends' : 'Period ends'} {new Date(sub.ends_at).toLocaleDateString()}</p>}
          <dl className="mt-4 grid grid-cols-3 gap-2 text-center text-sm">
            <div><dt className="text-slate-500">Staff</dt><dd className="text-lg font-semibold">{stats.staff}</dd></div>
            <div><dt className="text-slate-500">Customers</dt><dd className="text-lg font-semibold">{stats.customers}</dd></div>
            <div><dt className="text-slate-500">Domains</dt><dd className="text-lg font-semibold">{stats.domains}</dd></div>
          </dl>
        </Card>
        <Card title="Owners">
          {owners.length === 0 ? <p className="text-sm text-slate-500">No owner assigned.</p> : <ul className="space-y-2 text-sm">{owners.map((o) => <li key={o.id}><p className="font-medium">{o.name}</p><p className="text-slate-500">{o.email}</p></li>)}</ul>}
        </Card>
        <Card title="Domains">
          <ul className="space-y-2 text-sm">{domains.map((d) => <li key={d.id} className="flex flex-wrap items-center gap-2"><span className="font-medium">{d.domain}</span>{d.is_primary && <Badge tone="blue">Primary</Badge>}<Badge tone={d.verified ? 'green' : 'yellow'}>{d.verified ? 'Verified' : 'Pending'}</Badge></li>)}</ul>
        </Card>
        <Card title="Services">
          <ul className="flex flex-wrap gap-1.5">{services.filter((s) => s.enabled).map((s) => <li key={s.key}><Badge>{s.name}</Badge></li>)}</ul>
          {!services.some((s) => s.enabled) && <p className="text-sm text-slate-500">No services enabled.</p>}
        </Card>
      </div>

      <ConfirmDialog open={confirm !== null} tone="primary" title={confirm === 'verify' ? 'Verify agency' : 'Reactivate agency'} confirmLabel={confirm === 'verify' ? 'Verify' : 'Reactivate'} loading={lifecycle.isPending}
        message={confirm === 'verify' ? <>Confirm you have reviewed <strong>{agency.name}</strong>. Its public website will go live.</> : <>Restore access and the public website for <strong>{agency.name}</strong>?</>}
        onCancel={() => setConfirm(null)} onConfirm={() => confirm && lifecycle.mutate(confirm)} />
      <Modal open={suspending} onClose={() => setSuspending(false)} title="Suspend agency"
        footer={<><Button variant="secondary" onClick={() => setSuspending(false)}>Cancel</Button><Button variant="danger" disabled={!reason.trim()} loading={lifecycle.isPending} onClick={() => lifecycle.mutate('suspend')}>Suspend</Button></>}>
        <p className="mb-4 text-sm text-slate-600">Staff lose access to the dashboard and the public website shows as unavailable until reactivated.</p>
        <Field label="Reason" required>{(p) => <Textarea {...p} rows={3} value={reason} onChange={(e) => setReason(e.target.value)} />}</Field>
      </Modal>
      <Modal open={plan !== null} onClose={() => setPlan(null)} title="Change subscription"
        footer={<><Button variant="secondary" onClick={() => setPlan(null)}>Cancel</Button><Button loading={subscription.isPending} disabled={!plan?.plan_key} onClick={() => subscription.mutate()}>Save</Button></>}>
        {plan && <div className="space-y-4">
          <Field label="Plan">{(p) => <Select {...p} value={plan.plan_key} onChange={(e) => setPlan({ ...plan, plan_key: e.target.value })}><option value="" disabled>Choose</option>{plans.data?.data.map((pl) => <option key={pl.key} value={pl.key}>{pl.name}</option>)}</Select>}</Field>
          <Field label="Billing cycle">{(p) => <Select {...p} value={plan.billing_cycle} onChange={(e) => setPlan({ ...plan, billing_cycle: e.target.value })}>{['trial', 'monthly', 'annual', 'custom'].map((c) => <option key={c} value={c}>{c}</option>)}</Select>}</Field>
          <p className="text-xs text-slate-500">This records the plan only. No payment is taken; billing integration is not yet connected.</p>
        </div>}
      </Modal>
    </>
  )
}
