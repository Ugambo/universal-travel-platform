import { useEffect } from 'react'
import { useQuery } from '@tanstack/react-query'
import { Link, useParams } from 'react-router'
import { ArrowLeft } from 'lucide-react'
import { Alert, Badge, FullPageMessage, Spinner } from '../../components/ui'
import { get, toApiError } from '../../lib/api'
import { setDocumentMeta } from '../../lib/branding'
import { countryName } from '../../lib/countries'
import type { VisaService } from '../../lib/types'
import { RequirementList, VisaDisclaimer, VisaFees } from '../visa/shared'
import { useAgencySite } from '../site/SiteProvider'
import { NotFoundPage } from './NotFoundPage'
import { useT } from '../../i18n/core'

export default function VisaDetailPage() {
  const t = useT()
  const { slug } = useParams()
  const { agency } = useAgencySite()
  const query = useQuery({ queryKey: ['public-visa-service', slug], queryFn: () => get<VisaService>(`/visa/${slug}`) })
  const v = query.data

  useEffect(() => {
    if (v) setDocumentMeta({ title: `${v.name} · ${agency.name}`, description: v.short_description ?? undefined })
  }, [v, agency.name])

  if (query.isPending) return <FullPageMessage><Spinner /></FullPageMessage>
  if (query.isError) return toApiError(query.error).status === 404 ? <NotFoundPage /> : <div className="mx-auto max-w-3xl p-6"><Alert>{toApiError(query.error).message}</Alert></div>
  if (!v) return null

  const facts: [string, string | null][] = [
    ['Processing time', v.processing_time], ['Visa validity', v.validity], ['Entries', v.entry_type_label], ['Maximum stay', v.max_stay],
  ]

  return (
    <div className="mx-auto max-w-6xl px-4 py-10 sm:px-6">
      <Link to="/visa" className="inline-flex items-center gap-1 text-sm font-medium text-brand-ink hover:underline"><ArrowLeft className="size-4" aria-hidden />{t('All visa services')}</Link>
      <div className="mt-4 flex flex-wrap items-center gap-2">
        <p className="text-sm font-medium text-slate-500">{countryName(v.country_code)}</p>
        <Badge tone="blue">{v.visa_category_label}</Badge>
      </div>
      <h1 className="mt-1 text-3xl font-bold tracking-tight text-slate-900">{v.name}</h1>
      {v.short_description && <p className="mt-2 max-w-3xl text-slate-600">{v.short_description}</p>}

      <div className="mt-8 grid gap-8 lg:grid-cols-3">
        <div className="space-y-8 lg:col-span-2">
          {v.description && <section><h2 className="text-lg font-semibold text-slate-900">{t('About this service')}</h2><p className="mt-2 whitespace-pre-line text-slate-700">{v.description}</p></section>}
          <section>
            <h2 className="text-lg font-semibold text-slate-900">{t('Documents you will need')}</h2>
            <div className="mt-3"><RequirementList requirements={v.requirements} validityMonths={v.passport_validity_months} /></div>
          </section>
          {v.important_notes && <section><h2 className="text-lg font-semibold text-slate-900">{t('Important information')}</h2><p className="mt-2 whitespace-pre-line text-slate-700">{v.important_notes}</p></section>}
          <VisaDisclaimer text={v.disclaimer} />
        </div>
        <aside className="h-fit space-y-5 rounded-2xl border border-slate-200 bg-surface p-6">
          <dl className="space-y-3 text-sm">
            {facts.filter(([, value]) => value).map(([label, value]) => (
              <div key={label}><dt className="text-slate-500">{t(label)}</dt><dd className="font-medium text-slate-900">{value}</dd></div>
            ))}
          </dl>
          <VisaFees service={v} className="space-y-3 text-sm" />
          <p className="text-xs text-slate-500">{t('Processing times and government fees are set by the authority and can change. The agency\'s service fee covers its help, not the visa itself.')}</p>
          <Link to={`/account/visa/new?service=${encodeURIComponent(v.slug)}`} className="block rounded-lg bg-brand px-4 py-2.5 text-center font-medium text-on-brand hover:brightness-110">{t('Start an application')}</Link>
          <p className="text-center text-xs text-slate-500">{t('You will sign in or create an account, so your documents stay private.')}</p>
          <Link to="/contact?service=visa_assistance" className="block text-center text-sm text-slate-600 hover:underline">{t('Ask a question first')}</Link>
        </aside>
      </div>
    </div>
  )
}
