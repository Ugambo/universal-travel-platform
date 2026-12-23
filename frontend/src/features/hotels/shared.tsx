import { BedDouble, Star } from 'lucide-react'
import { formatDate, formatMoney } from '../../lib/format'
import type { HotelStayDetails } from '../../lib/types'
import { boardLabels } from './labels'
import { useT } from '../../i18n/core'

export function Stars({ n, className = 'size-4' }: { n: number | null | undefined; className?: string }) {
  const t = useT()
  if (!n) return null
  return (
    <span className="inline-flex items-center gap-0.5 text-amber-500" role="img" aria-label={t('{n}-star', { n })}>
      {Array.from({ length: n }, (_, i) => <Star key={i} className={`${className} fill-current`} aria-hidden />)}
    </span>
  )
}

/** The stay captured with a hotel request. */
export function HotelStay({ details, staff = false }: { details: HotelStayDetails; staff?: boolean }) {
  const t = useT()
  const d = details
  return (
    <div className="space-y-3 text-sm">
      <div className="flex flex-wrap items-center gap-2">
        <BedDouble className="size-4 text-slate-500" aria-hidden />
        {d.hotel
          ? <span className="font-medium text-slate-900">{d.hotel.name}, {d.hotel.city} <Stars n={d.hotel.star_rating} className="size-3.5" /></span>
          : <span className="font-medium text-slate-900">{t('Any hotel in {place}', { place: d.destination ?? '' })}</span>}
      </div>
      <dl className="grid gap-3 sm:grid-cols-2">
        <div><dt className="text-slate-500">{t('Check-in / check-out')}</dt><dd className="font-medium text-slate-900">{formatDate(d.check_in)} – {formatDate(d.check_out)} ({t(d.nights === 1 ? '{n} night' : '{n} nights', { n: d.nights })})</dd></div>
        <div><dt className="text-slate-500">{t('Rooms')}</dt><dd className="font-medium text-slate-900">{d.rooms}{d.room && ` × ${d.room.name}`}</dd></div>
        {d.board_basis && <div><dt className="text-slate-500">{t('Board')}</dt><dd className="font-medium text-slate-900">{t(boardLabels[d.board_basis] ?? d.board_basis)}</dd></div>}
        {!d.hotel && d.star_rating && <div><dt className="text-slate-500">{t('Preferred standard')}</dt><dd className="font-medium text-slate-900">{d.star_rating}{t('+ stars')}</dd></div>}
      </dl>
      {d.indicative && (
        <p className="rounded-lg bg-slate-50 px-3 py-2 text-slate-700">
          {t('Listed rate {rate} per room per night · about {total} for the stay.', { rate: formatMoney(d.indicative.price_per_night, d.indicative.currency), total: formatMoney(d.indicative.total, d.indicative.currency) })}{' '}
          <span className="text-slate-500">{staff ? t('Your own listed rate at the time of the request; confirm with the hotel before quoting.') : t('Indicative only: the agency confirms availability and the final price in a quotation.')}</span>
        </p>
      )}
    </div>
  )
}
