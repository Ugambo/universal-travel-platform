import { useState } from 'react'
import { useForm } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { z } from '../../lib/zod'
import { CalendarDays, CheckCircle2 } from 'lucide-react'
import { Alert, Button, Field, Input, Select, Textarea } from '../../components/ui'
import { api, ensureCsrf } from '../../lib/api'
import { applyServerErrors } from '../../lib/forms'
import { Link } from 'react-router'
import type { TourPackage } from '../../lib/types'
import { ownForms } from '../../lib/serviceForms'
import { useSession } from '../auth/session'
import { useAgencySite } from '../site/SiteProvider'
import { useLanguage } from '../../i18n'

// The booking request form lives apart from catalogue.tsx so the public layout and
// package lists do not load the form libraries until a form is shown.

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
  const { lang, t } = useLanguage()
  const e = (m?: string) => (m ? t(m) : undefined)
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
        locale: lang,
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
        <h3 className="mt-3 text-lg font-semibold text-slate-900">{t('Request received')}</h3>
        <p className="mt-1 text-slate-700">{t('Your reference is')} <strong className="font-mono">{done.reference}</strong>.</p>
        <p className="mt-2 text-sm text-slate-600">{done.message}</p>
        {customer
          ? <Link to={`/account/bookings/${done.reference}`} className="mt-4 inline-block font-medium text-brand-ink hover:underline">{t('Track it in your account')}</Link>
          : <p className="mt-3 text-sm text-slate-600">{t('To track it online,')} <Link to="/register" className="font-medium text-brand-ink hover:underline">{t('create an account')}</Link> {t('with the same e-mail address and confirm it.')}</p>}
      </div>
    )
  }

  const min = today()
  return (
    <form onSubmit={onSubmit} noValidate className="grid gap-4 sm:grid-cols-2" aria-label={t('Booking request')}>
      {formError && <div className="sm:col-span-2"><Alert>{formError}</Alert></div>}
      {!pkg && allServices.some((s) => s.key in ownForms) && (
        <p className="text-sm text-slate-600 sm:col-span-2">
          {allServices.filter((s) => s.key in ownForms).map((s, i) => <span key={s.key}>{i > 0 && ' · '}{t('Need {service}? Use the', { service: s.name.toLowerCase() })} <Link to={ownForms[s.key]} className="font-medium text-brand-ink hover:underline">{s.name.toLowerCase()} {t('request form')}</Link>.</span>)}
        </p>
      )}
      {!pkg && (
        <>
          <Field label={t('Service')} error={e(errors.service_key?.message)} required>{(p) => (
            <Select {...p} {...register('service_key')}>{services.map((s) => <option key={s.key} value={s.key}>{s.name}</option>)}</Select>
          )}</Field>
          <Field label={t('Destination')} error={e(errors.destination_text?.message)}>{(p) => <Input {...p} placeholder={t('City or country')} {...register('destination_text')} />}</Field>
        </>
      )}
      <Field label={t('Departure date')} error={e(errors.travel_date?.message)}>{(p) => <Input {...p} type="date" min={min} {...register('travel_date')} />}</Field>
      <Field label={t('Return date')} error={e(errors.return_date?.message)}>{(p) => <Input {...p} type="date" min={min} {...register('return_date')} />}</Field>
      <div className="grid grid-cols-3 gap-3 sm:col-span-2">
        <Field label={t('Adults')} error={e(errors.adults?.message)} required>{(p) => <Input {...p} type="number" min={1} max={50} {...register('adults')} />}</Field>
        <Field label={t('Children')} error={e(errors.children?.message)} hint={t('2–11 yrs')}>{(p) => <Input {...p} type="number" min={0} max={50} {...register('children')} />}</Field>
        <Field label={t('Infants')} error={e(errors.infants?.message)} hint={t('Under 2')}>{(p) => <Input {...p} type="number" min={0} max={20} {...register('infants')} />}</Field>
      </div>
      <Field label={t('First name')} error={e(errors.first_name?.message)} required>{(p) => <Input {...p} autoComplete="given-name" {...register('first_name')} />}</Field>
      <Field label={t('Last name')} error={e(errors.last_name?.message)} required>{(p) => <Input {...p} autoComplete="family-name" {...register('last_name')} />}</Field>
      <Field label={t('E-mail')} error={e(errors.email?.message)} required>{(p) => <Input {...p} type="email" autoComplete="email" {...register('email')} />}</Field>
      <Field label={t('Phone')} error={e(errors.phone?.message)}>{(p) => <Input {...p} type="tel" autoComplete="tel" {...register('phone')} />}</Field>
      <Field label={t('Special requests')} error={e(errors.special_requests?.message)} className="sm:col-span-2">{(p) => <Textarea {...p} placeholder={t('Dietary needs, accessibility, room preferences…')} {...register('special_requests')} />}</Field>
      <div className="hidden" aria-hidden><label>Website<input tabIndex={-1} autoComplete="off" {...register('website')} /></label></div>
      <div className="sm:col-span-2">
        <Button type="submit" size="lg" loading={isSubmitting} icon={<CalendarDays className="size-4" />}>{t('Send booking request')}</Button>
        <p className="mt-3 text-xs text-slate-500">{t('This is a request, not a confirmed booking. {agency} will confirm availability and price in a quotation before any payment.', { agency: agency.name })}</p>
      </div>
    </form>
  )
}
