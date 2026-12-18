import { useState } from 'react'
import { useMutation } from '@tanstack/react-query'
import { Alert, Button } from '../../components/ui'
import { send, toApiError } from '../../lib/api'
import type { Booking } from '../../lib/types'
import { flightDetails } from '../flights/labels'
import { FlightCriteriaEditor } from '../flights/shared'
import { criteriaErrors, criteriaPayload, emptyCriteria, type FlightCriteria } from '../flights/criteria'

function fromBooking(b: Booking): FlightCriteria {
  const d = flightDetails(b.service_details)
  const base = { ...emptyCriteria(), adults: b.adults, children: b.children, infants: b.infants }
  if (!d) return base
  const legs = d.trip_type === 'round_trip' ? d.segments.slice(0, 1) : d.segments
  return {
    ...base, trip_type: d.trip_type, cabin_class: d.cabin_class, flexible_dates: Boolean(d.flexible_dates), preferred_airline: d.preferred_airline ?? '',
    segments: legs.map((s) => ({ origin: s.origin, destination: s.destination, date: s.date, originLabel: s.origin_name, destinationLabel: s.destination_name })),
    return_date: d.trip_type === 'round_trip' ? d.segments[1]?.date ?? '' : '',
  }
}

/** Staff edit of a flight request's itinerary (and passenger counts, which it depends on). */
export function FlightItineraryEditor({ b, onSaved, onCancel }: { b: Booking; onSaved: (b: Booking) => void; onCancel: () => void }) {
  const [criteria, setCriteria] = useState(() => fromBooking(b))
  const save = useMutation({
    mutationFn: () => send<Booking>('put', `/agency/bookings/${b.reference}`, {
      adults: criteria.adults, children: criteria.children, infants: criteria.infants, details: criteriaPayload(criteria),
    }),
    onSuccess: onSaved,
  })
  const error = save.isError ? toApiError(save.error) : null
  const errors = error ? criteriaErrors(error.fieldErrors) : {}
  const hadOffer = Boolean(flightDetails(b.service_details)?.offer)

  return (
    <form className="space-y-4" noValidate onSubmit={(e) => { e.preventDefault(); save.mutate() }} aria-label="Edit itinerary">
      {error && !Object.keys(error.fieldErrors).length && <Alert>{error.message}</Alert>}
      {hadOffer && <Alert tone="warning">Saving replaces the itinerary, including the fare the customer chose when requesting.</Alert>}
      <FlightCriteriaEditor value={criteria} onChange={setCriteria} errors={errors} airportsEndpoint="/agency/airports" minDate={undefined} />
      <div className="flex justify-end gap-2"><Button variant="secondary" onClick={onCancel}>Cancel</Button><Button type="submit" loading={save.isPending}>Save itinerary</Button></div>
    </form>
  )
}
