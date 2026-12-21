import { keepPreviousData, useQuery } from '@tanstack/react-query'
import { useNavigate } from 'react-router'
import { Plus, Search } from 'lucide-react'
import { Alert, Button, DataTable, EmptyState, Input, PageHeader, Pagination, Select, type Column } from '../../components/ui'
import { getPage, toApiError } from '../../lib/api'
import { countryName } from '../../lib/countries'
import { formatDate } from '../../lib/format'
import { useListParams } from '../../lib/useListParams'
import type { VisaApplication } from '../../lib/types'
import { VISA_ORDER } from '../visa/labels'
import { VisaStatusBadge } from '../visa/shared'

const statusLabels: Record<string, string> = {
  submitted: 'Submitted', under_review: 'Under review', documents_required: 'Documents required', processing: 'Processing',
  approved: 'Approved', rejected: 'Rejected', completed: 'Completed', cancelled: 'Cancelled',
}

export default function VisaApplicationsPage() {
  const navigate = useNavigate()
  const list = useListParams({ sort: '-updated_at', filters: ['status', 'assigned_to', 'open'] })
  const query = useQuery({ queryKey: ['visa-applications', list.query], queryFn: () => getPage<VisaApplication>('/agency/visa-applications', list.query), placeholderData: keepPreviousData })
  const columns: Column<VisaApplication>[] = [
    { key: 'reference', header: 'Reference', render: (a) => <span className="font-mono text-xs">{a.reference}</span> },
    { key: 'applicant', header: 'Applicant', render: (a) => <div><p className="font-medium text-slate-900">{a.applicant.first_name} {a.applicant.last_name}</p><p className="text-xs text-slate-500">{a.applicant.email}</p></div> },
    { key: 'service', header: 'Visa', render: (a) => <div><p className="text-slate-900">{a.service.name}</p><p className="text-xs text-slate-500">{countryName(a.destination_country)} · {a.visa_category_label}</p></div> },
    { key: 'travel_date', header: 'Travel', sortable: true, render: (a) => (a.travel_date ? formatDate(a.travel_date) : '—') },
    { key: 'documents', header: 'Docs', render: (a) => a.documents_count ?? 0 },
    { key: 'assignee', header: 'Assigned', render: (a) => a.assignee?.name ?? <span className="text-slate-500">—</span> },
    { key: 'status', header: 'Status', sortable: true, render: (a) => <VisaStatusBadge status={a.status} label={a.status_label} /> },
    { key: 'updated_at', header: 'Updated', sortable: true, render: (a) => formatDate(a.updated_at) },
  ]

  return (
    <>
      <PageHeader title="Visa applications" description="Review applications and documents, lodge them with the authority, and record the authority's decision."
        actions={<Button icon={<Plus className="size-4" />} onClick={() => navigate('/admin/visa/applications/new')}>New application</Button>} />
      <div className="mb-4 flex flex-wrap gap-3">
        <div className="relative w-full max-w-sm"><Search className="pointer-events-none absolute left-3 top-2.5 size-4 text-slate-500" /><Input aria-label="Search visa applications" className="pl-9" placeholder="Reference, name or e-mail" value={list.search} onChange={(e) => list.setSearch(e.target.value)} /></div>
        <Select aria-label="Filter by status" className="w-52" value={list.query.status ?? (list.query.open === '1' ? 'open' : '')}
          onChange={(e) => { const v = e.target.value; list.setFilters({ open: v === 'open' ? '1' : null, status: v && v !== 'open' ? v : null }) }}>
          <option value="">All statuses</option><option value="open">All open</option>
          {VISA_ORDER.map((s) => <option key={s} value={s}>{statusLabels[s]}</option>)}
        </Select>
        <Select aria-label="Filter by assignee" className="w-44" value={list.query.assigned_to ?? ''} onChange={(e) => list.setFilter('assigned_to', e.target.value || null)}>
          <option value="">Anyone</option><option value="me">Assigned to me</option><option value="none">Unassigned</option>
        </Select>
      </div>
      {query.isError ? <Alert>{toApiError(query.error).message}</Alert> : (
        <>
          <DataTable columns={columns} rows={query.data?.data ?? []} rowKey={(a) => a.reference} sort={list.query.sort} onSort={list.setSort} loading={query.isPending}
            onRowClick={(a) => navigate(`/admin/visa/applications/${a.reference}`)}
            empty={<EmptyState title="No visa applications" description="Applications customers submit from your website appear here." />} />
          {query.data && <Pagination page={query.data.meta.current_page} lastPage={query.data.meta.last_page} total={query.data.meta.total} onPage={list.setPage} />}
        </>
      )}
    </>
  )
}
