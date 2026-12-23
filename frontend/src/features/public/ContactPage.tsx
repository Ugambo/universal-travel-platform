import { useState } from 'react'
import { useForm } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { z } from '../../lib/zod'
import { useSearchParams } from 'react-router'
import { Clock, Mail, MapPin, MessageCircle, Phone } from 'lucide-react'
import { Alert, Button, Field, Input, Select, Textarea } from '../../components/ui'
import { api, ensureCsrf } from '../../lib/api'
import { applyServerErrors } from '../../lib/forms'
import { useAgencySite } from '../site/SiteProvider'
import { whatsappLink } from './PublicLayout'
import { PageHero } from './ServicesPage'
import { useT } from '../../i18n'

const schema = z.object({
  name: z.string().trim().min(2, 'Enter your name').max(150),
  email: z.email('Enter a valid e-mail address'),
  phone: z.string().max(50).optional(),
  service_key: z.string().optional(),
  subject: z.string().max(200).optional(),
  travel_date: z.string().optional(),
  travellers: z.string().optional(),
  message: z.string().trim().min(10, 'Please give us a few more details (at least 10 characters)').max(5000),
  website: z.string().max(0).optional(),
})
type Values = z.infer<typeof schema>

export default function ContactPage() {
  const { agency, settings, services } = useAgencySite()
  const [params] = useSearchParams()
  const t = useT()
  const e = (m?: string) => (m ? t(m) : undefined)
  const [reference, setReference] = useState<string | null>(null)
  const [formError, setFormError] = useState<string | null>(null)
  const destination = params.get('destination')
  const { register, handleSubmit, setError, reset, formState: { errors, isSubmitting } } = useForm<Values>({
    resolver: zodResolver(schema),
    defaultValues: {
      service_key: params.get('service') ?? '',
      travel_date: params.get('date') ?? '',
      travellers: params.get('travellers') ?? '',
      subject: destination ? `Trip to ${destination}` : '',
      message: destination ? `I'm interested in travelling to ${destination}.` : '',
    },
  })

  const onSubmit = handleSubmit(async (v) => {
    setFormError(null)
    try {
      await ensureCsrf()
      const res = await api.post<{ data: { reference: string } }>('/contact', {
        ...v,
        service_key: v.service_key || null,
        travel_date: v.travel_date || null,
        travellers: v.travellers ? Number(v.travellers) : null,
      })
      setReference(res.data.data.reference)
      reset()
    } catch (e) {
      const err = applyServerErrors(e, setError)
      if (!Object.keys(err.fieldErrors).length) setFormError(err.message)
    }
  })

  const today = new Date().toISOString().slice(0, 10)

  return (
    <>
      <PageHero title={t('Contact us')} subtitle={t("Tell us about your travel plans and we'll get back to you.")} />
      <div className="mx-auto grid max-w-7xl gap-10 px-4 py-16 sm:px-6 lg:grid-cols-3">
        <div className="lg:col-span-2">
          {reference ? (
            <Alert tone="success" title={t('Enquiry received')}>{t('Thank you. Your reference is')} <strong>{reference}</strong>. {t('The team will contact you shortly.')}</Alert>
          ) : (
            <form onSubmit={onSubmit} noValidate className="grid gap-4 rounded-2xl border border-slate-200 bg-surface p-6 sm:grid-cols-2">
              {formError && <div className="sm:col-span-2"><Alert>{formError}</Alert></div>}
              <Field label={t('Full name')} error={e(errors.name?.message)} required>{(p) => <Input {...p} autoComplete="name" {...register('name')} />}</Field>
              <Field label={t('E-mail')} error={e(errors.email?.message)} required>{(p) => <Input {...p} type="email" autoComplete="email" {...register('email')} />}</Field>
              <Field label={t('Phone')} error={e(errors.phone?.message)}>{(p) => <Input {...p} type="tel" autoComplete="tel" {...register('phone')} />}</Field>
              <Field label={t('Service')} error={e(errors.service_key?.message)}>{(p) => (
                <Select {...p} {...register('service_key')}>
                  <option value="">{t('General enquiry')}</option>
                  {services.map((s) => <option key={s.key} value={s.key}>{s.name}</option>)}
                </Select>
              )}</Field>
              <Field label={t('Travel date')} error={e(errors.travel_date?.message)}>{(p) => <Input {...p} type="date" min={today} {...register('travel_date')} />}</Field>
              <Field label={t('Travellers')} error={e(errors.travellers?.message)}>{(p) => <Input {...p} type="number" min={1} max={500} {...register('travellers')} />}</Field>
              <Field label={t('Subject')} error={e(errors.subject?.message)} className="sm:col-span-2">{(p) => <Input {...p} {...register('subject')} />}</Field>
              <Field label={t('Message')} error={e(errors.message?.message)} required className="sm:col-span-2">{(p) => <Textarea {...p} rows={6} {...register('message')} />}</Field>
              <div className="hidden" aria-hidden><label>Website<input tabIndex={-1} autoComplete="off" {...register('website')} /></label></div>
              <div className="sm:col-span-2"><Button type="submit" size="lg" loading={isSubmitting}>{t('Send enquiry')}</Button></div>
            </form>
          )}
        </div>
        <aside className="space-y-4 text-sm text-slate-700">
          <div className="rounded-2xl border border-slate-200 bg-surface p-6">
            <h2 className="font-semibold text-slate-900">{agency.name}</h2>
            <ul className="mt-4 space-y-3">
              {agency.contact.address.length > 0 && <li className="flex gap-3"><MapPin className="size-4 shrink-0 text-brand-ink" aria-hidden />{agency.contact.address.join(', ')}</li>}
              {agency.contact.phone && <li className="flex gap-3"><Phone className="size-4 shrink-0 text-brand-ink" aria-hidden /><a href={`tel:${agency.contact.phone}`}>{agency.contact.phone}</a></li>}
              {agency.contact.email && <li className="flex gap-3"><Mail className="size-4 shrink-0 text-brand-ink" aria-hidden /><a className="break-all" href={`mailto:${agency.contact.email}`}>{agency.contact.email}</a></li>}
              {agency.contact.whatsapp && <li className="flex gap-3"><MessageCircle className="size-4 shrink-0 text-brand-ink" aria-hidden /><a href={whatsappLink(agency.contact.whatsapp)} target="_blank" rel="noopener noreferrer">WhatsApp {agency.contact.whatsapp}</a></li>}
              {settings.website.office_hours && <li className="flex gap-3"><Clock className="size-4 shrink-0 text-brand-ink" aria-hidden />{settings.website.office_hours}</li>}
            </ul>
          </div>
          {settings.website.google_maps_embed_url && (
            <iframe title={t('Map of {agency}', { agency: agency.name })} src={settings.website.google_maps_embed_url} className="h-64 w-full rounded-2xl border-0" loading="lazy" referrerPolicy="no-referrer-when-downgrade" sandbox="allow-scripts allow-same-origin allow-popups" />
          )}
        </aside>
      </div>
    </>
  )
}
