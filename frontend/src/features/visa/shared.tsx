import { useRef, useState, type ReactNode } from 'react'
import { CalendarClock, CheckCircle2, Download, FileText, Scale, Trash2, Upload, UserCheck } from 'lucide-react'
import { Alert, Badge, Button, Field, Select } from '../../components/ui'
import { api, ensureCsrf, send, toApiError } from '../../lib/api'
import { downloadDocument } from '../../lib/download'
import { formatDate, formatDateTime, formatMoney } from '../../lib/format'
import { countryName } from '../../lib/countries'
import type { CustomerDocumentType, VisaApplication, VisaChecklistItem, VisaDocument, VisaHistoryEntry, VisaRequirement, VisaService } from '../../lib/types'
import { checklistLabels, checklistTone, DOCUMENT_MAX_KB, DOCUMENT_TYPES, documentLabels, documentProblem, documentTone, fileSize, visaTone } from './labels'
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

export function RequirementList({ requirements, validityMonths, onProfile }: { requirements: VisaRequirement[]; validityMonths?: number | null; onProfile?: Partial<Record<CustomerDocumentType, boolean>> }) {
  const t = useT()
  const validity = validityMonths ? <p className="mb-3 flex gap-2 text-sm text-slate-700"><CalendarClock className="mt-0.5 size-4 shrink-0 text-amber-600" aria-hidden />{t('Your passport must be valid for at least {months} months after your return date.', { months: validityMonths })}</p> : null
  if (!requirements.length) return <>{validity}<p className="text-sm text-slate-500">{t('The agency will tell you which documents are needed.')}</p></>
  return (
    <>
    {validity}
    <ul className="space-y-2">
      {requirements.map((r) => (
        <li key={r.label} className="flex gap-2 text-sm">
          <FileText className="mt-0.5 size-4 shrink-0 text-slate-500" aria-hidden />
          <div>
            <p className="font-medium text-slate-800">{r.label} {!r.required && <span className="font-normal text-slate-500">{t('(if applicable)')}</span>}</p>
            {r.description && <p className="text-slate-600">{r.description}</p>}
            {r.kind && r.kind !== 'other' && onProfile?.[r.kind] && <p className="mt-0.5 flex items-center gap-1 text-xs text-emerald-700"><CheckCircle2 className="size-3.5" aria-hidden />{t('On file in your profile: you can add it with one click after you apply.')}</p>}
          </div>
        </li>
      ))}
    </ul>
    </>
  )
}

/**
 * Each requirement of the application and how far it is, with a quick upload
 * for each, and a one-click copy of the passport photo or data page held on
 * the customer's profile. `audience` changes only the wording.
 */
export function RequirementChecklist({ a, base, audience, onUpdated }: { a: VisaApplication; base: string; audience: 'customer' | 'staff'; onUpdated: (a: VisaApplication, message: string) => void }) {
  const t = useT()
  const [busy, setBusy] = useState<string | null>(null)
  const [error, setError] = useState<string | null>(null)
  const items = a.checklist ?? []
  if (!items.length) return null
  const required = items.filter((i) => i.required)
  const provided = required.filter((i) => i.status === 'pending_review' || i.status === 'accepted').length

  async function run(label: string, request: () => Promise<VisaApplication>, message: string) {
    setBusy(label); setError(null)
    try { onUpdated(await request(), message) } catch (e) {
      const err = toApiError(e)
      setError(err.fieldErrors.file?.[0] ?? err.message)
    } finally { setBusy(null) }
  }
  const fromProfile = (item: VisaChecklistItem) => run(item.label, () => send<VisaApplication>('post', `${base}/documents/from-profile`, { type: item.kind }), t('{name} added from the profile', { name: item.label }))
  const upload = (item: VisaChecklistItem, file: File) => {
    const problem = documentProblem(file, DOCUMENT_MAX_KB, DOCUMENT_TYPES)
    if (problem) { setError(t(problem.text, problem.vars)); return }
    return run(item.label, async () => {
      await ensureCsrf()
      const body = new FormData()
      body.append('file', file)
      body.append('requirement', item.label)
      return (await api.post<{ data: VisaApplication }>(`${base}/documents`, body)).data.data
    }, t('{name} uploaded', { name: item.label }))
  }

  return (
    <div className="space-y-3">
      {required.length > 0 && (
        <div>
          <p className="text-sm text-slate-700">{t('{done} of {total} required documents provided', { done: provided, total: required.length })}</p>
          <div className="mt-1.5 h-2 overflow-hidden rounded-full bg-slate-100" role="progressbar" aria-label={t('Required documents provided')} aria-valuemin={0} aria-valuemax={required.length} aria-valuenow={provided}>
            <div className="h-full rounded-full bg-chart-1 transition-[width]" style={{ width: `${(provided / required.length) * 100}%` }} />
          </div>
        </div>
      )}
      {error && <Alert>{error}</Alert>}
      <ul className="divide-y divide-slate-100 rounded-xl border border-slate-200" aria-label={t('Document checklist')}>
        {items.map((item) => {
          const open = a.can_upload && (item.status === 'missing' || item.status === 'rejected')
          const onFile = item.kind !== 'other' && a.profile_documents?.[item.kind]
          return (
            <li key={item.label} className="flex flex-wrap items-start justify-between gap-3 p-3">
              <div className="flex min-w-0 gap-2">
                {item.status === 'accepted' ? <CheckCircle2 className="mt-0.5 size-4 shrink-0 text-emerald-600" aria-hidden /> : <FileText className="mt-0.5 size-4 shrink-0 text-slate-500" aria-hidden />}
                <div className="min-w-0">
                  <p className="text-sm font-medium text-slate-900">{item.label} {!item.required && <span className="font-normal text-slate-500">{t('(if applicable)')}</span>}</p>
                  {item.description && <p className="text-sm text-slate-600">{item.description}</p>}
                </div>
              </div>
              <div className="flex flex-wrap items-center gap-2">
                <Badge tone={checklistTone[item.status]}>{t(checklistLabels[item.status])}</Badge>
                {open && onFile && (
                  <Button size="sm" variant="secondary" icon={<UserCheck className="size-4" />} loading={busy === item.label} onClick={() => fromProfile(item)}>
                    {audience === 'customer' ? t('Use the one from my profile') : t("Use the customer's profile copy")}
                  </Button>
                )}
                {open && (
                  <label className={`inline-flex cursor-pointer items-center gap-1.5 rounded-lg px-2.5 py-1.5 text-sm font-medium text-brand-ink hover:bg-brand-soft focus-within:ring-2 focus-within:ring-brand ${busy ? 'pointer-events-none opacity-60' : ''}`}>
                    <Upload className="size-4" aria-hidden />{item.status === 'rejected' ? t('Upload a new file') : t('Upload')}
                    <input type="file" className="sr-only" aria-label={t('Upload a file for {name}', { name: item.label })} accept=".pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png"
                      onChange={(e) => { const f = e.target.files?.[0]; e.target.value = ''; if (f) upload(item, f) }} />
                  </label>
                )}
              </div>
            </li>
          )
        })}
      </ul>
    </div>
  )
}

/** Everything the applicant entered, grouped as on the form. */
export function ApplicantDetails({ a, extra }: { a: VisaApplication; extra?: ReactNode }) {
  const t = useT()
  const x = a.applicant
  const v = (value: string | null | undefined) => value && value.trim() !== '' ? value : '—'
  const item = (label: string, value: ReactNode, wide = false, mono = false) => (
    <div className={wide ? 'sm:col-span-2 lg:col-span-3' : undefined}><dt className="text-slate-500">{label}</dt><dd className={`whitespace-pre-line break-words text-slate-900 ${mono ? 'font-mono' : ''}`}>{value}</dd></div>
  )
  const group = (title: string, children: ReactNode) => (
    <section>
      <h4 className="mb-2 text-xs font-semibold uppercase tracking-wide text-slate-500">{title}</h4>
      <dl className="grid gap-3 text-sm sm:grid-cols-2 lg:grid-cols-3">{children}</dl>
    </section>
  )
  return (
    <div className="space-y-5">
      {group(t('Personal'), <>
        {item(t('Sex (as on the passport)'), x.gender_label ? t(x.gender_label) : '—')}
        {item(t('Date of birth'), formatDate(x.date_of_birth))}
        {item(t('Place of birth'), v(x.place_of_birth))}
        {item(t('Nationality'), countryName(x.nationality))}
        {item(t('Marital status'), x.marital_status_label ? t(x.marital_status_label) : '—')}
      </>)}
      {group(t('Passport'), <>
        {item(t('Passport number'), v(x.passport_number), false, true)}
        {item(t('Issuing country'), x.passport_issuing_country ? countryName(x.passport_issuing_country) : '—')}
        {item(t('Date of issue'), x.passport_issue_date ? formatDate(x.passport_issue_date) : '—')}
        {item(t('Passport expiry'), formatDate(x.passport_expiry))}
      </>)}
      {group(t('Contact and work'), <>
        {item(t('E-mail'), <span className="break-all">{x.email}</span>)}
        {item(t('Phone'), v(x.phone))}
        {item(t('Occupation'), v(x.occupation))}
        {item(t('Employer, business or school'), v(x.employer))}
        {item(t('Home address'), v(x.home_address), true)}
      </>)}
      {group(t('Trip'), <>
        {item(t('Travel'), <>{a.travel_date ? formatDate(a.travel_date) : '—'}{a.return_date && ` – ${formatDate(a.return_date)}`}</>)}
        {item(t('Paid for by'), a.funding_source_label ? t(a.funding_source_label) : '—')}
        {a.sponsor_details && item(t('Sponsor'), a.sponsor_details)}
        {item(t('Accommodation'), v(a.accommodation), true)}
        {item(t('Purpose of the trip'), v(a.purpose), true)}
      </>)}
      {group(t('Travel history'), <>
        {item(t('Refused a visa before'), a.previous_refusal === null ? '—' : a.previous_refusal ? t('Yes') : t('No'))}
        {a.refusal_details && item(t('Details of the refusal'), a.refusal_details, true)}
      </>)}
      {(x.emergency_contact_name || x.emergency_contact_phone) && group(t('Emergency contact'), <>
        {item(t('Name'), v(x.emergency_contact_name))}
        {item(t('Phone'), v(x.emergency_contact_phone))}
      </>)}
      {extra}
    </div>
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
                {d.requirement ?? t('Other document')} · {fileSize(d.size)} · {d.source === 'profile' && <>{t('From the profile')} · </>}{d.uploaded_by_type === 'staff' ? (d.uploaded_by_name ? t('Added by the agency ({name})', { name: d.uploaded_by_name }) : t('Added by the agency')) : t('Uploaded by the applicant')} · {formatDateTime(d.created_at)}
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
  const [requirement, setRequirement] = useState(requirements.length ? requirements[0].label : '')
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
