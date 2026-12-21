import { useState } from 'react'
import { keepPreviousData, useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { useNavigate } from 'react-router'
import { Alert, Button, DataTable, EmptyState, Field, Input, Modal, PageHeader, Pagination, Select, Textarea, useToast, type Column } from '../../components/ui'
import { getPage, send, toApiError } from '../../lib/api'
import { formatDateTime } from '../../lib/format'
import type { SupportMeta, SupportTicket } from '../../lib/types'
import { useSite } from '../site/SiteProvider'
import { SupportStatusBadge } from '../support/shared'

type NewRequest = { subject: string; category: string; priority: string; message: string }

export default function SupportPage() {
  const qc = useQueryClient()
  const toast = useToast()
  const navigate = useNavigate()
  const site = useSite()
  const [status, setStatus] = useState('active')
  const [page, setPage] = useState(1)
  const [draft, setDraft] = useState<NewRequest | null>(null)
  const [errors, setErrors] = useState<Record<string, string>>({})
  const q = useQuery({ queryKey: ['agency-support', status, page], queryFn: () => getPage<SupportTicket, SupportMeta>('/agency/support-requests', { status, page }), placeholderData: keepPreviousData })
  const create = useMutation({
    mutationFn: (d: NewRequest) => send<SupportTicket>('post', '/agency/support-requests', d),
    onSuccess: (t) => { qc.invalidateQueries({ queryKey: ['agency-support'] }); toast.success(`Request ${t.reference} sent`); setDraft(null); navigate(`/admin/support/${t.reference}`) },
    onError: (e) => {
      const err = toApiError(e)
      if (Object.keys(err.fieldErrors).length) setErrors(Object.fromEntries(Object.entries(err.fieldErrors).map(([k, v]) => [k, v[0]])))
      else toast.error(err.message)
    },
  })
  const meta = q.data?.meta
  const platformTeam = site.kind === 'platform' ? `the ${site.platform.name} team` : 'the platform team'

  const columns: Column<SupportTicket>[] = [
    { key: 'subject', header: 'Request', render: (t) => <div><p className="font-medium text-slate-900">{t.subject}</p><p className="text-xs text-slate-500">{t.reference} · {t.category_label}</p></div> },
    { key: 'status', header: 'Status', render: (t) => <SupportStatusBadge ticket={t} /> },
    { key: 'opened_by', header: 'Opened by', render: (t) => t.opened_by ?? '—' },
    { key: 'activity', header: 'Last activity', render: (t) => <span className="text-sm">{formatDateTime(t.last_activity_at)}</span> },
  ]

  return (
    <>
      <PageHeader title="Support" description={`Ask ${platformTeam} for help with your account, plan, payments, domains or anything not working.`}
        actions={<Button onClick={() => { setDraft({ subject: '', category: 'technical', priority: 'normal', message: '' }); setErrors({}) }}>New request</Button>} />
      <div className="mb-4 w-52">
        <Select aria-label="Show" value={status} onChange={(e) => { setStatus(e.target.value); setPage(1) }}>
          <option value="active">Open requests</option><option value="resolved">Resolved</option><option value="closed">Closed</option><option value="all">All</option>
        </Select>
      </div>
      {q.isError ? <Alert>{toApiError(q.error).message}</Alert> : (
        <>
          <DataTable columns={columns} rows={q.data?.data ?? []} rowKey={(t) => t.reference} loading={q.isPending} onRowClick={(t) => navigate(`/admin/support/${t.reference}`)}
            empty={<EmptyState title={status === 'active' ? 'No open requests' : 'No requests'} description="Requests you send to the platform team appear here." />} />
          {q.data && q.data.meta.last_page > 1 && <Pagination page={q.data.meta.current_page} lastPage={q.data.meta.last_page} total={q.data.meta.total} onPage={setPage} />}
        </>
      )}
      <Modal open={draft !== null} onClose={() => setDraft(null)} title="New support request" size="lg"
        footer={<><Button variant="secondary" onClick={() => setDraft(null)}>Cancel</Button><Button loading={create.isPending} onClick={() => draft && create.mutate(draft)}>Send request</Button></>}>
        {draft && (
          <form aria-label="New support request" className="space-y-4" onSubmit={(e) => { e.preventDefault(); create.mutate(draft) }}>
            <Field label="Subject" required error={errors.subject}>{(p) => <Input {...p} maxLength={160} value={draft.subject} onChange={(e) => setDraft({ ...draft, subject: e.target.value })} />}</Field>
            <div className="grid grid-cols-2 gap-3">
              <Field label="Topic" required error={errors.category}>{(p) => <Select {...p} value={draft.category} onChange={(e) => setDraft({ ...draft, category: e.target.value })}>{Object.entries(meta?.categories ?? {}).map(([k, l]) => <option key={k} value={k}>{l}</option>)}</Select>}</Field>
              <Field label="Priority" error={errors.priority}>{(p) => <Select {...p} value={draft.priority} onChange={(e) => setDraft({ ...draft, priority: e.target.value })}>{Object.entries(meta?.priorities ?? {}).map(([k, l]) => <option key={k} value={k}>{l}</option>)}</Select>}</Field>
            </div>
            <Field label="What do you need help with?" required error={errors.message} hint="Do not include card numbers, passwords or customers' passport details.">{(p) => <Textarea {...p} rows={6} maxLength={10000} value={draft.message} onChange={(e) => setDraft({ ...draft, message: e.target.value })} />}</Field>
          </form>
        )}
      </Modal>
    </>
  )
}
