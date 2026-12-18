import { keepPreviousData, useQuery } from '@tanstack/react-query'
import { useNavigate, useSearchParams } from 'react-router'
import { Download, Search } from 'lucide-react'
import { Alert, DataTable, EmptyState, Input, PageHeader, Pagination, Select, cx, type Column } from '../../components/ui'
import { getPage, toApiError } from '../../lib/api'
import { formatDate, formatMoney } from '../../lib/format'
import { downloadCsv, useListParams } from '../../lib/useListParams'
import type { Payment, Refund } from '../../lib/types'
import { PaymentStatusBadge, RefundStatusBadge } from '../payments/shared'
import { paymentMethod, paymentStatusLabels, purposeLabels, refundStatusLabels } from '../payments/labels'

function PaymentsTab() {
  const navigate = useNavigate()
  const list = useListParams({ sort: '-created_at', filters: ['status', 'gateway', 'from', 'to'] })
  const query = useQuery({ queryKey: ['payments', list.query], queryFn: () => getPage<Payment>('/agency/payments', list.query), placeholderData: keepPreviousData })
  const rows = query.data?.data ?? []
  const columns: Column<Payment>[] = [
    { key: 'reference', header: 'Payment', render: (p) => <div><p className="font-mono text-xs text-slate-500">{p.reference}</p><p className="text-slate-900">{p.customer?.full_name ?? '—'}</p></div> },
    { key: 'booking', header: 'Booking', render: (p) => <span className="font-mono text-xs">{p.booking_reference}</span> },
    { key: 'method', header: 'Method', render: (p) => <div><p>{paymentMethod(p)}</p><p className="text-xs text-slate-500">{purposeLabels[p.purpose]}{p.mode === 'test' && ' · test mode'}</p></div> },
    { key: 'amount', header: 'Amount', sortable: true, className: 'text-right', render: (p) => <span className="tabular-nums">{formatMoney(p.amount, p.currency)}</span> },
    { key: 'status', header: 'Status', render: (p) => <PaymentStatusBadge status={p.status} /> },
    { key: 'created_at', header: 'Date', sortable: true, render: (p) => formatDate(p.paid_at ?? p.created_at) },
  ]
  return (
    <>
      <div className="mb-4 flex flex-wrap items-end gap-3">
        <div className="relative w-full max-w-xs"><Search className="pointer-events-none absolute left-3 top-2.5 size-4 text-slate-400" /><Input aria-label="Search payments" className="pl-9" placeholder="Reference, receipt, bank ref." value={list.search} onChange={(e) => list.setSearch(e.target.value)} /></div>
        <Select aria-label="Filter by status" className="w-44" value={list.query.status ?? ''} onChange={(e) => list.setFilter('status', e.target.value || null)}>
          <option value="">All statuses</option>{Object.entries(paymentStatusLabels).map(([k, v]) => <option key={k} value={k}>{v}</option>)}
        </Select>
        <Select aria-label="Filter by method" className="w-48" value={list.query.gateway ?? ''} onChange={(e) => list.setFilter('gateway', e.target.value || null)}>
          <option value="">All methods</option><option value="paystack">Paystack</option><option value="flutterwave">Flutterwave</option><option value="stripe">Stripe</option><option value="manual">Recorded by the agency</option>
        </Select>
        <label className="text-xs text-slate-500">From<Input type="date" className="w-40" value={list.query.from ?? ''} onChange={(e) => list.setFilter('from', e.target.value || null)} /></label>
        <label className="text-xs text-slate-500">To<Input type="date" className="w-40" value={list.query.to ?? ''} onChange={(e) => list.setFilter('to', e.target.value || null)} /></label>
        <button type="button" disabled={!rows.length} className="ml-auto inline-flex items-center gap-1 text-sm text-slate-600 hover:underline disabled:opacity-50"
          onClick={() => downloadCsv('payments.csv', ['Reference', 'Booking', 'Customer', 'Method', 'Purpose', 'Mode', 'Currency', 'Amount', 'Refunded', 'Status', 'Receipt', 'Gateway transaction', 'Bank reference', 'Paid at', 'Created'],
            rows.map((p) => [p.reference, p.booking_reference, p.customer?.full_name, p.gateway === 'manual' ? p.method : p.gateway, p.purpose, p.mode, p.currency, p.amount, p.refunded_amount, p.status, p.receipt_number, p.gateway_transaction_id, p.external_reference, p.paid_at, p.created_at]))}>
          <Download className="size-4" />Export page</button>
      </div>
      {query.isError ? <Alert>{toApiError(query.error).message}</Alert> : <>
        <DataTable columns={columns} rows={rows} rowKey={(p) => p.reference} sort={list.query.sort} onSort={list.setSort} loading={query.isPending}
          onRowClick={(p) => p.booking_reference && navigate(`/admin/bookings/${p.booking_reference}`)}
          empty={<EmptyState title="No payments found" description="Online payments and payments recorded by your team appear here." />} />
        {query.data && <Pagination page={query.data.meta.current_page} lastPage={query.data.meta.last_page} total={query.data.meta.total} onPage={list.setPage} />}
      </>}
    </>
  )
}

function RefundsTab() {
  const navigate = useNavigate()
  const list = useListParams({ sort: '-created_at', filters: ['status'] })
  const query = useQuery({ queryKey: ['refunds', list.query], queryFn: () => getPage<Refund>('/agency/refunds', list.query), placeholderData: keepPreviousData })
  const columns: Column<Refund>[] = [
    { key: 'reference', header: 'Refund', render: (r) => <div><p className="font-mono text-xs text-slate-500">{r.reference}</p><p className="max-w-xs truncate text-slate-700">{r.reason}</p></div> },
    { key: 'booking', header: 'Booking', render: (r) => <span className="font-mono text-xs">{r.booking_reference}</span> },
    { key: 'amount', header: 'Amount', sortable: true, className: 'text-right', render: (r) => r.amount ? formatMoney(r.amount, r.currency) : '—' },
    { key: 'status', header: 'Status', render: (r) => <RefundStatusBadge status={r.status} /> },
    { key: 'via', header: 'Requested', render: (r) => (r.requested_via === 'customer' ? 'By customer' : `By ${r.requested_by ?? 'staff'}`) },
    { key: 'created_at', header: 'Date', sortable: true, render: (r) => formatDate(r.created_at) },
  ]
  return (
    <>
      <div className="mb-4 flex flex-wrap gap-3">
        <Select aria-label="Filter refunds by status" className="w-44" value={list.query.status ?? ''} onChange={(e) => list.setFilter('status', e.target.value || null)}>
          <option value="">All statuses</option>{Object.entries(refundStatusLabels).map(([k, v]) => <option key={k} value={k}>{v}</option>)}
        </Select>
      </div>
      {query.isError ? <Alert>{toApiError(query.error).message}</Alert> : <>
        <DataTable columns={columns} rows={query.data?.data ?? []} rowKey={(r) => r.id} sort={list.query.sort} onSort={list.setSort} loading={query.isPending}
          onRowClick={(r) => r.booking_reference && navigate(`/admin/bookings/${r.booking_reference}`)}
          empty={<EmptyState title="No refunds" description="Refund requests from customers and refunds issued by your team appear here." />} />
        {query.data && <Pagination page={query.data.meta.current_page} lastPage={query.data.meta.last_page} total={query.data.meta.total} onPage={list.setPage} />}
      </>}
    </>
  )
}

export default function PaymentsPage() {
  const [params, setParams] = useSearchParams()
  const tab = params.get('tab') === 'refunds' ? 'refunds' : 'payments'
  return (
    <>
      <PageHeader title="Payments" description="Every payment attempt and refund, with its verified status. Open a row to act on it from the booking." />
      <div role="tablist" className="mb-4 flex gap-1 border-b border-slate-200">
        {(['payments', 'refunds'] as const).map((t) => (
          <button key={t} role="tab" aria-selected={tab === t} type="button" onClick={() => setParams(t === 'refunds' ? { tab: t } : {})}
            className={cx('-mb-px border-b-2 px-4 py-2 text-sm font-medium', tab === t ? 'border-brand text-slate-900' : 'border-transparent text-slate-500 hover:text-slate-800')}>
            {t === 'payments' ? 'Payments' : 'Refunds'}
          </button>
        ))}
      </div>
      {tab === 'payments' ? <PaymentsTab /> : <RefundsTab />}
    </>
  )
}
