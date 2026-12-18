import { keepPreviousData, useQuery } from '@tanstack/react-query'
import { Search } from 'lucide-react'
import { Alert, DataTable, Input, PageHeader, Pagination, type Column } from '../../components/ui'
import { getPage, toApiError } from '../../lib/api'
import { useListParams } from '../../lib/useListParams'
import type { AuditEntry } from '../../lib/types'

export function AuditTable({ endpoint }: { endpoint: string }) {
  const list = useListParams({ sort: '-created_at' })
  const query = useQuery({ queryKey: ['audit', endpoint, list.query], queryFn: () => getPage<AuditEntry>(endpoint, list.query), placeholderData: keepPreviousData })
  const fmt = (v: Record<string, unknown> | null) => v ? Object.entries(v).map(([k, val]) => `${k}: ${typeof val === 'object' ? JSON.stringify(val) : String(val)}`).join(' · ') : ''
  const columns: Column<AuditEntry>[] = [
    { key: 'created_at', header: 'When', sortable: true, render: (e) => <span className="whitespace-nowrap">{new Date(e.created_at).toLocaleString()}</span> },
    { key: 'action', header: 'Action', sortable: true, render: (e) => <code className="text-xs">{e.action}</code> },
    { key: 'user', header: 'By', render: (e) => e.user?.name ?? 'System' },
    { key: 'changes', header: 'Changes', render: (e) => <span className="line-clamp-2 max-w-xl text-xs text-slate-500">{fmt(e.new_values) || fmt(e.context)}</span> },
    { key: 'ip', header: 'IP', render: (e) => <span className="text-xs text-slate-500">{e.ip_address}</span> },
  ]
  return (
    <>
      <div className="relative mb-4 max-w-sm"><Search className="pointer-events-none absolute left-3 top-2.5 size-4 text-slate-400" /><Input aria-label="Search audit log" className="pl-9" placeholder="Search actions" value={list.search} onChange={(e) => list.setSearch(e.target.value)} /></div>
      {query.isError ? <Alert>{toApiError(query.error).message}</Alert> : (
        <>
          <DataTable columns={columns} rows={query.data?.data ?? []} rowKey={(e) => e.id} sort={list.query.sort} onSort={list.setSort} loading={query.isPending} />
          {query.data && <Pagination page={query.data.meta.current_page} lastPage={query.data.meta.last_page} total={query.data.meta.total} onPage={list.setPage} />}
        </>
      )}
    </>
  )
}

export default function AuditLogPage() {
  return (
    <>
      <PageHeader title="Audit log" description="Important administrative actions in your agency." />
      <AuditTable endpoint="/agency/audit-logs" />
    </>
  )
}
