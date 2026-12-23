import { useState } from 'react'
import { Controller, useFieldArray, useForm } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { z } from '../../lib/zod'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { Link, useNavigate, useParams } from 'react-router'
import { ArrowDown, ArrowLeft, ArrowUp, ExternalLink, Plus, Trash2 } from 'lucide-react'
import { Alert, Button, Card, Checkbox, Field, FullPageMessage, Input, PageHeader, Select, Spinner, Textarea, useToast } from '../../components/ui'
import { get, send, toApiError } from '../../lib/api'
import { applyServerErrors } from '../../lib/forms'
import { packageServices, priceTypes, travelTypes } from '../../lib/format'
import type { PackageCategory, TourPackage } from '../../lib/types'
import { useAdmin } from './context'
import { fromLines, GalleryField, ImageField, toLines } from './ImageField'

const money = z.string().regex(/^\d{1,10}(\.\d{1,2})?$/, 'Amount with up to 2 decimals')
const optMoney = z.union([z.literal(''), money]).optional()
const optInt = z.union([z.literal(''), z.string().regex(/^\d+$/, 'Whole number')]).optional()

const schema = z.object({
  title: z.string().trim().min(1, 'Required').max(200),
  slug: z.string().regex(/^([a-z0-9]+(-[a-z0-9]+)*)?$/, 'Lowercase letters, numbers and hyphens').max(150).optional(),
  service_key: z.string(),
  travel_type: z.string().optional(),
  destination_id: z.string().optional(),
  category_id: z.string().optional(),
  short_description: z.string().max(500).optional(),
  description: z.string().max(50000).optional(),
  featured_image_url: z.string().nullable().optional(),
  gallery: z.array(z.string()),
  currency: z.string().regex(/^[A-Za-z]{3}$/, '3-letter code'),
  price: money,
  discounted_price: optMoney,
  duration_days: z.string().regex(/^[1-9]\d*$/, 'At least 1'),
  duration_nights: z.string().regex(/^\d+$/, 'Whole number'),
  departure_location: z.string().max(150).optional(),
  departure_date: z.string().optional(),
  return_date: z.string().optional(),
  min_group_size: optInt,
  max_group_size: optInt,
  accommodation: z.string().max(5000).optional(),
  inclusions: z.string().optional(),
  exclusions: z.string().optional(),
  important_info: z.string().max(10000).optional(),
  cancellation_policy: z.string().max(10000).optional(),
  availability: z.enum(['available', 'limited', 'sold_out', 'on_request']),
  seats_available: optInt,
  is_featured: z.boolean(),
  status: z.enum(['draft', 'published', 'archived']),
  seo_title: z.string().max(70).optional(),
  seo_description: z.string().max(170).optional(),
  itinerary: z.array(z.object({ day_number: z.string().regex(/^[1-9]\d*$/, 'Day'), title: z.string().trim().min(1, 'Required').max(200), description: z.string().max(5000).optional(), meals: z.string().max(100).optional(), accommodation: z.string().max(200).optional() })),
  prices: z.array(z.object({ price_type: z.string(), label: z.string().trim().min(1, 'Required').max(120), amount: money, min_travellers: optInt })),
}).refine((v) => !v.discounted_price || Number(v.discounted_price) < Number(v.price), { path: ['discounted_price'], message: 'Must be lower than the price' })
  .refine((v) => !v.return_date || !v.departure_date || v.return_date >= v.departure_date, { path: ['return_date'], message: 'On or after departure' })
type Values = z.infer<typeof schema>

const str = (v: number | string | null | undefined) => (v === null || v === undefined ? '' : String(v))
const orNull = (v: string | undefined) => (v === undefined || v === '' ? null : v)
const intOrNull = (v: string | undefined) => (v ? Number(v) : null)

function toValues(p: TourPackage | null, currency: string, serviceKey: string): Values {
  return {
    title: p?.title ?? '', slug: p?.slug ?? '', service_key: p?.service_key ?? serviceKey, travel_type: p?.travel_type ?? '',
    destination_id: str(p?.destination_id), category_id: str(p?.category_id), short_description: p?.short_description ?? '', description: p?.description ?? '',
    featured_image_url: p?.featured_image_url ?? null, gallery: p?.gallery ?? [], currency: p?.currency ?? currency, price: p?.price ?? '',
    discounted_price: p?.discounted_price ?? '', duration_days: str(p?.duration_days ?? 1), duration_nights: str(p?.duration_nights ?? 0),
    departure_location: p?.departure_location ?? '', departure_date: p?.departure_date ?? '', return_date: p?.return_date ?? '',
    min_group_size: str(p?.min_group_size), max_group_size: str(p?.max_group_size), accommodation: p?.accommodation ?? '',
    inclusions: toLines(p?.inclusions), exclusions: toLines(p?.exclusions), important_info: p?.important_info ?? '', cancellation_policy: p?.cancellation_policy ?? '',
    availability: p?.availability ?? 'available', seats_available: str(p?.seats_available), is_featured: p?.is_featured ?? false, status: p?.status ?? 'draft',
    seo_title: p?.seo_title ?? '', seo_description: p?.seo_description ?? '',
    itinerary: (p?.itinerary ?? []).map((d) => ({ day_number: String(d.day_number), title: d.title, description: d.description ?? '', meals: d.meals ?? '', accommodation: d.accommodation ?? '' })),
    prices: (p?.prices ?? []).map((x) => ({ price_type: x.price_type, label: x.label, amount: x.amount, min_travellers: str(x.min_travellers) })),
  }
}

function Editor({ pkg }: { pkg: TourPackage | null }) {
  const { agency, services } = useAdmin()
  const navigate = useNavigate()
  const qc = useQueryClient()
  const toast = useToast()
  const [formError, setFormError] = useState<string | null>(null)
  const destinations = useQuery({ queryKey: ['destination-options'], queryFn: () => get<{ id: number; name: string; status: string }[]>('/agency/destination-options') })
  const categories = useQuery({ queryKey: ['package-categories'], queryFn: () => get<PackageCategory[]>('/agency/package-categories') })
  const serviceOptions = services.filter((s) => packageServices.includes(s.key) && (s.allowed_by_plan || s.key === pkg?.service_key))
  const { register, control, handleSubmit, setError, watch, formState: { errors, isSubmitting } } = useForm<Values>({
    resolver: zodResolver(schema), defaultValues: toValues(pkg, agency.default_currency, serviceOptions.find((s) => s.enabled)?.key ?? 'tour_packages'),
  })
  const itinerary = useFieldArray({ control, name: 'itinerary' })
  const prices = useFieldArray({ control, name: 'prices' })
  const serviceKey = watch('service_key')
  const status = watch('status')
  const serviceEnabled = services.find((s) => s.key === serviceKey)?.enabled

  const onSubmit = handleSubmit(async (v) => {
    setFormError(null)
    const body = {
      ...v,
      slug: v.slug || undefined,
      travel_type: orNull(v.travel_type), destination_id: intOrNull(v.destination_id), category_id: intOrNull(v.category_id),
      short_description: orNull(v.short_description), description: orNull(v.description), currency: v.currency.toUpperCase(),
      discounted_price: orNull(v.discounted_price), duration_days: Number(v.duration_days), duration_nights: Number(v.duration_nights),
      departure_location: orNull(v.departure_location), departure_date: orNull(v.departure_date), return_date: orNull(v.return_date),
      min_group_size: intOrNull(v.min_group_size), max_group_size: intOrNull(v.max_group_size), seats_available: intOrNull(v.seats_available),
      accommodation: orNull(v.accommodation), important_info: orNull(v.important_info), cancellation_policy: orNull(v.cancellation_policy),
      inclusions: fromLines(v.inclusions), exclusions: fromLines(v.exclusions), seo_title: orNull(v.seo_title), seo_description: orNull(v.seo_description),
      itinerary: v.itinerary.map((d) => ({ day_number: Number(d.day_number), title: d.title, description: orNull(d.description), meals: orNull(d.meals), accommodation: orNull(d.accommodation) })),
      prices: v.prices.map((x) => ({ price_type: x.price_type, label: x.label, amount: x.amount, min_travellers: intOrNull(x.min_travellers) })),
    }
    try {
      const saved = await send<TourPackage>(pkg ? 'put' : 'post', pkg ? `/agency/packages/${pkg.id}` : '/agency/packages', body)
      await qc.invalidateQueries({ queryKey: ['packages'] })
      qc.setQueryData(['package', String(saved.id)], saved)
      toast.success(pkg ? 'Package saved' : 'Package created')
      if (!pkg) navigate(`/admin/packages/${saved.id}`, { replace: true })
    } catch (e) {
      const err = applyServerErrors(e, setError)
      setFormError(Object.keys(err.fieldErrors).length ? 'Some fields need attention.' : err.message)
    }
  })

  return (
    <form onSubmit={onSubmit} noValidate className="space-y-6">
      {formError && <Alert>{formError}</Alert>}
      {status === 'published' && serviceEnabled === false && <Alert tone="warning">The selected service is switched off. Enable it under Services before publishing.</Alert>}

      <Card title="Basics">
        <div className="grid gap-4 sm:grid-cols-2">
          <Field label="Title" error={errors.title?.message} required className="sm:col-span-2">{(p) => <Input {...p} {...register('title')} />}</Field>
          <Field label="URL slug" error={errors.slug?.message} hint="Leave empty to generate from the title">{(p) => <Input {...p} {...register('slug')} />}</Field>
          <Field label="Service" error={errors.service_key?.message}>{(p) => <Select {...p} {...register('service_key')}>{serviceOptions.map((s) => <option key={s.key} value={s.key}>{s.name}{!s.enabled && ' (off)'}</option>)}</Select>}</Field>
          <Field label="Destination">{(p) => <Select {...p} {...register('destination_id')}><option value="">None</option>{destinations.data?.map((d) => <option key={d.id} value={d.id}>{d.name}{d.status !== 'published' && ' (draft)'}</option>)}</Select>}</Field>
          <Field label="Category" hint={<Link to="/admin/package-categories" className="text-brand-ink hover:underline">Manage categories</Link>}>{(p) => <Select {...p} {...register('category_id')}><option value="">None</option>{categories.data?.map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}</Select>}</Field>
          <Field label="Travel type">{(p) => <Select {...p} {...register('travel_type')}><option value="">—</option>{Object.entries(travelTypes).map(([k, v]) => <option key={k} value={k}>{v}</option>)}</Select>}</Field>
          <Field label="Short description" error={errors.short_description?.message} hint="Shown on cards (max 500)" className="sm:col-span-2">{(p) => <Textarea {...p} rows={2} {...register('short_description')} />}</Field>
          <Field label="Full description" error={errors.description?.message} className="sm:col-span-2">{(p) => <Textarea {...p} rows={6} {...register('description')} />}</Field>
        </div>
      </Card>

      <Card title="Price & duration">
        <div className="grid gap-4 sm:grid-cols-4">
          <Field label="Currency" error={errors.currency?.message}>{(p) => <Input {...p} maxLength={3} {...register('currency')} />}</Field>
          <Field label="Price from" error={errors.price?.message} required>{(p) => <Input {...p} inputMode="decimal" {...register('price')} />}</Field>
          <Field label="Discounted price" error={errors.discounted_price?.message}>{(p) => <Input {...p} inputMode="decimal" {...register('discounted_price')} />}</Field>
          <div />
          <Field label="Days" error={errors.duration_days?.message} required>{(p) => <Input {...p} type="number" min={1} {...register('duration_days')} />}</Field>
          <Field label="Nights" error={errors.duration_nights?.message}>{(p) => <Input {...p} type="number" min={0} {...register('duration_nights')} />}</Field>
          <Field label="Min group" error={errors.min_group_size?.message}>{(p) => <Input {...p} type="number" min={1} {...register('min_group_size')} />}</Field>
          <Field label="Max group" error={errors.max_group_size?.message}>{(p) => <Input {...p} type="number" min={1} {...register('max_group_size')} />}</Field>
          <Field label="Departs from" className="sm:col-span-2">{(p) => <Input {...p} {...register('departure_location')} />}</Field>
          <Field label="Departure date">{(p) => <Input {...p} type="date" {...register('departure_date')} />}</Field>
          <Field label="Return date" error={errors.return_date?.message}>{(p) => <Input {...p} type="date" {...register('return_date')} />}</Field>
          <Field label="Availability">{(p) => <Select {...p} {...register('availability')}><option value="available">Available</option><option value="limited">Limited</option><option value="on_request">On request</option><option value="sold_out">Sold out</option></Select>}</Field>
          <Field label="Seats available" error={errors.seats_available?.message}>{(p) => <Input {...p} type="number" min={0} {...register('seats_available')} />}</Field>
        </div>
        <p className="mt-3 text-xs text-slate-500">Prices are shown as "from" prices. The final price is set in the quotation you send for each booking.</p>
      </Card>

      <Card title="Pricing options" actions={<Button size="sm" variant="secondary" icon={<Plus className="size-4" />} onClick={() => prices.append({ price_type: 'adult', label: '', amount: '', min_travellers: '' })}>Add option</Button>}>
        {prices.fields.length === 0 ? <p className="text-sm text-slate-500">Optional: e.g. adult, child, single supplement.</p> : (
          <div className="space-y-3">
            {prices.fields.map((f, i) => (
              <div key={f.id} className="grid items-end gap-3 sm:grid-cols-[1fr_2fr_1fr_1fr_auto]">
                <Field label="Type">{(p) => <Select {...p} {...register(`prices.${i}.price_type`)}>{Object.entries(priceTypes).map(([k, v]) => <option key={k} value={k}>{v}</option>)}</Select>}</Field>
                <Field label="Label" error={errors.prices?.[i]?.label?.message}>{(p) => <Input {...p} {...register(`prices.${i}.label`)} />}</Field>
                <Field label="Amount" error={errors.prices?.[i]?.amount?.message}>{(p) => <Input {...p} inputMode="decimal" {...register(`prices.${i}.amount`)} />}</Field>
                <Field label="Min travellers">{(p) => <Input {...p} type="number" min={1} {...register(`prices.${i}.min_travellers`)} />}</Field>
                <Button variant="ghost" aria-label={`Remove price option ${i + 1}`} onClick={() => prices.remove(i)} icon={<Trash2 className="size-4 text-red-600" />} />
              </div>
            ))}
          </div>
        )}
      </Card>

      <Card title="Itinerary" actions={<Button size="sm" variant="secondary" icon={<Plus className="size-4" />} onClick={() => itinerary.append({ day_number: String(itinerary.fields.length + 1), title: '', description: '', meals: '', accommodation: '' })}>Add day</Button>}>
        {itinerary.fields.length === 0 ? <p className="text-sm text-slate-500">Add a day-by-day plan.</p> : (
          <ol className="space-y-4">
            {itinerary.fields.map((f, i) => (
              <li key={f.id} className="rounded-xl border border-slate-200 p-4">
                <div className="grid gap-3 sm:grid-cols-[6rem_1fr_auto]">
                  <Field label="Day" error={errors.itinerary?.[i]?.day_number?.message}>{(p) => <Input {...p} type="number" min={1} {...register(`itinerary.${i}.day_number`)} />}</Field>
                  <Field label="Title" error={errors.itinerary?.[i]?.title?.message}>{(p) => <Input {...p} {...register(`itinerary.${i}.title`)} />}</Field>
                  <div className="flex items-end gap-1">
                    <Button variant="ghost" aria-label={`Move day ${i + 1} up`} disabled={i === 0} onClick={() => itinerary.move(i, i - 1)} icon={<ArrowUp className="size-4" />} />
                    <Button variant="ghost" aria-label={`Move day ${i + 1} down`} disabled={i === itinerary.fields.length - 1} onClick={() => itinerary.move(i, i + 1)} icon={<ArrowDown className="size-4" />} />
                    <Button variant="ghost" aria-label={`Remove day ${i + 1}`} onClick={() => itinerary.remove(i)} icon={<Trash2 className="size-4 text-red-600" />} />
                  </div>
                  <Field label="Description" className="sm:col-span-3">{(p) => <Textarea {...p} rows={2} {...register(`itinerary.${i}.description`)} />}</Field>
                  <Field label="Meals" hint="e.g. B, L, D">{(p) => <Input {...p} {...register(`itinerary.${i}.meals`)} />}</Field>
                  <Field label="Overnight" className="sm:col-span-2">{(p) => <Input {...p} {...register(`itinerary.${i}.accommodation`)} />}</Field>
                </div>
              </li>
            ))}
          </ol>
        )}
      </Card>

      <Card title="Details">
        <div className="grid gap-4 sm:grid-cols-2">
          <Field label="Included" hint="One per line">{(p) => <Textarea {...p} rows={4} {...register('inclusions')} />}</Field>
          <Field label="Not included" hint="One per line">{(p) => <Textarea {...p} rows={4} {...register('exclusions')} />}</Field>
          <Field label="Accommodation" className="sm:col-span-2">{(p) => <Textarea {...p} rows={2} {...register('accommodation')} />}</Field>
          <Field label="Important information" className="sm:col-span-2">{(p) => <Textarea {...p} rows={3} {...register('important_info')} />}</Field>
          <Field label="Cancellation policy" className="sm:col-span-2">{(p) => <Textarea {...p} rows={3} {...register('cancellation_policy')} />}</Field>
        </div>
      </Card>

      <Card title="Images">
        <div className="space-y-5">
          <Controller control={control} name="featured_image_url" render={({ field }) => <ImageField label="Featured image" value={field.value} onChange={field.onChange} />} />
          <Controller control={control} name="gallery" render={({ field }) => <GalleryField label="Gallery" value={field.value} onChange={field.onChange} />} />
        </div>
      </Card>

      <Card title="Publishing & SEO">
        <div className="grid gap-4 sm:grid-cols-2">
          <Field label="Status">{(p) => <Select {...p} {...register('status')}><option value="draft">Draft (hidden)</option><option value="published">Published</option><option value="archived">Archived (hidden)</option></Select>}</Field>
          <div className="self-end pb-2"><Checkbox label="Feature on the home page" {...register('is_featured')} /></div>
          <Field label="SEO title" error={errors.seo_title?.message}>{(p) => <Input {...p} maxLength={70} {...register('seo_title')} />}</Field>
          <Field label="SEO description" error={errors.seo_description?.message}>{(p) => <Input {...p} maxLength={170} {...register('seo_description')} />}</Field>
        </div>
        <p className="mt-3 text-xs text-slate-500">Booking mode: enquiry. Instant booking becomes available once an inventory provider and payment gateway are connected.</p>
      </Card>

      <div className="sticky bottom-0 -mx-1 flex justify-end gap-2 border-t border-slate-200 bg-slate-50/95 px-1 py-3 backdrop-blur">
        <Button variant="secondary" onClick={() => navigate('/admin/packages')}>Back</Button>
        <Button type="submit" loading={isSubmitting}>{pkg ? 'Save package' : 'Create package'}</Button>
      </div>
    </form>
  )
}

export default function PackageEditorPage() {
  const { id } = useParams()
  const isNew = id === undefined
  const query = useQuery({ queryKey: ['package', id], queryFn: () => get<TourPackage>(`/agency/packages/${id}`), enabled: !isNew })
  if (!isNew && query.isPending) return <FullPageMessage><Spinner /></FullPageMessage>
  if (!isNew && query.isError) return <Alert>{toApiError(query.error).message}</Alert>
  const pkg = isNew ? null : query.data ?? null
  return (
    <>
      <PageHeader title={pkg ? pkg.title : 'New package'} breadcrumbs={<Link to="/admin/packages" className="inline-flex items-center gap-1 hover:underline"><ArrowLeft className="size-4" />Packages</Link>}
        actions={pkg?.status === 'published' && <a href={`/packages/${pkg.slug}`} target="_blank" rel="noreferrer" className="inline-flex items-center gap-1 text-sm font-medium text-brand-ink hover:underline">View on website <ExternalLink className="size-4" /></a>} />
      <Editor key={pkg?.updated_at ?? 'new'} pkg={pkg} />
    </>
  )
}
