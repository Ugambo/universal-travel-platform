import { useEffect } from 'react'
import { keepPreviousData, useQuery } from '@tanstack/react-query'
import { useSearchParams } from 'react-router'
import { SlidersHorizontal } from 'lucide-react'
import { Alert, Button, EmptyState, Field, Input, Pagination, Select, Spinner } from '../../components/ui'
import { get, getPage, toApiError } from '../../lib/api'
import { setDocumentMeta } from '../../lib/branding'
import { travelTypes } from '../../lib/format'
import type { Destination, PackageCategory, TourPackage } from '../../lib/types'
import { useAgencySite } from '../site/SiteProvider'
import { PackageCard } from './catalogue'
import { PageHero } from './ServicesPage'
import { useT } from '../../i18n/core'

const FILTERS = ['search', 'destination', 'category', 'travel_type', 'min_price', 'max_price', 'min_days', 'max_days', 'departure_from', 'departure_to', 'sort', 'page'] as const

export default function PackagesPage() {
  const t = useT()
  const { agency } = useAgencySite()
  const [params, setParams] = useSearchParams()
  const query = Object.fromEntries(FILTERS.flatMap((k) => (params.get(k) ? [[k, params.get(k)]] : [])))
  const set = (key: string, value: string) => {
    const next = new URLSearchParams(params)
    if (value) next.set(key, value)
    else next.delete(key)
    if (key !== 'page') next.delete('page')
    setParams(next, { replace: true })
  }

  useEffect(() => { setDocumentMeta({ title: `${t('Tour packages')} · ${agency.name}` }) }, [agency.name, t])

  const packages = useQuery({ queryKey: ['public-packages', query], queryFn: () => getPage<TourPackage>('/packages', { ...query, per_page: 12 }), placeholderData: keepPreviousData })
  const destinations = useQuery({ queryKey: ['public-destinations', 'all'], queryFn: () => getPage<Destination>('/destinations', { per_page: 60 }) })
  const categories = useQuery({ queryKey: ['public-categories'], queryFn: () => get<PackageCategory[]>('/package-categories') })

  return (
    <>
      <PageHero title={t('Tour packages')} subtitle={t('Packages offered by {agency}. Prices are indicative; your final price is confirmed in a quotation.', { agency: agency.name })} />
      <div className="mx-auto grid max-w-7xl gap-8 px-4 py-12 sm:px-6 lg:grid-cols-4">
        <aside aria-label={t('Filters')} className="space-y-4 lg:sticky lg:top-24 lg:self-start">
          <p className="flex items-center gap-2 font-semibold text-slate-900"><SlidersHorizontal className="size-4" aria-hidden />{t('Filter packages')}</p>
          <Field label={t('Search')}>{(p) => <Input {...p} type="search" defaultValue={query.search ?? ''} onChange={(e) => set('search', e.target.value)} placeholder={t('Package name')} />}</Field>
          <Field label={t('Destination')}>{(p) => (
            <Select {...p} value={query.destination ?? ''} onChange={(e) => set('destination', e.target.value)}>
              <option value="">{t('All destinations')}</option>
              {destinations.data?.data.map((d) => <option key={d.slug} value={d.slug}>{d.name}</option>)}
            </Select>
          )}</Field>
          {!!categories.data?.length && (
            <Field label={t('Category')}>{(p) => (
              <Select {...p} value={query.category ?? ''} onChange={(e) => set('category', e.target.value)}>
                <option value="">{t('All categories')}</option>
                {categories.data.map((c) => <option key={c.slug} value={c.slug}>{c.name}</option>)}
              </Select>
            )}</Field>
          )}
          <Field label={t('Travel type')}>{(p) => (
            <Select {...p} value={query.travel_type ?? ''} onChange={(e) => set('travel_type', e.target.value)}>
              <option value="">{t('Any')}</option>
              {Object.entries(travelTypes).map(([k, v]) => <option key={k} value={k}>{v}</option>)}
            </Select>
          )}</Field>
          <div className="grid grid-cols-2 gap-2">
            <Field label={t('Min price ({currency})', { currency: agency.default_currency })}>{(p) => <Input {...p} type="number" min={0} defaultValue={query.min_price ?? ''} onBlur={(e) => set('min_price', e.target.value)} />}</Field>
            <Field label={t('Max price')}>{(p) => <Input {...p} type="number" min={0} defaultValue={query.max_price ?? ''} onBlur={(e) => set('max_price', e.target.value)} />}</Field>
            <Field label={t('Min days')}>{(p) => <Input {...p} type="number" min={1} defaultValue={query.min_days ?? ''} onBlur={(e) => set('min_days', e.target.value)} />}</Field>
            <Field label={t('Max days')}>{(p) => <Input {...p} type="number" min={1} defaultValue={query.max_days ?? ''} onBlur={(e) => set('max_days', e.target.value)} />}</Field>
          </div>
          <Field label={t('Departing from')}>{(p) => <Input {...p} type="date" value={query.departure_from ?? ''} onChange={(e) => set('departure_from', e.target.value)} />}</Field>
          <Field label={t('Departing by')}>{(p) => <Input {...p} type="date" value={query.departure_to ?? ''} onChange={(e) => set('departure_to', e.target.value)} />}</Field>
          {params.size > 0 && <Button variant="secondary" className="w-full" onClick={() => setParams({}, { replace: true })}>{t('Clear filters')}</Button>}
        </aside>

        <section className="lg:col-span-3" aria-live="polite">
          <div className="mb-4 flex items-center justify-between gap-4">
            <p className="text-sm text-slate-600">{packages.data ? t(packages.data.meta.total === 1 ? '{n} package' : '{n} packages', { n: packages.data.meta.total }) : ' '}</p>
            <Select aria-label={t('Sort packages')} className="w-48" value={query.sort ?? 'featured'} onChange={(e) => set('sort', e.target.value === 'featured' ? '' : e.target.value)}>
              <option value="featured">{t('Featured')}</option>
              <option value="price">{t('Price: low to high')}</option>
              <option value="-price">{t('Price: high to low')}</option>
              <option value="duration">{t('Shortest first')}</option>
              <option value="-duration">{t('Longest first')}</option>
              <option value="departure">{t('Departure date')}</option>
              <option value="newest">{t('Newest')}</option>
            </Select>
          </div>
          {packages.isError ? <Alert>{toApiError(packages.error).message}</Alert> : packages.isPending ? <Spinner /> : packages.data.data.length === 0 ? (
            <EmptyState title={t('No packages match')} description={params.size ? t('Try removing some filters.') : t('Packages will appear here once they are published.')} />
          ) : (
            <>
              <div className="grid gap-6 sm:grid-cols-2 xl:grid-cols-3">{packages.data.data.map((p) => <PackageCard key={p.id} pkg={p} />)}</div>
              <Pagination page={packages.data.meta.current_page} lastPage={packages.data.meta.last_page} total={packages.data.meta.total} onPage={(n) => set('page', String(n))} />
            </>
          )}
        </section>
      </div>
    </>
  )
}
