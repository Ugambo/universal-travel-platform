import { useState } from 'react'
import { Controller, useFieldArray, useForm } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { z } from '../../lib/zod'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { Link, useNavigate, useParams } from 'react-router'
import { ArrowDown, ArrowLeft, ArrowUp, ExternalLink, Plus, Trash2 } from 'lucide-react'
import { Alert, Button, Card, Checkbox, ConfirmDialog, Field, FullPageMessage, Input, PageHeader, Select, Spinner, Textarea, useToast } from '../../components/ui'
import { get, send, toApiError } from '../../lib/api'
import { applyServerErrors } from '../../lib/forms'
import type { Hotel, HotelOptions } from '../../lib/types'
import { useAdmin } from './context'
import { GalleryField, ImageField } from './ImageField'

const optMoney = z.union([z.literal(''), z.string().regex(/^\d{1,10}(\.\d{1,2})?$/, 'Amount with up to 2 decimals')])
const optInt = z.union([z.literal(''), z.string().regex(/^\d+$/, 'Whole number')])
const time = z.union([z.literal(''), z.string().regex(/^([01]\d|2[0-3]):[0-5]\d$/, 'HH:MM')])

const room = z.object({
  id: z.number().optional(),
  name: z.string().trim().min(1, 'Required').max(150),
  description: z.string().max(5000),
  max_adults: z.string().regex(/^([1-9]|10)$/, '1–10'),
  max_children: z.string().regex(/^([0-9]|10)$/, '0–10'),
  bed_type: z.string().max(80),
  size_sqm: optInt,
  board_basis: z.string(),
  price_per_night: optMoney,
  availability: z.enum(['available', 'limited', 'on_request', 'sold_out']),
  is_active: z.boolean(),
  amenities: z.array(z.string()),
  images: z.array(z.string()),
})
const schema = z.object({
  name: z.string().trim().min(1, 'Required').max(200),
  slug: z.string().regex(/^([a-z0-9]+(-[a-z0-9]+)*)?$/, 'Lowercase letters, numbers and hyphens').max(150),
  property_type: z.string(),
  star_rating: z.string(),
  destination_id: z.string(),
  address: z.string().max(255),
  city: z.string().trim().min(1, 'Required').max(120),
  country_code: z.string().regex(/^[A-Za-z]{2}$/, '2-letter code'),
  short_description: z.string().max(500),
  description: z.string().max(20000),
  featured_image_url: z.string().nullable(),
  gallery: z.array(z.string()),
  amenities: z.array(z.string()),
  check_in_time: time,
  check_out_time: time,
  policies: z.string().max(10000),
  cancellation_policy: z.string().max(10000),
  currency: z.string().regex(/^[A-Za-z]{3}$/, '3-letter code'),
  is_featured: z.boolean(),
  status: z.enum(['draft', 'published', 'archived']),
  seo_title: z.string().max(70),
  seo_description: z.string().max(170),
  rooms: z.array(room),
})
type Values = z.infer<typeof schema>
type RoomValues = Values['rooms'][number]

const str = (v: number | string | null | undefined) => (v === null || v === undefined ? '' : String(v))
const orNull = (v: string) => (v === '' ? null : v)
const newRoom = (): RoomValues => ({ name: '', description: '', max_adults: '2', max_children: '0', bed_type: '', size_sqm: '', board_basis: 'room_only', price_per_night: '', availability: 'on_request', is_active: true, amenities: [], images: [] })

function toValues(h: Hotel | null, currency: string, country: string): Values {
  return {
    name: h?.name ?? '', slug: h?.slug ?? '', property_type: h?.property_type ?? 'hotel', star_rating: str(h?.star_rating), destination_id: str(h?.destination?.id),
    address: h?.address ?? '', city: h?.city ?? '', country_code: h?.country_code ?? country, short_description: h?.short_description ?? '', description: h?.description ?? '',
    featured_image_url: h?.featured_image_url ?? null, gallery: h?.gallery ?? [], amenities: h?.amenities ?? [], check_in_time: h?.check_in_time ?? '', check_out_time: h?.check_out_time ?? '',
    policies: h?.policies ?? '', cancellation_policy: h?.cancellation_policy ?? '', currency: h?.currency ?? currency, is_featured: h?.is_featured ?? false,
    status: h?.status ?? 'draft', seo_title: h?.seo_title ?? '', seo_description: h?.seo_description ?? '',
    rooms: (h?.rooms ?? []).map((r) => ({
      id: r.id, name: r.name, description: r.description ?? '', max_adults: String(r.max_adults), max_children: String(r.max_children), bed_type: r.bed_type ?? '',
      size_sqm: str(r.size_sqm), board_basis: r.board_basis, price_per_night: r.price_per_night ?? '', availability: r.availability, is_active: r.is_active, amenities: r.amenities, images: r.images,
    })),
  }
}

function AmenityPicker({ options, value, onChange, legend }: { options: Record<string, string>; value: string[]; onChange: (v: string[]) => void; legend: string }) {
  return (
    <fieldset>
      <legend className="mb-2 text-sm font-medium text-slate-700">{legend}</legend>
      <div className="grid gap-x-4 gap-y-1 sm:grid-cols-3">
        {Object.entries(options).map(([k, label]) => (
          <Checkbox key={k} label={label} checked={value.includes(k)} onChange={(e) => onChange(e.target.checked ? [...value, k] : value.filter((x) => x !== k))} />
        ))}
      </div>
    </fieldset>
  )
}

function Editor({ hotel, options }: { hotel: Hotel | null; options: HotelOptions }) {
  const { agency, services } = useAdmin()
  const navigate = useNavigate()
  const qc = useQueryClient()
  const toast = useToast()
  const [formError, setFormError] = useState<string | null>(null)
  const [deleting, setDeleting] = useState(false)
  const destinations = useQuery({ queryKey: ['destination-options'], queryFn: () => get<{ id: number; name: string; status: string }[]>('/agency/destination-options') })
  const { register, control, handleSubmit, setError, watch, formState: { errors, isSubmitting } } = useForm<Values>({
    resolver: zodResolver(schema), defaultValues: toValues(hotel, agency.default_currency, agency.country_code ?? ''),
  })
  const rooms = useFieldArray({ control, name: 'rooms', keyName: 'key' })
  const serviceEnabled = services.find((s) => s.key === 'hotels')?.enabled

  const onSubmit = handleSubmit(async (v) => {
    setFormError(null)
    const body = {
      ...v, slug: v.slug || undefined, star_rating: v.star_rating ? Number(v.star_rating) : null, destination_id: v.destination_id ? Number(v.destination_id) : null,
      address: orNull(v.address), short_description: orNull(v.short_description), description: orNull(v.description), check_in_time: orNull(v.check_in_time), check_out_time: orNull(v.check_out_time),
      policies: orNull(v.policies), cancellation_policy: orNull(v.cancellation_policy), seo_title: orNull(v.seo_title), seo_description: orNull(v.seo_description),
      currency: v.currency.toUpperCase(), country_code: v.country_code.toUpperCase(),
      rooms: v.rooms.map((r) => ({
        ...r, description: orNull(r.description), bed_type: orNull(r.bed_type), max_adults: Number(r.max_adults), max_children: Number(r.max_children),
        size_sqm: r.size_sqm ? Number(r.size_sqm) : null, price_per_night: orNull(r.price_per_night),
      })),
    }
    try {
      const saved = await send<Hotel>(hotel ? 'put' : 'post', hotel ? `/agency/hotels/${hotel.id}` : '/agency/hotels', body)
      await qc.invalidateQueries({ queryKey: ['hotels'] })
      qc.setQueryData(['hotel', String(saved.id)], saved)
      toast.success(hotel ? 'Hotel saved' : 'Hotel created')
      if (!hotel) navigate(`/admin/hotels/${saved.id}`, { replace: true })
    } catch (e) {
      const err = applyServerErrors(e, setError)
      setFormError(Object.keys(err.fieldErrors).length ? 'Some fields need attention.' : err.message)
    }
  })

  async function remove() {
    try {
      await send('delete', `/agency/hotels/${hotel!.id}`)
      await qc.invalidateQueries({ queryKey: ['hotels'] })
      toast.success('Hotel deleted')
      navigate('/admin/hotels')
    } catch (e) { toast.error(toApiError(e).message); setDeleting(false) }
  }

  return (
    <form onSubmit={onSubmit} noValidate className="space-y-6" aria-label="Hotel">
      {formError && <Alert>{formError}</Alert>}
      {watch('status') === 'published' && serviceEnabled === false && <Alert tone="warning">The hotels service is switched off. Enable it under Services before publishing.</Alert>}

      <Card title="Basics">
        <div className="grid gap-4 sm:grid-cols-2">
          <Field label="Name" error={errors.name?.message} required className="sm:col-span-2">{(p) => <Input {...p} {...register('name')} />}</Field>
          <Field label="URL slug" error={errors.slug?.message} hint="Leave empty to generate from the name">{(p) => <Input {...p} {...register('slug')} />}</Field>
          <Field label="Property type">{(p) => <Select {...p} {...register('property_type')}>{Object.entries(options.property_types).map(([k, l]) => <option key={k} value={k}>{l}</option>)}</Select>}</Field>
          <Field label="Star rating" hint="Only the hotel's official rating">{(p) => <Select {...p} {...register('star_rating')}><option value="">Not rated</option>{[1, 2, 3, 4, 5].map((n) => <option key={n} value={n}>{n} star{n > 1 && 's'}</option>)}</Select>}</Field>
          <Field label="Destination">{(p) => <Select {...p} {...register('destination_id')}><option value="">None</option>{destinations.data?.map((d) => <option key={d.id} value={d.id}>{d.name}{d.status !== 'published' && ' (draft)'}</option>)}</Select>}</Field>
          <Field label="Short description" error={errors.short_description?.message} hint="Shown on cards (max 500)" className="sm:col-span-2">{(p) => <Textarea {...p} rows={2} {...register('short_description')} />}</Field>
          <Field label="Full description" error={errors.description?.message} className="sm:col-span-2">{(p) => <Textarea {...p} rows={5} {...register('description')} />}</Field>
        </div>
      </Card>

      <Card title="Location & times">
        <div className="grid gap-4 sm:grid-cols-4">
          <Field label="Address" error={errors.address?.message} className="sm:col-span-2">{(p) => <Input {...p} {...register('address')} />}</Field>
          <Field label="City" error={errors.city?.message} required>{(p) => <Input {...p} {...register('city')} />}</Field>
          <Field label="Country (ISO code)" error={errors.country_code?.message} required>{(p) => <Input {...p} maxLength={2} {...register('country_code')} />}</Field>
          <Field label="Check-in from" error={errors.check_in_time?.message}>{(p) => <Input {...p} type="time" {...register('check_in_time')} />}</Field>
          <Field label="Check-out by" error={errors.check_out_time?.message}>{(p) => <Input {...p} type="time" {...register('check_out_time')} />}</Field>
          <Field label="Currency of rates" error={errors.currency?.message}>{(p) => <Input {...p} maxLength={3} {...register('currency')} />}</Field>
        </div>
      </Card>

      <Card title="Amenities">
        <Controller control={control} name="amenities" render={({ field }) => <AmenityPicker legend="Hotel amenities" options={options.amenities} value={field.value} onChange={field.onChange} />} />
      </Card>

      <Card title="Room types" actions={<Button size="sm" variant="secondary" icon={<Plus className="size-4" />} onClick={() => rooms.append(newRoom())}>Add room type</Button>}>
        {rooms.fields.length === 0 ? <p className="text-sm text-slate-500">Add the room categories you can request at this hotel.</p> : (
          <ol className="space-y-4">
            {rooms.fields.map((f, i) => {
              const e = errors.rooms?.[i]
              return (
                <li key={f.key} className="space-y-4 rounded-xl border border-slate-200 p-4" aria-label={`Room type ${i + 1}`}>
                  <div className="grid gap-3 sm:grid-cols-[1fr_auto]">
                    <Field label="Name" error={e?.name?.message} required>{(p) => <Input {...p} {...register(`rooms.${i}.name`)} />}</Field>
                    <div className="flex items-end gap-1">
                      <Button variant="ghost" aria-label={`Move room type ${i + 1} up`} disabled={i === 0} onClick={() => rooms.move(i, i - 1)} icon={<ArrowUp className="size-4" />} />
                      <Button variant="ghost" aria-label={`Move room type ${i + 1} down`} disabled={i === rooms.fields.length - 1} onClick={() => rooms.move(i, i + 1)} icon={<ArrowDown className="size-4" />} />
                      <Button variant="ghost" aria-label={`Remove room type ${i + 1}`} onClick={() => rooms.remove(i)} icon={<Trash2 className="size-4 text-red-600" />} />
                    </div>
                  </div>
                  <div className="grid gap-3 sm:grid-cols-4">
                    <Field label="Max adults" error={e?.max_adults?.message}>{(p) => <Input {...p} type="number" min={1} max={10} {...register(`rooms.${i}.max_adults`)} />}</Field>
                    <Field label="Max children" error={e?.max_children?.message}>{(p) => <Input {...p} type="number" min={0} max={10} {...register(`rooms.${i}.max_children`)} />}</Field>
                    <Field label="Bed type" error={e?.bed_type?.message}>{(p) => <Input {...p} placeholder="e.g. 1 king" {...register(`rooms.${i}.bed_type`)} />}</Field>
                    <Field label="Size (m²)" error={e?.size_sqm?.message}>{(p) => <Input {...p} type="number" min={1} {...register(`rooms.${i}.size_sqm`)} />}</Field>
                    <Field label="Board">{(p) => <Select {...p} {...register(`rooms.${i}.board_basis`)}>{Object.entries(options.board_basis).map(([k, l]) => <option key={k} value={k}>{l}</option>)}</Select>}</Field>
                    <Field label="Rate per night" error={e?.price_per_night?.message} hint="Empty = price on request">{(p) => <Input {...p} inputMode="decimal" {...register(`rooms.${i}.price_per_night`)} />}</Field>
                    <Field label="Availability">{(p) => <Select {...p} {...register(`rooms.${i}.availability`)}>{Object.entries(options.availability).map(([k, l]) => <option key={k} value={k}>{l}</option>)}</Select>}</Field>
                    <div className="self-end pb-2"><Checkbox label="Shown on website" {...register(`rooms.${i}.is_active`)} /></div>
                  </div>
                  <Field label="Description">{(p) => <Textarea {...p} rows={2} {...register(`rooms.${i}.description`)} />}</Field>
                  <details>
                    <summary className="cursor-pointer text-sm font-medium text-brand-ink">Room amenities and images</summary>
                    <div className="mt-3 space-y-4">
                      <Controller control={control} name={`rooms.${i}.amenities`} render={({ field }) => <AmenityPicker legend="Room amenities" options={options.amenities} value={field.value} onChange={field.onChange} />} />
                      <Controller control={control} name={`rooms.${i}.images`} render={({ field }) => <GalleryField label="Room images" value={field.value} onChange={field.onChange} max={10} />} />
                    </div>
                  </details>
                </li>
              )
            })}
          </ol>
        )}
        <p className="mt-3 text-xs text-slate-500">Rates are shown to customers as indicative. Availability is never reserved automatically: you confirm each request with the hotel and send a quotation.</p>
      </Card>

      <Card title="Policies">
        <div className="grid gap-4 sm:grid-cols-2">
          <Field label="Hotel policies" error={errors.policies?.message}>{(p) => <Textarea {...p} rows={4} {...register('policies')} />}</Field>
          <Field label="Cancellation policy" error={errors.cancellation_policy?.message}>{(p) => <Textarea {...p} rows={4} {...register('cancellation_policy')} />}</Field>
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
          <div className="self-end pb-2"><Checkbox label="Feature first in the hotel list" {...register('is_featured')} /></div>
          <Field label="SEO title" error={errors.seo_title?.message}>{(p) => <Input {...p} maxLength={70} {...register('seo_title')} />}</Field>
          <Field label="SEO description" error={errors.seo_description?.message}>{(p) => <Input {...p} maxLength={170} {...register('seo_description')} />}</Field>
        </div>
      </Card>

      <div className="sticky bottom-0 -mx-1 flex justify-between gap-2 border-t border-slate-200 bg-slate-50/95 px-1 py-3 backdrop-blur">
        <div>{hotel && <Button variant="ghost" icon={<Trash2 className="size-4 text-red-600" />} onClick={() => setDeleting(true)}>Delete</Button>}</div>
        <div className="flex gap-2">
          <Button variant="secondary" onClick={() => navigate('/admin/hotels')}>Back</Button>
          <Button type="submit" loading={isSubmitting}>{hotel ? 'Save hotel' : 'Create hotel'}</Button>
        </div>
      </div>
      <ConfirmDialog open={deleting} title="Delete hotel" confirmLabel="Delete" message={<>Delete <strong>{hotel?.name}</strong>? It disappears from your website. Existing requests keep their details.</>} onCancel={() => setDeleting(false)} onConfirm={remove} />
    </form>
  )
}

export default function HotelEditorPage() {
  const { id } = useParams()
  const isNew = id === undefined
  const query = useQuery({ queryKey: ['hotel', id], queryFn: () => get<Hotel>(`/agency/hotels/${id}`), enabled: !isNew })
  const options = useQuery({ queryKey: ['hotel-options'], queryFn: () => get<HotelOptions>('/agency/hotel-options'), staleTime: Infinity })
  if ((!isNew && query.isPending) || options.isPending) return <FullPageMessage><Spinner /></FullPageMessage>
  if (!isNew && query.isError) return <Alert>{toApiError(query.error).message}</Alert>
  if (options.isError) return <Alert>{toApiError(options.error).message}</Alert>
  const hotel = isNew ? null : query.data ?? null
  return (
    <>
      <PageHeader title={hotel ? hotel.name : 'New hotel'} breadcrumbs={<Link to="/admin/hotels" className="inline-flex items-center gap-1 hover:underline"><ArrowLeft className="size-4" />Hotels</Link>}
        actions={hotel?.status === 'published' && <a href={`/hotels/${hotel.slug}`} target="_blank" rel="noreferrer" className="inline-flex items-center gap-1 text-sm font-medium text-brand-ink hover:underline">View on website <ExternalLink className="size-4" /></a>} />
      <Editor key={hotel?.updated_at ?? 'new'} hotel={hotel} options={options.data} />
    </>
  )
}
