import { useRef, useState } from 'react'
import { Download, FileText, Scale, Trash2, Upload } from 'lucide-react'
import { Alert, Badge, Button, Field, Select } from '../../components/ui'
import { api, ensureCsrf, toApiError } from '../../lib/api'
import { downloadDocument } from '../../lib/download'
import { formatDateTime, formatMoney } from '../../lib/format'
import type { VisaApplication, VisaDocument, VisaHistoryEntry, VisaRequirement, VisaService } from '../../lib/types'
import { DOCUMENT_MAX_KB, DOCUMENT_TYPES, documentLabels, documentProblem, documentTone, fileSize, visaTone } from './labels'
import { useT } from '../../i18n/core'

export function VisaStatusBadge({ status, label }: { status: VisaApplication['status']; label: string }) {
  const t = useT()
  return <Badge tone={visaTone[status]}>{t(label)}</Badge>
}

/** The authority-decides statement. Always shown next to visa services and applications. */
export function VisaDisclaimer({ text, compact }: { text: string; compact?: boolean }) {
  const t = useT()
  return (
    <div role="note" aria-label={t('Who decides visa applications')} className={compact ? 'flex gap-2 text-xs text-slate-600' : 'flex gap-3 rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-slate-800'}>
      <Scale className={compact ? 'mt-0.5 size-3.5 shrink-0 text-amber-600' : 'mt-0.5 size-5 shrink-0 text-amber-600'} aria-hidden />
      <p>{text}</p>
    </div>
  )
}

export function VisaFees({ service, className }: { service: Pick<VisaService, 'service_fee' | 'government_fee' | 'currency'>; className?: string }) {
  const t = useT()
  return (
    <dl className={className ?? 'grid grid-cols-2 gap-3 text-sm'}>
      <div><dt className="text-slate-500">{t('Agency service fee')}</dt><dd className="font-medium text-slate-900">{service.service_fee ? formatMoney(service.service_fee, service.currency) : t('On request')}</dd></div>
      <div><dt className="text-slate-500">{t('Government / embassy fee')}</dt><dd className="font-medium text-slate-900">{service.government_fee ? t('{amount} (indicative)', { amount: formatMoney(service.government_fee, service.currency) }) : t('Set by the authority')}</dd></div>
    </dl>
  )
}

export function RequirementList({ requirements }: { requirements: VisaRequirement[] }) {
  const t = useT()
  if (!requirements.length) return <p className="text-sm text-slate-500">{t('The agency will tell you which documents are needed.')}</p>
  return (
    <ul className="space-y-2">
      {requirements.map((r) => (
        <li key={r.label} className="flex gap-2 text-sm">
          <FileText className="mt-0.5 size-4 shrink-0 text-slate-500" aria-hidden />
          <div>
            <p className="font-medium text-slate-800">{r.label} {!r.required && <span className="font-normal text-slate-500">{t('(if applicable)')}</span>}</p>
            {r.description && <p className="text-slate-600">{r.description}</p>}
          </div>
        </li>
      ))}
    </ul>
  )
}

export function VisaHistory({ history }: { history: VisaHistoryEntry[] }) {
  const t = useT()
  return (
    <ol className="space-y-3" aria-label={t('Status history')}>
      {[...history].reverse().map((h) => (
        <li key={h.id} className="border-l-2 border-slate-200 pl-3 text-sm">
          <p className="font-medium text-slate-800">{h.to_label}</p>
          <p className="text-xs text-slate-500">{formatDateTime(h.created_at)} · {h.actor_name ?? (h.actor_type === 'customer' ? t('Applicant') : h.actor_type === 'staff' ? t('Agency') : t('System'))}</p>
          {h.note && <p className="mt-1 whitespace-pre-line text-slate-700">{h.note}</p>}
        </li>
      ))}
    </ol>
  )
}

/**
 * The documents of an application. `base` is the API path of the application;
 * staff pass `onReview` to accept or reject documents.
 */
export function DocumentList({ documents, base, onRemove, onReview, canDownload = true }: {
  documents: VisaDocument[]
  base: string
  onRemove?: (d: VisaDocument) => void
  onReview?: (d: VisaDocument) => void
  canDownload?: boolean
}) {
  const t = useT()
  const [error, setError] = useState<string | null>(null)
  if (!documents.length) return <p className="text-sm text-slate-500">{t('No documents uploaded yet.')}</p>
  return (
    <div className="space-y-2">
      {error && <Alert>{error}</Alert>}
      <ul className="divide-y divide-slate-100" aria-label={t('Documents')}>
        {documents.map((d) => (
          <li key={d.id} className="flex flex-wrap items-start justify-between gap-3 py-3">
            <div className="min-w-0">
              <p className="truncate text-sm font-medium text-slate-900">{d.original_name}</p>
              <p className="text-xs text-slate-500">
                {d.requirement ?? t('Other document')} · {fileSize(d.size)} · {d.uploaded_by_type === 'staff' ? (d.uploaded_by_name ? t('Added by the agency ({name})', { name: d.uploaded_by_name }) : t('Added by the agency')) : t('Uploaded by the applicant')} · {formatDateTime(d.created_at)}
              </p>
              {d.review_note && <p className="mt-1 text-sm text-slate-700">{t('Note:')} {d.review_note}</p>}
            </div>
            <div className="flex items-center gap-1">
              <Badge tone={documentTone[d.status]}>{t(documentLabels[d.status])}</Badge>
              {canDownload && <Button size="sm" variant="ghost" aria-label={t('Download {name}', { name: d.original_name })} icon={<Download className="size-4" />}
                onClick={() => { setError(null); downloadDocument(`${base}/documents/${d.id}`, d.original_name).catch((e) => setError(toApiError(e).message)) }} />}
              {onReview && <Button size="sm" variant="secondary" onClick={() => onReview(d)}>{t('Review')}</Button>}
              {onRemove && d.can_remove && <Button size="sm" variant="ghost" aria-label={t('Remove {name}', { name: d.original_name })} icon={<Trash2 className="size-4 text-red-600" />} onClick={() => onRemove(d)} />}
            </div>
          </li>
        ))}
      </ul>
    </div>
  )
}

/** Uploads one document at a time to `${base}/documents` and hands back the updated application. */
export function DocumentUpload({ base, requirements, onUploaded }: { base: string; requirements: VisaRequirement[]; onUploaded: (a: VisaApplication) => void }) {
  const t = useT()
  const input = useRef<HTMLInputElement>(null)
  const [requirement, setRequirement] = useState(requirements[0]?.label ?? '')
  const [file, setFile] = useState<File | null>(null)
  const [error, setError] = useState<string | null>(null)
  const [busy, setBusy] = useState(false)

  async function upload() {
    if (!file) { setError(t('Choose a file to upload.')); return }
    const problem = documentProblem(file, DOCUMENT_MAX_KB, DOCUMENT_TYPES)
    if (problem) { setError(t(problem.text, problem.vars)); return }
    setBusy(true); setError(null)
    try {
      await ensureCsrf()
      const body = new FormData()
      body.append('file', file)
      if (requirement) body.append('requirement', requirement)
      const res = await api.post<{ data: VisaApplication }>(`${base}/documents`, body)
      setFile(null)
      if (input.current) input.current.value = ''
      onUploaded(res.data.data)
    } catch (e) {
      const err = toApiError(e)
      setError(err.fieldErrors.file?.[0] ?? err.message)
    } finally { setBusy(false) }
  }

  return (
    <div className="space-y-3 rounded-xl border border-dashed border-slate-300 p-4">
      <div className="grid gap-3 sm:grid-cols-2">
        <Field label={t('Document for')}>{(p) => (
          <Select {...p} value={requirement} onChange={(e) => setRequirement(e.target.value)}>
            {requirements.map((r) => <option key={r.label} value={r.label}>{r.label}</option>)}
            <option value="">{t('Other document')}</option>
          </Select>
        )}</Field>
        <Field label={t('File')} hint={t('PDF, JPG or PNG, up to {size}', { size: fileSize(DOCUMENT_MAX_KB * 1024) })} error={error ?? undefined}>{(p) => (
          <input {...p} ref={input} type="file" accept=".pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png"
            className="block w-full text-sm text-slate-700 file:mr-3 file:rounded-lg file:border-0 file:bg-slate-100 file:px-3 file:py-2 file:text-sm file:font-medium hover:file:bg-slate-200"
            onChange={(e) => { setFile(e.target.files?.[0] ?? null); setError(null) }} />
        )}</Field>
      </div>
      <Button size="sm" icon={<Upload className="size-4" />} loading={busy} onClick={upload}>{t('Upload document')}</Button>
    </div>
  )
}
