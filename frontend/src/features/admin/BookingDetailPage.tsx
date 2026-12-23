import { useState } from 'react'
import { useForm } from 'react-hook-form'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Link, useNavigate, useParams } from 'react-router'
import { ArrowLeft, Pencil, Plus, Send, Trash2 } from 'lucide-react'
import { Alert, Badge, Button, Card, ConfirmDialog, Field, FullPageMessage, Input, Modal, PageHeader, Select, Spinner, Textarea, useToast } from '../../components/ui'
import { get, send, toApiError } from '../../lib/api'
import { applyServerErrors } from '../../lib/forms'
import { bookingTone, formatDate, formatDateTime, formatMoney, humanize } from '../../lib/format'
import type { Booking, BookingStatus, Quotation, StaffMember } from '../../lib/types'
import { HistoryList, QuotationView, StatusBadge, TravellersEditor, TravellersTable, travellerSummary } from '../bookings/shared'
import { useAdmin } from './context'
import { QuotationEditor } from './QuotationEditor'
import { BookingPayments } from './BookingPayments'
import { SupplierReferencesCard } from '../bookings/SupplierReferences'
import { DocumentButton } from '../payments/shared'
import { ServiceDetailsCard } from '../bookings/ServiceDetails'
import { FlightItineraryEditor } from './FlightItineraryEditor'

const QUOTABLE: BookingStatus[] = ['draft', 'enquiry', 'awaiting_customer', 'quotation_sent']
const actionLabels: Partial<Record<BookingStatus, string>> = {
  enquiry: 'Mark as enquiry', awaiting_customer: 'Waiting on customer', cancelled: 'Cancel booking', confirmed: 'Confirm booking',
  pending_supplier_confirmation: 'Pending supplier', completed: 'Mark completed', failed: 'Mark failed', partially_cancelled: 'Partly cancelled',
}
const NOTE_REQUIRED: BookingStatus[] = ['cancelled', 'partially_cancelled', 'failed']

interface DetailsValues { destination_text: string; travel_date: string; return_date: string; adults: string; children: string; infants: string; special_requests: string; contact_name: string; contact_email: string; contact_phone: string }

function DetailsForm({ b, onSaved, onCancel }: { b: Booking; onSaved: (b: Booking) => void; onCancel: () => void }) {
  const [formError, setFormError] = useState<string | null>(null)
  const { register, handleSubmit, setError, formState: { errors, isSubmitting } } = useForm<DetailsValues>({
    defaultValues: { destination_text: b.destination_text ?? '', travel_date: b.travel_date ?? '', return_date: b.return_date ?? '', adults: String(b.adults), children: String(b.children), infants: String(b.infants), special_requests: b.special_requests ?? '', contact_name: b.contact_name, contact_email: b.contact_email, contact_phone: b.contact_phone ?? '' },
  })
  const onSubmit = handleSubmit(async (v) => {
    setFormError(null)
    try {
      onSaved(await send<Booking>('put', `/agency/bookings/${b.reference}`, { ...v, adults: Number(v.adults), children: Number(v.children), infants: Number(v.infants), travel_date: v.travel_date || null, return_date: v.return_date || null, destination_text: v.destination_text || null, special_requests: v.special_requests || null, contact_phone: v.contact_phone || null }))
    } catch (e) {
      const err = applyServerErrors(e, setError)
      if (!Object.keys(err.fieldErrors).length) setFormError(err.message)
    }
  })
  return (
    <form onSubmit={onSubmit} noValidate className="grid gap-4 sm:grid-cols-2">
      {formError && <div className="sm:col-span-2"><Alert>{formError}</Alert></div>}
      <Field label="Destination" className="sm:col-span-2">{(p) => <Input {...p} {...register('destination_text')} />}</Field>
      <Field label="Travel date" error={errors.travel_date?.message}>{(p) => <Input {...p} type="date" {...register('travel_date')} />}</Field>
      <Field label="Return date" error={errors.return_date?.message}>{(p) => <Input {...p} type="date" {...register('return_date')} />}</Field>
      <div className="grid grid-cols-3 gap-3 sm:col-span-2">
        <Field label="Adults" error={errors.adults?.message}>{(p) => <Input {...p} type="number" min={1} {...register('adults')} />}</Field>
        <Field label="Children" error={errors.children?.message}>{(p) => <Input {...p} type="number" min={0} {...register('children')} />}</Field>
        <Field label="Infants" error={errors.infants?.message}>{(p) => <Input {...p} type="number" min={0} {...register('infants')} />}</Field>
      </div>
      <Field label="Contact name" error={errors.contact_name?.message}>{(p) => <Input {...p} {...register('contact_name')} />}</Field>
      <Field label="Contact e-mail" error={errors.contact_email?.message}>{(p) => <Input {...p} type="email" {...register('contact_email')} />}</Field>
      <Field label="Contact phone" error={errors.contact_phone?.message}>{(p) => <Input {...p} {...register('contact_phone')} />}</Field>
      <Field label="Customer requests" className="sm:col-span-2">{(p) => <Textarea {...p} {...register('special_requests')} />}</Field>
      <div className="flex justify-end gap-2 sm:col-span-2"><Button variant="secondary" onClick={onCancel}>Cancel</Button><Button type="submit" loading={isSubmitting}>Save</Button></div>
    </form>
  )
}

export default function BookingDetailPage() {
  const { reference } = useParams()
  const { can } = useAdmin()
  const qc = useQueryClient()
  const toast = useToast()
  const navigate = useNavigate()
  const key = ['booking', reference]
  const query = useQuery({ queryKey: key, queryFn: () => get<Booking>(`/agency/bookings/${reference}`) })
  const staff = useQuery({ queryKey: ['staff'], queryFn: () => get<StaffMember[]>('/agency/staff'), enabled: can('staff.view') || can('staff.manage') })
  const [transition, setTransition] = useState<BookingStatus | null>(null)
  const [note, setNote] = useState('')
  const [editingDetails, setEditingDetails] = useState(false)
  const [editingItinerary, setEditingItinerary] = useState(false)
  const [editingTravellers, setEditingTravellers] = useState(false)
  const [quoting, setQuoting] = useState<Quotation | 'new' | null>(null)
  const [deletingQuote, setDeletingQuote] = useState<Quotation | null>(null)
  const [recording, setRecording] = useState<{ q: Quotation; accept: boolean } | null>(null)
  const [deleting, setDeleting] = useState(false)
  const [notes, setNotes] = useState<string | null>(null)

  const refresh = (b?: Booking) => { if (b) qc.setQueryData(key, b); qc.invalidateQueries({ queryKey: key }); qc.invalidateQueries({ queryKey: ['bookings'] }) }
  const onError = (e: unknown) => toast.error(toApiError(e).message)
  const changeStatus = useMutation({
    mutationFn: () => send<Booking>('post', `/agency/bookings/${reference}/status`, { status: transition, note: note || null }),
    onSuccess: (b) => { refresh(b); setTransition(null); toast.success(`Status changed to ${b.status_label}`) }, onError,
  })
  const update = useMutation({ mutationFn: (data: Record<string, unknown>) => send<Booking>('put', `/agency/bookings/${reference}`, data), onSuccess: (b) => { refresh(b); setNotes(null); toast.success('Saved') }, onError })
  const sendQuote = useMutation({ mutationFn: (q: Quotation) => send('post', `/agency/quotations/${q.id}/send`), onSuccess: () => { refresh(); toast.success('Quotation sent to the customer') }, onError })
  const deleteQuote = useMutation({ mutationFn: (q: Quotation) => send('delete', `/agency/quotations/${q.id}`), onSuccess: () => { refresh(); setDeletingQuote(null); toast.success('Draft deleted') }, onError })
  const recordAnswer = useMutation({
    mutationFn: () => send('post', `/agency/quotations/${recording?.q.id}/respond`, { accept: recording?.accept, note }),
    onSuccess: () => { refresh(); setRecording(null); toast.success('Answer recorded') }, onError,
  })
  const remove = useMutation({ mutationFn: () => send('delete', `/agency/bookings/${reference}`), onSuccess: () => { qc.invalidateQueries({ queryKey: ['bookings'] }); toast.success('Booking deleted'); navigate('/admin/bookings') }, onError })

  if (query.isPending) return <FullPageMessage><Spinner /></FullPageMessage>
  if (query.isError) return <Alert>{toApiError(query.error).message}</Alert>
  const b = query.data
  const transitions = (b.allowed_transitions ?? []).filter((t) => can(['cancelled', 'partially_cancelled'].includes(t) ? 'bookings.cancel' : t === 'confirmed' ? 'bookings.confirm' : 'bookings.update'))
  const canQuote = can('quotations.manage') && QUOTABLE.includes(b.status)
  const canEdit = can('bookings.update') && b.can_edit_travellers

  return (
    <>
      <PageHeader title={`${b.reference}`} description={<span className="flex flex-wrap items-center gap-2"><StatusBadge status={b.status} label={b.status_label} /><span>{b.contact_name}</span><span className="text-slate-500">·</span><span>received {formatDateTime(b.created_at)} via {b.source}</span></span>}
        breadcrumbs={<Link to="/admin/bookings" className="inline-flex items-center gap-1 hover:underline"><ArrowLeft className="size-4" />Bookings</Link>}
        actions={<div className="flex flex-wrap gap-2">
          {transitions.map((t) => <Button key={t} size="sm" variant={t === 'cancelled' || t === 'failed' ? 'danger' : 'secondary'} onClick={() => { setNote(''); changeStatus.reset(); setTransition(t) }}>{actionLabels[t] ?? humanize(t)}</Button>)}
          {can('bookings.cancel') && ['draft', 'cancelled'].includes(b.status) && <Button size="sm" variant="ghost" icon={<Trash2 className="size-4 text-red-600" />} onClick={() => setDeleting(true)}>Delete</Button>}
        </div>} />

      {b.status === 'awaiting_payment' && <div className="mb-6"><Alert tone="info" title="Awaiting payment">The customer accepted {b.quotations?.find((q) => q.id === b.accepted_quotation_id)?.reference ?? 'the quotation'}. They can pay online from their account if you have enabled a payment gateway, or you can record money received by bank transfer or in person under Payments.</Alert></div>}
      {b.status === 'paid' && <div className="mb-6"><Alert tone="info" title="Paid, not yet confirmed">Payment has been verified. Confirm the booking only once your suppliers have confirmed the reservations.</Alert></div>}

      <div className="grid gap-6 lg:grid-cols-3">
        <div className="space-y-6 lg:col-span-2">
          <Card title="Trip" actions={canEdit && <Button size="sm" variant="secondary" icon={<Pencil className="size-4" />} onClick={() => setEditingDetails(true)}>Edit</Button>}>
            <dl className="grid gap-4 text-sm sm:grid-cols-2">
              <div><dt className="text-slate-500">Service</dt><dd className="font-medium text-slate-900">{humanize(b.service_key)}</dd></div>
              <div><dt className="text-slate-500">Package</dt><dd className="font-medium text-slate-900">{b.package_title ? (b.package_id ? <Link to={`/admin/packages/${b.package_id}`} className="hover:underline">{b.package_title}</Link> : b.package_title) : '—'}</dd></div>
              <div><dt className="text-slate-500">Destination</dt><dd className="font-medium text-slate-900">{b.destination_text ?? '—'}</dd></div>
              <div><dt className="text-slate-500">Dates</dt><dd className="font-medium text-slate-900">{b.travel_date ? `${formatDate(b.travel_date)}${b.return_date ? ` – ${formatDate(b.return_date)}` : ''}` : 'Not set'}</dd></div>
              <div><dt className="text-slate-500">Travellers</dt><dd className="font-medium text-slate-900">{travellerSummary(b)}</dd></div>
              <div><dt className="text-slate-500">Contact</dt><dd className="font-medium text-slate-900">{b.contact_email}{b.contact_phone && <> · <a href={`tel:${b.contact_phone}`} className="hover:underline">{b.contact_phone}</a></>}</dd></div>
              {b.special_requests && <div className="sm:col-span-2"><dt className="text-slate-500">Customer requests</dt><dd className="whitespace-pre-line text-slate-800">{b.special_requests}</dd></div>}
              {b.cancellation_reason && <div className="sm:col-span-2"><dt className="text-slate-500">Cancellation reason</dt><dd className="text-slate-800">{b.cancellation_reason}</dd></div>}
            </dl>
          </Card>

          <ServiceDetailsCard b={b} staff actions={canEdit && b.service_key === 'flights' && <Button size="sm" variant="secondary" icon={<Pencil className="size-4" />} onClick={() => setEditingItinerary(true)}>Edit</Button>} />

          <Card title="Quotations" actions={canQuote && <Button size="sm" icon={<Plus className="size-4" />} onClick={() => setQuoting('new')}>New quotation</Button>}>
            {!b.quotations?.length ? <p className="text-sm text-slate-500">No quotations yet.{canQuote && ' Prepare one to send the customer a price.'}</p> : (
              <ul className="space-y-6">
                {b.quotations.map((q) => (
                  <li key={q.id} className="rounded-xl border border-slate-200 p-4">
                    <div className="mb-3 flex flex-wrap items-center justify-between gap-2">
                      <p className="font-medium text-slate-900">{q.reference} <Badge tone={bookingTone(q.is_expired ? 'expired' : q.status)}>{q.is_expired ? 'expired' : q.status}</Badge></p>
                      {(can('quotations.manage') || can('bookings.view')) && (
                        <div className="flex flex-wrap gap-2">
                          <DocumentButton url={`/agency/quotations/${q.id}/pdf`} fallbackName={`${q.reference}.pdf`}>PDF</DocumentButton>
                          {can('quotations.manage') && q.status === 'draft' && <>
                            <Button size="sm" variant="ghost" icon={<Pencil className="size-4" />} onClick={() => setQuoting(q)}>Edit</Button>
                            <Button size="sm" variant="ghost" icon={<Trash2 className="size-4 text-red-600" />} onClick={() => setDeletingQuote(q)}>Delete</Button>
                            {QUOTABLE.includes(b.status) && <Button size="sm" icon={<Send className="size-4" />} loading={sendQuote.isPending && sendQuote.variables?.id === q.id} onClick={() => sendQuote.mutate(q)}>Send to customer</Button>}
                          </>}
                          {can('quotations.manage') && q.status === 'sent' && !q.is_expired && b.status === 'quotation_sent' && <>
                            <Button size="sm" variant="secondary" onClick={() => { setNote(''); setRecording({ q, accept: true }) }}>Record acceptance</Button>
                            <Button size="sm" variant="ghost" onClick={() => { setNote(''); setRecording({ q, accept: false }) }}>Record decline</Button>
                          </>}
                        </div>
                      )}
                    </div>
                    <QuotationView q={q} />
                    {q.sent_at && <p className="mt-2 text-xs text-slate-500">Sent {formatDateTime(q.sent_at)}{q.responded_at && ` · answered ${formatDateTime(q.responded_at)}`}</p>}
                  </li>
                ))}
              </ul>
            )}
          </Card>

          {(can('payments.view') || can('payments.record') || can('refunds.process')) && Number(b.total) > 0 && <BookingPayments b={b} onChanged={() => refresh()} />}

          {['pending_supplier_confirmation', 'paid', 'confirmed', 'completed'].includes(b.status) || (b.supplier_references ?? []).length > 0
            ? <SupplierReferencesCard b={b} editable={can('bookings.update')} onSaved={(nb) => { refresh(nb); toast.success('Supplier references saved') }} />
            : null}
          <Card title="Travellers" actions={canEdit && !editingTravellers && <Button size="sm" variant="secondary" icon={<Pencil className="size-4" />} onClick={() => setEditingTravellers(true)}>Edit</Button>}>
            {editingTravellers
              ? <TravellersEditor booking={b} endpoint={`/agency/bookings/${b.reference}/travellers`} showFullPassport={can('customers.view_sensitive')} onCancel={() => setEditingTravellers(false)} onSaved={(nb) => { refresh(nb); setEditingTravellers(false); toast.success('Travellers saved') }} />
              : <TravellersTable travellers={b.travellers ?? []} />}
          </Card>
        </div>

        <div className="space-y-6">
          <Card title="Amounts">
            <dl className="space-y-2 text-sm">
              <div className="flex justify-between"><dt className="text-slate-500">Total</dt><dd className="font-semibold text-slate-900">{Number(b.total) > 0 ? formatMoney(b.total, b.currency) : 'Not quoted'}</dd></div>
              <div className="flex justify-between"><dt className="text-slate-500">Paid</dt><dd>{formatMoney(b.amount_paid, b.currency)}</dd></div>
              {Number(b.amount_refunded) > 0 && <div className="flex justify-between"><dt className="text-slate-500">Refunded</dt><dd>{formatMoney(b.amount_refunded, b.currency)}</dd></div>}
              <div className="flex justify-between"><dt className="text-slate-500">Outstanding</dt><dd>{formatMoney(b.outstanding, b.currency)}</dd></div>
              <div className="flex justify-between"><dt className="text-slate-500">Payment status</dt><dd><Badge tone={b.payment_status === 'paid' ? 'green' : b.payment_status === 'overpaid' ? 'red' : 'gray'}>{humanize(b.payment_status)}</Badge></dd></div>
            </dl>
          </Card>

          {b.customer && (
            <Card title="Customer">
              <p className="font-medium text-slate-900">{b.customer.full_name}</p>
              <p className="text-sm text-slate-500">{b.customer.reference}{b.customer.has_portal_account && ' · has an online account'}</p>
              {b.customer.email && <p className="mt-2 text-sm"><a href={`mailto:${b.customer.email}`} className="text-brand-ink hover:underline">{b.customer.email}</a></p>}
              {b.customer.phone && <p className="text-sm">{b.customer.phone}</p>}
            </Card>
          )}

          <Card title="Team">
            <div className="space-y-4">
              <Field label="Assigned to">{(p) => (
                <Select {...p} disabled={!can('bookings.update') || update.isPending} value={b.assigned_to ?? ''} onChange={(e) => update.mutate({ assigned_to: e.target.value ? Number(e.target.value) : null })}>
                  <option value="">Unassigned</option>
                  {b.assignee && !staff.data?.some((m) => m.user.id === b.assignee?.id) && <option value={b.assignee.id}>{b.assignee.name}</option>}
                  {staff.data?.filter((m) => m.status === 'active').map((m) => <option key={m.user.id} value={m.user.id}>{m.user.name}</option>)}
                </Select>
              )}</Field>
              <Field label="Internal notes" hint="Never shown to the customer">{(p) => <Textarea {...p} disabled={!can('bookings.update')} value={notes ?? b.internal_notes ?? ''} onChange={(e) => setNotes(e.target.value)} />}</Field>
              {notes !== null && <Button size="sm" loading={update.isPending} onClick={() => update.mutate({ internal_notes: notes || null })}>Save notes</Button>}
            </div>
          </Card>

          <Card title="History"><HistoryList items={b.history ?? []} /></Card>
        </div>
      </div>

      <Modal open={!!transition} onClose={() => setTransition(null)} title={transition ? actionLabels[transition] ?? humanize(transition) : ''}
        footer={<><Button variant="secondary" onClick={() => setTransition(null)}>Back</Button><Button variant={transition === 'cancelled' ? 'danger' : 'primary'} loading={changeStatus.isPending} disabled={!!transition && NOTE_REQUIRED.includes(transition) && !note.trim()} onClick={() => changeStatus.mutate()}>Confirm</Button></>}>
        <div className="space-y-3">
          {changeStatus.isError && <Alert>{toApiError(changeStatus.error).message}</Alert>}
          {transition === 'cancelled' && <p className="text-sm text-slate-600">The customer is told by e-mail, with the reason below.{Number(b.amount_paid) > 0 && ' Money already received stays recorded: issue any refund from the Payments panel.'}</p>}
          {transition === 'confirmed' && <p className="text-sm text-slate-600">Confirm only once every reservation (flights, hotels, services) has been confirmed by the supplier. The customer is told the booking is confirmed.</p>}
          {transition === 'awaiting_customer' && <p className="text-sm text-slate-600">The customer is told by e-mail that you need more information.</p>}
          <Field label={transition && NOTE_REQUIRED.includes(transition) ? 'Reason (required)' : 'Note (optional)'}>{(p) => <Textarea {...p} value={note} maxLength={500} onChange={(e) => setNote(e.target.value)} />}</Field>
        </div>
      </Modal>

      <Modal open={editingItinerary} onClose={() => setEditingItinerary(false)} title="Edit flight itinerary" size="lg">
        {editingItinerary && <FlightItineraryEditor b={b} onCancel={() => setEditingItinerary(false)} onSaved={(next) => { refresh(next); setEditingItinerary(false); toast.success('Itinerary updated') }} />}
      </Modal>
      <Modal open={editingDetails} onClose={() => setEditingDetails(false)} title="Edit trip details" size="lg">
        {editingDetails && <DetailsForm b={b} onCancel={() => setEditingDetails(false)} onSaved={(nb) => { refresh(nb); setEditingDetails(false); toast.success('Booking updated') }} />}
      </Modal>

      <Modal open={quoting !== null} onClose={() => setQuoting(null)} title={quoting === 'new' ? 'New quotation' : `Edit ${quoting?.reference ?? ''}`} size="lg">
        {quoting !== null && <QuotationEditor booking={b} quotation={quoting === 'new' ? null : quoting} onCancel={() => setQuoting(null)} onSaved={() => { refresh(); setQuoting(null); toast.success('Draft saved. Send it when ready.') }} />}
      </Modal>

      <Modal open={!!recording} onClose={() => setRecording(null)} title={recording?.accept ? 'Record acceptance' : 'Record decline'}
        footer={<><Button variant="secondary" onClick={() => setRecording(null)}>Back</Button><Button loading={recordAnswer.isPending} disabled={!note.trim()} onClick={() => recordAnswer.mutate()}>Record</Button></>}>
        <p className="mb-3 text-sm text-slate-600">Use this when the customer answered by phone, e-mail or in person. Customers with an online account can answer themselves.</p>
        <Field label="How did the customer answer? (required)">{(p) => <Textarea {...p} value={note} maxLength={1000} onChange={(e) => setNote(e.target.value)} placeholder="e.g. Accepted by phone with Musa, 18 Dec" />}</Field>
      </Modal>

      <ConfirmDialog open={!!deletingQuote} title="Delete draft quotation" confirmLabel="Delete" loading={deleteQuote.isPending} message={<>Delete <strong>{deletingQuote?.reference}</strong>?</>} onCancel={() => setDeletingQuote(null)} onConfirm={() => deletingQuote && deleteQuote.mutate(deletingQuote)} />
      <ConfirmDialog open={deleting} title="Delete booking" confirmLabel="Delete" loading={remove.isPending} message={<>Delete booking <strong>{b.reference}</strong>? It is kept in the audit trail.</>} onCancel={() => setDeleting(false)} onConfirm={() => remove.mutate()} />
    </>
  )
}
