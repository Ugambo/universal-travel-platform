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

const STAY_KEYS = ['check_in', 'check_out', 'rooms', 'adults', 'children'] as const

export function HotelCard({ hotel, stay }: { hotel: Hotel; stay: string }) {
  return (
    <Link to={`/hotels/${hotel.slug}${stay}`} className="group flex flex-col overflow-hidden rounded-2xl border border-slate-200 bg-white transition hover:shadow-md">
      <div className="aspect-[16/10] bg-slate-100">
        {hotel.featured_image_url && <img src={hotel.featured_image_url} alt="" loading="lazy" className="h-full w-full object-cover" />}
      </div>
      <div className="flex flex-1 flex-col p-5">
        <p className="text-xs uppercase tracking-wide text-slate-500">{hotel.property_type_label}</p>
        <h3 className="mt-1 font-semibold text-slate-900 group-hover:text-brand">{hotel.name}</h3>
        <Stars n={hotel.star_rating} className="size-3.5" />
        <p className="mt-1 flex items-center gap-1 text-sm text-slate-600"><MapPin className="size-3.5" aria-hidden />{hotel.city}</p>
        {hotel.short_description && <p className="mt-2 line-clamp-2 text-sm text-slate-600">{hotel.short_description}</p>}
        <div className="mt-auto pt-4 text-sm">
          {hotel.price_from ? <p><span className="text-slate-500">From </span><span className="text-lg font-semibold text-slate-900">{formatMoney(hotel.price_from, hotel.currency)}</span><span className="text-slate-500"> / night</span></p>
            : <p className="text-slate-600">Price on request</p>}
        </div>
      </div>
    </Link>
  )
}

export default function HotelsPage() {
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
  useEffect(() => { setDocumentMeta({ title: `Hotels · ${agency.name}` }) }, [agency.name])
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
      <PageHero title={service.name} subtitle={service.description ?? 'Hotels we work with, and stays we can arrange for you anywhere.'} />
      <div className="mx-auto max-w-7xl space-y-10 px-4 py-12 sm:px-6">
        <form role="search" aria-label="Search hotels" className="grid gap-3 rounded-2xl border border-slate-200 bg-white p-5 sm:grid-cols-2 lg:grid-cols-[2fr_1fr_1fr_5rem_5rem_5rem_auto]"
          onSubmit={(e) => { e.preventDefault(); setParams(new URLSearchParams(Object.entries(form).filter(([, v]) => v)), { replace: true }) }}>
          <Field label="Destination or hotel">{(p) => <Input {...p} value={form.search} onChange={set('search')} placeholder="City or hotel name" />}</Field>
          <Field label="Check-in">{(p) => <Input {...p} type="date" value={form.check_in} onChange={set('check_in')} />}</Field>
          <Field label="Check-out">{(p) => <Input {...p} type="date" min={form.check_in || undefined} value={form.check_out} onChange={set('check_out')} />}</Field>
          <Field label="Rooms">{(p) => <Input {...p} type="number" min={1} max={9} value={form.rooms} onChange={set('rooms')} />}</Field>
          <Field label="Adults">{(p) => <Input {...p} type="number" min={1} max={50} value={form.adults} onChange={set('adults')} />}</Field>
          <Field label="Children">{(p) => <Input {...p} type="number" min={0} max={50} value={form.children} onChange={set('children')} />}</Field>
          <div className="flex items-end"><Button type="submit" icon={<Search className="size-4" />} className="w-full">Search</Button></div>
          <div className="flex flex-wrap gap-3 sm:col-span-2 lg:col-span-7">
            <Select aria-label="Hotel standard" className="w-48" value={form.stars} onChange={(e) => { setForm({ ...form, stars: e.target.value }); const n = new URLSearchParams(params); if (e.target.value) n.set('stars', e.target.value); else n.delete('stars'); setParams(n, { replace: true }) }}>
              <option value="">Any standard</option>{[3, 4, 5].map((n) => <option key={n} value={n}>{n} stars or more</option>)}
            </Select>
            <Select aria-label="Sort hotels" className="w-48" value={form.sort} onChange={(e) => { setForm({ ...form, sort: e.target.value }); const n = new URLSearchParams(params); if (e.target.value) n.set('sort', e.target.value); else n.delete('sort'); setParams(n, { replace: true }) }}>
              <option value="">Recommended</option><option value="price">Lowest price</option><option value="stars">Highest rated</option><option value="name">Name</option>
            </Select>
          </div>
        </form>

        {query.isPending ? <Spinner /> : err ? <Alert>{err.message}</Alert> : hotels.length === 0 ? (
          <EmptyState title={params.size ? 'No listed hotel matches your search' : 'No hotels listed yet'} description="Send us a request below and we will find a suitable hotel for you." />
        ) : (
          <section aria-label="Hotels">
            <p className="mb-4 text-sm text-slate-600">{query.data?.meta.total} hotel{query.data?.meta.total === 1 ? '' : 's'}. Prices are the agency's indicative rates per room per night; availability is confirmed after your request.</p>
            <div className="grid gap-6 sm:grid-cols-2 lg:grid-cols-3">{hotels.map((h) => <HotelCard key={h.id} hotel={h} stay={stay} />)}</div>
            {query.data && query.data.meta.last_page > 1 && <div className="mt-6"><Pagination page={query.data.meta.current_page} lastPage={query.data.meta.last_page} total={query.data.meta.total}
              onPage={(page) => { const n = new URLSearchParams(params); n.set('page', String(page)); setParams(n) }} /></div>}
          </section>
        )}

        <section id="request" className="rounded-2xl border border-slate-200 bg-white p-6 sm:p-8">
          <h2 className="text-xl font-semibold text-slate-900">Request any hotel</h2>
          <p className="mb-6 mt-1 text-sm text-slate-600">Tell us where and when; {agency.name} will look for options with its hotel partners and send you a quotation.</p>
          <HotelRequestForm key={stay} defaults={Object.fromEntries(STAY_KEYS.map((k) => [k, params.get(k) ?? undefined]))} />
        </section>
      </div>
    </>
  )
}
