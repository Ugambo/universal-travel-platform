import { useEffect } from 'react'
import { keepPreviousData, useQuery } from '@tanstack/react-query'
import { Link, useSearchParams } from 'react-router'
import { Clock, Stamp } from 'lucide-react'
import { Alert, Badge, EmptyState, Pagination, Select, Spinner } from '../../components/ui'
import { getPage, toApiError } from '../../lib/api'
import { setDocumentMeta } from '../../lib/branding'
import { countryName } from '../../lib/countries'
import { formatMoney } from '../../lib/format'
import type { VisaService } from '../../lib/types'
import { VisaDisclaimer } from '../visa/shared'
import { useAgencySite } from '../site/SiteProvider'
import { NotFoundPage } from './NotFoundPage'
import { PageHero } from './ServicesPage'
import { useT } from '../../i18n/core'

interface Meta { categories: Record<string, string>; countries: string[]; disclaimer: string }

export default function VisaPage() {
  const t = useT()
  const { agency, services } = useAgencySite()
  const service = services.find((s) => s.key === 'visa_assistance')
  const [params, setParams] = useSearchParams()
  const query = useQuery({
    queryKey: ['public-visa', params.toString()],
    queryFn: () => getPage<VisaService, Meta>('/visa', Object.fromEntries(params.entries())),
    placeholderData: keepPreviousData,
    enabled: Boolean(service),
  })
  useEffect(() => { setDocumentMeta({ title: `${t('Visa assistance')} · ${agency.name}` }) }, [agency.name, t])
  if (!service) return <NotFoundPage />

  const setFilter = (k: string, v: string) => { const n = new URLSearchParams(params); if (v) n.set(k, v); else n.delete(k); n.delete('page'); setParams(n, { replace: true }) }
  const meta = query.data?.meta
  const list = query.data?.data ?? []

  return (
    <>
      <PageHero title={service.name} subtitle={service.description ?? t('Help preparing and submitting your visa application.')} />
      <div className="mx-auto max-w-7xl space-y-8 px-4 py-12 sm:px-6">
        {meta && <VisaDisclaimer text={meta.disclaimer} />}
        <div className="flex flex-wrap gap-3">
          <Select aria-label={t('Destination country')} className="w-60" value={params.get('country') ?? ''} onChange={(e) => setFilter('country', e.target.value)}>
            <option value="">{t('All destinations')}</option>
            {meta?.countries.map((c) => <option key={c} value={c}>{countryName(c)}</option>)}
          </Select>
          <Select aria-label={t('Visa type')} className="w-52" value={params.get('category') ?? ''} onChange={(e) => setFilter('category', e.target.value)}>
            <option value="">{t('All visa types')}</option>
            {meta && Object.entries(meta.categories).map(([k, l]) => <option key={k} value={k}>{l}</option>)}
          </Select>
        </div>

        {query.isPending ? <Spinner /> : query.isError ? <Alert>{toApiError(query.error).message}</Alert> : list.length === 0 ? (
          <EmptyState title={params.size ? t('No visa service matches') : t('No visa services listed yet')}
            description={t('Contact us about the visa you need; we will tell you whether we can help.')}
            action={<Link to="/contact?service=visa_assistance" className="font-medium text-brand-ink hover:underline">{t('Contact the agency')}</Link>} />
        ) : (
          <section aria-label={t('Visa services')}>
            <div className="grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
              {list.map((v) => (
                <Link key={v.id} to={`/visa/${v.slug}`} className="group flex flex-col rounded-2xl border border-slate-200 bg-surface p-5 transition hover:shadow-md">
                  <div className="flex items-start justify-between gap-2">
                    <p className="text-sm font-medium text-slate-500">{countryName(v.country_code)}</p>
                    <Badge tone="blue">{v.visa_category_label}</Badge>
                  </div>
                  <h3 className="mt-2 flex items-center gap-2 font-semibold text-slate-900 group-hover:text-brand-ink"><Stamp className="size-4 text-slate-500" aria-hidden />{v.name}</h3>
                  {v.short_description && <p className="mt-2 line-clamp-3 text-sm text-slate-600">{v.short_description}</p>}
                  <div className="mt-auto space-y-1 pt-4 text-sm">
                    {v.processing_time && <p className="flex items-center gap-1 text-slate-600"><Clock className="size-3.5" aria-hidden />{v.processing_time}</p>}
                    <p className="text-slate-900">{v.service_fee ? <>{t('Service fee')} <strong>{formatMoney(v.service_fee, v.currency)}</strong></> : t('Service fee on request')}<span className="text-slate-500"> {t('+ authority fees')}</span></p>
                  </div>
                </Link>
              ))}
            </div>
            {query.data && query.data.meta.last_page > 1 && <div className="mt-6"><Pagination page={query.data.meta.current_page} lastPage={query.data.meta.last_page} total={query.data.meta.total}
              onPage={(page) => { const n = new URLSearchParams(params); n.set('page', String(page)); setParams(n) }} /></div>}
          </section>
        )}
      </div>
    </>
  )
}
