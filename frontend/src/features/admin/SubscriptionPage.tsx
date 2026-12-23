import { useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Check, X } from 'lucide-react'
import { Alert, Badge, Button, Card, ConfirmDialog, Field, Modal, PageHeader, Spinner, Textarea, statusTone, useToast } from '../../components/ui'
import { api, ensureCsrf, get, toApiError } from '../../lib/api'
import { formatDate, formatMoney } from '../../lib/format'
import type { AgencySubscriptionState, PlanOption } from '../../lib/types'
import { agencyContextKey } from './context'
import { kindLabels, modeText, statusLabels } from '../subscription/labels'
import { ChangeLine, ConflictList, SubscriptionHistory, UsageMeters } from '../subscription/shared'

const PAYMENT_NOTE = 'Subscription fees are not taken online. The price is recorded with your subscription and the platform operator arranges payment with you.'
type Choice = { option: PlanOption; cycle: 'monthly' | 'annual' }

function PlanCard({ option, state, onChoose }: { option: PlanOption; state: AgencySubscriptionState; onChoose: (c: Choice) => void }) {
  const p = option.plan
  const current = state.subscription.plan?.key === p.key
  const blocked = option.conflicts.length > 0
  return (
    <article aria-label={p.name} className={`flex flex-col rounded-2xl border bg-surface p-5 ${current ? 'border-brand ring-2 ring-brand/20' : 'border-slate-200'}`}>
      <div className="flex items-start justify-between gap-2">
        <h3 className="text-lg font-semibold text-slate-900">{p.name}</h3>
        {current && <Badge tone="blue">Current plan</Badge>}
      </div>
      {p.description && <p className="mt-1 text-sm text-slate-600">{p.description}</p>}
      <p className="mt-3 text-sm text-slate-700"><strong className="text-xl text-slate-900">{formatMoney(p.price_monthly, p.currency)}</strong> / month · {formatMoney(p.price_annual, p.currency)} / year</p>
      <ul className="mt-3 space-y-1 text-sm text-slate-600">
        <li>{p.max_staff ?? 'Unlimited'} staff accounts</li>
        <li>{p.max_bookings_per_month ?? 'Unlimited'} bookings a month</li>
        <li>{p.storage_mb ? `${p.storage_mb >= 1024 ? `${p.storage_mb / 1024} GB` : `${p.storage_mb} MB`} storage` : 'Unlimited storage'}</li>
        <li>{p.services ? `${p.services.length} services` : 'All services'}</li>
        {state.features.map((f) => (
          <li key={f.key} className="flex items-center gap-1.5">{p.features[f.key] ? <Check className="size-3.5 text-emerald-600" aria-hidden /> : <X className="size-3.5 text-slate-500" aria-hidden />}<span className={p.features[f.key] ? '' : 'text-slate-500 line-through'}>{f.name}</span></li>
        ))}
        <li className="flex items-center gap-1.5">{p.custom_domain_allowed ? <Check className="size-3.5 text-emerald-600" aria-hidden /> : <X className="size-3.5 text-slate-500" aria-hidden />}<span className={p.custom_domain_allowed ? '' : 'text-slate-500 line-through'}>Custom domain</span></li>
      </ul>
      {blocked && <div className="mt-3 rounded-lg bg-amber-50 p-3 text-amber-900"><p className="text-sm font-medium">Before you can move to {p.name}:</p><ConflictList conflicts={option.conflicts} /></div>}
      <div className="mt-auto flex flex-wrap gap-2 pt-4">
        {(['monthly', 'annual'] as const).map((cycle) => {
          const c = option.cycles[cycle]
          if (!c) return null
          return <Button key={cycle} size="sm" variant={c.kind === 'upgrade' ? 'primary' : 'secondary'} disabled={blocked || Boolean(state.open_change)}
            onClick={() => onChoose({ option, cycle })}>{kindLabels[c.kind]} · {cycle}</Button>
        })}
      </div>
    </article>
  )
}

export default function SubscriptionPage() {
  const qc = useQueryClient()
  const toast = useToast()
  const q = useQuery({ queryKey: ['agency-subscription'], queryFn: () => get<AgencySubscriptionState>('/agency/subscription') })
  const [choice, setChoice] = useState<Choice | null>(null)
  const [note, setNote] = useState('')
  const [cancelling, setCancelling] = useState(false)
  const [renewing, setRenewing] = useState(false)
  const done = (r: { message: string; data: AgencySubscriptionState }) => {
    qc.setQueryData(['agency-subscription'], r.data)
    qc.invalidateQueries({ queryKey: agencyContextKey() })
    toast.success(r.message)
    setChoice(null); setNote(''); setCancelling(false); setRenewing(false)
  }
  const call = useMutation({
    mutationFn: async ({ method, path, body }: { method: 'post' | 'delete'; path: string; body?: unknown }) => { await ensureCsrf(); return (await api.request<{ message: string; data: AgencySubscriptionState }>({ method, url: path, data: body })).data },
    onSuccess: done,
    onError: (e) => toast.error(toApiError(e).message),
  })

  if (q.isPending) return <Spinner />
  if (q.isError) return <Alert>{toApiError(q.error).message}</Alert>
  const s = q.data
  const sub = s.subscription
  const chosen = choice ? choice.option.cycles[choice.cycle] : null
  const canRenew = s.rules.renewal_mode === 'request' && sub.plan && sub.plan.key !== 'free_trial' && sub.ends_at && !s.open_change && sub.status !== 'inactive'
  const canCancel = s.rules.allow_cancel && sub.ends_at && !sub.cancel_requested_at && sub.status !== 'inactive' && sub.status !== 'trialing'

  return (
    <>
      <PageHeader title="Subscription" description="Your plan, what you use of it, and plan changes." />
      <div className="mb-6 space-y-3">
        {sub.status === 'inactive' && <Alert tone="warning" title="No active plan">New bookings, staff invitations and uploads are paused. Your records are kept. Choose a plan below to continue.</Alert>}
        {sub.status === 'past_due' && sub.grace_ends_at && <Alert tone="warning" title="Your subscription period has ended">Everything keeps working until {formatDate(sub.grace_ends_at)}. Request a renewal so the platform operator can renew it.</Alert>}
        {sub.status === 'trialing' && sub.ends_at && <Alert tone="info">Your free trial ends on {formatDate(sub.ends_at)}. Choose a plan to keep taking bookings after that.</Alert>}
        {sub.cancel_requested_at && sub.ends_at && (
          <Alert tone="warning" title="Cancellation scheduled">
            Your plan ends on {formatDate(sub.ends_at)} and will not continue.{' '}
            <button type="button" className="font-medium underline" onClick={() => call.mutate({ method: 'post', path: '/agency/subscription/resume' })}>Keep my subscription</button>
          </Alert>
        )}
      </div>

      <div className="grid gap-6 lg:grid-cols-3">
        <Card title="Current plan">
          <p className="text-lg font-semibold text-slate-900">{sub.plan?.name ?? 'No active plan'}</p>
          <Badge tone={statusTone(sub.status)}>{statusLabels[sub.status] ?? sub.status}</Badge>
          <dl className="mt-4 space-y-1.5 text-sm">
            {sub.billing_cycle && <div className="flex justify-between"><dt className="text-slate-500">Billing</dt><dd className="font-medium capitalize">{sub.billing_cycle}</dd></div>}
            {sub.price !== undefined && sub.price !== null && sub.currency && sub.status !== 'inactive' && <div className="flex justify-between"><dt className="text-slate-500">Recorded price</dt><dd className="font-medium">{formatMoney(sub.price, sub.currency)}</dd></div>}
            {sub.ends_at && sub.status !== 'inactive' && <div className="flex justify-between"><dt className="text-slate-500">{sub.status === 'trialing' ? 'Trial ends' : 'Period ends'}</dt><dd className="font-medium">{formatDate(sub.ends_at)}</dd></div>}
          </dl>
          <p className="mt-3 text-xs text-slate-500">{PAYMENT_NOTE}</p>
          <div className="mt-4 flex flex-wrap gap-2">
            {canRenew && <Button size="sm" onClick={() => setRenewing(true)}>Request renewal</Button>}
            {canCancel && <Button size="sm" variant="ghost" onClick={() => setCancelling(true)}>Cancel subscription</Button>}
          </div>
          {s.rules.renewal_mode === 'automatic' && sub.ends_at && !sub.cancel_requested_at && sub.status === 'active' && <p className="mt-2 text-xs text-slate-500">Renews automatically at the end of each period.</p>}
        </Card>
        <Card title="Usage"><UsageMeters usage={s.usage} /></Card>
        <Card title="Plan change">
          {s.open_change ? (
            <>
              <ChangeLine change={s.open_change} />
              <Button className="mt-3" size="sm" variant="secondary" loading={call.isPending} onClick={() => call.mutate({ method: 'delete', path: '/agency/subscription/change' })}>Withdraw</Button>
            </>
          ) : <p className="text-sm text-slate-500">No change waiting. Choose a plan below to upgrade, downgrade or switch billing.</p>}
        </Card>
      </div>

      <h2 className="mb-4 mt-10 text-lg font-semibold text-slate-900">Plans</h2>
      <div className="grid gap-6 md:grid-cols-2 xl:grid-cols-3">
        {s.options.map((o) => <PlanCard key={o.plan.key} option={o} state={s} onChoose={setChoice} />)}
      </div>

      <Card title="History" className="mt-10"><SubscriptionHistory events={s.history} /></Card>

      <Modal open={choice !== null} onClose={() => setChoice(null)} title={choice && chosen ? `${kindLabels[chosen.kind]} to ${choice.option.plan.name}` : ''}
        footer={<><Button variant="secondary" onClick={() => setChoice(null)}>Back</Button><Button loading={call.isPending}
          onClick={() => choice && call.mutate({ method: 'post', path: '/agency/subscription/change', body: { plan_key: choice.option.plan.key, billing_cycle: choice.cycle, note: note.trim() || null } })}>
          {chosen?.mode === 'request' ? 'Send request' : 'Confirm change'}</Button></>}>
        {choice && chosen && (
          <div className="space-y-4 text-sm">
            <p><strong>{choice.option.plan.name}</strong>, billed {choice.cycle}: {formatMoney(chosen.price, choice.option.plan.currency)} per {choice.cycle === 'annual' ? 'year' : 'month'}.</p>
            <p className="rounded-lg bg-slate-50 px-3 py-2">{modeText(chosen.mode)}.{chosen.mode === 'period_end' && sub.ends_at ? ` (${formatDate(sub.ends_at)})` : ''}</p>
            <p className="text-slate-500">{PAYMENT_NOTE}</p>
            <Field label="Note for the platform (optional)">{(p) => <Textarea {...p} rows={2} maxLength={1000} value={note} onChange={(e) => setNote(e.target.value)} />}</Field>
          </div>
        )}
      </Modal>
      <Modal open={renewing} onClose={() => setRenewing(false)} title="Request renewal"
        footer={<><Button variant="secondary" onClick={() => setRenewing(false)}>Back</Button><Button loading={call.isPending} onClick={() => call.mutate({ method: 'post', path: '/agency/subscription/renewal', body: { note: note.trim() || null } })}>Send request</Button></>}>
        <p className="mb-4 text-sm text-slate-600">The platform operator renews your {sub.plan?.name} plan for another {sub.billing_cycle === 'annual' ? 'year' : 'month'} from {formatDate(sub.ends_at)} once payment is arranged.</p>
        <Field label="Note for the platform (optional)">{(p) => <Textarea {...p} rows={2} maxLength={1000} value={note} onChange={(e) => setNote(e.target.value)} />}</Field>
      </Modal>
      <ConfirmDialog open={cancelling} title="Cancel subscription" confirmLabel="Cancel subscription" loading={call.isPending}
        message={<>Your plan stays active until <strong>{formatDate(sub.ends_at)}</strong> and then ends. After that, new bookings, staff invitations and uploads are paused; your records are kept. You can undo this until then.</>}
        onCancel={() => setCancelling(false)} onConfirm={() => call.mutate({ method: 'post', path: '/agency/subscription/cancel' })} />
    </>
  )
}
