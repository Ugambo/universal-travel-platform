import { useState } from 'react'
import { useForm } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { z } from '../../lib/zod'
import { keepPreviousData, useQuery } from '@tanstack/react-query'
import { useNavigate } from 'react-router'
import { Download, Plus, Search } from 'lucide-react'
import { Alert, Button, Checkbox, DataTable, EmptyState, Field, Input, Modal, PageHeader, Pagination, Select, Textarea, type Column } from '../../components/ui'
import { getPage, send, toApiError } from '../../lib/api'
import { applyServerErrors } from '../../lib/forms'
import { formatDate, formatMoney, humanize } from '../../lib/format'
import { downloadCsv, useListParams } from '../../lib/useListParams'
import type { Booking, Customer, TourPackage } from '../../lib/types'
import { StatusBadge, travellerSummary } from '../bookings/shared'
import { useAdmin } from './context'

const schema = z.object({
  customer_id: z.string().min(1, 'Choose a customer'),
  package_id: z.string().optional(),
  service_key: z.string().optional(),
  destination_text: z.string().max(200).optional(),
  travel_date: z.string().optional(),
  return_date: z.string().optional(),
  adults: z.string().regex(/^[1-9]\d*$/, 'At least 1'),
  children: z.string().regex(/^\d+$/, 'Number'),
  infants: z.string().regex(/^\d+$/, 'Number'),
  special_requests: z.string().max(3000).optional(),
  as_draft: z.boolean(),
}).refine((v) => v.package_id || v.service_key, { path: ['service_key'], message: 'Choose a service or a package' })
type Values = z.infer<typeof schema>

function NewBookingForm({ onCreated, onCancel }: { onCreated: (b: Booking) => void; onCancel: () => void }) {
  const { services } = useAdmin()
  const [customerSearch, setCustomerSearch] = useState('')
  const [formError, setFormError] = useState<string | null>(null)
  const customers = useQuery({ queryKey: ['customers', 'picker', customerSearch], queryFn: () => getPage<Customer>('/agency/customers', { search: customerSearch || undefined, per_page: 50, sort: 'last_name' }), placeholderData: keepPreviousData })
  const packages = useQuery({ queryKey: ['packages', 'picker'], queryFn: () => getPage<TourPackage>('/agency/packages', { per_page: 100, sort: 'title' }) })
  const { register, handleSubmit, setError, watch, formState: { errors, isSubmitting } } = useForm<Values>({
    resolver: zodResolver(schema), defaultValues: { customer_id: '', package_id: '', service_key: services.find((s) => s.enabled)?.key ?? '', adults: '1', children: '0', infants: '0', as_draft: false },
  })
  const packageId = watch('package_id')

  const onSubmit = handleSubmit(async (v) => {
    setFormError(null)
    try {
      onCreated(await send<Booking>('post', '/agency/bookings', {
        customer_id: Number(v.customer_id), package_id: v.package_id ? Number(v.package_id) : null, service_key: v.package_id ? null : v.service_key,
        destination_text: v.destination_text || null, travel_date: v.travel_date || null, return_date: v.return_date || null,
        adults: Number(v.adults), children: Number(v.children), infants: Number(v.infants), special_requests: v.special_requests || null, as_draft: v.as_draft,
      }))
    } catch (e) {
      const err = applyServerErrors(e, setError)
      if (!Object.keys(err.fieldErrors).length) setFormError(err.message)
    }
  })

  return (
    <form onSubmit={onSubmit} noValidate className="grid gap-4 sm:grid-cols-2">
      {formError && <div className="sm:col-span-2"><Alert>{formError}</Alert></div>}
      <Field label="Find customer" hint="Search by name, e-mail or reference">{(p) => <Input {...p} type="search" value={customerSearch} onChange={(e) => setCustomerSearch(e.target.value)} />}</Field>
      <Field label="Customer" error={errors.customer_id?.message} required>{(p) => (
        <Select {...p} {...register('customer_id')}><option value="">Select…</option>{customers.data?.data.map((c) => <option key={c.id} value={c.id}>{c.full_name} · {c.email ?? c.reference}</option>)}</Select>
      )}</Field>
      <Field label="Package">{(p) => <Select {...p} {...register('package_id')}><option value="">No package (custom request)</option>{packages.data?.data.map((x) => <option key={x.id} value={x.id}>{x.title}</option>)}</Select>}</Field>
      {!packageId && <Field label="Service" error={errors.service_key?.message}>{(p) => <Select {...p} {...register('service_key')}>{services.filter((s) => s.allowed_by_plan).map((s) => <option key={s.key} value={s.key}>{s.name}</option>)}</Select>}</Field>}
      {!packageId && <Field label="Destination" className="sm:col-span-2">{(p) => <Input {...p} {...register('destination_text')} />}</Field>}
      <Field label="Travel date">{(p) => <Input {...p} type="date" {...register('travel_date')} />}</Field>
      <Field label="Return date" error={errors.return_date?.message}>{(p) => <Input {...p} type="date" {...register('return_date')} />}</Field>
      <div className="grid grid-cols-3 gap-3 sm:col-span-2">
        <Field label="Adults" error={errors.adults?.message}>{(p) => <Input {...p} type="number" min={1} {...register('adults')} />}</Field>
        <Field label="Children" error={errors.children?.message}>{(p) => <Input {...p} type="number" min={0} {...register('children')} />}</Field>
        <Field label="Infants" error={errors.infants?.message}>{(p) => <Input {...p} type="number" min={0} {...register('infants')} />}</Field>
      </div>
      <Field label="Requests / notes from the customer" className="sm:col-span-2">{(p) => <Textarea {...p} {...register('special_requests')} />}</Field>
      <div className="sm:col-span-2"><Checkbox label="Save as draft" description="Drafts are not yet treated as enquiries." {...register('as_draft')} /></div>
      <div className="flex justify-end gap-2 sm:col-span-2"><Button variant="secondary" onClick={onCancel}>Cancel</Button><Button type="submit" loading={isSubmitting}>Create booking</Button></div>
    </form>
  )
}

export default function BookingsPage() {
  const { can } = useAdmin()
  const navigate = useNavigate()
  const list = useListParams({ sort: '-created_at', filters: ['status', 'assigned_to', 'service_key'] })
  const [creating, setCreating] = useState(false)
  const query = useQuery({ queryKey: ['bookings', list.query], queryFn: () => getPage<Booking, { statuses: Record<string, string> }>('/agency/bookings', list.query), placeholderData: keepPreviousData })
  const statuses = query.data?.meta.statuses ?? {}

  const columns: Column<Booking>[] = [
    { key: 'reference', header: 'Booking', sortable: true, render: (b) => <div><p className="font-mono text-xs text-slate-500">{b.reference}</p><p className="font-medium text-slate-900">{b.contact_name}</p></div> },
    { key: 'service', header: 'Trip', render: (b) => <div className="text-sm"><p>{b.package_title ?? humanize(b.service_key)}</p><p className="text-slate-500">{b.destination_text} · {travellerSummary(b)}</p></div> },
    { key: 'travel_date', header: 'Travel', sortable: true, render: (b) => formatDate(b.travel_date) },
    { key: 'status', header: 'Status', render: (b) => <StatusBadge status={b.status} label={b.status_label} /> },
    { key: 'total', header: 'Total', sortable: true, className: 'text-right', render: (b) => Number(b.total) > 0 ? formatMoney(b.total, b.currency) : '—' },
    { key: 'assignee', header: 'Assigned', render: (b) => b.assignee?.name ?? <span className="text-slate-500">—</span> },
    { key: 'created_at', header: 'Received', sortable: true, render: (b) => formatDate(b.created_at) },
  ]
  const rows = query.data?.data ?? []

  return (
    <>
      <PageHeader title="Bookings" description="Booking requests from your website and bookings recorded by your team."
        actions={<>
          <Button variant="secondary" icon={<Download className="size-4" />} disabled={!rows.length}
            onClick={() => downloadCsv('bookings.csv', ['Reference', 'Contact', 'E-mail', 'Service', 'Package', 'Destination', 'Travel date', 'Adults', 'Children', 'Infants', 'Status', 'Currency', 'Total', 'Paid', 'Created'],
              rows.map((b) => [b.reference, b.contact_name, b.contact_email, b.service_key, b.package_title, b.destination_text, b.travel_date, b.adults, b.children, b.infants, b.status, b.currency, b.total, b.amount_paid, b.created_at]))}>Export page</Button>
          {can('bookings.create') && <Button icon={<Plus className="size-4" />} onClick={() => setCreating(true)}>New booking</Button>}
        </>} />
      <div className="mb-4 flex flex-wrap gap-3">
        <div className="relative w-full max-w-sm"><Search className="pointer-events-none absolute left-3 top-2.5 size-4 text-slate-500" /><Input aria-label="Search bookings" className="pl-9" placeholder="Reference, name, e-mail, destination" value={list.search} onChange={(e) => list.setSearch(e.target.value)} /></div>
        <Select aria-label="Filter by status" className="w-56" value={list.query.status ?? ''} onChange={(e) => list.setFilter('status', e.target.value || null)}>
          <option value="">All statuses</option>{Object.entries(statuses).map(([k, v]) => <option key={k} value={k}>{v}</option>)}
        </Select>
        <Select aria-label="Filter by assignee" className="w-44" value={list.query.assigned_to ?? ''} onChange={(e) => list.setFilter('assigned_to', e.target.value || null)}>
          <option value="">Anyone</option><option value="me">Assigned to me</option><option value="none">Unassigned</option>
        </Select>
      </div>
      {query.isError ? <Alert>{toApiError(query.error).message}</Alert> : (
        <>
          <DataTable columns={columns} rows={rows} rowKey={(b) => b.reference} sort={list.query.sort} onSort={list.setSort} loading={query.isPending}
            onRowClick={(b) => navigate(`/admin/bookings/${b.reference}`)}
            empty={<EmptyState title="No bookings found" description="Requests sent from your website's booking forms appear here." />} />
          {query.data && <Pagination page={query.data.meta.current_page} lastPage={query.data.meta.last_page} total={query.data.meta.total} onPage={list.setPage} />}
        </>
      )}
      <Modal open={creating} onClose={() => setCreating(false)} title="New booking" size="lg">
        {creating && <NewBookingForm onCancel={() => setCreating(false)} onCreated={(b) => navigate(`/admin/bookings/${b.reference}`)} />}
      </Modal>
    </>
  )
}
