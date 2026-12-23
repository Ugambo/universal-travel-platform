import type { ReactNode } from 'react'
import { Card } from '../../components/ui'
import type { Booking } from '../../lib/types'
import { flightDetails } from '../flights/labels'
import { FlightItinerary } from '../flights/shared'
import { hotelStay } from '../hotels/labels'
import { HotelStay } from '../hotels/shared'
import { coverDetails } from '../insurance/labels'
import { InsuranceCover } from '../insurance/shared'
import { useT } from '../../i18n/core'

/** Structured request details for services that capture them (flights, …). */
export function ServiceDetailsCard({ b, staff = false, actions }: { b: Booking; staff?: boolean; actions?: ReactNode }) {
  const t = useT()
  if (b.service_key === 'flights') {
    const details = flightDetails(b.service_details)
    if (!details && !staff) return null
    return (
      <Card title={t('Flight itinerary')} actions={actions}>
        {details ? <FlightItinerary details={details} staff={staff} /> : <p className="text-sm text-slate-600">{t('No itinerary was captured with this request.')}</p>}
      </Card>
    )
  }
  if (b.service_key === 'hotels') {
    const details = hotelStay(b.service_details)
    if (!details && !staff) return null
    return (
      <Card title={t('Hotel stay')} actions={actions}>
        {details ? <HotelStay details={details} staff={staff} /> : <p className="text-sm text-slate-600">{t('No stay details were captured with this request.')}</p>}
      </Card>
    )
  }
  if (b.service_key === 'travel_insurance') {
    const details = coverDetails(b.service_details)
    if (!details && !staff) return null
    return (
      <Card title={t('Insurance cover')} actions={actions}>
        {details ? <InsuranceCover details={details} staff={staff} /> : <p className="text-sm text-slate-600">{t('No cover details were captured with this request.')}</p>}
      </Card>
    )
  }
  return null
}
