import { keepPreviousData, useQuery } from '@tanstack/react-query'
import { useNavigate } from 'react-router'
import { Plus, Search } from 'lucide-react'
import { Alert, Badge, Button, DataTable, EmptyState, Input, PageHeader, Pagination, Select, type Column } from '../../components/ui'
import { getPage, toApiError } from '../../lib/api'
import { countryName } from '../../lib/countries'
import { formatDate, formatMoney } from '../../lib/format'
import { useListParams } from '../../lib/useListParams'
import type { VisaService } from '../../lib/types'
import { useAdmin } from './context'

const statusTone = { draft: 'gray', published: 'green', archived: 'yellow' } as const

export default function VisaServicesPage() {
  const { can } = useAdmin()
  const navigate = useNavigate()
  const list = useListParams({ sort: '-updated_at', filters: ['status'] })
  const query = useQuery({ queryKey: ['visa-services', list.query], queryFn: () => getPage<VisaService>('/agency/visa-services', list.query), placeholderData: keepPreviousData })
  const columns: Column<VisaService>[] = [
    { key: 'name', header: 'Service', sortable: true, render: (v) => <div><p className="font-medium text-slate-900">{v.name}</p><p className="text-xs text-slate-500">{v.visa_category_label}</p></div> },
    { key: 'country_code', header: 'Destination', sortable: true, render: (v) => countryName(v.country_code) },
    { key: 'fee', header: 'Service fee', render: (v) => (v.service_fee ? formatMoney(v.service_fee, v.currency) : 'On request') },
    { key: 'applications', header: 'Applications', render: (v) => v.applications_count ?? '—' },
    { key: 'status', header: 'Status', render: (v) => <Badge tone={statusTone[v.status ?? 'draft']}>{v.status}</Badge> },
    { key: 'updated_at', header: 'Updated', sortable: true, render: (v) => formatDate(v.updated_at) },
  ]

  return (
    <>
      <PageHeader title="Visa services" description="The visa assistance you offer, per destination and visa type. Published services appear on your website, where signed-in customers can apply."
        actions={can('services.manage') && <Button icon={<Plus className="size-4" />} onClick={() => navigate('/admin/visa/services/new')}>Add visa service</Button>} />
      <div className="mb-4 flex flex-wrap gap-3">
        <div className="relative w-full max-w-sm"><Search className="pointer-events-none absolute left-3 top-2.5 size-4 text-slate-500" /><Input aria-label="Search visa services" className="pl-9" placeholder="Name" value={list.search} onChange={(e) => list.setSearch(e.target.value)} /></div>
        <Select aria-label="Filter by status" className="w-44" value={list.query.status ?? ''} onChange={(e) => list.setFilter('status', e.target.value || null)}>
          <option value="">All statuses</option><option value="published">Published</option><option value="draft">Draft</option><option value="archived">Archived</option>
        </Select>
      </div>
      {query.isError ? <Alert>{toApiError(query.error).message}</Alert> : (
        <>
          <DataTable columns={columns} rows={query.data?.data ?? []} rowKey={(v) => v.id} sort={list.query.sort} onSort={list.setSort} loading={query.isPending}
            onRowClick={can('services.manage') ? (v) => navigate(`/admin/visa/services/${v.id}`) : undefined}
            empty={<EmptyState title="No visa services yet" description="Add the visas you help with: destination, type, requirements, processing information and fees." />} />
          {query.data && <Pagination page={query.data.meta.current_page} lastPage={query.data.meta.last_page} total={query.data.meta.total} onPage={list.setPage} />}
        </>
      )}
    </>
  )
}
