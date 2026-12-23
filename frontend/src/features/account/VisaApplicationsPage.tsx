import { useQuery } from '@tanstack/react-query'
import { Link } from 'react-router'
import { ChevronRight } from 'lucide-react'
import { Alert, EmptyState, Spinner } from '../../components/ui'
import { getPage, toApiError } from '../../lib/api'
import { countryName } from '../../lib/countries'
import { formatDate } from '../../lib/format'
import type { VisaApplication } from '../../lib/types'
import { VisaStatusBadge } from '../visa/shared'
import { needsVerification, VerifyNotice } from './VerifyNotice'
import { useT } from '../../i18n/core'

export default function VisaApplicationsPage() {
  const t = useT()
  const query = useQuery({ queryKey: ['customer-visa'], queryFn: () => getPage<VisaApplication>('/customer/visa-applications') })
  if (query.isPending) return <Spinner />
  if (query.isError) return needsVerification(query.error) ? <VerifyNotice error={toApiError(query.error)} /> : <Alert>{toApiError(query.error).message}</Alert>
  if (!query.data.data.length) {
    return <EmptyState title={t('No visa applications yet')} description={t('Choose a visa service to start an application and upload your documents.')}
      action={<Link to="/visa" className="font-medium text-brand-ink hover:underline">{t('See visa services')}</Link>} />
  }
  return (
    <ul className="space-y-3" aria-label={t('Your visa applications')}>
      {query.data.data.map((a) => (
        <li key={a.reference}>
          <Link to={`/account/visa/${a.reference}`} className="flex items-center justify-between gap-4 rounded-2xl border border-slate-200 bg-surface p-5 transition hover:shadow-md">
            <div className="min-w-0">
              <p className="font-mono text-xs text-slate-500">{a.reference}</p>
              <p className="truncate font-semibold text-slate-900">{a.service.name}</p>
              <p className="text-sm text-slate-500">{countryName(a.destination_country)} · {a.applicant.first_name} {a.applicant.last_name} · {a.travel_date ? t('Travel {date}', { date: formatDate(a.travel_date) }) : t('Travel date not given')}</p>
            </div>
            <div className="flex shrink-0 items-center gap-3">
              <VisaStatusBadge status={a.status} label={a.status_label} />
              <ChevronRight className="size-5 text-slate-500" aria-hidden />
            </div>
          </Link>
        </li>
      ))}
    </ul>
  )
}
