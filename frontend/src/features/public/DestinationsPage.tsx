import { useEffect } from 'react'
import { keepPreviousData, useQuery } from '@tanstack/react-query'
import { Link, useSearchParams } from 'react-router'
import { MapPin } from 'lucide-react'
import { Alert, EmptyState, Input, Pagination, Select, Spinner } from '../../components/ui'
import { getPage, toApiError } from '../../lib/api'
import { setDocumentMeta } from '../../lib/branding'
import type { Destination } from '../../lib/types'
import { useAgencySite } from '../site/SiteProvider'
import { PageHero } from './ServicesPage'
import { useT } from '../../i18n/core'

export function DestinationCard({ d }: { d: Destination }) {
  const t = useT()
  return (
    <Link to={`/destinations/${d.slug}`} className="group relative block aspect-[4/5] overflow-hidden rounded-2xl bg-slate-200">
      {d.featured_image_url ? <img src={d.featured_image_url} alt="" loading="lazy" className="h-full w-full object-cover transition duration-500 group-hover:scale-105" /> : <div className="hero-pattern h-full w-full" />}
      <div className="absolute inset-0 bg-gradient-to-t from-slate-950/80 via-slate-900/10 to-transparent" />
      <div className="absolute inset-x-0 bottom-0 p-5 text-white">
        <p className="flex items-center gap-1 text-xs uppercase tracking-wide text-white/80"><MapPin className="size-3.5" aria-hidden />{[d.city, d.country_code].filter(Boolean).join(', ')}</p>
        <h3 className="text-xl font-semibold">{d.name}</h3>
        {d.packages_count !== undefined && d.packages_count > 0 && <p className="text-sm text-white/80">{t(d.packages_count === 1 ? '{n} package' : '{n} packages', { n: d.packages_count })}</p>}
      </div>
    </Link>
  )
}

export default function DestinationsPage() {
  const t = useT()
  const { agency } = useAgencySite()
  const [params, setParams] = useSearchParams()
  const search = params.get('search') ?? ''
  const scope = params.get('scope') ?? ''
  const page = params.get('page') ?? '1'
  const set = (k: string, v: string) => { const n = new URLSearchParams(params); if (v) n.set(k, v); else n.delete(k); if (k !== 'page') n.delete('page'); setParams(n, { replace: true }) }

  useEffect(() => { setDocumentMeta({ title: `${t('Destinations')} · ${agency.name}` }) }, [agency.name, t])
  const query = useQuery({ queryKey: ['public-destinations', search, scope, page], queryFn: () => getPage<Destination>('/destinations', { search: search || undefined, scope: scope || undefined, page, per_page: 24 }), placeholderData: keepPreviousData })

  return (
    <>
      <PageHero title={t('Destinations')} subtitle={t('Places we arrange travel to.')} />
      <div className="mx-auto max-w-7xl px-4 py-12 sm:px-6">
        <div className="mb-8 flex flex-wrap gap-3">
          <Input aria-label={t('Search destinations')} type="search" className="max-w-xs" placeholder={t('Search destinations')} defaultValue={search} onChange={(e) => set('search', e.target.value)} />
          <Select aria-label={t('Domestic or international')} className="w-48" value={scope} onChange={(e) => set('scope', e.target.value)}>
            <option value="">{t('All destinations')}</option><option value="domestic">{t('Domestic')}</option><option value="international">{t('International')}</option>
          </Select>
        </div>
        {query.isError ? <Alert>{toApiError(query.error).message}</Alert> : query.isPending ? <Spinner /> : query.data.data.length === 0 ? <EmptyState title={t('No destinations found')} /> : (
          <>
            <div className="grid gap-6 sm:grid-cols-2 lg:grid-cols-4">{query.data.data.map((d) => <DestinationCard key={d.id} d={d} />)}</div>
            <Pagination page={query.data.meta.current_page} lastPage={query.data.meta.last_page} total={query.data.meta.total} onPage={(n) => set('page', String(n))} />
          </>
        )}
      </div>
    </>
  )
}
