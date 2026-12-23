import { useState } from 'react'
import { keepPreviousData, useQuery } from '@tanstack/react-query'
import { Link, useNavigate } from 'react-router'
import { Search } from 'lucide-react'
import { Alert, DataTable, EmptyState, Input, PageHeader, Pagination, Select, Spinner, cx, type Column } from '../../components/ui'
import { get, getPage, send, toApiError } from '../../lib/api'
import { formatDate } from '../../lib/format'
import { useListParams } from '../../lib/useListParams'
import type { Booking, FlightAvailability, FlightSearchResult } from '../../lib/types'
import { StatusBadge, travellerSummary } from '../bookings/shared'
import { cabinLabels, flightDetails, routeSummary, tripTypeLabels } from '../flights/labels'
import { FlightCriteriaEditor, OfferCard, SearchFaresButton } from '../flights/shared'
import { criteriaErrors, criteriaPayload, emptyCriteria, type FlightCriteria } from '../flights/criteria'
import { useAdmin } from './context'

function Requests() {
  const navigate = useNavigate()
  const list = useListParams({ sort: '-created_at', filters: ['status'] })
  const query = useQuery({
    queryKey: ['bookings', 'flights', list.query],
    queryFn: () => getPage<Booking, { statuses: Record<string, string> }>('/agency/bookings', { ...list.query, service_key: 'flights' }),
    placeholderData: keepPreviousData,
  })
  const statuses = query.data?.meta.statuses ?? {}
  const columns: Column<Booking>[] = [
    { key: 'reference', header: 'Request', sortable: true, render: (b) => <div><p className="font-mono text-xs text-slate-500">{b.reference}</p><p className="font-medium text-slate-900">{b.contact_name}</p></div> },
    { key: 'itinerary', header: 'Itinerary', render: (b) => {
      const d = flightDetails(b.service_details)
      return d ? (
        <div className="text-sm">
          <p className="font-medium text-slate-900">{routeSummary(d)}</p>
          <p className="text-slate-500">{tripTypeLabels[d.trip_type]} · {cabinLabels[d.cabin_class]} · {travellerSummary(b)}{d.offer && ' · fare chosen'}</p>
        </div>
      ) : <span className="text-sm text-slate-500">{b.destination_text ?? 'No itinerary'}</span>
    } },
    { key: 'travel_date', header: 'Departs', sortable: true, render: (b) => formatDate(b.travel_date) },
    { key: 'status', header: 'Status', render: (b) => <StatusBadge status={b.status} label={b.status_label} /> },
    { key: 'assignee', header: 'Assigned', render: (b) => b.assignee?.name ?? <span className="text-slate-500">—</span> },
    { key: 'created_at', header: 'Received', sortable: true, render: (b) => formatDate(b.created_at) },
  ]

  return (
    <>
      <div className="mb-4 flex flex-wrap gap-3">
        <div className="relative w-full max-w-sm"><Search className="pointer-events-none absolute left-3 top-2.5 size-4 text-slate-500" /><Input aria-label="Search flight requests" className="pl-9" placeholder="Reference, name, e-mail, route" value={list.search} onChange={(e) => list.setSearch(e.target.value)} /></div>
        <Select aria-label="Filter by status" className="w-56" value={list.query.status ?? ''} onChange={(e) => list.setFilter('status', e.target.value || null)}>
          <option value="">All statuses</option>{Object.entries(statuses).map(([k, v]) => <option key={k} value={k}>{v}</option>)}
        </Select>
      </div>
      {query.isError ? <Alert>{toApiError(query.error).message}</Alert> : (
        <>
          <DataTable columns={columns} rows={query.data?.data ?? []} rowKey={(b) => b.reference} sort={list.query.sort} onSort={list.setSort} loading={query.isPending}
            onRowClick={(b) => navigate(`/admin/bookings/${b.reference}`)}
            empty={<EmptyState title="No flight requests yet" description="Requests sent from your website's flight form appear here." />} />
          {query.data && <Pagination page={query.data.meta.current_page} lastPage={query.data.meta.last_page} total={query.data.meta.total} onPage={list.setPage} />}
        </>
      )}
    </>
  )
}

function FareSearch({ availability }: { availability: FlightAvailability }) {
  const { can } = useAdmin()
  const [criteria, setCriteria] = useState<FlightCriteria>(emptyCriteria)
  const [errors, setErrors] = useState<Record<string, string>>({})
  const [error, setError] = useState<string | null>(null)
  const [loading, setLoading] = useState(false)
  const [results, setResults] = useState<FlightSearchResult | null>(null)

  if (availability.mode === 'enquiry') {
    return (
      <Alert tone="info" title="No flight provider connected">
        Flight requests are handled as enquiries: check availability with your usual suppliers and send the customer a quotation.
        {can('integrations.manage') ? <> To search fares here, <Link to="/admin/integrations" className="font-medium underline">connect a flight provider</Link>.</> : ' An administrator can connect a flight provider under Integrations.'}
      </Alert>
    )
  }

  async function search() {
    setLoading(true); setErrors({}); setError(null)
    try {
      setResults(await send<FlightSearchResult>('post', '/agency/flights/search', { ...criteriaPayload(criteria), adults: criteria.adults, children: criteria.children, infants: criteria.infants }))
    } catch (e) {
      const err = toApiError(e)
      setErrors(criteriaErrors(err.fieldErrors))
      if (!Object.keys(err.fieldErrors).length) setError(err.message)
    } finally { setLoading(false) }
  }

  return (
    <div className="space-y-6">
      {availability.mode === 'sandbox'
        ? <Alert tone="warning" title={`${availability.provider} sandbox`}>Results are test data from the provider, not real fares. They are visible to staff only and must not be quoted to customers.</Alert>
        : <Alert tone="info" title={`Live fares from ${availability.provider}`}>Use these fares to prepare quotations. Fares change until ticketed; nothing is reserved by searching.</Alert>}
      <div className="rounded-xl border border-slate-200 bg-surface p-6">
        <FlightCriteriaEditor value={criteria} onChange={setCriteria} errors={errors} airportsEndpoint="/agency/airports" />
        <div className="mt-4"><SearchFaresButton onClick={search} loading={loading} /></div>
      </div>
      {error && <Alert>{error}</Alert>}
      {results && (
        <section aria-label="Fares" className="space-y-3">
          <h2 className="text-lg font-semibold text-slate-900">{results.offers.length} fares{results.sandbox && ' (sandbox)'}</h2>
          {results.offers.map((o) => <OfferCard key={o.id} offer={o} />)}
        </section>
      )}
    </div>
  )
}

export default function FlightRequestsPage() {
  const [tab, setTab] = useState<'requests' | 'search'>('requests')
  const availability = useQuery({ queryKey: ['flights', 'availability', 'staff'], queryFn: () => get<FlightAvailability>('/agency/flights/availability') })
  const mode = availability.data?.mode

  return (
    <>
      <PageHeader title="Flight requests" description={mode === 'enquiry' ? 'Flights are offered in enquiry mode: customers send itineraries and your team quotes them.' : mode ? `Flight provider: ${availability.data?.provider} (${mode === 'sandbox' ? 'sandbox' : 'live'}).` : undefined} />
      <div role="tablist" aria-label="Flight views" className="mb-6 flex gap-2 border-b border-slate-200">
        {([['requests', 'Requests'], ['search', 'Fare search']] as const).map(([k, label]) => (
          <button key={k} role="tab" aria-selected={tab === k} onClick={() => setTab(k)}
            className={cx('-mb-px border-b-2 px-3 py-2 text-sm font-medium', tab === k ? 'border-brand text-brand-ink' : 'border-transparent text-slate-600 hover:text-slate-900')}>{label}</button>
        ))}
      </div>
      {tab === 'requests' ? <Requests /> : availability.isPending ? <Spinner /> : availability.isError ? <Alert>{toApiError(availability.error).message}</Alert> : <FareSearch availability={availability.data} />}
    </>
  )
}
