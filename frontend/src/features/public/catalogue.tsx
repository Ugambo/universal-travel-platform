import { useState } from 'react'
import { useForm } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { z } from 'zod'
import { Link } from 'react-router'
import { CalendarDays, CheckCircle2, Clock, MapPin } from 'lucide-react'
import { Alert, Badge, Button, Field, Input, Select, Textarea } from '../../components/ui'
import { api, ensureCsrf } from '../../lib/api'
import { applyServerErrors } from '../../lib/forms'
import { availabilityLabels, formatDate, formatMoney, packageServices, plural } from '../../lib/format'
import type { TourPackage } from '../../lib/types'
import { ownForms } from '../../lib/serviceForms'
import { useSession } from '../auth/session'
import { useAgencySite } from '../site/SiteProvider'

/** True when the agency offers at least one service sold through packages. */
export function useHasPackages(): boolean {
  const { services } = useAgencySite()
  return services.some((s) => packageServices.includes(s.key))
}

export function PackageCard({ pkg }: { pkg: TourPackage }) {
  const discounted = pkg.discounted_price !== null
  return (
    <Link to={`/packages/${pkg.slug}`} className="group flex flex-col overflow-hidden rounded-2xl border border-slate-200 bg-white transition hover:-translate-y-0.5 hover:shadow-lg">
      <div className="relative aspect-[4/3] bg-slate-100">
        {pkg.featured_image_url ? <img src={pkg.featured_image_url} alt="" loading="lazy" className="h-full w-full object-cover" /> : <div className="hero-pattern h-full w-full" />}
        {pkg.availability !== 'available' && <span className="absolute left-3 top-3"><Badge tone={pkg.availability === 'sold_out' ? 'red' : 'yellow'}>{availabilityLabels[pkg.availability]}</Badge></span>}
      </div>
      <div className="flex flex-1 flex-col p-5">
        {pkg.destination && <p className="flex items-center gap-1 text-xs font-medium uppercase tracking-wide text-brand"><MapPin className="size-3.5" aria-hidden />{pkg.destination.name}</p>}
        <h3 className="mt-1 font-semibold text-slate-900 group-hover:text-brand">{pkg.title}</h3>
        {pkg.short_description && <p className="mt-1 line-clamp-2 text-sm text-slate-600">{pkg.short_description}</p>}
        <div className="mt-auto flex items-end justify-between gap-3 pt-4">
          <p className="flex items-center gap-1 text-sm text-slate-500"><Clock className="size-4" aria-hidden />{plural(pkg.duration_days, 'day')}{pkg.duration_nights > 0 && ` / ${plural(pkg.duration_nights, 'night')}`}</p>
          <p className="text-right">
            <span className="block text-xs text-slate-500">From</span>
            {discounted && <span className="mr-1 text-sm text-slate-400 line-through">{formatMoney(pkg.price, pkg.currency)}</span>}
            <span className="text-lg font-semibold text-slate-900">{formatMoney(pkg.effective_price, pkg.currency)}</span>
          </p>
        </div>
      </div>
    </Link>
  )
}

const today = () => new Date().toISOString().slice(0, 10)
const count = (min: number, max: number) => z.coerce.number<string>({ error: 'Enter a number' }).int().min(min).max(max)

const schema = z.object({
  service_key: z.string().optional(),
  destination_text: z.string().max(200).optional(),
  travel_date: z.string().optional(),
  return_date: z.string().optional(),
  adults: count(1, 50),
  children: count(0, 50),
  infants: count(0, 20),
  first_name: z.string().trim().min(1, 'Required').max(100),
  last_name: z.string().trim().min(1, 'Required').max(100),
  email: z.email('Enter a valid e-mail address'),
  phone: z.string().max(50).optional(),
  special_requests: z.string().max(3000).optional(),
  website: z.string().max(0).optional(),
}).refine((v) => !v.return_date || !v.travel_date || v.return_date >= v.travel_date, { path: ['return_date'], message: 'Return must be on or after departure' })
  .refine((v) => v.infants <= v.adults, { path: ['infants'], message: 'Each infant must travel with an adult' })
type Input_ = z.input<typeof schema>
type Values = z.output<typeof schema>

/**
 * Booking request (enquiry mode). The agency reviews it and replies with a
 * quotation; nothing here reserves inventory or takes payment.
 */
export function BookingRequestForm({ pkg, defaults }: { pkg?: TourPackage; defaults?: Partial<Record<'service' | 'destination' | 'date' | 'travellers', string>> }) {
  const { services: allServices, agency } = useAgencySite()
  // Flights and hotels have their own forms, which capture the itinerary or stay.
  const services = allServices.filter((s) => !(s.key in ownForms))
  const { data: session } = useSession()
  const customer = session?.user.type === 'customer' ? session.user : null
  const [done, setDone] = useState<{ reference: string; message: string } | null>(null)
  const [formError, setFormError] = useState<string | null>(null)
  const [first, ...rest] = (customer?.name ?? '').split(' ')
  const { register, handleSubmit, setError, formState: { errors, isSubmitting } } = useForm<Input_, unknown, Values>({
    resolver: zodResolver(schema),
    defaultValues: {
      service_key: defaults?.service && services.some((s) => s.key === defaults.service) ? defaults.service : services[0]?.key ?? '',
      destination_text: defaults?.destination ?? '', travel_date: defaults?.date ?? pkg?.departure_date ?? '', return_date: pkg?.return_date ?? '',
      adults: defaults?.travellers ?? '2', children: '0', infants: '0',
      first_name: first ?? '', last_name: rest.join(' '), email: customer?.email ?? '', phone: customer?.phone ?? '',
    },
  })

  const onSubmit = handleSubmit(async (v) => {
    setFormError(null)
    try {
      await ensureCsrf()
      const body = {
        ...v,
        package_slug: pkg?.slug,
        service_key: pkg ? undefined : v.service_key,
        destination_text: pkg ? undefined : v.destination_text || null,
        travel_date: v.travel_date || null,
        return_date: v.return_date || null,
      }
      const res = await api.post<{ message: string; data: { reference: string } }>('/bookings', body)
      setDone({ reference: res.data.data.reference, message: res.data.message })
    } catch (e) {
      const err = applyServerErrors(e, setError)
      if (!Object.keys(err.fieldErrors).length) setFormError(err.message)
    }
  })

  if (done) {
    return (
      <div role="status" className="rounded-2xl border border-emerald-200 bg-emerald-50 p-6">
        <CheckCircle2 className="size-8 text-emerald-600" aria-hidden />
        <h3 className="mt-3 text-lg font-semibold text-slate-900">Request received</h3>
        <p className="mt-1 text-slate-700">Your reference is <strong className="font-mono">{done.reference}</strong>.</p>
        <p className="mt-2 text-sm text-slate-600">{done.message}</p>
        {customer
          ? <Link to={`/account/bookings/${done.reference}`} className="mt-4 inline-block font-medium text-brand hover:underline">Track it in your account</Link>
          : <p className="mt-3 text-sm text-slate-600">To track it online, <Link to="/register" className="font-medium text-brand hover:underline">create an account</Link> with the same e-mail address and confirm it.</p>}
      </div>
    )
  }

  const min = today()
  return (
    <form onSubmit={onSubmit} noValidate className="grid gap-4 sm:grid-cols-2" aria-label="Booking request">
      {formError && <div className="sm:col-span-2"><Alert>{formError}</Alert></div>}
      {!pkg && allServices.some((s) => s.key in ownForms) && (
        <p className="text-sm text-slate-600 sm:col-span-2">
          {allServices.filter((s) => s.key in ownForms).map((s, i) => <span key={s.key}>{i > 0 && ' · '}Need {s.name.toLowerCase()}? Use the <Link to={ownForms[s.key]} className="font-medium text-brand hover:underline">{s.name.toLowerCase()} request form</Link>.</span>)}
        </p>
      )}
      {!pkg && (
        <>
          <Field label="Service" error={errors.service_key?.message} required>{(p) => (
            <Select {...p} {...register('service_key')}>{services.map((s) => <option key={s.key} value={s.key}>{s.name}</option>)}</Select>
          )}</Field>
          <Field label="Destination" error={errors.destination_text?.message}>{(p) => <Input {...p} placeholder="City or country" {...register('destination_text')} />}</Field>
        </>
      )}
      <Field label="Departure date" error={errors.travel_date?.message}>{(p) => <Input {...p} type="date" min={min} {...register('travel_date')} />}</Field>
      <Field label="Return date" error={errors.return_date?.message}>{(p) => <Input {...p} type="date" min={min} {...register('return_date')} />}</Field>
      <div className="grid grid-cols-3 gap-3 sm:col-span-2">
        <Field label="Adults" error={errors.adults?.message} required>{(p) => <Input {...p} type="number" min={1} max={50} {...register('adults')} />}</Field>
        <Field label="Children" error={errors.children?.message} hint="2–11 yrs">{(p) => <Input {...p} type="number" min={0} max={50} {...register('children')} />}</Field>
        <Field label="Infants" error={errors.infants?.message} hint="Under 2">{(p) => <Input {...p} type="number" min={0} max={20} {...register('infants')} />}</Field>
      </div>
      <Field label="First name" error={errors.first_name?.message} required>{(p) => <Input {...p} autoComplete="given-name" {...register('first_name')} />}</Field>
      <Field label="Last name" error={errors.last_name?.message} required>{(p) => <Input {...p} autoComplete="family-name" {...register('last_name')} />}</Field>
      <Field label="E-mail" error={errors.email?.message} required>{(p) => <Input {...p} type="email" autoComplete="email" {...register('email')} />}</Field>
      <Field label="Phone" error={errors.phone?.message}>{(p) => <Input {...p} type="tel" autoComplete="tel" {...register('phone')} />}</Field>
      <Field label="Special requests" error={errors.special_requests?.message} className="sm:col-span-2">{(p) => <Textarea {...p} placeholder="Dietary needs, accessibility, room preferences…" {...register('special_requests')} />}</Field>
      <div className="hidden" aria-hidden><label>Website<input tabIndex={-1} autoComplete="off" {...register('website')} /></label></div>
      <div className="sm:col-span-2">
        <Button type="submit" size="lg" loading={isSubmitting} icon={<CalendarDays className="size-4" />}>Send booking request</Button>
        <p className="mt-3 text-xs text-slate-500">This is a request, not a confirmed booking. {agency.name} will confirm availability and price in a quotation before any payment.</p>
      </div>
    </form>
  )
}

export function DateRange({ from, to }: { from: string | null; to: string | null }) {
  if (!from) return null
  return <>{formatDate(from)}{to && ` – ${formatDate(to)}`}</>
}
