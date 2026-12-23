import { useState } from 'react'
import { keepPreviousData, useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Link } from 'react-router'
import { Alert, Badge, Button, Card, Checkbox, DataTable, EmptyState, Field, Input, Modal, PageHeader, Pagination, Select, Spinner, Textarea, useToast, type Column } from '../../components/ui'
import { api, ensureCsrf, getPage, send, toApiError } from '../../lib/api'
import { formatDate, formatMoney } from '../../lib/format'
import type { PlanConflict, SubscriptionChange, SubscriptionRules } from '../../lib/types'
import { changeStatusLabels, changeStatusTone, kindLabels, modeOptions } from '../subscription/labels'
import { ConflictList } from '../subscription/shared'

type Decision = { change: SubscriptionChange; action: 'approve' | 'reject' }

function RulesCard() {
  const qc = useQueryClient()
  const toast = useToast()
  const q = useQuery({ queryKey: ['subscription-rules'], queryFn: async () => (await api.get<{ data: SubscriptionRules }>('/admin/subscription-rules')).data.data })
  const [draft, setDraft] = useState<SubscriptionRules | null>(null)
  const save = useMutation({
    mutationFn: async (rules: SubscriptionRules) => { await ensureCsrf(); return (await api.put<{ data: SubscriptionRules }>('/admin/subscription-rules', rules)).data.data },
    onSuccess: (rules) => { qc.setQueryData(['subscription-rules'], rules); setDraft(null); toast.success('Rules saved') },
    onError: (e) => toast.error(toApiError(e).message),
  })
  if (q.isPending) return <Card title="Rules for agencies"><Spinner /></Card>
  if (q.isError) return <Alert>{toApiError(q.error).message}</Alert>
  const r = draft ?? q.data
  const set = (patch: Partial<SubscriptionRules>) => setDraft({ ...r, ...patch })
  return (
    <Card title="Rules for agencies">
      <form aria-label="Subscription rules" className="space-y-4" onSubmit={(e) => { e.preventDefault(); save.mutate(r) }}>
        {(['upgrade_mode', 'downgrade_mode', 'renewal_mode'] as const).map((k) => (
          <Field key={k} label={k === 'upgrade_mode' ? 'Upgrades' : k === 'downgrade_mode' ? 'Downgrades' : 'Renewals'}>{(p) => (
            <Select {...p} value={r[k]} onChange={(e) => set({ [k]: e.target.value } as Partial<SubscriptionRules>)}>
              {Object.entries(modeOptions[k]).map(([v, l]) => <option key={v} value={v}>{l}</option>)}
            </Select>
          )}</Field>
        ))}
        <Checkbox label="Agencies may cancel (at the end of the period)" checked={r.allow_cancel} onChange={(e) => set({ allow_cancel: e.target.checked })} />
        <div className="grid grid-cols-2 gap-3">
          <Field label="Grace period (days)" hint="After an unrenewed period">{(p) => <Input {...p} type="number" min={0} max={60} value={r.grace_days} onChange={(e) => set({ grace_days: Number(e.target.value) })} />}</Field>
          <Field label="Reminder (days before)">{(p) => <Input {...p} type="number" min={1} max={60} value={r.reminder_days} onChange={(e) => set({ reminder_days: Number(e.target.value) })} />}</Field>
        </div>
        <p className="text-xs text-slate-500">The platform takes no subscription payments. Changes that apply immediately or automatically record the plan's price; you collect it offline.</p>
        <div className="flex justify-end gap-2">
          {draft && <Button variant="secondary" onClick={() => setDraft(null)}>Discard</Button>}
          <Button type="submit" disabled={!draft} loading={save.isPending}>Save rules</Button>
        </div>
      </form>
    </Card>
  )
}

export default function SubscriptionsPage() {
  const qc = useQueryClient()
  const toast = useToast()
  const [status, setStatus] = useState('pending')
  const [page, setPage] = useState(1)
  const [decision, setDecision] = useState<Decision | null>(null)
  const [note, setNote] = useState('')
  const [cycle, setCycle] = useState('monthly')
  const [conflicts, setConflicts] = useState<PlanConflict[] | null>(null)
  const q = useQuery({ queryKey: ['subscription-changes', status, page], queryFn: () => getPage<SubscriptionChange>('/admin/subscription-changes', { status, page }), placeholderData: keepPreviousData })
  const close = () => { setDecision(null); setNote(''); setConflicts(null) }
  const decide = useMutation({
    mutationFn: (force: boolean) => {
      const d = decision!
      return send('post', `/admin/subscription-changes/${d.change.id}/${d.action}`, d.action === 'approve' ? { billing_cycle: cycle, note: note.trim() || null, force } : { note })
    },
    onSuccess: () => { toast.success(decision?.action === 'approve' ? 'Request approved' : 'Request declined'); close(); qc.invalidateQueries({ queryKey: ['subscription-changes'] }) },
    onError: (e) => {
      const err = toApiError(e)
      if (err.code === 'plan_change_blocked') setConflicts((err.details as { conflicts?: PlanConflict[] }).conflicts ?? [])
      else toast.error(err.message)
    },
  })
  const open = (change: SubscriptionChange, action: Decision['action']) => { setDecision({ change, action }); setCycle(change.billing_cycle) }

  const columns: Column<SubscriptionChange>[] = [
    { key: 'agency', header: 'Agency', render: (c) => c.agency ? <Link to={`/platform/agencies/${c.agency.uuid}`} className="font-medium text-brand-ink hover:underline">{c.agency.name}</Link> : '—' },
    { key: 'kind', header: 'Request', render: (c) => <div><p className="font-medium text-slate-900">{kindLabels[c.kind]}: {c.kind === 'renewal' ? c.to_plan.name : `${c.from_plan?.name ?? 'No plan'} → ${c.to_plan.name}`}</p><p className="text-xs text-slate-500">{c.billing_cycle} · {formatMoney(c.to_plan.price, c.to_plan.currency)}{c.note && ` · “${c.note}”`}</p></div> },
    { key: 'requested_by', header: 'Requested', render: (c) => <div className="text-sm"><p>{formatDate(c.requested_at)}</p><p className="text-xs text-slate-500">{c.requested_by?.name}</p></div> },
    { key: 'status', header: 'Status', render: (c) => <div><Badge tone={changeStatusTone[c.status]}>{c.status === 'pending' ? 'Waiting' : changeStatusLabels[c.status]}</Badge>{c.status === 'scheduled' && c.effective_at && <p className="mt-1 text-xs text-slate-500">{formatDate(c.effective_at)}</p>}</div> },
    { key: 'actions', header: '', render: (c) => c.status === 'pending' && <div className="flex justify-end gap-2"><Button size="sm" onClick={() => open(c, 'approve')}>Approve</Button><Button size="sm" variant="secondary" onClick={() => open(c, 'reject')}>Decline</Button></div> },
  ]

  return (
    <>
      <PageHeader title="Subscriptions" description="Plan changes and renewals agencies have asked for, and the rules they work under." />
      <div className="grid gap-6 2xl:grid-cols-3">
        <div className="space-y-4 2xl:col-span-2">
          <div className="w-64"><Select aria-label="Filter by status" value={status} onChange={(e) => { setStatus(e.target.value); setPage(1) }}>
            <option value="pending">Waiting for a decision</option><option value="scheduled">Scheduled</option><option value="applied">Applied</option><option value="rejected">Declined</option><option value="withdrawn">Withdrawn</option>
          </Select></div>
          {q.isError ? <Alert>{toApiError(q.error).message}</Alert> : (
            <>
              <DataTable columns={columns} rows={q.data?.data ?? []} rowKey={(c) => c.id} loading={q.isPending}
                empty={<EmptyState title={status === 'pending' ? 'Nothing waiting' : 'No requests'} description="Requests appear here when agencies ask to change or renew their plan." />} />
              {q.data && <Pagination page={q.data.meta.current_page} lastPage={q.data.meta.last_page} total={q.data.meta.total} onPage={setPage} />}
            </>
          )}
        </div>
        <div className="max-w-2xl 2xl:max-w-none"><RulesCard /></div>
      </div>

      <Modal open={decision !== null} onClose={close} title={decision?.action === 'approve' ? 'Approve request' : 'Decline request'}
        footer={<><Button variant="secondary" onClick={close}>Back</Button>
          {decision?.action === 'reject' ? <Button variant="danger" disabled={!note.trim()} loading={decide.isPending} onClick={() => decide.mutate(false)}>Decline</Button>
            : conflicts ? <Button variant="danger" loading={decide.isPending} onClick={() => decide.mutate(true)}>Approve anyway</Button>
              : <Button loading={decide.isPending} onClick={() => decide.mutate(false)}>Approve</Button>}</>}>
        {decision && (
          <div className="space-y-4 text-sm">
            <p><strong>{decision.change.agency?.name}</strong>: {kindLabels[decision.change.kind].toLowerCase()} to <strong>{decision.change.to_plan.name}</strong>.</p>
            {decision.action === 'approve' && (
              <>
                <Field label="Billing cycle">{(p) => <Select {...p} value={cycle} onChange={(e) => setCycle(e.target.value)}><option value="monthly">Monthly</option><option value="annual">Annual</option></Select>}</Field>
                <p className="text-slate-500">{decision.change.kind === 'renewal' ? 'Extends the current plan by one period from its end date.' : 'Starts a new period on the new plan now.'} Approve once payment has been arranged; the platform does not take it.</p>
              </>
            )}
            {conflicts && <Alert tone="warning" title="The agency does not fit this plan"><ConflictList conflicts={conflicts} /></Alert>}
            <Field label={decision.action === 'reject' ? 'Reason (sent to the agency)' : 'Note to the agency (optional)'} required={decision.action === 'reject'}>{(p) => <Textarea {...p} rows={2} maxLength={1000} value={note} onChange={(e) => setNote(e.target.value)} />}</Field>
          </div>
        )}
      </Modal>
    </>
  )
}
