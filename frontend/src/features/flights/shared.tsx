import { useEffect, useId, useRef, useState } from 'react'
import { useQuery } from '@tanstack/react-query'
import { ArrowRight, Plane, Plus, Search, Trash2 } from 'lucide-react'
import { Alert, Badge, Button, Checkbox, Field, Input, Select, cx } from '../../components/ui'
import { get } from '../../lib/api'
import { formatDate, formatDateTime, formatMoney } from '../../lib/format'
import type { Airport, CabinClass, FlightDetails, FlightOffer, TripType } from '../../lib/types'
import { cabinLabels, formatDuration, tripTypeLabels } from './labels'
import type { FlightCriteria } from './criteria'
import { useT } from '../../i18n/core'

const today = () => new Date().toISOString().slice(0, 10)

/**
 * Airport picker backed by the reference airport list. The value is the IATA
 * code; typing exactly three letters is accepted as a code.
 */
export function AirportInput({ id, value, label: initialLabel, onChange, endpoint, invalid, describedBy, placeholder }: {
  id: string; value: string; label?: string; onChange: (code: string, label: string) => void; endpoint: string
  invalid?: boolean; describedBy?: string; placeholder?: string
}) {
  const t = useT()
  const [text, setText] = useState(initialLabel || value)
  const [term, setTerm] = useState('')
  // Follow changes made outside the box (e.g. the next leg starting where the previous one ends).
  const [shown, setShown] = useState(value)
  if (value !== shown) {
    setShown(value)
    if (value && !text.toUpperCase().includes(value)) setText(initialLabel || value)
  }
  const [open, setOpen] = useState(false)
  const [active, setActive] = useState(0)
  const listId = useId()
  const blurTimer = useRef<ReturnType<typeof setTimeout>>(undefined)

  useEffect(() => {
    const t = setTimeout(() => setTerm(text.trim()), 250)
    return () => clearTimeout(t)
  }, [text])
  const results = useQuery({
    queryKey: ['airports', endpoint, term],
    queryFn: () => get<Airport[]>(endpoint, { q: term }),
    enabled: open && term.length >= 2,
    staleTime: 5 * 60_000,
  })
  const options = open && term.length >= 2 ? results.data ?? [] : []

  function choose(a: Airport) {
    const label = `${a.city} (${a.iata})`
    setText(label)
    onChange(a.iata, label)
    setOpen(false)
  }

  return (
    <div className="relative">
      <Input
        id={id} role="combobox" aria-autocomplete="list" aria-expanded={options.length > 0} aria-controls={listId}
        aria-activedescendant={options.length ? `${listId}-${active}` : undefined} aria-invalid={invalid || undefined} aria-describedby={describedBy}
        autoComplete="off" placeholder={placeholder ?? t('City or airport code')} value={text}
        onChange={(e) => {
          const v = e.target.value
          setText(v); setOpen(true); setActive(0)
          onChange(/^[A-Za-z]{3}$/.test(v.trim()) ? v.trim().toUpperCase() : '', v)
        }}
        onFocus={() => setOpen(true)}
        onBlur={() => { blurTimer.current = setTimeout(() => setOpen(false), 150) }}
        onKeyDown={(e) => {
          if (!options.length) return
          if (e.key === 'ArrowDown') { e.preventDefault(); setActive((a) => Math.min(a + 1, options.length - 1)) }
          else if (e.key === 'ArrowUp') { e.preventDefault(); setActive((a) => Math.max(a - 1, 0)) }
          else if (e.key === 'Enter') { e.preventDefault(); choose(options[active]) }
          else if (e.key === 'Escape') setOpen(false)
        }}
      />
      {options.length > 0 && (
        <ul id={listId} role="listbox" className="absolute z-20 mt-1 max-h-72 w-full overflow-auto rounded-lg border border-slate-200 bg-surface py-1 shadow-lg">
          {options.map((a, i) => (
            <li
              key={a.iata} id={`${listId}-${i}`} role="option" aria-selected={i === active}
              onMouseDown={(e) => { e.preventDefault(); clearTimeout(blurTimer.current); choose(a) }}
              className={cx('cursor-pointer px-3 py-2 text-sm', i === active ? 'bg-brand-soft' : 'hover:bg-slate-50')}
            >
              <span className="font-mono font-semibold text-slate-900">{a.iata}</span> <span className="text-slate-800">{a.city}</span>
              <span className="block truncate text-xs text-slate-500">{a.name} · {a.country_code}</span>
            </li>
          ))}
        </ul>
      )}
    </div>
  )
}

export function FlightCriteriaEditor({ value, onChange, errors, airportsEndpoint, minDate = today() }: {
  value: FlightCriteria; onChange: (c: FlightCriteria) => void; errors: Record<string, string>; airportsEndpoint: string; minDate?: string | undefined
}) {
  const t = useT()
  const uid = useId()
  const set = (patch: Partial<FlightCriteria>) => onChange({ ...value, ...patch })
  const setSegment = (i: number, patch: Partial<FlightCriteria['segments'][number]>) => set({
    segments: value.segments.map((s, n) => {
      if (n === i) return { ...s, ...patch }
      // A multi-city leg with no origin yet starts where the previous leg lands.
      if (n === i + 1 && patch.destination && !s.origin) return { ...s, origin: patch.destination, originLabel: patch.destinationLabel }
      return s
    }),
  })
  const legs = value.trip_type === 'multi_city' ? value.segments : value.segments.slice(0, 1)

  function setTrip(trip: TripType) {
    let segments = value.segments
    if (trip === 'multi_city' && segments.length < 2) segments = [...segments, { origin: segments[0]?.destination ?? '', destination: '', date: '', originLabel: segments[0]?.destinationLabel }]
    set({ trip_type: trip, segments })
  }

  return (
    <div className="grid gap-4">
      <fieldset>
        <legend className="mb-2 text-sm font-medium text-slate-700">{t('Trip type')}</legend>
        <div className="flex flex-wrap gap-2">
          {(Object.keys(tripTypeLabels) as TripType[]).map((trip) => (
            <label key={trip} className={cx('cursor-pointer rounded-full px-4 py-1.5 text-sm ring-1', value.trip_type === trip ? 'bg-brand text-on-brand ring-brand' : 'text-slate-700 ring-slate-300 hover:bg-slate-50')}>
              <input type="radio" name={`${uid}-trip`} value={trip} checked={value.trip_type === trip} onChange={() => setTrip(trip)} className="sr-only" />
              {t(tripTypeLabels[trip])}
            </label>
          ))}
        </div>
      </fieldset>
      {errors.segments && <Alert>{errors.segments}</Alert>}

      {legs.map((s, i) => (
        <div key={i} className="grid gap-3 rounded-xl border border-slate-200 p-4 sm:grid-cols-[1fr_1fr_auto] lg:grid-cols-[1fr_1fr_11rem_auto]">
          {value.trip_type === 'multi_city' && <p className="text-sm font-semibold text-slate-700 sm:col-span-3 lg:col-span-4">{t('Flight')} {i + 1}</p>}
          <Field label={t('From')} error={errors[`segments.${i}.origin`]} required>{(p) => (
            <AirportInput id={p.id} describedBy={p['aria-describedby']} invalid={Boolean(errors[`segments.${i}.origin`])} endpoint={airportsEndpoint}
              value={s.origin} label={s.originLabel} onChange={(code, label) => setSegment(i, { origin: code, originLabel: label })} />
          )}</Field>
          <Field label={t('To')} error={errors[`segments.${i}.destination`]} required>{(p) => (
            <AirportInput id={p.id} describedBy={p['aria-describedby']} invalid={Boolean(errors[`segments.${i}.destination`])} endpoint={airportsEndpoint}
              value={s.destination} label={s.destinationLabel} onChange={(code, label) => setSegment(i, { destination: code, destinationLabel: label })} />
          )}</Field>
          <Field label={value.trip_type === 'round_trip' ? t('Depart') : t('Date')} error={errors[`segments.${i}.date`]} required>{(p) => (
            <Input {...p} type="date" min={minDate} value={s.date} onChange={(e) => setSegment(i, { date: e.target.value })} />
          )}</Field>
          {value.trip_type === 'round_trip' && (
            <Field label={t('Return')} error={errors.return_date} required>{(p) => (
              <Input {...p} type="date" min={s.date || minDate} value={value.return_date} onChange={(e) => set({ return_date: e.target.value })} />
            )}</Field>
          )}
          {value.trip_type === 'multi_city' && (
            <div className="flex items-end">
              <Button variant="ghost" size="sm" disabled={value.segments.length <= 2} icon={<Trash2 className="size-4" />}
                onClick={() => set({ segments: value.segments.filter((_, n) => n !== i) })} aria-label={t('Remove flight {n}', { n: i + 1 })}>{t('Remove')}</Button>
            </div>
          )}
        </div>
      ))}
      {value.trip_type === 'multi_city' && value.segments.length < 6 && (
        <div><Button variant="secondary" size="sm" icon={<Plus className="size-4" />} onClick={() => {
          const last = value.segments[value.segments.length - 1]
          set({ segments: [...value.segments, { origin: last?.destination ?? '', originLabel: last?.destinationLabel, destination: '', date: '' }] })
        }}>{t('Add another flight')}</Button></div>
      )}

      <div className="grid gap-3 sm:grid-cols-4">
        <Field label={t('Adults')} hint={t('12+ yrs')} error={errors.adults ?? errors.passengers} required>{(p) => <Input {...p} type="number" min={1} max={9} value={value.adults} onChange={(e) => set({ adults: Number(e.target.value) })} />}</Field>
        <Field label={t('Children')} hint={t('2–11 yrs')} error={errors.children}>{(p) => <Input {...p} type="number" min={0} max={8} value={value.children} onChange={(e) => set({ children: Number(e.target.value) })} />}</Field>
        <Field label={t('Infants')} hint={t('Under 2, on lap')} error={errors.infants}>{(p) => <Input {...p} type="number" min={0} max={4} value={value.infants} onChange={(e) => set({ infants: Number(e.target.value) })} />}</Field>
        <Field label={t('Class')} error={errors.cabin_class} required>{(p) => (
          <Select {...p} value={value.cabin_class} onChange={(e) => set({ cabin_class: e.target.value as CabinClass })}>
            {(Object.keys(cabinLabels) as CabinClass[]).map((c) => <option key={c} value={c}>{t(cabinLabels[c])}</option>)}
          </Select>
        )}</Field>
      </div>
      <div className="grid gap-3 sm:grid-cols-2">
        <Field label={t('Preferred airline')} hint={t('Optional')} error={errors.preferred_airline}>{(p) => <Input {...p} maxLength={100} value={value.preferred_airline} onChange={(e) => set({ preferred_airline: e.target.value })} />}</Field>
        <div className="flex items-end pb-1"><Checkbox label={t('My dates are flexible')} checked={value.flexible_dates} onChange={(e) => set({ flexible_dates: e.target.checked })} /></div>
      </div>
    </div>
  )
}

const time = (v: string | null) => (v ? new Date(v).toLocaleTimeString(undefined, { hour: '2-digit', minute: '2-digit' }) : '')

export function OfferCard({ offer, selected, onSelect, actionLabel = 'Choose this fare' }: { offer: FlightOffer; selected?: boolean; onSelect?: () => void; actionLabel?: string }) {
  const t = useT()
  return (
    <article className={cx('rounded-xl border p-4', selected ? 'border-brand ring-2 ring-brand/30' : 'border-slate-200')} aria-label={`${offer.airline ?? t('Fare')} ${formatMoney(offer.total_amount, offer.currency)}`}>
      <div className="flex flex-wrap items-start justify-between gap-3">
        <div className="min-w-0 flex-1 space-y-2">
          <p className="font-semibold text-slate-900">{offer.airline ?? t('Airline not stated')}{offer.cabin_class && <span className="font-normal text-slate-500"> · {offer.cabin_class}</span>}</p>
          {offer.slices.map((s, i) => (
            <div key={i} className="flex flex-wrap items-center gap-x-2 text-sm text-slate-700">
              <span className="font-mono">{s.origin}</span> <span>{time(s.departing_at)}</span>
              <ArrowRight className="size-3.5 text-slate-500" aria-label={t('to')} />
              <span className="font-mono">{s.destination}</span> <span>{time(s.arriving_at)}</span>
              <span className="text-slate-500">· {formatDate(s.departing_at)} · {formatDuration(s.duration)} · {s.stops === 0 ? t('Direct') : t(s.stops === 1 ? '{n} stop' : '{n} stops', { n: s.stops })}</span>
              <span className="text-xs text-slate-500">({s.segments.map((x) => x.flight_number).filter(Boolean).join(', ')})</span>
            </div>
          ))}
          <div className="flex flex-wrap gap-2">
            {offer.refundable !== null && <Badge tone={offer.refundable ? 'green' : 'gray'}>{offer.refundable ? t('Refundable') : t('Non-refundable')}</Badge>}
            {offer.changeable !== null && <Badge tone={offer.changeable ? 'green' : 'gray'}>{offer.changeable ? t('Changes allowed') : t('No changes')}</Badge>}
            {!offer.live && <Badge tone="yellow">{t('Sandbox / test fare')}</Badge>}
          </div>
        </div>
        <div className="text-right">
          <p className="text-xl font-semibold text-slate-900">{formatMoney(offer.total_amount, offer.currency)}</p>
          <p className="text-xs text-slate-500">{t('total, all passengers')}</p>
          {offer.expires_at && <p className="text-xs text-slate-500">{t('Price held by airline until')} {formatDateTime(offer.expires_at)}</p>}
          {onSelect && <Button className="mt-2" size="sm" variant={selected ? 'primary' : 'secondary'} onClick={onSelect} aria-pressed={selected}>{selected ? t('Selected') : t(actionLabel)}</Button>}
        </div>
      </div>
    </article>
  )
}

/** Itinerary captured with a flight request, with the provider fare if one was chosen. */
export function FlightItinerary({ details, staff = false }: { details: FlightDetails; staff?: boolean }) {
  const t = useT()
  const offer = details.offer
  return (
    <div className="space-y-4 text-sm">
      <p className="text-slate-600">
        <Plane className="mr-1 inline size-4 text-slate-500" aria-hidden />
        {t(tripTypeLabels[details.trip_type])} · {t(cabinLabels[details.cabin_class] ?? details.cabin_class)}
        {details.flexible_dates && t(' · flexible dates')}
        {details.preferred_airline && ` · ${t('prefers {airline}', { airline: details.preferred_airline })}`}
      </p>
      <ol className="space-y-2">
        {details.segments.map((s, i) => (
          <li key={i} className="flex flex-wrap items-center gap-2 rounded-lg bg-slate-50 px-3 py-2">
            <span className="font-medium text-slate-900">{s.origin_name ?? s.origin}</span>
            <ArrowRight className="size-3.5 text-slate-500" aria-label={t('to')} />
            <span className="font-medium text-slate-900">{s.destination_name ?? s.destination}</span>
            <span className="ml-auto text-slate-600">{formatDate(s.date)}</span>
          </li>
        ))}
      </ol>
      {offer && (
        <div className="rounded-lg border border-slate-200 p-3">
          <p className="font-medium text-slate-900">{t('Fare chosen when requesting')}</p>
          <p className="mt-1 text-slate-700">
            {offer.airline ?? t('Airline not stated')} · {formatMoney(offer.total_amount, offer.currency)}
            {offer.provider_label && <> {t('· from')} {offer.provider_label}</>}
            {offer.fetched_at && <> {t('· checked')} {formatDateTime(offer.fetched_at)}</>}
          </p>
          {offer.sandbox && <p className="mt-1"><Badge tone="yellow">{t('Sandbox / test fare')}</Badge></p>}
          <p className="mt-2 text-xs text-slate-500">
            {staff
              ? `Provider offer ${offer.id}. Fares change until ticketed: re-check the price before quoting. Nothing has been reserved or ticketed with the airline.`
              : t('This fare was shown by the airline at the time of your request and can change. Nothing has been reserved or ticketed yet: the agency will confirm the final price in a quotation.')}
          </p>
        </div>
      )}
    </div>
  )
}

/** Shared state + call for a fare search, used by the public page and the staff dashboard. */
export function SearchFaresButton({ onClick, loading }: { onClick: () => void; loading: boolean }) {
  const t = useT()
  return <Button variant="secondary" icon={<Search className="size-4" />} loading={loading} onClick={onClick}>{t('Search fares')}</Button>
}
