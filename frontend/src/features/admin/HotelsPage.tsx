import { keepPreviousData, useQuery } from '@tanstack/react-query'
import { useNavigate } from 'react-router'
import { Plus, Search } from 'lucide-react'
import { Alert, Badge, Button, DataTable, EmptyState, Input, PageHeader, Pagination, Select, type Column } from '../../components/ui'
import { getPage, toApiError } from '../../lib/api'
import { formatDate } from '../../lib/format'
import { useListParams } from '../../lib/useListParams'
import type { Hotel } from '../../lib/types'
import { Stars } from '../hotels/shared'
import { useAdmin } from './context'

const statusTone = { draft: 'gray', published: 'green', archived: 'yellow' } as const

export default function HotelsPage() {
  const { can } = useAdmin()
  const navigate = useNavigate()
  const list = useListParams({ sort: '-updated_at', filters: ['status'] })
  const query = useQuery({ queryKey: ['hotels', list.query], queryFn: () => getPage<Hotel>('/agency/hotels', list.query), placeholderData: keepPreviousData })
  const columns: Column<Hotel>[] = [
    { key: 'name', header: 'Hotel', sortable: true, render: (h) => <div><p className="font-medium text-slate-900">{h.name}</p><p className="text-xs text-slate-500">{h.property_type_label}</p></div> },
    { key: 'city', header: 'Location', sortable: true, render: (h) => `${h.city}, ${h.country_code}` },
    { key: 'star_rating', header: 'Stars', sortable: true, render: (h) => <Stars n={h.star_rating} className="size-3.5" /> },
    { key: 'rooms', header: 'Room types', render: (h) => h.rooms_count ?? '—' },
    { key: 'status', header: 'Status', render: (h) => <Badge tone={statusTone[h.status ?? 'draft']}>{h.status}</Badge> },
    { key: 'updated_at', header: 'Updated', sortable: true, render: (h) => formatDate(h.updated_at) },
  ]

  return (
    <>
      <PageHeader title="Hotels" description="Hotels you work with. Published hotels appear on your website; customers request stays and you confirm with the hotel."
        actions={can('services.manage') && <Button icon={<Plus className="size-4" />} onClick={() => navigate('/admin/hotels/new')}>Add hotel</Button>} />
      <div className="mb-4 flex flex-wrap gap-3">
        <div className="relative w-full max-w-sm"><Search className="pointer-events-none absolute left-3 top-2.5 size-4 text-slate-400" /><Input aria-label="Search hotels" className="pl-9" placeholder="Name or city" value={list.search} onChange={(e) => list.setSearch(e.target.value)} /></div>
        <Select aria-label="Filter by status" className="w-44" value={list.query.status ?? ''} onChange={(e) => list.setFilter('status', e.target.value || null)}>
          <option value="">All statuses</option><option value="published">Published</option><option value="draft">Draft</option><option value="archived">Archived</option>
        </Select>
      </div>
      {query.isError ? <Alert>{toApiError(query.error).message}</Alert> : (
        <>
          <DataTable columns={columns} rows={query.data?.data ?? []} rowKey={(h) => h.id} sort={list.query.sort} onSort={list.setSort} loading={query.isPending}
            onRowClick={can('services.manage') ? (h) => navigate(`/admin/hotels/${h.id}`) : undefined}
            empty={<EmptyState title="No hotels yet" description="Add the hotels you book for customers, with their room types and indicative rates." />} />
          {query.data && <Pagination page={query.data.meta.current_page} lastPage={query.data.meta.last_page} total={query.data.meta.total} onPage={list.setPage} />}
        </>
      )}
    </>
  )
}
