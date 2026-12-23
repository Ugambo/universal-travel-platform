import { Link } from 'react-router'
import { Clock, MapPin } from 'lucide-react'
import { Badge } from '../../components/ui'
import { availabilityLabels, formatDate, formatMoney, packageServices } from '../../lib/format'
import type { TourPackage } from '../../lib/types'
import { useAgencySite } from '../site/SiteProvider'
import { useT } from '../../i18n/core'

/** True when the agency offers at least one service sold through packages. */
export function useHasPackages(): boolean {
  const { services } = useAgencySite()
  return services.some((s) => packageServices.includes(s.key))
}

export function PackageCard({ pkg }: { pkg: TourPackage }) {
  const t = useT()
  const discounted = pkg.discounted_price !== null
  return (
    <Link to={`/packages/${pkg.slug}`} className="group flex flex-col overflow-hidden rounded-2xl border border-slate-200 bg-surface transition hover:-translate-y-0.5 hover:shadow-lg">
      <div className="relative aspect-[4/3] bg-slate-100">
        {pkg.featured_image_url ? <img src={pkg.featured_image_url} alt="" loading="lazy" className="h-full w-full object-cover" /> : <div className="hero-pattern h-full w-full" />}
        {pkg.availability !== 'available' && <span className="absolute left-3 top-3"><Badge tone={pkg.availability === 'sold_out' ? 'red' : 'yellow'}>{t(availabilityLabels[pkg.availability])}</Badge></span>}
      </div>
      <div className="flex flex-1 flex-col p-5">
        {pkg.destination && <p className="flex items-center gap-1 text-xs font-medium uppercase tracking-wide text-brand-ink"><MapPin className="size-3.5" aria-hidden />{pkg.destination.name}</p>}
        <h3 className="mt-1 font-semibold text-slate-900 group-hover:text-brand-ink">{pkg.title}</h3>
        {pkg.short_description && <p className="mt-1 line-clamp-2 text-sm text-slate-600">{pkg.short_description}</p>}
        <div className="mt-auto flex items-end justify-between gap-3 pt-4">
          <p className="flex items-center gap-1 text-sm text-slate-500"><Clock className="size-4" aria-hidden />{t(pkg.duration_days === 1 ? '{n} day' : '{n} days', { n: pkg.duration_days })}{pkg.duration_nights > 0 && ` / ${t(pkg.duration_nights === 1 ? '{n} night' : '{n} nights', { n: pkg.duration_nights })}`}</p>
          <p className="text-right">
            <span className="block text-xs text-slate-500">{t('From')}</span>
            {discounted && <span className="mr-1 text-sm text-slate-500 line-through">{formatMoney(pkg.price, pkg.currency)}</span>}
            <span className="text-lg font-semibold text-slate-900">{formatMoney(pkg.effective_price, pkg.currency)}</span>
          </p>
        </div>
      </div>
    </Link>
  )
}

export function DateRange({ from, to }: { from: string | null; to: string | null }) {
  if (!from) return null
  return <>{formatDate(from)}{to && ` – ${formatDate(to)}`}</>
}
