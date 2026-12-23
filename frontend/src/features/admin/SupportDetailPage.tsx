import { useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Link, useParams } from 'react-router'
import { ArrowLeft } from 'lucide-react'
import { Alert, Button, Card, ConfirmDialog, PageHeader, Spinner, useToast } from '../../components/ui'
import { get, send, toApiError } from '../../lib/api'
import type { SupportTicket } from '../../lib/types'
import { ReplyBox, SupportStatusBadge, SupportThread, TicketFacts } from '../support/shared'

export default function SupportDetailPage() {
  const { reference = '' } = useParams()
  const qc = useQueryClient()
  const toast = useToast()
  const [closing, setClosing] = useState(false)
  const key = ['agency-support-request', reference]
  const q = useQuery({ queryKey: key, queryFn: () => get<SupportTicket>(`/agency/support-requests/${reference}`) })
  const done = (t: SupportTicket) => { qc.setQueryData(key, t); qc.invalidateQueries({ queryKey: ['agency-support'] }) }
  const reply = useMutation({ mutationFn: (body: string) => send<SupportTicket>('post', `/agency/support-requests/${reference}/messages`, { body }), onError: (e) => toast.error(toApiError(e).message) })
  const close = useMutation({
    mutationFn: () => send<SupportTicket>('post', `/agency/support-requests/${reference}/close`),
    onSuccess: (t) => { done(t); setClosing(false); toast.success('Request closed') },
    onError: (e) => toast.error(toApiError(e).message),
  })

  if (q.isPending) return <Spinner />
  if (q.isError) return <Alert>{toApiError(q.error).message}</Alert>
  const t = q.data
  const closed = t.status === 'closed'

  return (
    <>
      <PageHeader title={t.subject} description={<SupportStatusBadge ticket={t} />}
        breadcrumbs={<Link to="/admin/support" className="inline-flex items-center gap-1 hover:text-slate-700"><ArrowLeft className="size-4" aria-hidden />Support</Link>}
        actions={!closed && <Button variant="secondary" onClick={() => setClosing(true)}>Close request</Button>} />
      <div className="grid gap-6 lg:grid-cols-3">
        <div className="space-y-6 lg:col-span-2">
          {t.status === 'resolved' && <Alert tone="success" title="Marked as resolved">Reply below if you still need help. Otherwise it closes automatically after two weeks.</Alert>}
          <SupportThread ticket={t} side="agency" />
          <Card>
            {closed ? <p className="text-sm text-slate-500">This request is closed. <Link to="/admin/support" className="text-brand-ink hover:underline">Open a new request</Link> if you need more help.</p>
              : <ReplyBox side="agency" loading={reply.isPending} onSend={(r, reset) => reply.mutate(r.body, { onSuccess: (res) => { done(res); reset(); toast.success('Reply sent') } })} />}
          </Card>
        </div>
        <Card title="Request"><TicketFacts ticket={t} /></Card>
      </div>
      <ConfirmDialog open={closing} title="Close request" confirmLabel="Close request" tone="primary" loading={close.isPending}
        message="Close this request if you no longer need help. Closed requests cannot be reopened; you can always open a new one." onCancel={() => setClosing(false)} onConfirm={() => close.mutate()} />
    </>
  )
}
