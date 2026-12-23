import { useState } from 'react'
import { useForm } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Link, useParams } from 'react-router'
import { ArrowLeft, Pencil } from 'lucide-react'
import { Alert, Button, Card, Field, FullPageMessage, Modal, PageHeader, Select, Spinner, Textarea, useToast } from '../../components/ui'
import { get, send, toApiError } from '../../lib/api'
import { countryName } from '../../lib/countries'
import { formatDate, formatDateTime } from '../../lib/format'
import { applyServerErrors } from '../../lib/forms'
import type { StaffMember, VisaApplication, VisaDocument, VisaOptions, VisaStatus } from '../../lib/types'
import { ApplicantFields } from '../visa/ApplicantFields'
import { applicantPayload, applicantSchema, type ApplicantValues } from '../visa/applicant'
import { documentLabels } from '../visa/labels'
import { DocumentList, DocumentUpload, VisaDisclaimer, VisaFees, VisaHistory, VisaStatusBadge } from '../visa/shared'
import { useAdmin } from './context'
import { StaffVisaFeesCard } from '../visa/VisaFeePayment'

function StatusCard({ a, options, onChange }: { a: VisaApplication; options: VisaOptions; onChange: (a: VisaApplication) => void }) {
  const toast = useToast()
  const next = a.next_statuses ?? []
  const [to, setTo] = useState<VisaStatus | ''>('')
  const [note, setNote] = useState('')
  const needsNote = to !== '' && options.note_required.includes(to)
  const decision = to === 'approved' || to === 'rejected'
  const mutation = useMutation({
    mutationFn: () => send<VisaApplication>('post', `/agency/visa-applications/${a.reference}/status`, { status: to, note: note.trim() || null }),
    onSuccess: (updated) => { onChange(updated); setTo(''); setNote(''); toast.success(`Status changed to ${updated.status_label}. The applicant was e-mailed.`) },
  })
  if (!next.length) return <Card title="Status"><p className="text-sm text-slate-600">This application is closed. No further status changes are possible.</p></Card>
  return (
    <Card title="Change status">
      <div className="space-y-3">
        {mutation.isError && <Alert>{toApiError(mutation.error).message}</Alert>}
        <Field label="New status">{(p) => (
          <Select {...p} value={to} onChange={(e) => setTo(e.target.value as VisaStatus)}>
            <option value="">Choose…</option>
            {next.map((s) => <option key={s} value={s}>{s === 'approved' ? 'Approved by the authority' : s === 'rejected' ? 'Refused by the authority' : options.statuses[s]}</option>)}
          </Select>
        )}</Field>
        {decision && <Alert tone="warning">Record a decision only once the authority has issued it. The applicant is told the decision was made by the authority.</Alert>}
        <Field label={needsNote ? 'Note to the applicant' : 'Note to the applicant (optional)'} required={needsNote} hint="Shown to the applicant and included in the e-mail">{(p) => <Textarea {...p} rows={3} value={note} onChange={(e) => setNote(e.target.value)} />}</Field>
        <Button disabled={!to || (needsNote && !note.trim())} loading={mutation.isPending} onClick={() => mutation.mutate()}>Update status</Button>
      </div>
    </Card>
  )
}

function ReviewModal({ doc, reference, onClose, onDone }: { doc: VisaDocument | null; reference: string; onClose: () => void; onDone: (a: VisaApplication) => void }) {
  const [status, setStatus] = useState<VisaDocument['status']>('accepted')
  const [note, setNote] = useState('')
  const mutation = useMutation({
    mutationFn: () => send<VisaApplication>('put', `/agency/visa-applications/${reference}/documents/${doc!.id}`, { status, note: note.trim() || null }),
    onSuccess: (a) => { onDone(a); setNote('') },
  })
  return (
    <Modal open={doc !== null} onClose={onClose} title={`Review ${doc?.original_name ?? 'document'}`}
      footer={<><Button variant="secondary" onClick={onClose}>Cancel</Button><Button loading={mutation.isPending} disabled={status === 'rejected' && !note.trim()} onClick={() => mutation.mutate()}>Save review</Button></>}>
      <div className="space-y-3">
        {mutation.isError && <Alert>{toApiError(mutation.error).message}</Alert>}
        <Field label="Result">{(p) => (
          <Select {...p} value={status} onChange={(e) => setStatus(e.target.value as VisaDocument['status'])}>
            {(['accepted', 'rejected', 'pending_review'] as const).map((s) => <option key={s} value={s}>{documentLabels[s]}</option>)}
          </Select>
        )}</Field>
        <Field label="Note to the applicant" required={status === 'rejected'} hint="Explain what is wrong, e.g. “Statement is older than 3 months”">{(p) => <Textarea {...p} rows={3} value={note} onChange={(e) => setNote(e.target.value)} />}</Field>
      </div>
    </Modal>
  )
}

function EditApplicant({ a, open, onClose, onSaved }: { a: VisaApplication; open: boolean; onClose: () => void; onSaved: (a: VisaApplication) => void }) {
  const [error, setError] = useState<string | null>(null)
  const x = a.applicant
  const form = useForm<ApplicantValues>({
    resolver: zodResolver(applicantSchema),
    defaultValues: {
      first_name: x.first_name, last_name: x.last_name, email: x.email, phone: x.phone ?? '', date_of_birth: x.date_of_birth ?? '', nationality: x.nationality,
      passport_number: x.passport_number ?? '', passport_expiry: x.passport_expiry ?? '', travel_date: a.travel_date ?? '', return_date: a.return_date ?? '', purpose: a.purpose ?? '',
    },
  })
  const save = form.handleSubmit(async (v) => {
    setError(null)
    try {
      onSaved(await send<VisaApplication>('put', `/agency/visa-applications/${a.reference}`, applicantPayload(v)))
    } catch (e) {
      const err = applyServerErrors(e, form.setError)
      setError(Object.keys(err.fieldErrors).length ? 'Some fields need attention.' : err.message)
    }
  })
  return (
    <Modal open={open} onClose={onClose} size="lg" title="Edit applicant details"
      footer={<><Button variant="secondary" onClick={onClose}>Cancel</Button><Button loading={form.formState.isSubmitting} onClick={save}>Save details</Button></>}>
      <form onSubmit={save} noValidate aria-label="Applicant details">
        {error && <div className="mb-3"><Alert>{error}</Alert></div>}
        <ApplicantFields register={form.register} errors={form.formState.errors} passportHint="Correct it only against the passport itself." />
      </form>
    </Modal>
  )
}

export default function VisaApplicationDetailPage() {
  const { reference } = useParams()
  const { can } = useAdmin()
  const qc = useQueryClient()
  const toast = useToast()
  const key = ['visa-application', reference]
  const base = `/agency/visa-applications/${reference}`
  const query = useQuery({ queryKey: key, queryFn: () => get<VisaApplication>(base) })
  const options = useQuery({ queryKey: ['visa-options'], queryFn: () => get<VisaOptions>('/agency/visa-options'), staleTime: Infinity })
  const staff = useQuery({ queryKey: ['staff'], queryFn: () => get<StaffMember[]>('/agency/staff'), enabled: can('staff.view') || can('staff.manage') })
  const [reviewing, setReviewing] = useState<VisaDocument | null>(null)
  const [editing, setEditing] = useState(false)
  const [notes, setNotes] = useState<string | null>(null)
  const set = (a: VisaApplication) => { qc.setQueryData(key, a); qc.invalidateQueries({ queryKey: ['visa-applications'] }) }
  const update = useMutation({
    mutationFn: (body: Record<string, unknown>) => send<VisaApplication>('put', base, body),
    onSuccess: (a) => { set(a); setNotes(null); toast.success('Saved') },
    onError: (e) => toast.error(toApiError(e).message),
  })

  if (query.isPending || options.isPending) return <FullPageMessage><Spinner /></FullPageMessage>
  if (query.isError) return <Alert>{toApiError(query.error).message}</Alert>
  if (options.isError) return <Alert>{toApiError(options.error).message}</Alert>
  const a = query.data
  const sensitive = Boolean(a.passport_visible)

  return (
    <>
      <PageHeader title={`${a.applicant.first_name} ${a.applicant.last_name}`}
        description={<span><span className="font-mono">{a.reference}</span> · {a.service.name} · {countryName(a.destination_country)}</span>}
        breadcrumbs={<Link to="/admin/visa/applications" className="inline-flex items-center gap-1 hover:underline"><ArrowLeft className="size-4" />Visa applications</Link>}
        actions={<VisaStatusBadge status={a.status} label={a.status_label} />} />

      <div className="grid gap-6 lg:grid-cols-3">
        <div className="space-y-6 lg:col-span-2">
          <Card title="Applicant" actions={a.can_upload && sensitive && <Button size="sm" variant="secondary" icon={<Pencil className="size-4" />} onClick={() => setEditing(true)}>Edit</Button>}>
            <dl className="grid gap-3 text-sm sm:grid-cols-3">
              <div><dt className="text-slate-500">E-mail</dt><dd className="break-all text-slate-900">{a.applicant.email}</dd></div>
              <div><dt className="text-slate-500">Phone</dt><dd className="text-slate-900">{a.applicant.phone ?? '—'}</dd></div>
              <div><dt className="text-slate-500">Customer</dt><dd>{a.customer ? <Link className="text-brand-ink hover:underline" to={`/admin/customers?search=${encodeURIComponent(a.customer.reference)}`}>{a.customer.full_name}</Link> : '—'}</dd></div>
              <div><dt className="text-slate-500">Date of birth</dt><dd className="text-slate-900">{formatDate(a.applicant.date_of_birth)}</dd></div>
              <div><dt className="text-slate-500">Nationality</dt><dd className="text-slate-900">{countryName(a.applicant.nationality)}</dd></div>
              <div><dt className="text-slate-500">Passport</dt><dd className="font-mono text-slate-900">{a.applicant.passport_number}</dd></div>
              <div><dt className="text-slate-500">Passport expiry</dt><dd className="text-slate-900">{formatDate(a.applicant.passport_expiry)}</dd></div>
              <div><dt className="text-slate-500">Travel</dt><dd className="text-slate-900">{a.travel_date ? formatDate(a.travel_date) : '—'}{a.return_date && ` – ${formatDate(a.return_date)}`}</dd></div>
              <div><dt className="text-slate-500">Submitted</dt><dd className="text-slate-900">{formatDateTime(a.submitted_at)}</dd></div>
            </dl>
            {a.purpose && <p className="mt-4 whitespace-pre-line text-sm text-slate-700"><span className="text-slate-500">Purpose: </span>{a.purpose}</p>}
            {!sensitive && <p className="mt-3 text-xs text-slate-500">The passport number is masked and documents cannot be opened: your role lacks “View passport and identity documents”.</p>}
          </Card>

          <Card title="Documents">
            <div className="space-y-4">
              <DocumentList documents={a.documents ?? []} base={base} canDownload={sensitive} onReview={a.can_upload ? setReviewing : undefined} />
              {a.can_upload && (
                <details>
                  <summary className="cursor-pointer text-sm font-medium text-brand-ink">Add a document (e.g. appointment letter or the issued visa)</summary>
                  <div className="mt-3"><DocumentUpload base={base} requirements={a.service.requirements} onUploaded={(next) => { set(next); toast.success('Document added') }} /></div>
                </details>
              )}
            </div>
          </Card>

          <Card title="History"><VisaHistory history={a.history ?? []} /></Card>
        </div>

        <div className="space-y-6">
          <StatusCard a={a} options={options.data} onChange={set} />
          <Card title="Team">
            <div className="space-y-4">
              <Field label="Assigned to">{(p) => (
                <Select {...p} disabled={update.isPending} value={a.assigned_to ?? ''} onChange={(e) => update.mutate({ assigned_to: e.target.value ? Number(e.target.value) : null })}>
                  <option value="">Unassigned</option>
                  {a.assignee && !staff.data?.some((m) => m.user.id === a.assignee?.id) && <option value={a.assignee.id}>{a.assignee.name}</option>}
                  {staff.data?.filter((m) => m.status === 'active').map((m) => <option key={m.user.id} value={m.user.id}>{m.user.name}</option>)}
                </Select>
              )}</Field>
              <Field label="Internal notes" hint="Never shown to the applicant">{(p) => <Textarea {...p} rows={4} value={notes ?? a.internal_notes ?? ''} onChange={(e) => setNotes(e.target.value)} />}</Field>
              {notes !== null && <Button size="sm" loading={update.isPending} onClick={() => update.mutate({ internal_notes: notes || null })}>Save notes</Button>}
            </div>
          </Card>
          <StaffVisaFeesCard a={a} canRequest={can('quotations.manage')} onChanged={(n) => { set(n); toast.success('Quotation sent to the customer') }} />
          <Card title="Fees when applied"><VisaFees service={a.service} className="space-y-3 text-sm" /></Card>
          <VisaDisclaimer text={a.disclaimer} compact />
        </div>
      </div>

      <ReviewModal doc={reviewing} reference={a.reference} onClose={() => setReviewing(null)} onDone={(next) => { set(next); setReviewing(null); toast.success('Review saved') }} />
      {editing && <EditApplicant a={a} open onClose={() => setEditing(false)} onSaved={(next) => { set(next); setEditing(false); toast.success('Applicant details saved') }} />}
    </>
  )
}
