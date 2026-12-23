import { useState } from 'react'
import { useForm } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { z } from '../../lib/zod'
import { keepPreviousData, useQuery, useQueryClient } from '@tanstack/react-query'
import { useNavigate } from 'react-router'
import { Plus, Search } from 'lucide-react'
import { Alert, Badge, Button, DataTable, Field, Input, Modal, PageHeader, Pagination, Select, statusTone, useToast, type Column } from '../../components/ui'
import { getPage, send, toApiError } from '../../lib/api'
import { applyServerErrors } from '../../lib/forms'
import { useListParams } from '../../lib/useListParams'
import type { Agency } from '../../lib/types'
import { can, useSession } from '../auth/session'
import { browserTimezone, slugify, timezones, useAdminPlans } from './shared'

const statuses = [{ value: '', label: 'All' }, { value: 'active', label: 'Active' }, { value: 'pending_verification', label: 'Awaiting verification' }, { value: 'suspended', label: 'Suspended' }]

const schema = z.object({
  name: z.string().trim().min(2, 'Required').max(150),
  slug: z.string().regex(/^[a-z0-9](?:[a-z0-9-]{1,61}[a-z0-9])$/, 'Lowercase letters, numbers and hyphens (3–63)'),
  country_code: z.string().regex(/^([A-Za-z]{2})?$/, '2-letter code').optional(),
  default_currency: z.string().regex(/^[A-Za-z]{3}$/, '3-letter code'),
  timezone: z.string().refine((t) => timezones.includes(t) || t === 'UTC', 'Choose a valid timezone'),
  email: z.union([z.literal(''), z.email('Invalid e-mail')]).optional(),
  status: z.enum(['active', 'pending_verification']),
  plan_key: z.string().optional(),
  owner: z.object({ name: z.string().trim().min(1, 'Required').max(255), email: z.email('Invalid e-mail') }),
})
type Values = z.infer<typeof schema>

function CreateAgencyForm({ onDone }: { onDone: (uuid: string) => void }) {
  const plans = useAdminPlans()
  const [formError, setFormError] = useState<string | null>(null)
  const { register, handleSubmit, setError, setValue, formState: { errors, isSubmitting } } = useForm<Values>({
    resolver: zodResolver(schema), defaultValues: { timezone: browserTimezone(), status: 'active', plan_key: '' },
  })
  const nameField = register('name')
  const onSubmit = handleSubmit(async (v) => {
    setFormError(null)
    try {
      const agency = await send<Agency>('post', '/admin/agencies', {
        ...v, country_code: v.country_code ? v.country_code.toUpperCase() : null, default_currency: v.default_currency.toUpperCase(), email: v.email || null, plan_key: v.plan_key || null,
      })
      onDone(agency.uuid)
    } catch (e) { setFormError(applyServerErrors(e, setError).message) }
  })
  return (
    <form onSubmit={onSubmit} noValidate className="space-y-4">
      {formError && <Alert>{formError}</Alert>}
      <div className="grid gap-4 sm:grid-cols-2">
        <Field label="Agency name" error={errors.name?.message} required>{(p) => <Input {...p} {...nameField} onChange={(e) => { nameField.onChange(e); setValue('slug', slugify(e.target.value)) }} />}</Field>
        <Field label="Slug" error={errors.slug?.message} required>{(p) => <Input {...p} {...register('slug')} />}</Field>
        <Field label="Country (ISO)" error={errors.country_code?.message}>{(p) => <Input {...p} maxLength={2} {...register('country_code')} />}</Field>
        <Field label="Currency" error={errors.default_currency?.message} required>{(p) => <Input {...p} maxLength={3} {...register('default_currency')} />}</Field>
        <Field label="Timezone" error={errors.timezone?.message} required>{(p) => <><Input {...p} list="agency-tz" {...register('timezone')} /><datalist id="agency-tz">{timezones.map((t) => <option key={t} value={t} />)}</datalist></>}</Field>
        <Field label="Agency e-mail" error={errors.email?.message}>{(p) => <Input {...p} type="email" {...register('email')} />}</Field>
        <Field label="Initial status" error={errors.status?.message}>{(p) => <Select {...p} {...register('status')}><option value="active">Active (verified)</option><option value="pending_verification">Awaiting verification</option></Select>}</Field>
        <Field label="Plan" error={errors.plan_key?.message} hint="Defaults to the free trial.">{(p) => <Select {...p} {...register('plan_key')}><option value="">Default</option>{plans.data?.data.map((pl) => <option key={pl.key} value={pl.key}>{pl.name}</option>)}</Select>}</Field>
      </div>
      <fieldset className="grid gap-4 rounded-lg border border-slate-200 p-4 sm:grid-cols-2">
        <legend className="px-1 text-sm font-semibold">Agency owner</legend>
        <Field label="Owner name" error={errors.owner?.name?.message} required>{(p) => <Input {...p} {...register('owner.name')} />}</Field>
        <Field label="Owner e-mail" error={errors.owner?.email?.message} hint="An invitation to set a password is e-mailed." required>{(p) => <Input {...p} type="email" {...register('owner.email')} />}</Field>
      </fieldset>
      <div className="flex justify-end"><Button type="submit" loading={isSubmitting}>Create agency</Button></div>
    </form>
  )
}

export default function AgenciesPage() {
  const { data: session } = useSession()
  const navigate = useNavigate()
  const qc = useQueryClient()
  const toast = useToast()
  const [creating, setCreating] = useState(false)
  const list = useListParams({ sort: '-created_at', filters: ['status'] })
  const query = useQuery({ queryKey: ['platform-agencies', list.query], queryFn: () => getPage<Agency>('/admin/agencies', list.query), placeholderData: keepPreviousData })

  const columns: Column<Agency>[] = [
    { key: 'name', header: 'Agency', sortable: true, render: (a) => <div><p className="font-medium text-slate-900">{a.name}</p><p className="text-xs text-slate-500">{a.primary_domain ?? a.slug}</p></div> },
    { key: 'status', header: 'Status', sortable: true, render: (a) => <Badge tone={statusTone(a.status)}>{a.status.replace('_', ' ')}</Badge> },
    { key: 'country', header: 'Country', render: (a) => a.country_code ?? '—' },
    { key: 'email', header: 'E-mail', render: (a) => a.email ?? '—' },
    { key: 'created_at', header: 'Created', sortable: true, render: (a) => new Date(a.created_at).toLocaleDateString() },
  ]

  return (
    <>
      <PageHeader title="Agencies" description="All agencies on the platform."
        actions={can(session, 'platform.agencies.manage') && <Button icon={<Plus className="size-4" />} onClick={() => setCreating(true)}>New agency</Button>} />
      <div className="mb-4 flex flex-wrap items-center gap-3">
        <div className="relative w-full max-w-xs"><Search className="pointer-events-none absolute left-3 top-2.5 size-4 text-slate-500" /><Input aria-label="Search agencies" className="pl-9" placeholder="Name, slug, e-mail, RC number" value={list.search} onChange={(e) => list.setSearch(e.target.value)} /></div>
        <div role="tablist" aria-label="Filter by status" className="flex gap-1">
          {statuses.map((s) => (
            <button key={s.value} role="tab" aria-selected={(list.query.status ?? '') === s.value} onClick={() => list.setFilter('status', s.value || null)}
              className={(list.query.status ?? '') === s.value ? 'rounded-lg bg-brand-soft px-3 py-1.5 text-sm font-medium text-brand-ink' : 'rounded-lg px-3 py-1.5 text-sm text-slate-600 hover:bg-slate-100'}>{s.label}</button>
          ))}
        </div>
      </div>
      {query.isError ? <Alert>{toApiError(query.error).message}</Alert> : (
        <>
          <DataTable columns={columns} rows={query.data?.data ?? []} rowKey={(a) => a.uuid} sort={list.query.sort} onSort={list.setSort} loading={query.isPending} onRowClick={(a) => navigate(`/platform/agencies/${a.uuid}`)} />
          {query.data && <Pagination page={query.data.meta.current_page} lastPage={query.data.meta.last_page} total={query.data.meta.total} onPage={list.setPage} />}
        </>
      )}
      <Modal open={creating} onClose={() => setCreating(false)} title="New agency" size="lg">
        {creating && <CreateAgencyForm onDone={(uuid) => { setCreating(false); toast.success('Agency created; the owner has been invited'); qc.invalidateQueries({ queryKey: ['platform-agencies'] }); navigate(`/platform/agencies/${uuid}`) }} />}
      </Modal>
    </>
  )
}
