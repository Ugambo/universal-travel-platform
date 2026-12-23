import { useState } from 'react'
import { useForm } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { z } from '../../lib/zod'
import { keepPreviousData, useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Download, Pencil, Plus, Search, Trash2 } from 'lucide-react'
import { Alert, Badge, Button, ConfirmDialog, DataTable, EmptyState, Field, Input, Modal, PageHeader, Pagination, Select, Textarea, Checkbox, useToast, type Column } from '../../components/ui'
import { get, getPage, send, toApiError } from '../../lib/api'
import { applyServerErrors, nullifyEmpty } from '../../lib/forms'
import { downloadCsv, useListParams } from '../../lib/useListParams'
import type { Customer, SavedTraveller } from '../../lib/types'
import { formatDate } from '../../lib/format'
import { Avatar } from '../auth/ProfilePhoto'
import { useAdmin } from './context'
import { PassportDocuments } from '../account/PassportDocuments'

const iso2 = z.string().regex(/^([A-Za-z]{2})?$/, '2-letter code').optional()
const schema = z.object({
  first_name: z.string().trim().min(1, 'Required').max(100),
  last_name: z.string().trim().min(1, 'Required').max(100),
  email: z.union([z.literal(''), z.email('Invalid e-mail')]).optional(),
  phone: z.string().max(50).optional(),
  city: z.string().max(120).optional(),
  country_code: iso2,
  nationality: iso2,
  date_of_birth: z.string().optional(),
  passport_number: z.string().regex(/^[A-Za-z0-9]*$/, 'Letters and numbers only').max(30).optional(),
  passport_expiry: z.string().optional(),
  nin: z.string().trim().regex(/^(\d{11})?$/, 'A NIN is 11 digits.').optional(),
  status: z.enum(['active', 'inactive']),
  notes: z.string().max(5000).optional(),
  marketing_opt_in: z.boolean().optional(),
})
type Values = z.infer<typeof schema>

function CustomerForm({ customer, canSensitive, onDone }: { customer: Customer | null; canSensitive: boolean; onDone: () => void }) {
  const qc = useQueryClient()
  const { can } = useAdmin()
  const toast = useToast()
  const [error, setFormError] = useState<string | null>(null)
  const c = customer
  const { register, handleSubmit, setError, formState: { errors, isSubmitting } } = useForm<Values>({
    resolver: zodResolver(schema),
    defaultValues: {
      first_name: c?.first_name ?? '', last_name: c?.last_name ?? '', email: c?.email ?? '', phone: c?.phone ?? '', city: c?.city ?? '',
      country_code: c?.country_code ?? '', nationality: c?.nationality ?? '', date_of_birth: c?.date_of_birth ?? '',
      passport_number: canSensitive ? c?.passport_number ?? '' : '', passport_expiry: c?.passport_expiry ?? '', nin: canSensitive ? c?.nin ?? '' : '',
      status: c?.status ?? 'active', notes: c?.notes ?? '', marketing_opt_in: c?.marketing_opt_in ?? false,
    },
  })

  const onSubmit = handleSubmit(async (v) => {
    setFormError(null)
    const body: Record<string, unknown> = nullifyEmpty(v)
    if (!canSensitive) { delete body.passport_number; delete body.nin } // never overwrite a masked value
    try {
      await send(c ? 'put' : 'post', c ? `/agency/customers/${c.id}` : '/agency/customers', body)
      await qc.invalidateQueries({ queryKey: ['customers'] })
      const signInMoved = !!c?.has_portal_account && (v.email ?? '').trim().toLowerCase() !== (c.email ?? '').toLowerCase()
      toast.success(signInMoved ? 'Customer updated. A confirmation link was sent to the new address.' : c ? 'Customer updated' : 'Customer created')
      onDone()
    } catch (e) {
      const err = applyServerErrors(e, setError)
      if (!Object.keys(err.fieldErrors).length) setFormError(err.message)
    }
  })

  return (
    <form id="customer-form" onSubmit={onSubmit} noValidate className="grid gap-4 sm:grid-cols-2">
      {error && <div className="sm:col-span-2"><Alert>{error}</Alert></div>}
      <Field label="First name" error={errors.first_name?.message} required>{(p) => <Input {...p} {...register('first_name')} />}</Field>
      <Field label="Last name" error={errors.last_name?.message} required>{(p) => <Input {...p} {...register('last_name')} />}</Field>
      <Field label="E-mail" error={errors.email?.message} required={!!c?.has_portal_account}
        hint={c?.has_portal_account ? 'The customer signs in with this address. If you change it, they must confirm the new address from a link we e-mail them, and the old address is told about the change.' : undefined}>
        {(p) => <Input {...p} type="email" {...register('email')} />}
      </Field>
      <Field label="Phone" error={errors.phone?.message}>{(p) => <Input {...p} type="tel" {...register('phone')} />}</Field>
      <Field label="City" error={errors.city?.message}>{(p) => <Input {...p} {...register('city')} />}</Field>
      <Field label="Country (ISO)" error={errors.country_code?.message}>{(p) => <Input {...p} maxLength={2} {...register('country_code')} />}</Field>
      <Field label="Date of birth" error={errors.date_of_birth?.message}>{(p) => <Input {...p} type="date" {...register('date_of_birth')} />}</Field>
      <Field label="Nationality (ISO)" error={errors.nationality?.message}>{(p) => <Input {...p} maxLength={2} {...register('nationality')} />}</Field>
      {canSensitive && <Field label="Passport number" error={errors.passport_number?.message}>{(p) => <Input {...p} autoComplete="off" {...register('passport_number')} />}</Field>}
      {canSensitive
        ? <Field label="NIN" error={errors.nin?.message} hint="11 digits. Not checked with NIMC.">{(p) => <Input {...p} inputMode="numeric" maxLength={11} autoComplete="off" {...register('nin')} />}</Field>
        : c?.nin && <Field label="NIN">{(p) => <Input {...p} value={c.nin ?? ''} disabled />}</Field>}
      <Field label="Passport expiry" error={errors.passport_expiry?.message}>{(p) => <Input {...p} type="date" {...register('passport_expiry')} />}</Field>
      <Field label="Status" error={errors.status?.message}>{(p) => <Select {...p} {...register('status')}><option value="active">Active</option><option value="inactive">Inactive</option></Select>}</Field>
      <Field label="Internal notes" error={errors.notes?.message} className="sm:col-span-2">{(p) => <Textarea {...p} {...register('notes')} />}</Field>
      <div className="sm:col-span-2"><Checkbox label="Opted in to marketing" {...register('marketing_opt_in')} /></div>
      {c && (
        <div className="rounded-xl border border-slate-200 p-3 sm:col-span-2">
          <h3 className="mb-2 text-sm font-semibold text-slate-700">Passport documents</h3>
          <PassportDocuments customer={c} base={`/agency/customers/${c.id}/documents`} subject="customer" canView={canSensitive} canChange={canSensitive && can('customers.manage')}
            onChanged={() => qc.invalidateQueries({ queryKey: ['customers'] })} />
        </div>
      )}
      {c && <div className="sm:col-span-2"><SavedTravellers customerId={c.id} /></div>}
      <div className="flex justify-end gap-2 sm:col-span-2"><Button variant="secondary" onClick={onDone}>Cancel</Button><Button type="submit" loading={isSubmitting}>{c ? 'Save changes' : 'Create customer'}</Button></div>
    </form>
  )
}

/** Read-only: people the customer saved in their account (passports masked unless allowed). */
function SavedTravellers({ customerId }: { customerId: number }) {
  const query = useQuery({ queryKey: ['customers', customerId, 'travellers'], queryFn: () => get<SavedTraveller[]>(`/agency/customers/${customerId}/travellers`) })
  if (!query.data?.length) return null
  return (
    <div className="rounded-xl border border-slate-200 p-3">
      <h3 className="text-sm font-semibold text-slate-700">Saved travellers</h3>
      <p className="mb-2 text-xs text-slate-500">Managed by the customer in their account.</p>
      <ul className="divide-y divide-slate-100 text-sm">
        {query.data.map((t) => (
          <li key={t.id} className="flex flex-wrap justify-between gap-2 py-1.5">
            <span className="font-medium text-slate-900">{[t.title, t.first_name, t.last_name].filter(Boolean).join(' ')}{t.relationship && <span className="font-normal text-slate-500"> · {t.relationship}</span>}</span>
            <span className="text-slate-500">{[t.date_of_birth && `born ${formatDate(t.date_of_birth)}`, t.nationality, t.passport_number && `passport ${t.passport_number}`].filter(Boolean).join(' · ')}</span>
          </li>
        ))}
      </ul>
    </div>
  )
}

export default function CustomersPage() {
  const { can } = useAdmin()
  const toast = useToast()
  const qc = useQueryClient()
  const list = useListParams({ sort: '-created_at', filters: ['status'] })
  const [editing, setEditing] = useState<Customer | null | 'new'>(null)
  const [deleting, setDeleting] = useState<Customer | null>(null)
  const query = useQuery({ queryKey: ['customers', list.query], queryFn: () => getPage<Customer>('/agency/customers', list.query), placeholderData: keepPreviousData })
  const remove = useMutation({
    mutationFn: (c: Customer) => send('delete', `/agency/customers/${c.id}`),
    onSuccess: () => { toast.success('Customer deleted'); setDeleting(null); qc.invalidateQueries({ queryKey: ['customers'] }) },
    onError: (e) => toast.error(toApiError(e).message),
  })
  const canManage = can('customers.manage')

  const columns: Column<Customer>[] = [
    { key: 'last_name', header: 'Name', sortable: true, render: (c) => <div className="flex items-center gap-3"><Avatar name={c.full_name} url={c.avatar_url} /><div><p className="font-medium text-slate-900">{c.full_name}</p><p className="text-xs text-slate-500">{c.reference}</p></div></div> },
    { key: 'email', header: 'Contact', render: (c) => <div className="text-sm"><p>{c.email ?? '—'}</p><p className="text-slate-500">{c.phone}</p></div> },
    { key: 'source', header: 'Source', render: (c) => <span className="capitalize">{c.source}{c.has_portal_account && <Badge tone="blue">portal</Badge>}</span> },
    { key: 'status', header: 'Status', render: (c) => <Badge tone={c.status === 'active' ? 'green' : 'gray'}>{c.status}</Badge> },
    { key: 'created_at', header: 'Added', sortable: true, render: (c) => new Date(c.created_at).toLocaleDateString() },
    ...(canManage ? [{ key: 'actions', header: '', className: 'text-right', render: (c: Customer) => (
      <div className="flex justify-end gap-1">
        <Button size="sm" variant="ghost" aria-label={`Edit ${c.full_name}`} onClick={() => setEditing(c)} icon={<Pencil className="size-4" />} />
        <Button size="sm" variant="ghost" aria-label={`Delete ${c.full_name}`} onClick={() => setDeleting(c)} icon={<Trash2 className="size-4 text-red-600" />} />
      </div>
    ) }] : []),
  ]

  const rows = query.data?.data ?? []
  return (
    <>
      <PageHeader title="Customers" description="Your agency's customer records."
        actions={<>
          <Button variant="secondary" icon={<Download className="size-4" />} disabled={!rows.length}
            onClick={() => downloadCsv('customers.csv', ['Reference', 'First name', 'Last name', 'E-mail', 'Phone', 'Country', 'Status', 'Created'], rows.map((c) => [c.reference, c.first_name, c.last_name, c.email, c.phone, c.country_code, c.status, c.created_at]))}>Export page</Button>
          {canManage && <Button icon={<Plus className="size-4" />} onClick={() => setEditing('new')}>Add customer</Button>}
        </>} />
      <div className="mb-4 flex flex-wrap gap-3">
        <div className="relative w-full max-w-sm"><Search className="pointer-events-none absolute left-3 top-2.5 size-4 text-slate-500" /><Input aria-label="Search customers" className="pl-9" placeholder="Search name, e-mail, phone, reference" value={list.search} onChange={(e) => list.setSearch(e.target.value)} /></div>
        <Select aria-label="Filter by status" className="w-40" value={list.query.status ?? ''} onChange={(e) => list.setFilter('status', e.target.value || null)}>
          <option value="">All statuses</option><option value="active">Active</option><option value="inactive">Inactive</option>
        </Select>
      </div>
      {query.isError ? <Alert>{toApiError(query.error).message}</Alert> : (
        <>
          <DataTable columns={columns} rows={rows} rowKey={(c) => c.id} sort={list.query.sort} onSort={list.setSort} loading={query.isPending}
            empty={<EmptyState title={list.query.search ? 'No matching customers' : 'No customers yet'} description="Customers who register on your website, and those you add, appear here." />} />
          {query.data && <Pagination page={query.data.meta.current_page} lastPage={query.data.meta.last_page} total={query.data.meta.total} onPage={list.setPage} />}
        </>
      )}
      <Modal open={editing !== null} onClose={() => setEditing(null)} title={editing === 'new' ? 'Add customer' : 'Edit customer'} size="lg">
        {editing !== null && <CustomerForm customer={editing === 'new' ? null : editing} canSensitive={can('customers.view_sensitive')} onDone={() => setEditing(null)} />}
      </Modal>
      <ConfirmDialog open={!!deleting} title="Delete customer" confirmLabel="Delete" loading={remove.isPending}
        message={<>Delete <strong>{deleting?.full_name}</strong>? This cannot be undone from the dashboard.</>}
        onCancel={() => setDeleting(null)} onConfirm={() => deleting && remove.mutate(deleting)} />
    </>
  )
}
