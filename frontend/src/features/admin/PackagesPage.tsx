import { useState } from 'react'
import { keepPreviousData, useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Link, useNavigate } from 'react-router'
import { Pencil, Plus, Search, Star, Trash2 } from 'lucide-react'
import { Alert, Badge, Button, ConfirmDialog, DataTable, EmptyState, Input, PageHeader, Pagination, Select, useToast, type Column } from '../../components/ui'
import { getPage, send, toApiError } from '../../lib/api'
import { formatMoney, humanize } from '../../lib/format'
import { useListParams } from '../../lib/useListParams'
import type { TourPackage } from '../../lib/types'
import { useAdmin } from './context'

export default function PackagesPage() {
  const { can } = useAdmin()
  const navigate = useNavigate()
  const qc = useQueryClient()
  const toast = useToast()
  const list = useListParams({ sort: '-updated_at', filters: ['status'] })
  const [deleting, setDeleting] = useState<TourPackage | null>(null)
  const query = useQuery({ queryKey: ['packages', list.query], queryFn: () => getPage<TourPackage>('/agency/packages', list.query), placeholderData: keepPreviousData })
  const remove = useMutation({
    mutationFn: (p: TourPackage) => send('delete', `/agency/packages/${p.id}`),
    onSuccess: () => { toast.success('Package deleted'); setDeleting(null); qc.invalidateQueries({ queryKey: ['packages'] }) },
    onError: (e) => toast.error(toApiError(e).message),
  })
  const canManage = can('packages.manage')

  const columns: Column<TourPackage>[] = [
    { key: 'title', header: 'Package', sortable: true, render: (p) => (
      <div className="flex items-center gap-3">
        {p.featured_image_url ? <img src={p.featured_image_url} alt="" className="size-10 rounded-lg object-cover" /> : <div className="size-10 rounded-lg bg-slate-100" />}
        <div><p className="font-medium text-slate-900">{p.title} {p.is_featured && <Star className="inline size-3.5 fill-amber-400 text-amber-400" aria-label="Featured" />}</p><p className="text-xs text-slate-500">{humanize(p.service_key)}{p.destination && ` · ${p.destination.name}`}</p></div>
      </div>
    ) },
    { key: 'price', header: 'Price', sortable: true, render: (p) => <span>{formatMoney(p.effective_price, p.currency)}{p.discounted_price && <span className="ml-1 text-xs text-slate-500 line-through">{formatMoney(p.price, p.currency)}</span>}</span> },
    { key: 'duration', header: 'Duration', render: (p) => `${p.duration_days}d / ${p.duration_nights}n` },
    { key: 'status', header: 'Status', render: (p) => <Badge tone={p.status === 'published' ? 'green' : p.status === 'archived' ? 'red' : 'gray'}>{p.status}</Badge> },
    { key: 'updated_at', header: 'Updated', sortable: true, render: (p) => new Date(p.updated_at).toLocaleDateString() },
    ...(canManage ? [{ key: 'actions', header: '', className: 'text-right', render: (p: TourPackage) => (
      <div className="flex justify-end gap-1" onClick={(e) => e.stopPropagation()}>
        <Button size="sm" variant="ghost" aria-label={`Edit ${p.title}`} onClick={() => navigate(`/admin/packages/${p.id}`)} icon={<Pencil className="size-4" />} />
        <Button size="sm" variant="ghost" aria-label={`Delete ${p.title}`} onClick={() => setDeleting(p)} icon={<Trash2 className="size-4 text-red-600" />} />
      </div>
    ) }] : []),
  ]

  return (
    <>
      <PageHeader title="Tour packages" description="Packages published here appear on your website. Bookings for them arrive as requests you quote."
        actions={canManage && <><Link to="/admin/package-categories" className="text-sm font-medium text-brand-ink hover:underline">Categories</Link><Button icon={<Plus className="size-4" />} onClick={() => navigate('/admin/packages/new')}>New package</Button></>} />
      <div className="mb-4 flex flex-wrap gap-3">
        <div className="relative w-full max-w-sm"><Search className="pointer-events-none absolute left-3 top-2.5 size-4 text-slate-500" /><Input aria-label="Search packages" className="pl-9" placeholder="Search" value={list.search} onChange={(e) => list.setSearch(e.target.value)} /></div>
        <Select aria-label="Filter by status" className="w-40" value={list.query.status ?? ''} onChange={(e) => list.setFilter('status', e.target.value || null)}><option value="">All</option><option value="published">Published</option><option value="draft">Draft</option><option value="archived">Archived</option></Select>
      </div>
      {query.isError ? <Alert>{toApiError(query.error).message}</Alert> : (
        <>
          <DataTable columns={columns} rows={query.data?.data ?? []} rowKey={(p) => p.id} sort={list.query.sort} onSort={list.setSort} loading={query.isPending}
            onRowClick={canManage ? (p) => navigate(`/admin/packages/${p.id}`) : undefined}
            empty={<EmptyState title="No packages yet" description="Create your first package with an itinerary and pricing." />} />
          {query.data && <Pagination page={query.data.meta.current_page} lastPage={query.data.meta.last_page} total={query.data.meta.total} onPage={list.setPage} />}
        </>
      )}
      <ConfirmDialog open={!!deleting} title="Delete package" confirmLabel="Delete" loading={remove.isPending}
        message={<>Delete <strong>{deleting?.title}</strong>? It disappears from your website. Existing bookings keep their details.</>}
        onCancel={() => setDeleting(null)} onConfirm={() => deleting && remove.mutate(deleting)} />
    </>
  )
}
