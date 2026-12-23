import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Link, useParams } from 'react-router'
import { ArrowLeft } from 'lucide-react'
import { Alert, Card, Field, PageHeader, Select, Spinner, useToast } from '../../components/ui'
import { api, send, toApiError } from '../../lib/api'
import type { SupportMeta, SupportTicket } from '../../lib/types'
import { ReplyBox, SupportStatusBadge, SupportThread, TicketFacts } from '../support/shared'

export default function SupportDetailPage() {
  const { reference = '' } = useParams()
  const qc = useQueryClient()
  const toast = useToast()
  const key = ['platform-support-request', reference]
  const q = useQuery({ queryKey: key, queryFn: async () => (await api.get<{ data: SupportTicket; meta: SupportMeta }>(`/admin/support-requests/${reference}`)).data })
  const done = (t: SupportTicket) => {
    qc.setQueryData(key, { data: t, meta: q.data!.meta })
    qc.invalidateQueries({ queryKey: ['platform-support'] })
  }
  const reply = useMutation({
    mutationFn: (body: { body: string; internal: boolean; status: string }) => send<SupportTicket>('post', `/admin/support-requests/${reference}/messages`, body.internal ? { body: body.body, internal: true } : body),
    onError: (e) => toast.error(toApiError(e).message),
  })
  const update = useMutation({
    mutationFn: (body: Record<string, unknown>) => send<SupportTicket>('patch', `/admin/support-requests/${reference}`, body),
    onSuccess: (t) => { done(t); toast.success('Saved') },
    onError: (e) => toast.error(toApiError(e).message),
  })

  if (q.isPending) return <Spinner />
  if (q.isError) return <Alert>{toApiError(q.error).message}</Alert>
  const { data: t, meta } = q.data
  const closed = t.status === 'closed'

  return (
    <>
      <PageHeader title={t.subject} description={<span className="flex items-center gap-2"><SupportStatusBadge ticket={t} /> {t.agency?.name}</span>}
        breadcrumbs={<Link to="/platform/support" className="inline-flex items-center gap-1 hover:text-slate-700"><ArrowLeft className="size-4" aria-hidden />Support requests</Link>} />
      <div className="grid gap-6 lg:grid-cols-3">
        <div className="space-y-6 lg:col-span-2">
          <SupportThread ticket={t} side="platform" />
          <Card>
            {closed ? <p className="text-sm text-slate-500">This request is closed. The agency can open a new one.</p> : (
              <ReplyBox side="platform" loading={reply.isPending} onSend={(r, reset) => reply.mutate(r, { onSuccess: (res) => { done(res); reset(); toast.success(r.internal ? 'Note added' : 'Reply sent to the agency') } })} />
            )}
          </Card>
        </div>
        <div className="space-y-6">
          <Card title="Request">
            <TicketFacts ticket={t} extra={t.agency && <div className="flex justify-between gap-2"><dt className="text-slate-500">Agency</dt><dd><Link className="text-brand-ink hover:underline" to={`/platform/agencies/${t.agency.uuid}`}>{t.agency.name}</Link></dd></div>} />
          </Card>
          <Card title="Handling">
            <div className="space-y-4">
              <Field label="Assigned to">{(p) => <Select {...p} value={t.assigned_to?.id ?? ''} disabled={update.isPending} onChange={(e) => update.mutate({ assigned_to: e.target.value ? Number(e.target.value) : null })}>
                <option value="">Nobody</option>{meta.assignees?.map((a) => <option key={a.id} value={a.id}>{a.name}</option>)}</Select>}</Field>
              <Field label="Priority">{(p) => <Select {...p} value={t.priority} disabled={update.isPending} onChange={(e) => update.mutate({ priority: e.target.value })}>
                {Object.entries(meta.priorities).map(([k, l]) => <option key={k} value={k}>{l}</option>)}</Select>}</Field>
              <Field label="Status" hint={closed ? 'Closed requests stay closed.' : 'Resolved and closed requests are e-mailed to the agency.'}>{(p) => <Select {...p} value={t.status} disabled={update.isPending || closed} onChange={(e) => update.mutate({ status: e.target.value })}>
                {Object.entries(meta.statuses).map(([k, l]) => <option key={k} value={k}>{k === 'waiting_on_agency' ? 'Waiting for the agency' : l}</option>)}</Select>}</Field>
            </div>
          </Card>
        </div>
      </div>
    </>
  )
}
