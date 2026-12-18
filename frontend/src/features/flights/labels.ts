import type { CabinClass, FlightDetails, TripType } from '../../lib/types'

export const tripTypeLabels: Record<TripType, string> = { one_way: 'One-way', round_trip: 'Round trip', multi_city: 'Multi-city' }
export const cabinLabels: Record<CabinClass, string> = { economy: 'Economy', premium_economy: 'Premium economy', business: 'Business', first: 'First' }

/** Narrows a booking's untyped service_details to a flight itinerary. */
export function flightDetails(details: Record<string, unknown> | null | undefined): FlightDetails | null {
  if (!details || !Array.isArray(details.segments) || typeof details.trip_type !== 'string') return null
  return details as unknown as FlightDetails
}

/** "LOS → DXB" / "LOS ⇄ DXB" / "KAN → JED → DXB". */
export function routeSummary(d: FlightDetails): string {
  const s = d.segments
  if (!s.length) return ''
  if (d.trip_type === 'round_trip' && s.length >= 1) return `${s[0].origin} ⇄ ${s[0].destination}`
  return [s[0].origin, ...s.map((x) => x.destination)].join(' → ')
}

/** ISO 8601 duration (PT6H25M) → "6h 25m". */
export function formatDuration(iso: string | null | undefined): string {
  const m = iso?.match(/^P(?:(\d+)D)?T?(?:(\d+)H)?(?:(\d+)M)?/)
  if (!m) return ''
  const hours = Number(m[1] ?? 0) * 24 + Number(m[2] ?? 0)
  return [hours ? `${hours}h` : '', m[3] ? `${Number(m[3])}m` : ''].filter(Boolean).join(' ')
}
