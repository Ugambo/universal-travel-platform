import { useState } from 'react'
import { Link } from 'react-router'
import { BedDouble, CheckCircle2 } from 'lucide-react'
import { Alert, Button, Field, Input, Select, Textarea } from '../../components/ui'
import { api, ensureCsrf, toApiError } from '../../lib/api'
import { formatMoney } from '../../lib/format'
import type { Hotel } from '../../lib/types'
import { useSession } from '../auth/session'
import { useAgencySite } from '../site/SiteProvider'
import { boardLabels, nightsBetween, roomFits } from './labels'
import { Trans, useT } from '../../i18n/core'

export interface StayDefaults { check_in?: string; check_out?: string; rooms?: string; adults?: string; children?: string; room?: string }

const today = () => new Date().toISOString().slice(0, 10)

/**
 * Hotel stay request (enquiry). With a hotel, the customer may pick a room
 * category; without one, they describe where they want to stay. Either way
 * the agency confirms availability and price in a quotation.
 */
export function HotelRequestForm({ hotel, defaults, roomId, onRoomChange }: { hotel?: Hotel; defaults?: StayDefaults; roomId?: string; onRoomChange?: (id: string) => void }) {
  const t = useT()
  const { agency } = useAgencySite()
  const { data: session } = useSession()
  const customer = session?.user.type === 'customer' ? session.user : null
  const [first, ...rest] = (customer?.name ?? '').split(' ')
  const [v, setV] = useState({
    destination: '', star_rating: '', board_basis: '', check_in: defaults?.check_in ?? '', check_out: defaults?.check_out ?? '',
    rooms: defaults?.rooms ?? '1', adults: defaults?.adults ?? '2', children: defaults?.children ?? '0', infants: '0',
    first_name: first ?? '', last_name: rest.join(' '), email: customer?.email ?? '', phone: customer?.phone ?? '', special_requests: '', website: '',
  })
  const [ownRoom, setOwnRoom] = useState(defaults?.room ?? '')
  const room = roomId ?? ownRoom
  const setRoom = (id: string) => (onRoomChange ? onRoomChange(id) : setOwnRoom(id))
  const [errors, setErrors] = useState<Record<string, string>>({})
  const [formError, setFormError] = useState<string | null>(null)
  const [busy, setBusy] = useState(false)
  const [done, setDone] = useState<{ reference: string; message: string } | null>(null)
  const set = (k: keyof typeof v) => (e: React.ChangeEvent<HTMLInputElement | HTMLSelectElement | HTMLTextAreaElement>) => setV({ ...v, [k]: e.target.value })

  const rooms = (hotel?.rooms ?? []).filter((r) => r.availability !== 'sold_out')
  const chosen = rooms.find((r) => String(r.id) === room)
  const nights = nightsBetween(v.check_in, v.check_out)
  const estimate = chosen?.price_per_night && nights ? Number(chosen.price_per_night) * nights * Number(v.rooms || 0) : null
  const fits = chosen ? roomFits(chosen, Number(v.rooms), Number(v.adults), Number(v.children)) : true

  async function submit(e: React.FormEvent) {
    e.preventDefault()
    setBusy(true); setErrors({}); setFormError(null)
    try {
      await ensureCsrf()
      const res = await api.post<{ message: string; data: { reference: string } }>('/bookings', {
        service_key: 'hotels', adults: Number(v.adults), children: Number(v.children), infants: Number(v.infants),
        first_name: v.first_name, last_name: v.last_name, email: v.email, phone: v.phone || null, special_requests: v.special_requests || null, website: v.website,
        details: {
          check_in: v.check_in, check_out: v.check_out, rooms: Number(v.rooms),
          ...(hotel ? { hotel_slug: hotel.slug, room_id: room ? Number(room) : null } : { destination: v.destination, star_rating: v.star_rating ? Number(v.star_rating) : null, board_basis: v.board_basis || null }),
        },
      })
      setDone({ reference: res.data.data.reference, message: res.data.message })
    } catch (err) {
      const apiErr = toApiError(err)
      setErrors(Object.fromEntries(Object.entries(apiErr.fieldErrors).map(([k, m]) => [k.replace(/^details\./, ''), m[0]])))
      if (!Object.keys(apiErr.fieldErrors).length || apiErr.fieldErrors.details) setFormError(apiErr.fieldErrors.details?.[0] ?? apiErr.message)
    } finally { setBusy(false) }
  }

  if (done) {
    return (
      <div role="status" className="rounded-2xl border border-emerald-200 bg-emerald-50 p-6">
        <CheckCircle2 className="size-8 text-emerald-600" aria-hidden />
        <h3 className="mt-3 text-lg font-semibold text-slate-900">{t('Hotel request received')}</h3>
        <p className="mt-1 text-slate-700">{t('Your reference is')} <strong className="font-mono">{done.reference}</strong>.</p>
        <p className="mt-2 text-sm text-slate-600">{done.message} {t('Your room is not reserved until {agency} confirms it.', { agency: agency.name })}</p>
        {customer
          ? <Link to={`/account/bookings/${done.reference}`} className="mt-4 inline-block font-medium text-brand-ink hover:underline">{t('Track it in your account')}</Link>
          : <p className="mt-3 text-sm text-slate-600"><Trans text="To track it online, {link} with the same e-mail address." values={{ link: <Link to="/register" className="font-medium text-brand-ink hover:underline">{t('create an account')}</Link> }} /></p>}
      </div>
    )
  }

  return (
    <form onSubmit={submit} noValidate aria-label={t('Hotel request')} className="grid gap-4 sm:grid-cols-2">
      {formError && <div className="sm:col-span-2"><Alert>{formError}</Alert></div>}
      {hotel ? (
        <Field label={t('Room')} error={errors.room_id} className="sm:col-span-2">{(p) => (
          <Select {...p} value={room} onChange={(e) => setRoom(e.target.value)}>
            <option value="">{t('Let {agency} suggest a room', { agency: agency.name })}</option>
            {rooms.map((r) => <option key={r.id} value={r.id}>{r.name} · {t(boardLabels[r.board_basis] ?? r.board_basis)}{r.price_per_night ? ` · ${t('{amount}/night', { amount: formatMoney(r.price_per_night, hotel.currency) })}` : ''}</option>)}
          </Select>
        )}</Field>
      ) : (
        <>
          <Field label={t('Where would you like to stay?')} error={errors.destination} required className="sm:col-span-2">{(p) => <Input {...p} placeholder={t('City, area or hotel name')} value={v.destination} onChange={set('destination')} />}</Field>
          <Field label={t('Hotel standard')} error={errors.star_rating}>{(p) => (
            <Select {...p} value={v.star_rating} onChange={set('star_rating')}><option value="">{t('Any')}</option>{[3, 4, 5].map((n) => <option key={n} value={n}>{t('{n} stars or more', { n })}</option>)}</Select>
          )}</Field>
          <Field label={t('Board')} error={errors.board_basis}>{(p) => (
            <Select {...p} value={v.board_basis} onChange={set('board_basis')}><option value="">{t('No preference')}</option>{Object.entries(boardLabels).map(([k, l]) => <option key={k} value={k}>{l}</option>)}</Select>
          )}</Field>
        </>
      )}
      <Field label={t('Check-in')} error={errors.check_in} required>{(p) => <Input {...p} type="date" min={today()} value={v.check_in} onChange={set('check_in')} />}</Field>
      <Field label={t('Check-out')} error={errors.check_out} required>{(p) => <Input {...p} type="date" min={v.check_in || today()} value={v.check_out} onChange={set('check_out')} />}</Field>
      <div className="grid grid-cols-4 gap-3 sm:col-span-2">
        <Field label={t('Rooms')} error={errors.rooms} required>{(p) => <Input {...p} type="number" min={1} max={9} value={v.rooms} onChange={set('rooms')} />}</Field>
        <Field label={t('Adults')} error={errors.adults} required>{(p) => <Input {...p} type="number" min={1} max={50} value={v.adults} onChange={set('adults')} />}</Field>
        <Field label={t('Children')} error={errors.children} hint="2–11">{(p) => <Input {...p} type="number" min={0} max={50} value={v.children} onChange={set('children')} />}</Field>
        <Field label={t('Infants')} error={errors.infants} hint={t('Under 2')}>{(p) => <Input {...p} type="number" min={0} max={20} value={v.infants} onChange={set('infants')} />}</Field>
      </div>
      {chosen && !fits && <div className="sm:col-span-2"><Alert tone="warning">{chosen.max_children ? t('{room} sleeps up to {adults} adults and {children} children per room. Add rooms or choose another room.', { room: chosen.name, adults: chosen.max_adults, children: chosen.max_children }) : t('{room} sleeps up to {adults} adults per room. Add rooms or choose another room.', { room: chosen.name, adults: chosen.max_adults })}</Alert></div>}
      {estimate !== null && hotel && (
        <p className="rounded-lg bg-slate-50 px-3 py-2 text-sm text-slate-700 sm:col-span-2">
          <Trans text={nights === 1 ? 'About {amount} for {n} night at the listed rate. Indicative only: the final price is confirmed in your quotation.' : 'About {amount} for {n} nights at the listed rate. Indicative only: the final price is confirmed in your quotation.'} values={{ amount: <strong>{formatMoney(estimate, hotel.currency)}</strong>, n: nights }} />
        </p>
      )}
      <Field label={t('First name')} error={errors.first_name} required>{(p) => <Input {...p} autoComplete="given-name" value={v.first_name} onChange={set('first_name')} />}</Field>
      <Field label={t('Last name')} error={errors.last_name} required>{(p) => <Input {...p} autoComplete="family-name" value={v.last_name} onChange={set('last_name')} />}</Field>
      <Field label={t('E-mail')} error={errors.email} required>{(p) => <Input {...p} type="email" autoComplete="email" value={v.email} onChange={set('email')} />}</Field>
      <Field label={t('Phone')} error={errors.phone}>{(p) => <Input {...p} type="tel" autoComplete="tel" value={v.phone} onChange={set('phone')} />}</Field>
      <Field label={t('Anything else?')} error={errors.special_requests} className="sm:col-span-2">{(p) => <Textarea {...p} rows={3} placeholder={t('Bed type, late arrival, accessibility…')} value={v.special_requests} onChange={set('special_requests')} />}</Field>
      <div className="hidden" aria-hidden><label>{t('Website')}<input tabIndex={-1} autoComplete="off" value={v.website} onChange={set('website')} /></label></div>
      <div className="sm:col-span-2">
        <Button type="submit" size="lg" loading={busy} icon={<BedDouble className="size-4" />}>{t('Send hotel request')}</Button>
        <p className="mt-3 text-xs text-slate-500">{t('This is a request, not a reservation. {agency} will confirm availability and price with the hotel before any payment.', { agency: agency.name })}</p>
      </div>
    </form>
  )
}
