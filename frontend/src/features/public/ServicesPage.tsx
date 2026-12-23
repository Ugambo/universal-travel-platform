import { Link } from 'react-router'
import { ArrowRight } from 'lucide-react'
import { EmptyState } from '../../components/ui'
import { useAgencySite } from '../site/SiteProvider'
import { ServiceIcon } from './serviceIcons'
import { useT } from '../../i18n'

export function PageHero({ title, subtitle }: { title: string; subtitle?: string }) {
  return (
    <section className="hero-pattern">
      <div className="mx-auto max-w-7xl px-4 py-16 text-white sm:px-6">
        <h1 className="text-4xl font-bold tracking-tight">{title}</h1>
        {subtitle && <p className="mt-3 max-w-2xl text-white/85">{subtitle}</p>}
      </div>
    </section>
  )
}

export default function ServicesPage() {
  const { services, agency } = useAgencySite()
  const t = useT()
  return (
    <>
      <PageHero title={t('Services')} subtitle={t('Travel services offered by {agency}.', { agency: agency.name })} />
      <div className="mx-auto max-w-7xl px-4 py-16 sm:px-6">
        {services.length === 0 ? <EmptyState title={t('No services are published yet')} /> : (
          <div className="grid gap-6 md:grid-cols-2 lg:grid-cols-3">
            {services.map((s) => (
              <article key={s.key} className="flex flex-col rounded-2xl border border-slate-200 bg-surface p-6">
                <span className="inline-flex w-fit rounded-xl bg-brand-soft p-3 text-brand-ink"><ServiceIcon k={s.key} className="size-6" /></span>
                <h2 className="mt-4 text-lg font-semibold text-slate-900">{s.name}</h2>
                <p className="mt-1 flex-1 text-sm text-slate-600">{s.description}</p>
                <p className="mt-3 text-xs font-medium uppercase tracking-wide text-slate-500">{t(s.booking_mode === 'instant' ? 'Online booking' : 'Enquiry based')}</p>
                <Link to={`/services/${s.key}`} className="mt-4 inline-flex items-center gap-1 text-sm font-medium text-brand-ink hover:underline">{t('Details')} <ArrowRight className="size-4" /></Link>
              </article>
            ))}
          </div>
        )}
      </div>
    </>
  )
}
