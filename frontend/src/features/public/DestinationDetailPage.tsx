import { useEffect } from 'react'
import { useQuery } from '@tanstack/react-query'
import { Link, useParams } from 'react-router'
import { Alert, FullPageMessage, Spinner } from '../../components/ui'
import { get, toApiError } from '../../lib/api'
import { setDocumentMeta } from '../../lib/branding'
import type { Destination } from '../../lib/types'
import { useAgencySite } from '../site/SiteProvider'
import { PackageCard } from './catalogue'
import { NotFoundPage } from './NotFoundPage'
import { useT } from '../../i18n/core'

export default function DestinationDetailPage() {
  const t = useT()
  const { slug } = useParams()
  const { agency } = useAgencySite()
  const query = useQuery({ queryKey: ['public-destination', slug], queryFn: () => get<Destination>(`/destinations/${slug}`) })
  const d = query.data
  useEffect(() => { if (d) setDocumentMeta({ title: `${d.seo_title || d.name} · ${agency.name}`, description: d.seo_description || d.summary }) }, [d, agency.name])

  if (query.isPending) return <FullPageMessage><Spinner /></FullPageMessage>
  if (query.isError) return toApiError(query.error).status === 404 ? <NotFoundPage /> : <div className="mx-auto max-w-3xl p-6"><Alert>{toApiError(query.error).message}</Alert></div>
  if (!d) return null

  return (
    <>
      <section className="relative isolate overflow-hidden">
        {d.featured_image_url ? <><img src={d.featured_image_url} alt="" className="absolute inset-0 -z-10 h-full w-full object-cover" /><div className="absolute inset-0 -z-10 bg-gradient-to-t from-slate-950/85 to-slate-900/20" /></> : <div className="hero-pattern absolute inset-0 -z-10" />}
        <div className="mx-auto max-w-7xl px-4 pb-12 pt-28 text-white sm:px-6">
          <nav aria-label={t('Breadcrumb')} className="text-sm text-white/80"><Link to="/destinations" className="hover:underline">{t('Destinations')}</Link></nav>
          <h1 className="mt-2 text-4xl font-bold tracking-tight">{d.name}</h1>
          {d.summary && <p className="mt-3 max-w-2xl text-white/85">{d.summary}</p>}
        </div>
      </section>
      <div className="mx-auto grid max-w-7xl gap-10 px-4 py-12 sm:px-6 lg:grid-cols-3">
        <div className="space-y-8 lg:col-span-2">
          {d.description && <section><h2 className="text-xl font-semibold text-slate-900">{t('About')} {d.name}</h2><p className="mt-3 whitespace-pre-line text-slate-700">{d.description}</p></section>}
          {!!d.gallery.length && <section aria-label={t('Gallery')} className="grid grid-cols-2 gap-3 sm:grid-cols-3">{d.gallery.map((src) => <img key={src} src={src} alt="" loading="lazy" className="aspect-[4/3] w-full rounded-xl object-cover" />)}</section>}
          {d.travel_info && <section><h2 className="text-xl font-semibold text-slate-900">{t('Travel information')}</h2><p className="mt-3 whitespace-pre-line text-slate-700">{d.travel_info}</p></section>}
        </div>
        <aside className="space-y-6">
          {!!d.attractions.length && <div className="rounded-2xl border border-slate-200 bg-surface p-6"><h2 className="font-semibold text-slate-900">{t('Highlights')}</h2><ul className="mt-3 list-disc space-y-1 pl-5 text-sm text-slate-700">{d.attractions.map((a) => <li key={a}>{a}</li>)}</ul></div>}
          {d.best_season && <div className="rounded-2xl border border-slate-200 bg-surface p-6"><h2 className="font-semibold text-slate-900">{t('Best time to visit')}</h2><p className="mt-2 text-sm text-slate-700">{d.best_season}</p></div>}
          <Link to={`/book?destination=${encodeURIComponent(d.name)}`} className="block rounded-lg bg-brand px-4 py-3 text-center font-medium text-on-brand hover:brightness-110">{t('Plan a trip to {place}', { place: d.name })}</Link>
        </aside>
      </div>
      {!!d.packages?.length && (
        <section className="mx-auto max-w-7xl px-4 pb-16 sm:px-6">
          <h2 className="text-2xl font-bold text-slate-900">{t('Packages in {place}', { place: d.name })}</h2>
          <div className="mt-6 grid gap-6 sm:grid-cols-2 lg:grid-cols-3">{d.packages.map((p) => <PackageCard key={p.id} pkg={p} />)}</div>
        </section>
      )}
    </>
  )
}
