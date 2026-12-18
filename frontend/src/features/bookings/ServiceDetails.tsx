import type { ReactNode } from 'react'
import { Card } from '../../components/ui'
import type { Booking } from '../../lib/types'
import { flightDetails } from '../flights/labels'
import { FlightItinerary } from '../flights/shared'

/** Structured request details for services that capture them (flights, …). */
export function ServiceDetailsCard({ b, staff = false, actions }: { b: Booking; staff?: boolean; actions?: ReactNode }) {
  if (b.service_key === 'flights') {
    const details = flightDetails(b.service_details)
    if (!details && !staff) return null
    return (
      <Card title="Flight itinerary" actions={actions}>
        {details ? <FlightItinerary details={details} staff={staff} /> : <p className="text-sm text-slate-600">No itinerary was captured with this request.</p>}
      </Card>
    )
  }
  return null
}
