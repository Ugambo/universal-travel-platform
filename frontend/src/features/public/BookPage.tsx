import { useEffect } from 'react'
import { Navigate, useSearchParams } from 'react-router'
import { setDocumentMeta } from '../../lib/branding'
import { useAgencySite } from '../site/SiteProvider'
import { BookingRequestForm } from './BookingRequestForm'
import { PageHero } from './ServicesPage'
import { ownForms } from '../../lib/serviceForms'
import { useT } from '../../i18n'

/** General booking request for any enabled service (enquiry mode). */
export default function BookPage() {
  const { agency, services } = useAgencySite()
  const [params] = useSearchParams()
  const t = useT()
  useEffect(() => { setDocumentMeta({ title: `${t('Request a booking')} · ${agency.name}` }) }, [agency.name, t])
  // Flights and hotels have their own request pages.
  const requested = params.get('service') ?? ''
  const own = services.filter((s) => s.key in ownForms)
  if (requested in ownForms && own.some((s) => s.key === requested)) return <Navigate to={ownForms[requested]} replace />
  if (own.length === 1 && services.length === 1) return <Navigate to={ownForms[own[0].key]} replace />
  const defaults = { service: params.get('service') ?? undefined, destination: params.get('destination') ?? undefined, date: params.get('date') ?? undefined, travellers: params.get('travellers') ?? undefined }

  return (
    <>
      <PageHero title={t('Request a booking')} subtitle={t("Tell us what you need. We'll check availability and send you a quotation.")} />
      <div className="mx-auto max-w-3xl px-4 py-12 sm:px-6">
        {services.length === 0 ? <p className="text-slate-600">{t('Online booking requests are not available at the moment.')}</p> : (
          <div className="rounded-2xl border border-slate-200 bg-surface p-6 sm:p-8"><BookingRequestForm defaults={defaults} /></div>
        )}
      </div>
    </>
  )
}
