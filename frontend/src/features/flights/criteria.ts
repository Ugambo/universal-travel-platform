import type { CabinClass, TripType } from '../../lib/types'

export interface FlightCriteria {
  trip_type: TripType
  cabin_class: CabinClass
  segments: Array<{ origin: string; destination: string; date: string; originLabel?: string; destinationLabel?: string }>
  return_date: string
  adults: number
  children: number
  infants: number
  flexible_dates: boolean
  preferred_airline: string
}

export const emptyCriteria = (): FlightCriteria => ({
  trip_type: 'round_trip', cabin_class: 'economy', segments: [{ origin: '', destination: '', date: '' }], return_date: '',
  adults: 1, children: 0, infants: 0, flexible_dates: false, preferred_airline: '',
})

/** The request body the API expects for a search, or as `details` on a booking request. */
export function criteriaPayload(c: FlightCriteria) {
  const segments = (c.trip_type === 'multi_city' ? c.segments : c.segments.slice(0, 1)).map(({ origin, destination, date }) => ({ origin, destination, date }))
  return {
    trip_type: c.trip_type, cabin_class: c.cabin_class, segments,
    ...(c.trip_type === 'round_trip' ? { return_date: c.return_date } : {}),
    flexible_dates: c.flexible_dates, preferred_airline: c.preferred_airline || null,
  }
}

/** Server validation keys arrive as "details.segments.0.origin" or "segments.0.origin". */
export function criteriaErrors(fieldErrors: Record<string, string[]>): Record<string, string> {
  const out: Record<string, string> = {}
  for (const [k, v] of Object.entries(fieldErrors)) out[k.replace(/^details\./, '')] = v[0]
  return out
}
