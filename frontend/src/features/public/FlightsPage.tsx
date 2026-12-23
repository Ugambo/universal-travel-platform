import { useEffect, useState } from 'react'
import { Link } from 'react-router'
import { useQuery } from '@tanstack/react-query'
import { CheckCircle2, Plane } from 'lucide-react'
import { Alert, Button, Field, Input, Spinner, Textarea } from '../../components/ui'
import { api, ensureCsrf, get, toApiError } from '../../lib/api'
import { setDocumentMeta } from '../../lib/branding'
import type { FlightAvailability, FlightSearchResult } from '../../lib/types'
import { useSession } from '../auth/session'
import { FlightCriteriaEditor, OfferCard, SearchFaresButton } from '../flights/shared'
import { criteriaErrors, criteriaPayload, emptyCriteria, type FlightCriteria } from '../flights/criteria'
import { useAgencySite } from '../site/SiteProvider'
import { NotFoundPage } from './NotFoundPage'
import { PageHero } from './ServicesPage'
import { Trans, useT } from '../../i18n/core'

interface Contact { first_name: string; last_name: string; email: string; phone: string; special_requests: string; website: string }

/**
 * Flight request. Without a connected flight provider this is an enquiry:
 * no fares are shown. With a live provider the customer may search fares and
 * attach one, but the request is still reviewed and quoted by the agency.
 */
export default function FlightsPage() {
  const t = useT()
  const { agency, services } = useAgencySite()
  const service = services.find((s) => s.key === 'flights')
  const { data: session } = useSession()
  const customer = session?.user.type === 'customer' ? session.user : null
  const [first, ...rest] = (customer?.name ?? '').split(' ')
  const [criteria, setCriteria] = useState<FlightCriteria>(emptyCriteria)
  const [contact, setContact] = useState<Contact>({ first_name: first ?? '', last_name: rest.join(' '), email: customer?.email ?? '', phone: customer?.phone ?? '', special_requests: '', website: '' })
  const [errors, setErrors] = useState<Record<string, string>>({})
  const [formError, setFormError] = useState<string | null>(null)
  const [submitting, setSubmitting] = useState(false)
  const [searching, setSearching] = useState(false)
  const [results, setResults] = useState<FlightSearchResult | null>(null)
  const [offerId, setOfferId] = useState<string | null>(null)
  const [done, setDone] = useState<{ reference: string; message: string } | null>(null)
  const availability = useQuery({ queryKey: ['flights', 'availability'], queryFn: () => get<FlightAvailability>('/flights/availability'), enabled: Boolean(service) })
  const live = availability.data?.mode === 'live'

  useEffect(() => { setDocumentMeta({ title: `${t('Flights')} · ${agency.name}` }) }, [agency.name, t])
  if (!service) return <NotFoundPage />

  const party = { adults: criteria.adults, children: criteria.children, infants: criteria.infants }
  const changeCriteria = (c: FlightCriteria) => { setCriteria(c); setResults(null); setOfferId(null) }

  async function search() {
    setSearching(true); setErrors({}); setFormError(null)
    try {
      await ensureCsrf()
      const res = await api.post<{ data: FlightSearchResult }>('/flights/search', { ...criteriaPayload(criteria), ...party })
      setResults(res.data.data); setOfferId(null)
    } catch (e) {
      const err = toApiError(e)
      setErrors(criteriaErrors(err.fieldErrors))
      if (!Object.keys(err.fieldErrors).length) setFormError(err.message)
    } finally { setSearching(false) }
  }

  async function submit(e: React.FormEvent) {
    e.preventDefault()
    setSubmitting(true); setErrors({}); setFormError(null)
    try {
      await ensureCsrf()
      const res = await api.post<{ message: string; data: { reference: string } }>('/bookings', {
        service_key: 'flights', ...party, ...contact, phone: contact.phone || null, special_requests: contact.special_requests || null,
        details: { ...criteriaPayload(criteria), ...(offerId ? { offer_id: offerId } : {}) },
      })
      setDone({ reference: res.data.data.reference, message: res.data.message })
      window.scrollTo?.({ top: 0 })
    } catch (e) {
      const err = toApiError(e)
      setErrors(criteriaErrors(err.fieldErrors))
      if (!Object.keys(err.fieldErrors).length || err.fieldErrors.details) setFormError(err.fieldErrors.details?.[0] ?? err.message)
      if (err.code === 'offer_unavailable') { setOfferId(null); setResults(null) }
    } finally { setSubmitting(false) }
  }

  const setC = (k: keyof Contact) => (e: React.ChangeEvent<HTMLInputElement | HTMLTextAreaElement>) => setContact({ ...contact, [k]: e.target.value })

  return (
    <>
      <PageHero title={service.name} subtitle={service.description ?? t('Tell us where you need to fly and our team will find suitable options.')} />
      <div className="mx-auto max-w-4xl px-4 py-12 sm:px-6">
        {done ? (
          <div role="status" className="rounded-2xl border border-emerald-200 bg-emerald-50 p-6">
            <CheckCircle2 className="size-8 text-emerald-600" aria-hidden />
            <h2 className="mt-3 text-lg font-semibold text-slate-900">{t('Flight request received')}</h2>
            <p className="mt-1 text-slate-700">{t('Your reference is')} <strong className="font-mono">{done.reference}</strong>.</p>
            <p className="mt-2 text-sm text-slate-600">{done.message} {t('No seats have been reserved and no ticket has been issued yet.')}</p>
            {customer
              ? <Link to={`/account/bookings/${done.reference}`} className="mt-4 inline-block font-medium text-brand-ink hover:underline">{t('Track it in your account')}</Link>
              : <p className="mt-3 text-sm text-slate-600"><Trans text="To track it online, {link} with the same e-mail address." values={{ link: <Link to="/register" className="font-medium text-brand-ink hover:underline">{t('create an account')}</Link> }} /></p>}
          </div>
        ) : (
          <form onSubmit={submit} noValidate aria-label={t('Flight request')} className="space-y-8">
            {availability.isLoading ? <Spinner /> : live ? (
              <Alert tone="info" title={t('Live fares available')}>
                {t('You can search current fares from {provider}. Fares change until a ticket is issued. Choosing one sends it to {agency} with your request: nothing is reserved, ticketed or charged online.', { provider: availability.data?.provider ?? '', agency: agency.name })}
              </Alert>
            ) : (
              <Alert tone="info" title={t('Flight enquiry')}>
                {t("We don't show live fares or sell tickets on this website. Send your itinerary and the {agency} team will check availability and reply with options and a quotation.", { agency: agency.name })}
              </Alert>
            )}
            {formError && <Alert>{formError}</Alert>}

            <section className="rounded-2xl border border-slate-200 bg-surface p-6">
              <h2 className="mb-4 flex items-center gap-2 text-lg font-semibold text-slate-900"><Plane className="size-5 text-brand-ink" aria-hidden /> {t('Your flights')}</h2>
              <FlightCriteriaEditor value={criteria} onChange={changeCriteria} errors={errors} airportsEndpoint="/airports" />
              {live && <div className="mt-4"><SearchFaresButton onClick={search} loading={searching} /></div>}
            </section>

            {results && (
              <section aria-label={t('Fares')} className="space-y-3">
                <h2 className="text-lg font-semibold text-slate-900">{results.offers.length ? t('{n} fares from {provider}', { n: results.offers.length, provider: results.provider ?? '' }) : t('No fares found')}</h2>
                {!results.offers.length && <p className="text-sm text-slate-600">{t('{provider} returned no fares for this search. You can still send the request and our team will look for options.', { provider: results.provider ?? '' })}</p>}
                {results.offers.slice(0, 20).map((o) => <OfferCard key={o.id} offer={o} selected={offerId === o.id} onSelect={() => setOfferId(offerId === o.id ? null : o.id)} />)}
                <p className="text-xs text-slate-500">{t('Prices are totals for all passengers as returned by {provider} at {time}. Choosing a fare is optional.', { provider: results.provider ?? '', time: new Date(results.searched_at).toLocaleTimeString() })}</p>
              </section>
            )}

            <section className="grid gap-4 rounded-2xl border border-slate-200 bg-surface p-6 sm:grid-cols-2">
              <h2 className="text-lg font-semibold text-slate-900 sm:col-span-2">{t('Your details')}</h2>
              <Field label={t('First name')} error={errors.first_name} required>{(p) => <Input {...p} autoComplete="given-name" value={contact.first_name} onChange={setC('first_name')} />}</Field>
              <Field label={t('Last name')} error={errors.last_name} required>{(p) => <Input {...p} autoComplete="family-name" value={contact.last_name} onChange={setC('last_name')} />}</Field>
              <Field label={t('E-mail')} error={errors.email} required>{(p) => <Input {...p} type="email" autoComplete="email" value={contact.email} onChange={setC('email')} />}</Field>
              <Field label={t('Phone')} error={errors.phone}>{(p) => <Input {...p} type="tel" autoComplete="tel" value={contact.phone} onChange={setC('phone')} />}</Field>
              <Field label={t('Anything else?')} error={errors.special_requests} className="sm:col-span-2">{(p) => <Textarea {...p} placeholder={t('Baggage, seating, special assistance…')} value={contact.special_requests} onChange={setC('special_requests')} />}</Field>
              <div className="hidden" aria-hidden><label>{t('Website')}<input tabIndex={-1} autoComplete="off" value={contact.website} onChange={setC('website')} /></label></div>
            </section>

            <div>
              <Button type="submit" size="lg" loading={submitting} icon={<Plane className="size-4" />}>{t('Send flight request')}</Button>
              <p className="mt-3 text-xs text-slate-500">{t('This is a request, not a booking. {agency} will confirm availability and price in a quotation before any payment.', { agency: agency.name })}</p>
            </div>
          </form>
        )}
      </div>
    </>
  )
}
