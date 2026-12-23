import { useEffect, useState } from 'react'
import { useQuery } from '@tanstack/react-query'
import { Link, useParams, useSearchParams } from 'react-router'
import { BedDouble, Check, Clock, MapPin, Maximize2, Users } from 'lucide-react'
import { Alert, Badge, Button, FullPageMessage, Spinner } from '../../components/ui'
import { api, toApiError } from '../../lib/api'
import { setDocumentMeta } from '../../lib/branding'
import { formatMoney } from '../../lib/format'
import type { Hotel } from '../../lib/types'
import { HotelRequestForm } from '../hotels/HotelRequestForm'
import { availabilityTone, boardLabels, roomFits } from '../hotels/labels'
import { Stars } from '../hotels/shared'
import { useAgencySite } from '../site/SiteProvider'
import { NotFoundPage } from './NotFoundPage'
import { useT } from '../../i18n/core'

export default function HotelDetailPage() {
  const t = useT()
  const { slug } = useParams()
  const [params] = useSearchParams()
  const { agency } = useAgencySite()
  const query = useQuery({ queryKey: ['public-hotel', slug], queryFn: () => api.get<{ data: Hotel; meta: { amenities: Record<string, string> } }>(`/hotels/${slug}`).then((r) => r.data) })
  const [room, setRoom] = useState(params.get('room') ?? '')
  const hotel = query.data?.data
  const party = { rooms: Number(params.get('rooms') || 1), adults: Number(params.get('adults') || 0), children: Number(params.get('children') || 0) }

  useEffect(() => {
    if (hotel) setDocumentMeta({ title: `${hotel.seo_title || hotel.name} · ${agency.name}`, description: hotel.seo_description || hotel.short_description || undefined })
  }, [hotel, agency.name])

  if (query.isPending) return <FullPageMessage><Spinner /></FullPageMessage>
  if (query.isError) return toApiError(query.error).status === 404 ? <NotFoundPage /> : <div className="mx-auto max-w-3xl p-6"><Alert>{toApiError(query.error).message}</Alert></div>
  if (!hotel) return null
  const label = (a: string) => query.data?.meta.amenities[a] ?? a.replace(/_/g, ' ')

  function choose(id: number) {
    setRoom(String(id))
    document.getElementById('request')?.scrollIntoView?.({ behavior: 'smooth' })
  }

  return (
    <>
      <section className="relative isolate overflow-hidden">
        {hotel.featured_image_url ? (
          <><img src={hotel.featured_image_url} alt="" className="absolute inset-0 -z-10 h-full w-full object-cover" /><div className="absolute inset-0 -z-10 bg-gradient-to-t from-slate-950/85 via-slate-900/40 to-slate-900/10" /></>
        ) : <div className="hero-pattern absolute inset-0 -z-10" />}
        <div className="mx-auto max-w-7xl px-4 pb-12 pt-28 text-white sm:px-6">
          <nav aria-label={t('Breadcrumb')} className="text-sm text-white/80"><Link to="/hotels" className="hover:underline">{t('Hotels')}</Link>{hotel.destination && <> / <Link to={`/destinations/${hotel.destination.slug}`} className="hover:underline">{hotel.destination.name}</Link></>}</nav>
          <h1 className="mt-2 max-w-3xl text-4xl font-bold tracking-tight">{hotel.name}</h1>
          <div className="mt-2 flex flex-wrap items-center gap-3 text-white/90"><Stars n={hotel.star_rating} /><span className="flex items-center gap-1"><MapPin className="size-4" aria-hidden />{[hotel.address, hotel.city].filter(Boolean).join(', ')}</span><Badge>{hotel.property_type_label}</Badge></div>
          {hotel.short_description && <p className="mt-3 max-w-2xl text-white/85">{hotel.short_description}</p>}
        </div>
      </section>

      <div className="mx-auto grid max-w-7xl gap-10 px-4 py-12 sm:px-6 lg:grid-cols-3">
        <div className="space-y-10 lg:col-span-2">
          {(hotel.check_in_time || hotel.check_out_time) && (
            <p className="flex items-center gap-2 text-sm text-slate-700"><Clock className="size-4 text-brand-ink" aria-hidden />{t('Check-in from {in} · check-out by {out}', { in: hotel.check_in_time ?? '—', out: hotel.check_out_time ?? '—' })}</p>
          )}
          {hotel.description && <section><h2 className="text-xl font-semibold text-slate-900">{t('About the hotel')}</h2><p className="mt-3 whitespace-pre-line text-slate-700">{hotel.description}</p></section>}
          {!!hotel.gallery.length && (
            <section aria-label={t('Gallery')} className="grid grid-cols-2 gap-3 sm:grid-cols-3">
              {hotel.gallery.map((src) => <img key={src} src={src} alt="" loading="lazy" className="aspect-[4/3] w-full rounded-xl object-cover" />)}
            </section>
          )}
          {!!hotel.amenities.length && (
            <section>
              <h2 className="text-xl font-semibold text-slate-900">{t('Amenities')}</h2>
              <ul className="mt-3 grid gap-2 text-sm sm:grid-cols-3">{hotel.amenities.map((a) => <li key={a} className="flex gap-2"><Check className="size-4 shrink-0 text-emerald-600" aria-hidden />{label(a)}</li>)}</ul>
            </section>
          )}

          <section aria-labelledby="rooms-heading">
            <h2 id="rooms-heading" className="text-xl font-semibold text-slate-900">{t('Rooms')}</h2>
            {!hotel.rooms?.length ? <p className="mt-2 text-sm text-slate-600">{t('Room details are available on request.')}</p> : (
              <div className="mt-4 space-y-4">
                {hotel.rooms.map((r) => {
                  const fits = party.adults ? roomFits(r, party.rooms, party.adults, party.children) : true
                  return (
                    <article key={r.id} aria-label={r.name} className={`grid gap-4 rounded-2xl border bg-surface p-4 sm:grid-cols-[12rem_1fr] ${String(r.id) === room ? 'border-brand ring-2 ring-brand/20' : 'border-slate-200'}`}>
                      <div className="aspect-[4/3] overflow-hidden rounded-xl bg-slate-100">{r.images[0] && <img src={r.images[0]} alt="" loading="lazy" className="h-full w-full object-cover" />}</div>
                      <div className="flex flex-col">
                        <div className="flex flex-wrap items-start justify-between gap-2">
                          <h3 className="font-semibold text-slate-900">{r.name}</h3>
                          <Badge tone={availabilityTone[r.availability]}>{r.availability_label ?? r.availability}</Badge>
                        </div>
                        <p className="mt-1 flex flex-wrap gap-x-4 gap-y-1 text-sm text-slate-600">
                          <span className="flex items-center gap-1"><Users className="size-4" aria-hidden />{t(r.max_adults === 1 ? 'Up to {n} adult' : 'Up to {n} adults', { n: r.max_adults })}{r.max_children ? ` + ${t(r.max_children === 1 ? '{n} child' : '{n} children', { n: r.max_children })}` : ''}</span>
                          {r.bed_type && <span className="flex items-center gap-1"><BedDouble className="size-4" aria-hidden />{r.bed_type}</span>}
                          {r.size_sqm && <span className="flex items-center gap-1"><Maximize2 className="size-4" aria-hidden />{r.size_sqm} m²</span>}
                          <span>{r.board_basis_label ?? t(boardLabels[r.board_basis])}</span>
                        </p>
                        {r.description && <p className="mt-2 text-sm text-slate-600">{r.description}</p>}
                        {!!r.amenities.length && <p className="mt-2 text-xs text-slate-500">{r.amenities.map(label).join(' · ')}</p>}
                        {r.images.length > 1 && <div className="mt-2 flex gap-2">{r.images.slice(1, 5).map((src) => <img key={src} src={src} alt="" loading="lazy" className="size-14 rounded-lg object-cover" />)}</div>}
                        {!fits && <p className="mt-2 text-sm text-amber-700">{t(party.rooms === 1 ? 'Does not fit {guests} guests in {rooms} room.' : 'Does not fit {guests} guests in {rooms} rooms.', { guests: party.adults + party.children, rooms: party.rooms })}</p>}
                        <div className="mt-auto flex flex-wrap items-end justify-between gap-3 pt-3">
                          <p className="text-sm">{r.price_per_night ? <><span className="text-lg font-semibold text-slate-900">{formatMoney(r.price_per_night, hotel.currency)}</span><span className="text-slate-500"> {t('/ night (indicative)')}</span></> : <span className="text-slate-600">{t('Price on request')}</span>}</p>
                          {r.availability !== 'sold_out' && <Button size="sm" variant={String(r.id) === room ? 'primary' : 'secondary'} onClick={() => choose(r.id!)} aria-pressed={String(r.id) === room}>{String(r.id) === room ? t('Selected') : t('Request this room')}</Button>}
                        </div>
                      </div>
                    </article>
                  )
                })}
              </div>
            )}
          </section>

          {hotel.policies && <section><h2 className="text-xl font-semibold text-slate-900">{t('Hotel policies')}</h2><p className="mt-2 whitespace-pre-line text-slate-700">{hotel.policies}</p></section>}
          {hotel.cancellation_policy && <section><h2 className="text-xl font-semibold text-slate-900">{t('Cancellation policy')}</h2><p className="mt-2 whitespace-pre-line text-slate-700">{hotel.cancellation_policy}</p></section>}
        </div>

        <aside className="lg:sticky lg:top-24 lg:self-start">
          <div id="request" className="rounded-2xl border border-slate-200 bg-surface p-6">
            <h2 className="mb-1 text-lg font-semibold text-slate-900">{t('Request a stay')}</h2>
            <p className="mb-4 text-sm text-slate-600">{t('Rates shown are indicative. {agency} confirms availability with the hotel and sends you a quotation.', { agency: agency.name })}</p>
            <HotelRequestForm hotel={hotel} roomId={room} onRoomChange={setRoom}
              defaults={{ check_in: params.get('check_in') ?? undefined, check_out: params.get('check_out') ?? undefined, rooms: params.get('rooms') ?? undefined, adults: params.get('adults') ?? undefined, children: params.get('children') ?? undefined }} />
          </div>
        </aside>
      </div>
    </>
  )
}
