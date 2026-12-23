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
import { ApplicantDetails, DocumentList, DocumentUpload, RequirementChecklist, VisaDisclaimer, VisaFees, VisaHistory, VisaStatusBadge } from '../visa/shared'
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

      {(a.checklist?.length ?? 0) > 0 && (
        <Card title={t('Documents requested for this visa')}>
          <RequirementChecklist a={a} base={base} audience="customer" onUpdated={(next, message) => { update(next); toast.success(message) }} />
          {a.profile_documents && !a.profile_documents.passport_data_page && a.checklist?.some((i) => i.kind === 'passport_data_page' && i.status === 'missing') && (
            <p className="mt-3 text-xs text-slate-500">{t('Tip: keep your passport data page on your profile and you can reuse it for every application.')} <Link to="/account/profile" className="font-medium text-brand-ink underline">{t('Go to your profile')}</Link></p>
          )}
        </Card>
      )}

      <Card title={t('Uploaded documents')}>
        <div className="space-y-4">
          <DocumentList documents={a.documents ?? []} base={base} onRemove={setRemoving} />
          {a.can_upload ? (
            <details open={!a.checklist?.length}>
              <summary className="cursor-pointer text-sm font-medium text-brand-ink">{t('Upload another document')}</summary>
              <div className="mt-3"><DocumentUpload base={base} requirements={a.service.requirements} onUploaded={(next) => { update(next); toast.success(t('Document uploaded')) }} /></div>
            </details>
          ) : <p className="text-sm text-slate-500">{t('This application is closed; documents can no longer be added.')}</p>}
        </div>
      </Card>

      <Card title={t('Application details')}>
        <ApplicantDetails a={a} />
        <p className="mt-4 text-xs text-slate-500">{t('Submitted on {date}. To correct a detail, contact the agency.', { date: formatDate(a.submitted_at) })}</p>
      </Card>

      <div className="grid gap-6 md:grid-cols-2">
        <Card title={t('Fees')}>
          <VisaFees service={a.service} />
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
