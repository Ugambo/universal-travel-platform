import { useState } from 'react'
import { keepPreviousData, useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Link, useSearchParams } from 'react-router'
import { Alert, Badge, Button, DataTable, EmptyState, Field, Input, Modal, PageHeader, Pagination, Select, Textarea, useToast, type Column } from '../../components/ui'
import { getPage, send, toApiError } from '../../lib/api'
import { formatDateTime } from '../../lib/format'
import type { PlatformDomain } from '../../lib/types'
import { can, useSession } from '../auth/session'

export default function DomainsPage() {
  const qc = useQueryClient()
  const toast = useToast()
  const { data: session } = useSession()
  const manage = can(session, 'platform.agencies.manage')
  const [params] = useSearchParams()
  const [filters, setFilters] = useState(() => ({ search: '', type: params.get('type') ?? 'custom', status: params.get('status') ?? '', page: 1 }))
  const [removing, setRemoving] = useState<PlatformDomain | null>(null)
  const [reason, setReason] = useState('')
  const q = useQuery({
    queryKey: ['platform-domains', filters],
    queryFn: () => getPage<PlatformDomain, { base_domain: string }>('/admin/domains', { search: filters.search || undefined, type: filters.type || undefined, status: filters.status || undefined, page: filters.page }),
    placeholderData: keepPreviousData,
  })
  const refresh = () => qc.invalidateQueries({ queryKey: ['platform-domains'] })
  const check = useMutation({
    mutationFn: (d: PlatformDomain) => send<PlatformDomain>('post', `/admin/domains/${d.id}/check`),
    onSuccess: (d) => { toast.success(d.verified_at ? `${d.domain} verified` : 'The TXT record was not found yet'); refresh() },
    onError: (e) => toast.error(toApiError(e).message),
  })
  const remove = useMutation({
    mutationFn: () => send('delete', `/admin/domains/${removing!.id}`, { reason }),
    onSuccess: () => { toast.success('Domain removed; the agency was e-mailed'); setRemoving(null); setReason(''); refresh() },
    onError: (e) => toast.error(toApiError(e).message),
  })
  const set = (patch: Partial<typeof filters>) => setFilters({ ...filters, page: 1, ...patch })

  const columns: Column<PlatformDomain>[] = [
    { key: 'domain', header: 'Domain', render: (d) => <div><p className="font-medium text-slate-900">{d.domain}</p><p className="text-xs text-slate-500">{d.type === 'custom' ? 'Custom domain' : 'Platform subdomain'}{d.is_primary && ' · primary'}</p></div> },
    { key: 'agency', header: 'Agency', render: (d) => d.agency ? <Link to={`/platform/agencies/${d.agency.uuid}`} className="text-brand-ink hover:underline">{d.agency.name}</Link> : '—' },
    { key: 'status', header: 'Status', render: (d) => d.verified_at ? <Badge tone="green">Verified</Badge> : <div><Badge tone="yellow">Not verified</Badge>{d.last_check_error && <p className="mt-1 max-w-xs text-xs text-slate-500">{d.last_check_error}</p>}</div> },
    { key: 'checked', header: 'Last checked', render: (d) => <span className="text-sm">{d.last_checked_at ? formatDateTime(d.last_checked_at) : d.verified_at ? formatDateTime(d.verified_at) : '—'}</span> },
    { key: 'actions', header: '', render: (d) => manage && d.type === 'custom' && (
      <div className="flex justify-end gap-2">
        {!d.verified_at && <Button size="sm" variant="secondary" loading={check.isPending && check.variables?.id === d.id} onClick={() => check.mutate(d)}>Check DNS</Button>}
        <Button size="sm" variant="ghost" onClick={() => setRemoving(d)}>Remove</Button>
      </div>
    ) },
  ]

  return (
    <>
      <PageHeader title="Domains" description={<>Every agency address. Custom domains are verified by a DNS TXT record the agency adds; subdomains of {q.data?.meta.base_domain ?? 'the platform domain'} are verified automatically.</>} />
      <div className="mb-4 flex flex-wrap gap-3">
        <Input aria-label="Search domains" placeholder="Domain or agency" className="w-64" value={filters.search} onChange={(e) => set({ search: e.target.value })} />
        <div className="w-48"><Select aria-label="Domain type" value={filters.type} onChange={(e) => set({ type: e.target.value })}><option value="">All domains</option><option value="custom">Custom domains</option><option value="subdomain">Platform subdomains</option></Select></div>
        <div className="w-44"><Select aria-label="Verification" value={filters.status} onChange={(e) => set({ status: e.target.value })}><option value="">Any status</option><option value="unverified">Not verified</option><option value="verified">Verified</option></Select></div>
      </div>
      {q.isError ? <Alert>{toApiError(q.error).message}</Alert> : (
        <>
          <DataTable columns={columns} rows={q.data?.data ?? []} rowKey={(d) => d.id} loading={q.isPending} empty={<EmptyState title="No domains" description="Nothing matches these filters." />} />
          {q.data && <Pagination page={q.data.meta.current_page} lastPage={q.data.meta.last_page} total={q.data.meta.total} onPage={(page) => setFilters({ ...filters, page })} />}
        </>
      )}
      <Modal open={removing !== null} onClose={() => setRemoving(null)} title="Remove custom domain"
        footer={<><Button variant="secondary" onClick={() => setRemoving(null)}>Back</Button><Button variant="danger" disabled={!reason.trim()} loading={remove.isPending} onClick={() => remove.mutate()}>Remove domain</Button></>}>
        <p className="mb-4 text-sm text-slate-600"><strong>{removing?.domain}</strong> stops serving {removing?.agency?.name}’s website. Their platform subdomain keeps working. The agency is e-mailed with your reason.</p>
        <Field label="Reason" required>{(p) => <Textarea {...p} rows={3} maxLength={1000} value={reason} onChange={(e) => setReason(e.target.value)} />}</Field>
      </Modal>
    </>
  )
}
