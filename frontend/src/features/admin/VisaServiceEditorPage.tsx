import { useMemo, useState } from 'react'
import { useFieldArray, useForm } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { z } from '../../lib/zod'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { Link, useNavigate, useParams } from 'react-router'
import { ArrowDown, ArrowLeft, ArrowUp, ExternalLink, ListPlus, Plus, Trash2 } from 'lucide-react'
import { Alert, Button, Card, Checkbox, ConfirmDialog, Field, FullPageMessage, Input, PageHeader, Select, Spinner, Textarea, useToast } from '../../components/ui'
import { get, send, toApiError } from '../../lib/api'
import { countryOptions } from '../../lib/countries'
import { applyServerErrors } from '../../lib/forms'
import type { VisaOptions, VisaRequirement, VisaService } from '../../lib/types'
import { VisaDisclaimer } from '../visa/shared'
import { useAdmin } from './context'

const optMoney = z.union([z.literal(''), z.string().regex(/^\d{1,10}(\.\d{1,2})?$/, 'Amount with up to 2 decimals')])
const schema = z.object({
  name: z.string().trim().min(1, 'Required').max(200),
  slug: z.string().regex(/^([a-z0-9]+(-[a-z0-9]+)*)?$/, 'Lowercase letters, numbers and hyphens').max(150),
  country_code: z.string().regex(/^[A-Z]{2}$/, 'Choose a country'),
  visa_category: z.string().min(1, 'Required'),
  short_description: z.string().max(500),
  description: z.string().max(20000),
  requirements: z.array(z.object({ label: z.string().trim().min(1, 'Required').max(200), description: z.string().max(1000), required: z.boolean(), kind: z.enum(['passport_data_page', 'passport_photo', 'other']) })).max(30),
  passport_validity_months: z.union([z.literal(''), z.string().regex(/^(\d|1\d|2[0-4])$/, 'A number of months from 0 to 24')]),
  processing_time: z.string().max(150),
  validity: z.string().max(150),
  entry_type: z.string(),
  max_stay: z.string().max(150),
  service_fee: optMoney,
  government_fee: optMoney,
  currency: z.string().regex(/^[A-Za-z]{3}$/, '3-letter code'),
  important_notes: z.string().max(5000),
  is_featured: z.boolean(),
  status: z.enum(['draft', 'published', 'archived']),
})
type Values = z.infer<typeof schema>
const orNull = (v: string) => (v.trim() === '' ? null : v.trim())

const NEW_SERVICE_REQUIREMENTS: VisaRequirement[] = [
  { label: 'Passport data page', description: 'A clear scan of the page with your photo and personal details.', required: true, kind: 'passport_data_page' },
  { label: 'Passport photo', description: 'A recent colour photo on a plain light background, to the size the embassy asks for.', required: true, kind: 'passport_photo' },
]

function toValues(v: VisaService | null, currency: string): Values {
  return {
    name: v?.name ?? '', slug: v?.slug ?? '', country_code: v?.country_code ?? '', visa_category: v?.visa_category ?? 'tourist',
    short_description: v?.short_description ?? '', description: v?.description ?? '',
    requirements: (v?.requirements ?? NEW_SERVICE_REQUIREMENTS).map((r) => ({ label: r.label, description: r.description ?? '', required: r.required, kind: r.kind ?? 'other' })),
    passport_validity_months: v?.passport_validity_months != null ? String(v.passport_validity_months) : '',
    processing_time: v?.processing_time ?? '', validity: v?.validity ?? '', entry_type: v?.entry_type ?? '', max_stay: v?.max_stay ?? '',
    service_fee: v?.service_fee ?? '', government_fee: v?.government_fee ?? '', currency: v?.currency ?? currency, important_notes: v?.important_notes ?? '',
    is_featured: v?.is_featured ?? false, status: v?.status ?? 'draft',
  }
}

function Editor({ service, options }: { service: VisaService | null; options: VisaOptions }) {
  const { agency, services } = useAdmin()
  const navigate = useNavigate()
  const qc = useQueryClient()
  const toast = useToast()
  const countries = useMemo(() => countryOptions(), [])
  const [formError, setFormError] = useState<string | null>(null)
  const [deleting, setDeleting] = useState(false)
  const { register, control, handleSubmit, setError, watch, formState: { errors, isSubmitting } } = useForm<Values>({ resolver: zodResolver(schema), defaultValues: toValues(service, agency.default_currency) })
  const reqs = useFieldArray({ control, name: 'requirements', keyName: 'key' })
  const serviceEnabled = services.find((s) => s.key === 'visa_assistance')?.enabled
  const labels = (watch('requirements') ?? []).map((r) => r.label.trim().toLowerCase())
  const commonMissing = options.common_requirements.filter((r) => !labels.includes(r.label.toLowerCase()))

  const onSubmit = handleSubmit(async (v) => {
    setFormError(null)
    const body = {
      ...v, slug: v.slug || undefined, short_description: orNull(v.short_description), description: orNull(v.description), processing_time: orNull(v.processing_time),
      validity: orNull(v.validity), entry_type: orNull(v.entry_type), max_stay: orNull(v.max_stay), service_fee: orNull(v.service_fee), government_fee: orNull(v.government_fee),
      important_notes: orNull(v.important_notes), currency: v.currency.toUpperCase(),
      requirements: v.requirements.map((r) => ({ label: r.label.trim(), description: orNull(r.description), required: r.required, kind: r.kind })),
      passport_validity_months: v.passport_validity_months === '' ? null : Number(v.passport_validity_months),
    }
    try {
      const saved = await send<VisaService>(service ? 'put' : 'post', service ? `/agency/visa-services/${service.id}` : '/agency/visa-services', body)
      await qc.invalidateQueries({ queryKey: ['visa-services'] })
      qc.setQueryData(['visa-service', String(saved.id)], saved)
      toast.success(service ? 'Visa service saved' : 'Visa service created')
      if (!service) navigate(`/admin/visa/services/${saved.id}`, { replace: true })
    } catch (e) {
      const err = applyServerErrors(e, setError)
      setFormError(Object.keys(err.fieldErrors).length ? 'Some fields need attention.' : err.message)
    }
  })

  async function remove() {
    try {
      await send('delete', `/agency/visa-services/${service!.id}`)
      await qc.invalidateQueries({ queryKey: ['visa-services'] })
      toast.success('Visa service deleted')
      navigate('/admin/visa/services')
    } catch (e) { toast.error(toApiError(e).message); setDeleting(false) }
  }

  return (
    <form onSubmit={onSubmit} noValidate className="space-y-6" aria-label="Visa service">
      {formError && <Alert>{formError}</Alert>}
      {watch('status') === 'published' && serviceEnabled === false && <Alert tone="warning">The visa assistance service is switched off. Enable it under Services before publishing.</Alert>}

      <Card title="Basics">
        <div className="grid gap-4 sm:grid-cols-2">
          <Field label="Name" error={errors.name?.message} required className="sm:col-span-2">{(p) => <Input {...p} placeholder="e.g. UK Standard Visitor Visa" {...register('name')} />}</Field>
          <Field label="Destination country" error={errors.country_code?.message} required>{(p) => (
            <Select {...p} {...register('country_code')}><option value="">Choose…</option>{countries.map(([c, n]) => <option key={c} value={c}>{n}</option>)}</Select>
          )}</Field>
          <Field label="Visa type" error={errors.visa_category?.message} required>{(p) => (
            <Select {...p} {...register('visa_category')}>{Object.entries(options.categories).map(([k, l]) => <option key={k} value={k}>{l}</option>)}</Select>
          )}</Field>
          <Field label="URL slug" error={errors.slug?.message} hint="Leave empty to generate from the name">{(p) => <Input {...p} {...register('slug')} />}</Field>
          <Field label="Short description" error={errors.short_description?.message} hint="Shown on cards (max 500)" className="sm:col-span-2">{(p) => <Textarea {...p} rows={2} {...register('short_description')} />}</Field>
          <Field label="Full description" error={errors.description?.message} className="sm:col-span-2">{(p) => <Textarea {...p} rows={5} {...register('description')} />}</Field>
        </div>
      </Card>

      <Card title="Processing information" >
        <div className="grid gap-4 sm:grid-cols-2">
          <Field label="Processing time" error={errors.processing_time?.message} hint="As published by the authority, e.g. “Usually 15 working days”">{(p) => <Input {...p} {...register('processing_time')} />}</Field>
          <Field label="Visa validity" error={errors.validity?.message}>{(p) => <Input {...p} placeholder="e.g. Up to 6 months" {...register('validity')} />}</Field>
          <Field label="Entries">{(p) => <Select {...p} {...register('entry_type')}><option value="">Not stated</option>{Object.entries(options.entry_types).map(([k, l]) => <option key={k} value={k}>{l}</option>)}</Select>}</Field>
          <Field label="Maximum stay" error={errors.max_stay?.message}>{(p) => <Input {...p} placeholder="e.g. 30 days per visit" {...register('max_stay')} />}</Field>
          <Field label="Passport validity needed (months after return)" error={errors.passport_validity_months?.message}
            hint="Applications are refused if the passport expires sooner. Many countries ask for 6; check the authority's rule. Empty = only “not expired”.">{(p) => <Input {...p} inputMode="numeric" maxLength={2} {...register('passport_validity_months')} />}</Field>
          <Field label="Important information" error={errors.important_notes?.message} className="sm:col-span-2" hint="E.g. biometrics appointments, interview, passport submission">{(p) => <Textarea {...p} rows={3} {...register('important_notes')} />}</Field>
        </div>
      </Card>

      <Card title="Fees">
        <div className="grid gap-4 sm:grid-cols-3">
          <Field label="Your service fee" error={errors.service_fee?.message} hint="Empty = on request">{(p) => <Input {...p} inputMode="decimal" {...register('service_fee')} />}</Field>
          <Field label="Government / embassy fee" error={errors.government_fee?.message} hint="Indicative; shown as set by the authority">{(p) => <Input {...p} inputMode="decimal" {...register('government_fee')} />}</Field>
          <Field label="Currency" error={errors.currency?.message}>{(p) => <Input {...p} maxLength={3} {...register('currency')} />}</Field>
        </div>
      </Card>

      <Card title="Document requirements" actions={
        <div className="flex flex-wrap gap-2">
          {commonMissing.length > 0 && <Button size="sm" variant="secondary" icon={<ListPlus className="size-4" />} disabled={reqs.fields.length + commonMissing.length > 30}
            onClick={() => reqs.append(commonMissing.map((r) => ({ ...r, description: r.description ?? '' })))}>Add common documents</Button>}
          <Button size="sm" variant="secondary" icon={<Plus className="size-4" />} disabled={reqs.fields.length >= 30} onClick={() => reqs.append({ label: '', description: '', required: true, kind: 'other' })}>Add requirement</Button>
        </div>
      }>
        <p className="mb-3 text-sm text-slate-500">Applicants see this list with an upload button for each. Mark the passport data page and passport photo with their type: customers who keep them on their profile can then add them in one click. “Add common documents” adds a starting list; edit it to the authority's current requirements.</p>
        {reqs.fields.length === 0 ? <p className="text-sm text-slate-500">List the documents applicants must upload.</p> : (
          <ol className="space-y-3">
            {reqs.fields.map((f, i) => (
              <li key={f.key} className="grid gap-3 rounded-xl border border-slate-200 p-3 sm:grid-cols-[1fr_1.5fr_12.5rem_auto_auto]" aria-label={`Requirement ${i + 1}`}>
                <Field label="Document" error={errors.requirements?.[i]?.label?.message} required>{(p) => <Input {...p} {...register(`requirements.${i}.label`)} />}</Field>
                <Field label="Details" error={errors.requirements?.[i]?.description?.message}>{(p) => <Input {...p} {...register(`requirements.${i}.description`)} />}</Field>
                <Field label="Type">{(p) => (
                  <Select {...p} {...register(`requirements.${i}.kind`)}>{Object.entries(options.requirement_kinds).map(([k, l]) => <option key={k} value={k}>{l}</option>)}</Select>
                )}</Field>
                <div className="self-end pb-2"><Checkbox label="Required" {...register(`requirements.${i}.required`)} /></div>
                <div className="flex items-end gap-1">
                  <Button variant="ghost" aria-label={`Move requirement ${i + 1} up`} disabled={i === 0} onClick={() => reqs.move(i, i - 1)} icon={<ArrowUp className="size-4" />} />
                  <Button variant="ghost" aria-label={`Move requirement ${i + 1} down`} disabled={i === reqs.fields.length - 1} onClick={() => reqs.move(i, i + 1)} icon={<ArrowDown className="size-4" />} />
                  <Button variant="ghost" aria-label={`Remove requirement ${i + 1}`} onClick={() => reqs.remove(i)} icon={<Trash2 className="size-4 text-red-600" />} />
                </div>
              </li>
            ))}
          </ol>
        )}
      </Card>

      <Card title="Publishing">
        <div className="grid gap-4 sm:grid-cols-2">
          <Field label="Status">{(p) => <Select {...p} {...register('status')}><option value="draft">Draft (hidden)</option><option value="published">Published</option><option value="archived">Archived (no new applications)</option></Select>}</Field>
          <div className="self-end pb-2"><Checkbox label="Feature first in the visa list" {...register('is_featured')} /></div>
        </div>
        <div className="mt-4"><VisaDisclaimer text={options.disclaimer} compact /></div>
        <p className="mt-2 text-xs text-slate-500">This statement is always shown with the service; it cannot be removed.</p>
      </Card>

      <div className="sticky bottom-0 -mx-1 flex justify-between gap-2 border-t border-slate-200 bg-slate-50/95 px-1 py-3 backdrop-blur">
        <div>{service && <Button variant="ghost" icon={<Trash2 className="size-4 text-red-600" />} onClick={() => setDeleting(true)}>Delete</Button>}</div>
        <div className="flex gap-2">
          <Button variant="secondary" onClick={() => navigate('/admin/visa/services')}>Back</Button>
          <Button type="submit" loading={isSubmitting}>{service ? 'Save visa service' : 'Create visa service'}</Button>
        </div>
      </div>
      <ConfirmDialog open={deleting} title="Delete visa service" confirmLabel="Delete" message={<>Delete <strong>{service?.name}</strong>? It disappears from your website. Existing applications keep the details they were made with.</>} onCancel={() => setDeleting(false)} onConfirm={remove} />
    </form>
  )
}

export default function VisaServiceEditorPage() {
  const { id } = useParams()
  const isNew = id === undefined
  const query = useQuery({ queryKey: ['visa-service', id], queryFn: () => get<VisaService>(`/agency/visa-services/${id}`), enabled: !isNew })
  const options = useQuery({ queryKey: ['visa-options'], queryFn: () => get<VisaOptions>('/agency/visa-options'), staleTime: Infinity })
  if ((!isNew && query.isPending) || options.isPending) return <FullPageMessage><Spinner /></FullPageMessage>
  if (!isNew && query.isError) return <Alert>{toApiError(query.error).message}</Alert>
  if (options.isError) return <Alert>{toApiError(options.error).message}</Alert>
  const service = isNew ? null : query.data ?? null
  return (
    <>
      <PageHeader title={service ? service.name : 'New visa service'} breadcrumbs={<Link to="/admin/visa/services" className="inline-flex items-center gap-1 hover:underline"><ArrowLeft className="size-4" />Visa services</Link>}
        actions={service?.status === 'published' && <a href={`/visa/${service.slug}`} target="_blank" rel="noreferrer" className="inline-flex items-center gap-1 text-sm font-medium text-brand-ink hover:underline">View on website <ExternalLink className="size-4" /></a>} />
      <Editor key={service?.updated_at ?? 'new'} service={service} options={options.data} />
    </>
  )
}
