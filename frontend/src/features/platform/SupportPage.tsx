import { useState } from 'react'
import { keepPreviousData, useQuery } from '@tanstack/react-query'
import { useNavigate, useSearchParams } from 'react-router'
import { Alert, Badge, DataTable, EmptyState, Input, PageHeader, Pagination, Select, type Column } from '../../components/ui'
import { getPage, toApiError } from '../../lib/api'
import { formatDateTime } from '../../lib/format'
import type { SupportMeta, SupportTicket } from '../../lib/types'
import { priorityTone } from '../support/labels'
import { SupportStatusBadge } from '../support/shared'

export default function SupportPage() {
  const navigate = useNavigate()
  const [params] = useSearchParams()
  // Filters can be preset by a link (e.g. from the overview): ?priority=urgent, ?assigned=none.
  const [f, setF] = useState(() => ({ status: params.get('status') ?? 'active', priority: params.get('priority') ?? '', category: params.get('category') ?? '', assigned: params.get('assigned') ?? '', search: '', page: 1 }))
  const q = useQuery({
    queryKey: ['platform-support', f],
    queryFn: () => getPage<SupportTicket, SupportMeta>('/admin/support-requests', Object.fromEntries(Object.entries(f).filter(([, v]) => v !== ''))),
    placeholderData: keepPreviousData,
  })
  const set = (patch: Partial<typeof f>) => setF({ ...f, page: 1, ...patch })
  const meta = q.data?.meta

  const columns: Column<SupportTicket>[] = [
    { key: 'subject', header: 'Request', render: (t) => <div><p className="font-medium text-slate-900">{t.subject}</p><p className="text-xs text-slate-500">{t.reference} · {t.category_label}</p></div> },
    { key: 'agency', header: 'Agency', render: (t) => t.agency?.name ?? '—' },
    { key: 'priority', header: 'Priority', render: (t) => <Badge tone={priorityTone[t.priority]}>{t.priority}</Badge> },
    { key: 'status', header: 'Status', render: (t) => <div><SupportStatusBadge ticket={t} />{t.status !== 'closed' && t.last_reply_by === 'agency' && <p className="mt-1 text-xs font-medium text-amber-700">Agency replied last</p>}</div> },
    { key: 'assigned', header: 'Assigned', render: (t) => t.assigned_to?.name ?? <span className="text-slate-400">Nobody</span> },
    { key: 'activity', header: 'Last activity', render: (t) => <span className="text-sm">{formatDateTime(t.last_activity_at)}</span> },
  ]

  return (
    <>
      <PageHeader title="Support requests" description="Questions and problems agencies have raised with the platform team. Urgent and high priority first." />
      <div className="mb-4 flex flex-wrap gap-3">
        <Input aria-label="Search requests" placeholder="Reference, subject or agency" className="w-64" value={f.search} onChange={(e) => set({ search: e.target.value })} />
        <div className="w-44"><Select aria-label="Status" value={f.status} onChange={(e) => set({ status: e.target.value })}>
          <option value="active">Needs attention</option><option value="open">Open</option><option value="in_progress">In progress</option><option value="waiting_on_agency">Waiting for the agency</option><option value="resolved">Resolved</option><option value="closed">Closed</option><option value="all">All</option>
        </Select></div>
        <div className="w-36"><Select aria-label="Priority" value={f.priority} onChange={(e) => set({ priority: e.target.value })}><option value="">Any priority</option>{Object.entries(meta?.priorities ?? {}).map(([k, l]) => <option key={k} value={k}>{l}</option>)}</Select></div>
        <div className="w-52"><Select aria-label="Topic" value={f.category} onChange={(e) => set({ category: e.target.value })}><option value="">Any topic</option>{Object.entries(meta?.categories ?? {}).map(([k, l]) => <option key={k} value={k}>{l}</option>)}</Select></div>
        <div className="w-44"><Select aria-label="Assigned to" value={f.assigned} onChange={(e) => set({ assigned: e.target.value })}><option value="">Anyone</option><option value="me">Me</option><option value="none">Nobody</option>{meta?.assignees?.map((a) => <option key={a.id} value={a.id}>{a.name}</option>)}</Select></div>
      </div>
      {q.isError ? <Alert>{toApiError(q.error).message}</Alert> : (
        <>
          <DataTable columns={columns} rows={q.data?.data ?? []} rowKey={(t) => t.reference} loading={q.isPending} onRowClick={(t) => navigate(`/platform/support/${t.reference}`)}
            empty={<EmptyState title="No requests" description={f.status === 'active' ? 'Nothing needs attention right now.' : 'Nothing matches these filters.'} />} />
          {q.data && <Pagination page={q.data.meta.current_page} lastPage={q.data.meta.last_page} total={q.data.meta.total} onPage={(page) => setF({ ...f, page })} />}
        </>
      )}
    </>
  )
}
