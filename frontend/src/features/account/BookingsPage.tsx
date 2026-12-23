import { useQuery } from '@tanstack/react-query'
import { Link } from 'react-router'
import { ChevronRight } from 'lucide-react'
import { Alert, EmptyState, Spinner } from '../../components/ui'
import { getPage, toApiError } from '../../lib/api'
import { formatDate, formatMoney, humanize } from '../../lib/format'
import type { Booking } from '../../lib/types'
import { StatusBadge, travellerSummary } from '../bookings/shared'
import { needsVerification, VerifyNotice } from './VerifyNotice'
import { useT } from '../../i18n/core'

export default function AccountBookingsPage() {
  const t = useT()
  const query = useQuery({ queryKey: ['customer-bookings'], queryFn: () => getPage<Booking>('/customer/bookings') })
  if (query.isPending) return <Spinner />
  if (query.isError) return needsVerification(query.error) ? <VerifyNotice error={toApiError(query.error)} /> : <Alert>{toApiError(query.error).message}</Alert>
  if (!query.data.data.length) {
    return <EmptyState title={t('No bookings yet')} description={t('Booking requests you send with this e-mail address appear here.')} action={<Link to="/book" className="font-medium text-brand-ink hover:underline">{t('Request a booking')}</Link>} />
  }
  return (
    <ul className="space-y-3" aria-label={t('Your bookings')}>
      {query.data.data.map((b) => (
        <li key={b.reference}>
          <Link to={`/account/bookings/${b.reference}`} className="flex items-center justify-between gap-4 rounded-2xl border border-slate-200 bg-surface p-5 transition hover:shadow-md">
            <div className="min-w-0">
              <p className="font-mono text-xs text-slate-500">{b.reference}</p>
              <p className="truncate font-semibold text-slate-900">{b.package_title ?? t(humanize(b.service_key))}{b.destination_text && !b.package_title && ` · ${b.destination_text}`}</p>
              <p className="text-sm text-slate-500">{b.travel_date ? formatDate(b.travel_date) : t('Dates to be confirmed')} · {travellerSummary(b, t)}</p>
            </div>
            <div className="flex shrink-0 items-center gap-3 text-right">
              <div><StatusBadge status={b.status} label={b.status_label} />{Number(b.total) > 0 && <p className="mt-1 text-sm font-medium text-slate-900">{formatMoney(b.total, b.currency)}</p>}</div>
              <ChevronRight className="size-5 text-slate-500" aria-hidden />
            </div>
          </Link>
        </li>
      ))}
    </ul>
  )
}
