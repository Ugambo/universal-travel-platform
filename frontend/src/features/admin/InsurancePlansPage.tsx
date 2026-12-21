import { keepPreviousData, useQuery } from '@tanstack/react-query'
import { useNavigate } from 'react-router'
import { Plus, Search } from 'lucide-react'
import { Alert, Badge, Button, DataTable, EmptyState, Input, PageHeader, Pagination, Select, type Column } from '../../components/ui'
import { getPage, toApiError } from '../../lib/api'
import { formatDate } from '../../lib/format'
import { useListParams } from '../../lib/useListParams'
import type { InsurancePlan } from '../../lib/types'
import { PlanPrice } from '../insurance/shared'
import { useAdmin } from './context'

const statusTone = { draft: 'gray', published: 'green', archived: 'yellow' } as const

export default function InsurancePlansPage() {
  const { can } = useAdmin()
  const navigate = useNavigate()
  const list = useListParams({ sort: '-updated_at', filters: ['status'] })
  const query = useQuery({ queryKey: ['insurance-plans', list.query], queryFn: () => getPage<InsurancePlan>('/agency/insurance-plans', list.query), placeholderData: keepPreviousData })
  const columns: Column<InsurancePlan>[] = [
    { key: 'name', header: 'Plan', sortable: true, render: (p) => <div><p className="font-medium text-slate-900">{p.name}</p><p className="text-xs text-slate-500">{p.plan_type_label}</p></div> },
    { key: 'insurer_name', header: 'Insurer', sortable: true, render: (p) => p.insurer_name },
    { key: 'price', header: 'Listed price', render: (p) => <span className="text-sm"><PlanPrice plan={p} /></span> },
    { key: 'status', header: 'Status', render: (p) => <Badge tone={statusTone[p.status ?? 'draft']}>{p.status}</Badge> },
    { key: 'updated_at', header: 'Updated', sortable: true, render: (p) => formatDate(p.updated_at) },
  ]

  return (
    <>
      <PageHeader title="Insurance plans" description="Plans from the insurers you work with. Customers request a quote; you get the insurer's price and the insurer issues the policy."
        actions={can('services.manage') && <Button icon={<Plus className="size-4" />} onClick={() => navigate('/admin/insurance/new')}>Add plan</Button>} />
      <div className="mb-4 flex flex-wrap gap-3">
        <div className="relative w-full max-w-sm"><Search className="pointer-events-none absolute left-3 top-2.5 size-4 text-slate-500" /><Input aria-label="Search plans" className="pl-9" placeholder="Plan or insurer" value={list.search} onChange={(e) => list.setSearch(e.target.value)} /></div>
        <Select aria-label="Filter by status" className="w-44" value={list.query.status ?? ''} onChange={(e) => list.setFilter('status', e.target.value || null)}>
          <option value="">All statuses</option><option value="published">Published</option><option value="draft">Draft</option><option value="archived">Archived</option>
        </Select>
      </div>
      {query.isError ? <Alert>{toApiError(query.error).message}</Alert> : (
        <>
          <DataTable columns={columns} rows={query.data?.data ?? []} rowKey={(p) => p.id} sort={list.query.sort} onSort={list.setSort} loading={query.isPending}
            onRowClick={can('services.manage') ? (p) => navigate(`/admin/insurance/${p.id}`) : undefined}
            empty={<EmptyState title="No insurance plans yet" description="Add the plans you sell, with the insurer's name, cover limits and policy wording." />} />
          {query.data && <Pagination page={query.data.meta.current_page} lastPage={query.data.meta.last_page} total={query.data.meta.total} onPage={list.setPage} />}
        </>
      )}
    </>
  )
}
