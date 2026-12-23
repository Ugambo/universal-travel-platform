import { useState } from 'react'
import { useFieldArray, useForm } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { z } from '../../lib/zod'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { Link, useNavigate, useParams } from 'react-router'
import { ArrowDown, ArrowLeft, ArrowUp, ExternalLink, Plus, Trash2 } from 'lucide-react'
import { Alert, Button, Card, Checkbox, ConfirmDialog, Field, FullPageMessage, Input, PageHeader, Select, Spinner, Textarea, useToast } from '../../components/ui'
import { get, send, toApiError } from '../../lib/api'
import { applyServerErrors } from '../../lib/forms'
import type { InsuranceOptions, InsurancePlan } from '../../lib/types'
import { InsuranceDisclaimer } from '../insurance/shared'
import { useAdmin } from './context'

const optInt = (max: number) => z.union([z.literal(''), z.string().regex(/^\d+$/, 'Whole number').refine((s) => Number(s) <= max, `At most ${max}`)])
const schema = z.object({
  name: z.string().trim().min(1, 'Required').max(200),
  slug: z.string().regex(/^([a-z0-9]+(-[a-z0-9]+)*)?$/, 'Lowercase letters, numbers and hyphens').max(150),
  insurer_name: z.string().trim().min(1, 'Name the insurer that underwrites the plan').max(200),
  plan_type: z.string().min(1),
  regions: z.array(z.string()).max(10),
  summary: z.string().max(500),
  description: z.string().max(20000),
  benefits: z.array(z.object({ label: z.string().trim().min(1, 'Required').max(150), limit: z.string().trim().min(1, 'Required').max(100) })).max(30),
  excess: z.string().max(200),
  exclusions: z.string().max(10000),
  max_trip_days: optInt(366),
  min_age: optInt(120),
  max_age: optInt(120),
  price: z.union([z.literal(''), z.string().regex(/^\d{1,10}(\.\d{1,2})?$/, 'Amount with up to 2 decimals')]),
  price_basis: z.string().min(1),
  currency: z.string().regex(/^[A-Za-z]{3}$/, '3-letter code'),
  policy_wording_url: z.union([z.literal(''), z.string().max(500).regex(/^(https:\/\/|\/storage\/)/, 'Use an https:// link')]),
  is_featured: z.boolean(),
  status: z.enum(['draft', 'published', 'archived']),
}).refine((v) => v.min_age === '' || v.max_age === '' || Number(v.max_age) >= Number(v.min_age), { path: ['max_age'], message: 'Must be at least the minimum age' })
type Values = z.infer<typeof schema>
const orNull = (v: string) => (v.trim() === '' ? null : v.trim())
const intOrNull = (v: string) => (v === '' ? null : Number(v))
const str = (n: number | null | undefined) => (n === null || n === undefined ? '' : String(n))

function toValues(p: InsurancePlan | null, currency: string): Values {
  return {
    name: p?.name ?? '', slug: p?.slug ?? '', insurer_name: p?.insurer_name ?? '', plan_type: p?.plan_type ?? 'single_trip', regions: p?.regions ?? [],
    summary: p?.summary ?? '', description: p?.description ?? '',
    benefits: p?.benefits ?? [{ label: 'Emergency medical expenses', limit: '' }, { label: 'Trip cancellation', limit: '' }],
    excess: p?.excess ?? '', exclusions: p?.exclusions ?? '', max_trip_days: str(p?.max_trip_days), min_age: str(p?.min_age), max_age: str(p?.max_age),
    price: p?.price ?? '', price_basis: p?.price_basis ?? 'per_traveller', currency: p?.currency ?? currency, policy_wording_url: p?.policy_wording_url ?? '',
    is_featured: p?.is_featured ?? false, status: p?.status ?? 'draft',
  }
}

function Editor({ plan, options }: { plan: InsurancePlan | null; options: InsuranceOptions }) {
  const { agency, services } = useAdmin()
  const navigate = useNavigate()
  const qc = useQueryClient()
  const toast = useToast()
  const [formError, setFormError] = useState<string | null>(null)
  const [deleting, setDeleting] = useState(false)
  const { register, control, handleSubmit, setError, watch, formState: { errors, isSubmitting } } = useForm<Values>({ resolver: zodResolver(schema), defaultValues: toValues(plan, agency.default_currency) })
  const benefits = useFieldArray({ control, name: 'benefits', keyName: 'key' })
  const serviceEnabled = services.find((s) => s.key === 'travel_insurance')?.enabled

  const onSubmit = handleSubmit(async (v) => {
    setFormError(null)
    const body = {
      ...v, slug: v.slug || undefined, summary: orNull(v.summary), description: orNull(v.description), excess: orNull(v.excess), exclusions: orNull(v.exclusions),
      max_trip_days: intOrNull(v.max_trip_days), min_age: intOrNull(v.min_age), max_age: intOrNull(v.max_age), price: orNull(v.price),
      policy_wording_url: orNull(v.policy_wording_url), currency: v.currency.toUpperCase(),
      benefits: v.benefits.map((b) => ({ label: b.label.trim(), limit: b.limit.trim() })),
    }
    try {
      const saved = await send<InsurancePlan>(plan ? 'put' : 'post', plan ? `/agency/insurance-plans/${plan.id}` : '/agency/insurance-plans', body)
      await qc.invalidateQueries({ queryKey: ['insurance-plans'] })
      qc.setQueryData(['insurance-plan', String(saved.id)], saved)
      toast.success(plan ? 'Plan saved' : 'Plan created')
      if (!plan) navigate(`/admin/insurance/${saved.id}`, { replace: true })
    } catch (e) {
      const err = applyServerErrors(e, setError)
      setFormError(Object.keys(err.fieldErrors).length ? 'Some fields need attention.' : err.message)
    }
  })

  async function remove() {
    try {
      await send('delete', `/agency/insurance-plans/${plan!.id}`)
      await qc.invalidateQueries({ queryKey: ['insurance-plans'] })
      toast.success('Plan deleted')
      navigate('/admin/insurance')
    } catch (e) { toast.error(toApiError(e).message); setDeleting(false) }
  }

  return (
    <form onSubmit={onSubmit} noValidate className="space-y-6" aria-label="Insurance plan">
      {formError && <Alert>{formError}</Alert>}
      {watch('status') === 'published' && serviceEnabled === false && <Alert tone="warning">The travel insurance service is switched off. Enable it under Services before publishing.</Alert>}

      <Card title="Basics">
        <div className="grid gap-4 sm:grid-cols-2">
          <Field label="Plan name" error={errors.name?.message} required>{(p) => <Input {...p} placeholder="e.g. Essential Single Trip" {...register('name')} />}</Field>
          <Field label="Insurer" error={errors.insurer_name?.message} required hint="The company that underwrites the cover, as on the policy">{(p) => <Input {...p} {...register('insurer_name')} />}</Field>
          <Field label="Plan type" error={errors.plan_type?.message}>{(p) => <Select {...p} {...register('plan_type')}>{Object.entries(options.plan_types).map(([k, l]) => <option key={k} value={k}>{l}</option>)}</Select>}</Field>
          <Field label="URL slug" error={errors.slug?.message} hint="Leave empty to generate from the name">{(p) => <Input {...p} {...register('slug')} />}</Field>
          <fieldset className="sm:col-span-2">
            <legend className="text-sm font-medium text-slate-700">Area of cover</legend>
            <div className="mt-2 grid gap-2 sm:grid-cols-3">
              {Object.entries(options.regions).map(([k, l]) => <Checkbox key={k} label={l} value={k} {...register('regions')} />)}
            </div>
          </fieldset>
          <Field label="Summary" error={errors.summary?.message} hint="Shown on the plan card (max 500)" className="sm:col-span-2">{(p) => <Textarea {...p} rows={2} {...register('summary')} />}</Field>
          <Field label="Description" error={errors.description?.message} className="sm:col-span-2">{(p) => <Textarea {...p} rows={4} {...register('description')} />}</Field>
        </div>
      </Card>

      <Card title="Cover limits" actions={<Button size="sm" variant="secondary" icon={<Plus className="size-4" />} disabled={benefits.fields.length >= 30} onClick={() => benefits.append({ label: '', limit: '' })}>Add benefit</Button>}>
        <p className="mb-3 text-sm text-slate-500">Copy the limits from the insurer's policy schedule. Write them as the insurer does, e.g. “Up to £10,000,000”.</p>
        {benefits.fields.length === 0 ? <p className="text-sm text-slate-500">No benefits listed.</p> : (
          <ol className="space-y-3">
            {benefits.fields.map((f, i) => (
              <li key={f.key} className="grid gap-3 rounded-xl border border-slate-200 p-3 sm:grid-cols-[1.5fr_1fr_auto]" aria-label={`Benefit ${i + 1}`}>
                <Field label="Benefit" error={errors.benefits?.[i]?.label?.message} required>{(p) => <Input {...p} {...register(`benefits.${i}.label`)} />}</Field>
                <Field label="Limit" error={errors.benefits?.[i]?.limit?.message} required>{(p) => <Input {...p} {...register(`benefits.${i}.limit`)} />}</Field>
                <div className="flex items-end gap-1">
                  <Button variant="ghost" aria-label={`Move benefit ${i + 1} up`} disabled={i === 0} onClick={() => benefits.move(i, i - 1)} icon={<ArrowUp className="size-4" />} />
                  <Button variant="ghost" aria-label={`Move benefit ${i + 1} down`} disabled={i === benefits.fields.length - 1} onClick={() => benefits.move(i, i + 1)} icon={<ArrowDown className="size-4" />} />
                  <Button variant="ghost" aria-label={`Remove benefit ${i + 1}`} onClick={() => benefits.remove(i)} icon={<Trash2 className="size-4 text-red-600" />} />
                </div>
              </li>
            ))}
          </ol>
        )}
      </Card>

      <Card title="Conditions">
        <div className="grid gap-4 sm:grid-cols-3">
          <Field label="Longest trip (days)" error={errors.max_trip_days?.message} hint="Annual plans: longest single trip">{(p) => <Input {...p} inputMode="numeric" {...register('max_trip_days')} />}</Field>
          <Field label="Minimum age" error={errors.min_age?.message}>{(p) => <Input {...p} inputMode="numeric" {...register('min_age')} />}</Field>
          <Field label="Maximum age" error={errors.max_age?.message}>{(p) => <Input {...p} inputMode="numeric" {...register('max_age')} />}</Field>
          <Field label="Excess" error={errors.excess?.message} className="sm:col-span-3">{(p) => <Input {...p} placeholder="e.g. £100 per person per claim" {...register('excess')} />}</Field>
          <Field label="Main exclusions" error={errors.exclusions?.message} className="sm:col-span-3">{(p) => <Textarea {...p} rows={3} {...register('exclusions')} />}</Field>
          <Field label="Policy wording link" error={errors.policy_wording_url?.message} hint="The insurer's policy document (https://)" className="sm:col-span-3">{(p) => <Input {...p} type="url" {...register('policy_wording_url')} />}</Field>
        </div>
      </Card>

      <Card title="Listed price">
        <div className="grid gap-4 sm:grid-cols-3">
          <Field label="Price from" error={errors.price?.message} hint="Empty = on request">{(p) => <Input {...p} inputMode="decimal" {...register('price')} />}</Field>
          <Field label="Price basis">{(p) => <Select {...p} {...register('price_basis')}>{Object.entries(options.price_basis).map(([k, l]) => <option key={k} value={k}>{l}</option>)}</Select>}</Field>
          <Field label="Currency" error={errors.currency?.message}>{(p) => <Input {...p} maxLength={3} {...register('currency')} />}</Field>
        </div>
        <p className="mt-2 text-xs text-slate-500">Customers see this as an indicative “from” price. The insurer's quote decides the premium.</p>
      </Card>

      <Card title="Publishing">
        <div className="grid gap-4 sm:grid-cols-2">
          <Field label="Status">{(p) => <Select {...p} {...register('status')}><option value="draft">Draft (hidden)</option><option value="published">Published</option><option value="archived">Archived (hidden)</option></Select>}</Field>
          <div className="self-end pb-2"><Checkbox label="Feature first in the plan list" {...register('is_featured')} /></div>
        </div>
        <div className="mt-4"><InsuranceDisclaimer text={options.disclaimer} compact /></div>
        <p className="mt-2 text-xs text-slate-500">This statement is always shown with your plans; it cannot be removed.</p>
      </Card>

      <div className="sticky bottom-0 -mx-1 flex justify-between gap-2 border-t border-slate-200 bg-slate-50/95 px-1 py-3 backdrop-blur">
        <div>{plan && <Button variant="ghost" icon={<Trash2 className="size-4 text-red-600" />} onClick={() => setDeleting(true)}>Delete</Button>}</div>
        <div className="flex gap-2">
          <Button variant="secondary" onClick={() => navigate('/admin/insurance')}>Back</Button>
          <Button type="submit" loading={isSubmitting}>{plan ? 'Save plan' : 'Create plan'}</Button>
        </div>
      </div>
      <ConfirmDialog open={deleting} title="Delete plan" confirmLabel="Delete" message={<>Delete <strong>{plan?.name}</strong>? It disappears from your website. Existing quote requests keep the plan details they were made with.</>} onCancel={() => setDeleting(false)} onConfirm={remove} />
    </form>
  )
}

export default function InsurancePlanEditorPage() {
  const { id } = useParams()
  const isNew = id === undefined
  const query = useQuery({ queryKey: ['insurance-plan', id], queryFn: () => get<InsurancePlan>(`/agency/insurance-plans/${id}`), enabled: !isNew })
  const options = useQuery({ queryKey: ['insurance-options'], queryFn: () => get<InsuranceOptions>('/agency/insurance-options'), staleTime: Infinity })
  if ((!isNew && query.isPending) || options.isPending) return <FullPageMessage><Spinner /></FullPageMessage>
  if (!isNew && query.isError) return <Alert>{toApiError(query.error).message}</Alert>
  if (options.isError) return <Alert>{toApiError(options.error).message}</Alert>
  const plan = isNew ? null : query.data ?? null
  return (
    <>
      <PageHeader title={plan ? plan.name : 'New insurance plan'} breadcrumbs={<Link to="/admin/insurance" className="inline-flex items-center gap-1 hover:underline"><ArrowLeft className="size-4" />Insurance plans</Link>}
        actions={plan?.status === 'published' && <a href={`/insurance?plan=${plan.slug}`} target="_blank" rel="noreferrer" className="inline-flex items-center gap-1 text-sm font-medium text-brand-ink hover:underline">View on website <ExternalLink className="size-4" /></a>} />
      <Editor key={plan?.updated_at ?? 'new'} plan={plan} options={options.data} />
    </>
  )
}
