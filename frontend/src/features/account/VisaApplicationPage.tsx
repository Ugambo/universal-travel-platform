import { useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Link, useParams } from 'react-router'
import { ArrowLeft } from 'lucide-react'
import { Alert, Button, Card, ConfirmDialog, Field, Spinner, Textarea, useToast } from '../../components/ui'
import { get, send, toApiError } from '../../lib/api'
import { countryName } from '../../lib/countries'
import { formatDate } from '../../lib/format'
import type { VisaApplication, VisaDocument } from '../../lib/types'
import { visaStatusHelp } from '../visa/labels'
import { DocumentList, DocumentUpload, RequirementList, VisaDisclaimer, VisaFees, VisaHistory, VisaStatusBadge } from '../visa/shared'
import { needsVerification, VerifyNotice } from './VerifyNotice'
import { CustomerVisaFeesCard } from '../visa/VisaFeePayment'
import { useT } from '../../i18n/core'

export default function VisaApplicationPage() {
  const t = useT()
  const { reference } = useParams()
  const qc = useQueryClient()
  const toast = useToast()
  const key = ['customer-visa-application', reference]
  const base = `/customer/visa-applications/${reference}`
  const query = useQuery({ queryKey: key, queryFn: () => get<VisaApplication>(base) })
  const [removing, setRemoving] = useState<VisaDocument | null>(null)
  const [withdrawing, setWithdrawing] = useState(false)
  const [note, setNote] = useState('')
  const update = (a: VisaApplication) => { qc.setQueryData(key, a); qc.invalidateQueries({ queryKey: ['customer-visa'] }) }

  const action = useMutation({
    mutationFn: (path: 'resubmit' | 'withdraw') => send<VisaApplication>('post', `${base}/${path}`, { note: note.trim() || null }),
    onSuccess: (a, path) => { update(a); setNote(''); setWithdrawing(false); toast.success(t(path === 'resubmit' ? 'Sent back to the agency for review' : 'Application withdrawn')) },
    onError: (e) => { toast.error(toApiError(e).message); setWithdrawing(false) },
  })
  const remove = useMutation({
    mutationFn: (d: VisaDocument) => send<VisaApplication>('delete', `${base}/documents/${d.id}`),
    onSuccess: (a) => { update(a); setRemoving(null); toast.success(t('Document removed')) },
    onError: (e) => { toast.error(toApiError(e).message); setRemoving(null) },
  })

  if (query.isPending) return <Spinner />
  if (query.isError) return needsVerification(query.error) ? <VerifyNotice error={toApiError(query.error)} /> : <Alert>{toApiError(query.error).message}</Alert>
  const a = query.data

  return (
    <div className="space-y-6">
      <div>
        <Link to="/account/visa" className="inline-flex items-center gap-1 text-sm font-medium text-brand-ink hover:underline"><ArrowLeft className="size-4" aria-hidden />{t('Visa applications')}</Link>
        <div className="mt-2 flex flex-wrap items-center justify-between gap-3">
          <div>
            <p className="font-mono text-xs text-slate-500">{a.reference}</p>
            <h2 className="text-xl font-semibold text-slate-900">{a.service.name}</h2>
            <p className="text-sm text-slate-600">{countryName(a.destination_country)} · {a.visa_category_label} · {a.applicant.first_name} {a.applicant.last_name}</p>
          </div>
          <VisaStatusBadge status={a.status} label={a.status_label} />
        </div>
      </div>

      <Alert tone={a.status === 'documents_required' ? 'warning' : a.status === 'rejected' ? 'error' : a.status === 'approved' ? 'success' : 'info'} title={a.status_label}>
        {t(visaStatusHelp[a.status])}
        {a.status === 'documents_required' && a.history?.at(-1)?.note && <span className="mt-1 block">{t('Agency note:')} {a.history.at(-1)?.note}</span>}
      </Alert>

      <CustomerVisaFeesCard a={a} />

      {a.can_resubmit && (
        <Card title={t('Send back for review')}>
          <p className="mb-3 text-sm text-slate-600">{t('When you have uploaded the requested documents, send the application back to the agency.')}</p>
          <Field label={t('Message to the agency (optional)')}>{(p) => <Textarea {...p} rows={2} value={note} onChange={(e) => setNote(e.target.value)} />}</Field>
          <div className="mt-3"><Button loading={action.isPending && action.variables === 'resubmit'} onClick={() => action.mutate('resubmit')}>{t('Send for review')}</Button></div>
        </Card>
      )}

      <Card title={t('Documents')}>
        <div className="space-y-4">
          <DocumentList documents={a.documents ?? []} base={base} onRemove={setRemoving} />
          {a.can_upload ? <DocumentUpload base={base} requirements={a.service.requirements} onUploaded={(next) => { update(next); toast.success(t('Document uploaded')) }} />
            : <p className="text-sm text-slate-500">{t('This application is closed; documents can no longer be added.')}</p>}
          <details>
            <summary className="cursor-pointer text-sm font-medium text-brand-ink">{t('Documents requested for this visa')}</summary>
            <div className="mt-3"><RequirementList requirements={a.service.requirements} /></div>
          </details>
        </div>
      </Card>

      <div className="grid gap-6 md:grid-cols-2">
        <Card title={t('Application details')}>
          <dl className="grid grid-cols-2 gap-3 text-sm">
            <div><dt className="text-slate-500">{t('Nationality')}</dt><dd className="text-slate-900">{countryName(a.applicant.nationality)}</dd></div>
            <div><dt className="text-slate-500">{t('Date of birth')}</dt><dd className="text-slate-900">{formatDate(a.applicant.date_of_birth)}</dd></div>
            <div><dt className="text-slate-500">{t('Passport')}</dt><dd className="font-mono text-slate-900">{a.applicant.passport_number}</dd></div>
            <div><dt className="text-slate-500">{t('Passport expiry')}</dt><dd className="text-slate-900">{formatDate(a.applicant.passport_expiry)}</dd></div>
            <div><dt className="text-slate-500">{t('Travel')}</dt><dd className="text-slate-900">{a.travel_date ? formatDate(a.travel_date) : '—'}{a.return_date && ` – ${formatDate(a.return_date)}`}</dd></div>
            <div><dt className="text-slate-500">{t('Submitted')}</dt><dd className="text-slate-900">{formatDate(a.submitted_at)}</dd></div>
          </dl>
          <div className="mt-4 border-t border-slate-100 pt-4"><VisaFees service={a.service} /></div>
          <p className="mt-2 text-xs text-slate-500">{t('Fees as shown when you applied. The agency confirms what is payable.')}</p>
        </Card>
        <Card title={t('Progress')}><VisaHistory history={a.history ?? []} /></Card>
      </div>

      <VisaDisclaimer text={a.disclaimer} />

      {a.can_withdraw && (
        <div className="flex justify-end"><Button variant="ghost" onClick={() => setWithdrawing(true)}>{t('Withdraw application')}</Button></div>
      )}
      <ConfirmDialog open={withdrawing} title={t('Withdraw application')} confirmLabel={t('Withdraw')} loading={action.isPending}
        message={<>{t('Withdraw application')} <strong>{a.reference}</strong>{t('? The agency stops working on it. You can apply again later.')}</>}
        onCancel={() => setWithdrawing(false)} onConfirm={() => action.mutate('withdraw')} />
      <ConfirmDialog open={removing !== null} title={t('Remove document')} confirmLabel={t('Remove')} loading={remove.isPending}
        message={<>{t('Remove')} <strong>{removing?.original_name}</strong>?</>} onCancel={() => setRemoving(null)} onConfirm={() => removing && remove.mutate(removing)} />
    </div>
  )
}
