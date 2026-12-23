import { useEffect } from 'react'
import { useQuery } from '@tanstack/react-query'
import { Link, useParams } from 'react-router'
import { CalendarDays, Check, Clock, MapPin, Users, X } from 'lucide-react'
import { Alert, Badge, FullPageMessage, Spinner } from '../../components/ui'
import { get, toApiError } from '../../lib/api'
import { setDocumentMeta } from '../../lib/branding'
import { availabilityLabels, formatMoney, travelTypes } from '../../lib/format'
import type { TourPackage } from '../../lib/types'
import { useAgencySite } from '../site/SiteProvider'
import { BookingRequestForm } from './BookingRequestForm'
import { DateRange } from './catalogue'
import { NotFoundPage } from './NotFoundPage'
import { Trans, useT } from '../../i18n/core'

export default function PackageDetailPage() {
  const t = useT()
  const { slug } = useParams()
  const { agency } = useAgencySite()
  const query = useQuery({ queryKey: ['public-package', slug], queryFn: () => get<TourPackage>(`/packages/${slug}`) })
  const pkg = query.data

  useEffect(() => {
    if (pkg) setDocumentMeta({ title: `${pkg.seo_title || pkg.title} · ${agency.name}`, description: pkg.seo_description || pkg.short_description || undefined })
  }, [pkg, agency.name])

  if (query.isPending) return <FullPageMessage><Spinner /></FullPageMessage>
  if (query.isError) return toApiError(query.error).status === 404 ? <NotFoundPage /> : <div className="mx-auto max-w-3xl p-6"><Alert>{toApiError(query.error).message}</Alert></div>
  if (!pkg) return null

  const facts = [
    { icon: Clock, label: t('Duration'), value: `${t(pkg.duration_days === 1 ? '{n} day' : '{n} days', { n: pkg.duration_days })}${pkg.duration_nights ? ` / ${t(pkg.duration_nights === 1 ? '{n} night' : '{n} nights', { n: pkg.duration_nights })}` : ''}` },
    pkg.destination && { icon: MapPin, label: t('Destination'), value: pkg.destination.name },
    pkg.departure_date && { icon: CalendarDays, label: t('Dates'), value: <DateRange from={pkg.departure_date} to={pkg.return_date} /> },
    (pkg.min_group_size || pkg.max_group_size) && { icon: Users, label: t('Group size'), value: [pkg.min_group_size, pkg.max_group_size].filter(Boolean).join('–') },
  ].filter(Boolean) as { icon: typeof Clock; label: string; value: React.ReactNode }[]

  return (
    <>
      <section className="relative isolate overflow-hidden">
        {pkg.featured_image_url ? (
          <><img src={pkg.featured_image_url} alt="" className="absolute inset-0 -z-10 h-full w-full object-cover" /><div className="absolute inset-0 -z-10 bg-gradient-to-t from-slate-950/85 via-slate-900/40 to-slate-900/10" /></>
        ) : <div className="hero-pattern absolute inset-0 -z-10" />}
        <div className="mx-auto max-w-7xl px-4 pb-12 pt-28 text-white sm:px-6">
          <nav aria-label={t('Breadcrumb')} className="text-sm text-white/80"><Link to="/packages" className="hover:underline">{t('Packages')}</Link>{pkg.destination && <> / <Link to={`/destinations/${pkg.destination.slug}`} className="hover:underline">{pkg.destination.name}</Link></>}</nav>
          <h1 className="mt-2 max-w-3xl text-4xl font-bold tracking-tight">{pkg.title}</h1>
          {pkg.short_description && <p className="mt-3 max-w-2xl text-white/85">{pkg.short_description}</p>}
          <div className="mt-4 flex flex-wrap gap-2">
            {pkg.travel_type && <Badge tone="blue">{travelTypes[pkg.travel_type] ?? pkg.travel_type}</Badge>}
            {pkg.category && <Badge>{pkg.category.name}</Badge>}
            <Badge tone={pkg.availability === 'available' ? 'green' : pkg.availability === 'sold_out' ? 'red' : 'yellow'}>{t(availabilityLabels[pkg.availability])}</Badge>
          </div>
        </div>
      </section>

      <div className="mx-auto grid max-w-7xl gap-10 px-4 py-12 sm:px-6 lg:grid-cols-3">
        <div className="space-y-10 lg:col-span-2">
          <dl className="grid gap-4 rounded-2xl border border-slate-200 bg-surface p-5 sm:grid-cols-2">
            {facts.map((f) => (
              <div key={f.label} className="flex items-start gap-3"><f.icon className="mt-0.5 size-5 text-brand-ink" aria-hidden /><div><dt className="text-xs uppercase tracking-wide text-slate-500">{f.label}</dt><dd className="font-medium text-slate-900">{f.value}</dd></div></div>
            ))}
          </dl>

          {pkg.description && <section><h2 className="text-xl font-semibold text-slate-900">{t('Overview')}</h2><p className="mt-3 whitespace-pre-line text-slate-700">{pkg.description}</p></section>}

          {!!pkg.gallery.length && (
            <section aria-label={t('Gallery')} className="grid grid-cols-2 gap-3 sm:grid-cols-3">
              {pkg.gallery.map((src) => <img key={src} src={src} alt="" loading="lazy" className="aspect-[4/3] w-full rounded-xl object-cover" />)}
            </section>
          )}

          {!!pkg.itinerary?.length && (
            <section>
              <h2 className="text-xl font-semibold text-slate-900">{t('Itinerary')}</h2>
              <ol className="mt-4 space-y-4 border-l-2 border-brand/20 pl-6">
                {pkg.itinerary.map((d) => (
                  <li key={d.id ?? d.day_number} className="relative">
                    <span className="absolute -left-[33px] top-0.5 flex size-4 rounded-full border-2 border-white bg-brand" aria-hidden />
                    <p className="text-sm font-semibold text-brand-ink">{t('Day')} {d.day_number}</p>
                    <h3 className="font-semibold text-slate-900">{d.title}</h3>
                    {d.description && <p className="mt-1 whitespace-pre-line text-sm text-slate-600">{d.description}</p>}
                    {(d.meals || d.accommodation) && <p className="mt-1 text-xs text-slate-500">{[d.meals && `Meals: ${d.meals}`, d.accommodation && `Stay: ${d.accommodation}`].filter(Boolean).join(' · ')}</p>}
                  </li>
                ))}
              </ol>
            </section>
          )}

          {(pkg.inclusions.length > 0 || pkg.exclusions.length > 0) && (
            <section className="grid gap-6 sm:grid-cols-2">
              {pkg.inclusions.length > 0 && <div><h2 className="font-semibold text-slate-900">{t('Included')}</h2><ul className="mt-3 space-y-2 text-sm">{pkg.inclusions.map((i) => <li key={i} className="flex gap-2"><Check className="size-4 shrink-0 text-emerald-600" aria-hidden />{i}</li>)}</ul></div>}
              {pkg.exclusions.length > 0 && <div><h2 className="font-semibold text-slate-900">{t('Not included')}</h2><ul className="mt-3 space-y-2 text-sm">{pkg.exclusions.map((i) => <li key={i} className="flex gap-2"><X className="size-4 shrink-0 text-red-500" aria-hidden />{i}</li>)}</ul></div>}
            </section>
          )}

          {pkg.accommodation && <section><h2 className="text-xl font-semibold text-slate-900">{t('Accommodation')}</h2><p className="mt-2 whitespace-pre-line text-slate-700">{pkg.accommodation}</p></section>}
          {pkg.important_info && <section><h2 className="text-xl font-semibold text-slate-900">{t('Important information')}</h2><p className="mt-2 whitespace-pre-line text-slate-700">{pkg.important_info}</p></section>}
          {pkg.cancellation_policy && <section><h2 className="text-xl font-semibold text-slate-900">{t('Cancellation policy')}</h2><p className="mt-2 whitespace-pre-line text-slate-700">{pkg.cancellation_policy}</p></section>}
        </div>

        <aside className="space-y-6 lg:sticky lg:top-24 lg:self-start">
          <div className="rounded-2xl border border-slate-200 bg-surface p-6">
            <p className="text-sm text-slate-500">{t('From')}</p>
            <p className="text-3xl font-bold text-slate-900">{formatMoney(pkg.effective_price, pkg.currency)}</p>
            {pkg.discounted_price && <p className="text-sm text-slate-500 line-through">{formatMoney(pkg.price, pkg.currency)}</p>}
            {!!pkg.prices?.length && (
              <table className="mt-4 w-full text-sm"><caption className="sr-only">{t('Price options')}</caption><tbody className="divide-y divide-slate-100">
                {pkg.prices.map((p) => <tr key={p.id ?? p.label}><th scope="row" className="py-2 text-left font-normal text-slate-600">{p.label}</th><td className="py-2 text-right font-medium text-slate-900">{formatMoney(p.amount, pkg.currency)}</td></tr>)}
              </tbody></table>
            )}
            <p className="mt-4 text-xs text-slate-500">{t('Indicative prices. Availability and the final price are confirmed in your quotation.')}</p>
          </div>
          <div id="book" className="rounded-2xl border border-slate-200 bg-surface p-6">
            <h2 className="mb-4 text-lg font-semibold text-slate-900">{t('Request this package')}</h2>
            {pkg.availability === 'sold_out' ? <Alert tone="info"><Trans text="This package is sold out. {link} about alternatives." values={{ link: <Link to="/contact" className="underline">{t('Contact us')}</Link> }} /></Alert> : <BookingRequestForm pkg={pkg} />}
          </div>
        </aside>
      </div>
    </>
  )
}
