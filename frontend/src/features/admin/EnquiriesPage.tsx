import { useState } from 'react'
import { keepPreviousData, useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Search } from 'lucide-react'
import { Alert, Badge, Button, DataTable, EmptyState, Field, Input, Modal, PageHeader, Pagination, Select, Textarea, statusTone, useToast, type Column } from '../../components/ui'
import { get, getPage, send, toApiError } from '../../lib/api'
import { useListParams } from '../../lib/useListParams'
import type { StaffMember } from '../../lib/types'
import { useAdmin } from './context'

interface Enquiry {
  id: number; reference: string; name: string; email: string; phone: string | null; service_key: string | null; subject: string | null; message: string
  travel_date: string | null; travellers: number | null; status: 'new' | 'in_progress' | 'closed'; assignee: { id: number; name: string } | null; internal_notes: string | null; created_at: string
}
const statusLabel = { new: 'New', in_progress: 'In progress', closed: 'Closed' }

function EnquiryDetail({ enquiry, onClose }: { enquiry: Enquiry; onClose: () => void }) {
  const { can, services } = useAdmin()
  const qc = useQueryClient()
  const toast = useToast()
  const [status, setStatus] = useState(enquiry.status)
  const [assignee, setAssignee] = useState(enquiry.assignee?.id ? String(enquiry.assignee.id) : '')
  const [notes, setNotes] = useState(enquiry.internal_notes ?? '')
  const staff = useQuery({ queryKey: ['staff'], queryFn: () => get<StaffMember[]>('/agency/staff'), enabled: can('staff.view') || can('staff.manage') })
  const canEdit = can('customers.manage') || can('bookings.update')
  const save = useMutation({
    mutationFn: () => send('put', `/agency/enquiries/${enquiry.id}`, { status, assigned_to: assignee ? Number(assignee) : null, internal_notes: notes || null }),
    onSuccess: () => { toast.success('Enquiry updated'); qc.invalidateQueries({ queryKey: ['enquiries'] }); onClose() },
    onError: (e) => toast.error(toApiError(e).message),
  })
  const service = services.find((s) => s.key === enquiry.service_key)

  return (
    <div className="space-y-5">
      <dl className="grid grid-cols-2 gap-4 text-sm">
        <div><dt className="text-slate-500">From</dt><dd className="font-medium">{enquiry.name}</dd></div>
        <div><dt className="text-slate-500">Reference</dt><dd className="font-mono">{enquiry.reference}</dd></div>
        <div><dt className="text-slate-500">E-mail</dt><dd><a className="text-brand-ink hover:underline" href={`mailto:${enquiry.email}`}>{enquiry.email}</a></dd></div>
        <div><dt className="text-slate-500">Phone</dt><dd>{enquiry.phone ?? '—'}</dd></div>
        <div><dt className="text-slate-500">Service</dt><dd>{service?.name ?? enquiry.service_key ?? 'General'}</dd></div>
        <div><dt className="text-slate-500">Travel date / travellers</dt><dd>{enquiry.travel_date ?? '—'} · {enquiry.travellers ?? '—'}</dd></div>
      </dl>
      <div><p className="text-sm text-slate-500">{enquiry.subject}</p><p className="mt-1 whitespace-pre-line rounded-lg bg-slate-50 p-3 text-sm">{enquiry.message}</p></div>
      {canEdit && (
        <div className="grid gap-4 sm:grid-cols-2">
          <Field label="Status">{(p) => <Select {...p} value={status} onChange={(e) => setStatus(e.target.value as Enquiry['status'])}>{Object.entries(statusLabel).map(([k, v]) => <option key={k} value={k}>{v}</option>)}</Select>}</Field>
          <Field label="Assigned to">{(p) => <Select {...p} value={assignee} onChange={(e) => setAssignee(e.target.value)} disabled={!staff.data}>
            <option value="">Unassigned</option>
            {staff.data?.filter((m) => m.status === 'active').map((m) => <option key={m.user.id} value={m.user.id}>{m.user.name}</option>)}
          </Select>}</Field>
          <Field label="Internal notes" className="sm:col-span-2">{(p) => <Textarea {...p} value={notes} onChange={(e) => setNotes(e.target.value)} />}</Field>
          <div className="flex justify-end gap-2 sm:col-span-2"><Button variant="secondary" onClick={onClose}>Cancel</Button><Button loading={save.isPending} onClick={() => save.mutate()}>Save</Button></div>
        </div>
      )}
    </div>
  )
}

export default function EnquiriesPage() {
  const list = useListParams({ sort: '-created_at', filters: ['status'] })
  const [open, setOpen] = useState<Enquiry | null>(null)
  const query = useQuery({ queryKey: ['enquiries', list.query], queryFn: () => getPage<Enquiry, { counts: Record<string, number> }>('/agency/enquiries', list.query), placeholderData: keepPreviousData })
  const counts = query.data?.meta.counts ?? {}

  const columns: Column<Enquiry>[] = [
    { key: 'name', header: 'From', sortable: true, render: (e) => <div><p className="font-medium text-slate-900">{e.name}</p><p className="text-xs text-slate-500">{e.email}</p></div> },
    { key: 'subject', header: 'Subject', render: (e) => <span className="line-clamp-1">{e.subject || e.message}</span> },
    { key: 'status', header: 'Status', sortable: true, render: (e) => <Badge tone={e.status === 'new' ? 'blue' : statusTone(e.status)}>{statusLabel[e.status]}</Badge> },
    { key: 'assignee', header: 'Assigned', render: (e) => e.assignee?.name ?? '—' },
    { key: 'created_at', header: 'Received', sortable: true, render: (e) => new Date(e.created_at).toLocaleString() },
  ]

  return (
    <>
      <PageHeader title="Enquiries" description="Messages sent through your website's contact and trip-planner forms." />
      <div className="mb-4 flex flex-wrap items-center gap-3">
        <div className="relative w-full max-w-sm"><Search className="pointer-events-none absolute left-3 top-2.5 size-4 text-slate-500" /><Input aria-label="Search enquiries" className="pl-9" placeholder="Search name, e-mail, reference" value={list.search} onChange={(e) => list.setSearch(e.target.value)} /></div>
        <div className="flex gap-1 rounded-lg bg-slate-100 p-1 text-sm" role="group" aria-label="Filter by status">
          {[['', 'All'], ...Object.entries(statusLabel)].map(([k, v]) => (
            <button key={k} type="button" aria-pressed={(list.query.status ?? '') === k} onClick={() => list.setFilter('status', k || null)}
              className={(list.query.status ?? '') === k ? 'rounded-md bg-surface px-3 py-1 font-medium shadow-sm' : 'px-3 py-1 text-slate-600'}>
              {v}{k && counts[k] ? ` (${counts[k]})` : ''}
            </button>
          ))}
        </div>
      </div>
      {query.isError ? <Alert>{toApiError(query.error).message}</Alert> : (
        <>
          <DataTable columns={columns} rows={query.data?.data ?? []} rowKey={(e) => e.id} sort={list.query.sort} onSort={list.setSort} loading={query.isPending} onRowClick={setOpen}
            empty={<EmptyState title="No enquiries" description="When visitors submit your website's contact form, their enquiries appear here." />} />
          {query.data && <Pagination page={query.data.meta.current_page} lastPage={query.data.meta.last_page} total={query.data.meta.total} onPage={list.setPage} />}
        </>
      )}
      <Modal open={!!open} onClose={() => setOpen(null)} title={`Enquiry ${open?.reference ?? ''}`} size="lg">
        {open && <EnquiryDetail key={open.id} enquiry={open} onClose={() => setOpen(null)} />}
      </Modal>
    </>
  )
}
