import { useEffect } from 'react'
import { Navigate, useSearchParams } from 'react-router'
import { setDocumentMeta } from '../../lib/branding'
import { useAgencySite } from '../site/SiteProvider'
import { BookingRequestForm } from './catalogue'
import { PageHero } from './ServicesPage'

/** General booking request for any enabled service (enquiry mode). */
export default function BookPage() {
  const { agency, services } = useAgencySite()
  const [params] = useSearchParams()
  useEffect(() => { setDocumentMeta({ title: `Request a booking · ${agency.name}` }) }, [agency.name])
  // Flights need an itinerary, which has its own form.
  if (services.some((s) => s.key === 'flights') && (params.get('service') === 'flights' || services.every((s) => s.key === 'flights'))) return <Navigate to="/flights" replace />
  const defaults = { service: params.get('service') ?? undefined, destination: params.get('destination') ?? undefined, date: params.get('date') ?? undefined, travellers: params.get('travellers') ?? undefined }

  return (
    <>
      <PageHero title="Request a booking" subtitle="Tell us what you need. We'll check availability and send you a quotation." />
      <div className="mx-auto max-w-3xl px-4 py-12 sm:px-6">
        {services.length === 0 ? <p className="text-slate-600">Online booking requests are not available at the moment.</p> : (
          <div className="rounded-2xl border border-slate-200 bg-white p-6 sm:p-8"><BookingRequestForm defaults={defaults} /></div>
        )}
      </div>
    </>
  )
}
