import { Link, useParams } from 'react-router'
import { packageServices } from '../../lib/format'
import { useAgencySite } from '../site/SiteProvider'
import { NotFoundPage } from './NotFoundPage'
import { PageHero } from './ServicesPage'
import { ServiceIcon } from './serviceIcons'
import { ownForms } from '../../lib/serviceForms'
import { useT } from '../../i18n'

export default function ServiceDetailPage() {
  const { key } = useParams()
  const { services, agency } = useAgencySite()
  const service = services.find((s) => s.key === key)
  const t = useT()
  if (!service) return <NotFoundPage />
  return (
    <>
      <PageHero title={service.name} subtitle={service.description} />
      <div className="mx-auto grid max-w-5xl gap-10 px-4 py-16 sm:px-6 md:grid-cols-3">
        <div className="md:col-span-2">
          <ServiceIcon k={service.key} className="size-10 text-brand-ink" />
          <h2 className="mt-4 text-2xl font-semibold text-slate-900">{t('How it works')}</h2>
          <p className="mt-3 text-slate-600">
            {t('Send us your requirements and the {agency} team will review them and reply with suitable options and a quotation.', { agency: agency.name })}
            {service.key === 'visa_assistance' && ` ${t('Please note: visa decisions are made solely by the relevant government authorities, not by the travel agency.')}`}
          </p>
        </div>
        <aside className="rounded-2xl border border-slate-200 bg-surface p-6">
          <p className="font-semibold text-slate-900">{t('Interested?')}</p>
          <p className="mt-1 text-sm text-slate-600">{t("Tell us about your plans and we'll reply with a quotation.")}</p>
          <Link to={ownForms[service.key] ?? `/book?service=${service.key}`} className="mt-4 block rounded-lg bg-brand px-4 py-2.5 text-center font-medium text-on-brand hover:brightness-110">{t(service.key === 'flights' ? 'Request flights' : service.key === 'hotels' ? 'Find a hotel' : service.key === 'visa_assistance' ? 'See visa services' : service.key === 'travel_insurance' ? 'Compare plans and get a quote' : 'Request a booking')}</Link>
          {packageServices.includes(service.key) && <Link to="/packages" className="mt-2 block rounded-lg px-4 py-2.5 text-center font-medium text-brand-ink ring-1 ring-brand/30 hover:bg-brand/5">{t('Browse packages')}</Link>}
          <Link to={`/contact?service=${service.key}`} className="mt-2 block text-center text-sm text-slate-600 hover:underline">{t('Ask a question')}</Link>
        </aside>
      </div>
    </>
  )
}
