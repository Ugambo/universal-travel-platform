import { useEffect, useState } from 'react'
import { keepPreviousData, useQuery } from '@tanstack/react-query'
import { Link, useSearchParams } from 'react-router'
import { MapPin, Search } from 'lucide-react'
import { Alert, Button, EmptyState, Field, Input, Pagination, Select, Spinner } from '../../components/ui'
import { getPage, toApiError } from '../../lib/api'
import { setDocumentMeta } from '../../lib/branding'
import { formatMoney } from '../../lib/format'
import type { Hotel } from '../../lib/types'
import { HotelRequestForm } from '../hotels/HotelRequestForm'
import { Stars } from '../hotels/shared'
import { useAgencySite } from '../site/SiteProvider'
import { NotFoundPage } from './NotFoundPage'
import { PageHero } from './ServicesPage'
import { useT } from '../../i18n/core'

const STAY_KEYS = ['check_in', 'check_out', 'rooms', 'adults', 'children'] as const

export function HotelCard({ hotel, stay }: { hotel: Hotel; stay: string }) {
  const t = useT()
  return (
    <Link to={`/hotels/${hotel.slug}${stay}`} className="group flex flex-col overflow-hidden rounded-2xl border border-slate-200 bg-surface transition hover:shadow-md">
      <div className="aspect-[16/10] bg-slate-100">
        {hotel.featured_image_url && <img src={hotel.featured_image_url} alt="" loading="lazy" className="h-full w-full object-cover" />}
      </div>
      <div className="flex flex-1 flex-col p-5">
        <p className="text-xs uppercase tracking-wide text-slate-500">{hotel.property_type_label}</p>
        <h3 className="mt-1 font-semibold text-slate-900 group-hover:text-brand-ink">{hotel.name}</h3>
        <Stars n={hotel.star_rating} className="size-3.5" />
        <p className="mt-1 flex items-center gap-1 text-sm text-slate-600"><MapPin className="size-3.5" aria-hidden />{hotel.city}</p>
        {hotel.short_description && <p className="mt-2 line-clamp-2 text-sm text-slate-600">{hotel.short_description}</p>}
        <div className="mt-auto pt-4 text-sm">
          {hotel.price_from ? <p><span className="text-slate-500">{t('From')} </span><span className="text-lg font-semibold text-slate-900">{formatMoney(hotel.price_from, hotel.currency)}</span><span className="text-slate-500"> {t('/ night')}</span></p>
            : <p className="text-slate-600">{t('Price on request')}</p>}
        </div>
      </div>
    </Link>
  )
}

export default function HotelsPage() {
  const t = useT()
  const { agency, services } = useAgencySite()
  const service = services.find((s) => s.key === 'hotels')
  const [params, setParams] = useSearchParams()
  const [form, setForm] = useState(() => Object.fromEntries(['search', ...STAY_KEYS, 'stars', 'sort'].map((k) => [k, params.get(k) ?? ''])))
  const query = useQuery({
    queryKey: ['public-hotels', params.toString()],
    queryFn: () => getPage<Hotel, { amenities: Record<string, string> }>('/hotels', Object.fromEntries([...params.entries()].filter(([k, v]) => v && k !== 'check_in' && k !== 'check_out'))),
    placeholderData: keepPreviousData,
    enabled: Boolean(service),
  })
  useEffect(() => { setDocumentMeta({ title: `${t('Hotels')} · ${agency.name}` }) }, [agency.name, t])
  if (!service) return <NotFoundPage />

  const set = (k: string) => (e: React.ChangeEvent<HTMLInputElement | HTMLSelectElement>) => setForm({ ...form, [k]: e.target.value })
  const stay = (() => {
    const q = new URLSearchParams(STAY_KEYS.flatMap((k) => (params.get(k) ? [[k, params.get(k)!]] : [])))
    return q.size ? `?${q}` : ''
  })()
  const err = query.isError ? toApiError(query.error) : null
  const hotels = query.data?.data ?? []

  return (
    <>
      <PageHero title={service.name} subtitle={service.description ?? t('Hotels we work with, and stays we can arrange for you anywhere.')} />
      <div className="mx-auto max-w-7xl space-y-10 px-4 py-12 sm:px-6">
        <form role="search" aria-label={t('Search hotels')} className="grid gap-3 rounded-2xl border border-slate-200 bg-surface p-5 sm:grid-cols-2 lg:grid-cols-[2fr_1fr_1fr_5rem_5rem_5rem_auto]"
          onSubmit={(e) => { e.preventDefault(); setParams(new URLSearchParams(Object.entries(form).filter(([, v]) => v)), { replace: true }) }}>
          <Field label={t('Destination or hotel')}>{(p) => <Input {...p} value={form.search} onChange={set('search')} placeholder={t('City or hotel name')} />}</Field>
          <Field label={t('Check-in')}>{(p) => <Input {...p} type="date" value={form.check_in} onChange={set('check_in')} />}</Field>
          <Field label={t('Check-out')}>{(p) => <Input {...p} type="date" min={form.check_in || undefined} value={form.check_out} onChange={set('check_out')} />}</Field>
          <Field label={t('Rooms')}>{(p) => <Input {...p} type="number" min={1} max={9} value={form.rooms} onChange={set('rooms')} />}</Field>
          <Field label={t('Adults')}>{(p) => <Input {...p} type="number" min={1} max={50} value={form.adults} onChange={set('adults')} />}</Field>
          <Field label={t('Children')}>{(p) => <Input {...p} type="number" min={0} max={50} value={form.children} onChange={set('children')} />}</Field>
          <div className="flex items-end"><Button type="submit" icon={<Search className="size-4" />} className="w-full">{t('Search')}</Button></div>
          <div className="flex flex-wrap gap-3 sm:col-span-2 lg:col-span-7">
            <Select aria-label={t('Hotel standard')} className="w-48" value={form.stars} onChange={(e) => { setForm({ ...form, stars: e.target.value }); const n = new URLSearchParams(params); if (e.target.value) n.set('stars', e.target.value); else n.delete('stars'); setParams(n, { replace: true }) }}>
              <option value="">{t('Any standard')}</option>{[3, 4, 5].map((n) => <option key={n} value={n}>{t('{n} stars or more', { n })}</option>)}
            </Select>
            <Select aria-label={t('Sort hotels')} className="w-48" value={form.sort} onChange={(e) => { setForm({ ...form, sort: e.target.value }); const n = new URLSearchParams(params); if (e.target.value) n.set('sort', e.target.value); else n.delete('sort'); setParams(n, { replace: true }) }}>
              <option value="">{t('Recommended')}</option><option value="price">{t('Lowest price')}</option><option value="stars">{t('Highest rated')}</option><option value="name">{t('Name')}</option>
            </Select>
          </div>
        </form>

        {query.isPending ? <Spinner /> : err ? <Alert>{err.message}</Alert> : hotels.length === 0 ? (
          <EmptyState title={params.size ? t('No listed hotel matches your search') : t('No hotels listed yet')} description={t('Send us a request below and we will find a suitable hotel for you.')} />
        ) : (
          <section aria-label={t('Hotels')}>
            <p className="mb-4 text-sm text-slate-600">{t(query.data?.meta.total === 1 ? "{n} hotel. Prices are the agency's indicative rates per room per night; availability is confirmed after your request." : "{n} hotels. Prices are the agency's indicative rates per room per night; availability is confirmed after your request.", { n: query.data?.meta.total ?? 0 })}</p>
            <div className="grid gap-6 sm:grid-cols-2 lg:grid-cols-3">{hotels.map((h) => <HotelCard key={h.id} hotel={h} stay={stay} />)}</div>
            {query.data && query.data.meta.last_page > 1 && <div className="mt-6"><Pagination page={query.data.meta.current_page} lastPage={query.data.meta.last_page} total={query.data.meta.total}
              onPage={(page) => { const n = new URLSearchParams(params); n.set('page', String(page)); setParams(n) }} /></div>}
          </section>
        )}

        <section id="request" className="rounded-2xl border border-slate-200 bg-surface p-6 sm:p-8">
          <h2 className="text-xl font-semibold text-slate-900">{t('Request any hotel')}</h2>
          <p className="mb-6 mt-1 text-sm text-slate-600">{t('Tell us where and when; {agency} will look for options with its hotel partners and send you a quotation.', { agency: agency.name })}</p>
          <HotelRequestForm key={stay} defaults={Object.fromEntries(STAY_KEYS.map((k) => [k, params.get(k) ?? undefined]))} />
        </section>
      </div>
    </>
  )
}
