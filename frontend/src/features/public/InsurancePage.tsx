import { useEffect } from 'react'
import { useQuery } from '@tanstack/react-query'
import { Link, useSearchParams } from 'react-router'
import { Alert, EmptyState, Spinner } from '../../components/ui'
import { getPage, toApiError } from '../../lib/api'
import { setDocumentMeta } from '../../lib/branding'
import type { InsuranceMeta, InsurancePlan } from '../../lib/types'
import { InsuranceQuoteForm } from '../insurance/InsuranceQuoteForm'
import { InsuranceDisclaimer, PlanCard } from '../insurance/shared'
import { useAgencySite } from '../site/SiteProvider'
import { NotFoundPage } from './NotFoundPage'
import { PageHero } from './ServicesPage'
import { useT } from '../../i18n/core'

export default function InsurancePage() {
  const t = useT()
  const { agency, services } = useAgencySite()
  const service = services.find((s) => s.key === 'travel_insurance')
  const [params, setParams] = useSearchParams()
  const query = useQuery({ queryKey: ['public-insurance'], queryFn: () => getPage<InsurancePlan, InsuranceMeta>('/insurance-plans'), enabled: Boolean(service) })
  useEffect(() => { setDocumentMeta({ title: `${t('Travel insurance')} · ${agency.name}` }) }, [agency.name, t])
  if (!service) return <NotFoundPage />

  const plans = query.data?.data ?? []
  const meta = query.data?.meta
  const plan = plans.find((p) => p.slug === params.get('plan')) ?? null
  const choose = (slug: string) => {
    const n = new URLSearchParams(params)
    if (slug) n.set('plan', slug); else n.delete('plan')
    setParams(n, { replace: true })
    if (slug) document.getElementById('quote')?.scrollIntoView?.({ behavior: 'smooth', block: 'start' })
  }

  return (
    <>
      <PageHero title={service.name} subtitle={service.description ?? t('Compare the travel insurance plans we offer and request a quote.')} />
      <div className="mx-auto max-w-7xl space-y-10 px-4 py-12 sm:px-6">
        {query.isPending ? <Spinner /> : query.isError ? <Alert>{toApiError(query.error).message}</Alert> : (
          <>
            {meta && <InsuranceDisclaimer text={meta.disclaimer} />}
            {plans.length === 0 ? (
              <EmptyState title={t('No plans listed yet')} description={t('Tell us about your trip below and we will find suitable cover.')}
                action={<Link to="/contact?service=travel_insurance" className="font-medium text-brand-ink hover:underline">{t('Contact the agency')}</Link>} />
            ) : (
              <section aria-label={t('Insurance plans')}>
                <div className="grid gap-6 md:grid-cols-2 lg:grid-cols-3">
                  {plans.map((p) => <PlanCard key={p.id} plan={p} selected={plan?.id === p.id} onSelect={() => choose(plan?.id === p.id ? '' : p.slug)} />)}
                </div>
                <p className="mt-4 text-xs text-slate-500">{t('Cover limits and conditions are summaries. The insurer\'s policy wording is what applies; read it before you buy.')}</p>
              </section>
            )}
            <section id="quote" aria-labelledby="quote-title" className="scroll-mt-24 rounded-2xl border border-slate-200 bg-surface p-6 sm:p-8">
              <h2 id="quote-title" className="text-xl font-semibold text-slate-900">{t('Request a quote')}</h2>
              <p className="mb-6 mt-1 text-sm text-slate-600">{t('We get a quote from the insurer for your exact trip and travellers and send it to you. There is nothing to pay now.')}</p>
              <InsuranceQuoteForm plans={plans} plan={plan} onPlanChange={choose} regions={meta?.regions ?? {}} maxTravellers={meta?.max_travellers ?? 9} />
            </section>
          </>
        )}
      </div>
    </>
  )
}
