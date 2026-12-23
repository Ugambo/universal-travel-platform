import { useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Link, useParams } from 'react-router'
import { ArrowLeft, Check, Pencil, X } from 'lucide-react'
import { Alert, Badge, Button, Card, Field, Modal, Spinner, Textarea, useToast } from '../../components/ui'
import { get, send, toApiError } from '../../lib/api'
import { bookingTone, formatDate, formatMoney, humanize } from '../../lib/format'
import type { Booking, Quotation, SavedTraveller } from '../../lib/types'
import { CustomerConfirmationCard } from '../bookings/SupplierReferences'
import { HistoryList, QuotationView, StatusBadge, TravellersEditor, TravellersTable, travellerSummary } from '../bookings/shared'
import { needsVerification, VerifyNotice } from './VerifyNotice'
import { PayCard, PaymentHistoryCard } from './Payments'
import { ServiceDetailsCard } from '../bookings/ServiceDetails'
import { DocumentButton } from '../payments/shared'

export default function AccountBookingDetailPage() {
  const { reference } = useParams()
  const qc = useQueryClient()
  const toast = useToast()
  const key = ['customer-booking', reference]
  const query = useQuery({ queryKey: key, queryFn: () => get<Booking>(`/customer/bookings/${reference}`) })
  const [editing, setEditing] = useState(false)
  // Loaded only while the traveller editor is open, to fill rows from.
  const saved = useQuery({ queryKey: ['saved-travellers'], queryFn: () => get<SavedTraveller[]>('/customer/travellers'), enabled: editing })
  const [declining, setDeclining] = useState<Quotation | null>(null)
  const [note, setNote] = useState('')
  const respond = useMutation({
    mutationFn: ({ q, accept, note }: { q: Quotation; accept: boolean; note?: string }) => send<Booking>('post', `/customer/bookings/${reference}/quotations/${q.id}/respond`, { accept, note: note || null }),
    onSuccess: (b, v) => { qc.setQueryData(key, b); qc.invalidateQueries({ queryKey: ['customer-bookings'] }); setDeclining(null); toast.success(v.accept ? 'Quotation accepted' : 'Quotation declined') },
    onError: (e) => { toast.error(toApiError(e).message); qc.invalidateQueries({ queryKey: key }) },
  })

  if (query.isPending) return <Spinner />
  if (query.isError) return needsVerification(query.error) ? <VerifyNotice error={toApiError(query.error)} /> : <Alert>{toApiError(query.error).message}</Alert>
  const b = query.data
  const open = b.quotations?.find((q) => q.status === 'sent' && !q.is_expired)
  const past = b.quotations?.filter((q) => q !== open) ?? []

  return (
    <div className="space-y-6">
      <Link to="/account/bookings" className="inline-flex items-center gap-1 text-sm text-slate-600 hover:underline"><ArrowLeft className="size-4" />All bookings</Link>
      <div className="flex flex-wrap items-start justify-between gap-4">
        <div>
          <p className="font-mono text-sm text-slate-500">{b.reference}</p>
          <h2 className="text-xl font-semibold text-slate-900">{b.package_title ?? humanize(b.service_key)}</h2>
          <p className="text-sm text-slate-500">{b.destination_text}{b.destination_text && ' · '}{b.travel_date ? `${formatDate(b.travel_date)}${b.return_date ? ` – ${formatDate(b.return_date)}` : ''}` : 'Dates to be confirmed'} · {travellerSummary(b)}</p>
        </div>
        <StatusBadge status={b.status} label={b.status_label} />
      </div>

      {b.status === 'awaiting_payment' && (
        <Alert tone="info" title="Quotation accepted">
          Amount due: <strong>{formatMoney(b.outstanding, b.currency)}</strong>. Your booking is confirmed only after payment is verified and the agency confirms your reservations.
        </Alert>
      )}
      {b.status === 'payment_processing' && <Alert tone="info" title="Payment processing">We are waiting for the payment provider to confirm your payment.</Alert>}
      {b.status === 'paid' && <Alert tone="success" title="Payment received">The agency is now securing your reservations and will confirm your booking by e-mail. Until then your booking is not confirmed.</Alert>}
      {b.status === 'confirmed' && <Alert tone="success" title="Booking confirmed">The agency has confirmed your booking. Download your confirmation below.</Alert>}
      <CustomerConfirmationCard b={b} />
      <PayCard b={b} />
      {b.status === 'awaiting_customer' && <Alert tone="warning" title="The agency needs more information">Please check your e-mail or contact the agency. Adding traveller details below may help.</Alert>}
      {b.status === 'cancelled' && <Alert title="This booking was cancelled">{b.cancellation_reason}</Alert>}

      {open && (
        <Card title={<span className="flex items-center gap-2">Quotation {open.reference} <Badge tone="yellow">awaiting your answer</Badge></span>}>
          <QuotationView q={open} />
          <div className="mt-3"><DocumentButton url={`/customer/bookings/${b.reference}/quotations/${open.id}/pdf`} fallbackName={`${open.reference}.pdf`}>Download PDF</DocumentButton></div>
          <div className="mt-5 flex flex-wrap gap-2">
            <Button icon={<Check className="size-4" />} loading={respond.isPending && respond.variables?.accept} onClick={() => respond.mutate({ q: open, accept: true })}>Accept quotation</Button>
            <Button variant="secondary" icon={<X className="size-4" />} onClick={() => { setNote(''); setDeclining(open) }}>Decline</Button>
          </div>
          <p className="mt-3 text-xs text-slate-500">Accepting does not take payment. Once you accept, you can pay from this page.</p>
        </Card>
      )}

      <ServiceDetailsCard b={b} />

      <Card title="Travellers" actions={b.can_edit_travellers && !editing && <Button size="sm" variant="secondary" icon={<Pencil className="size-4" />} onClick={() => setEditing(true)}>Edit</Button>}>
        {editing
          ? <TravellersEditor booking={b} endpoint={`/customer/bookings/${b.reference}/travellers`} showFullPassport={false} saved={saved.data ?? []} onCancel={() => setEditing(false)}
              onSaved={(nb) => { qc.setQueryData(key, nb); qc.invalidateQueries({ queryKey: ['saved-travellers'] }); setEditing(false); toast.success('Travellers saved') }} />
          : <TravellersTable travellers={b.travellers ?? []} />}
      </Card>

      <PaymentHistoryCard b={b} onChanged={() => { qc.invalidateQueries({ queryKey: key }); toast.success('Refund request sent to the agency') }} />

      {b.special_requests && <Card title="Your requests"><p className="whitespace-pre-line text-sm text-slate-700">{b.special_requests}</p></Card>}

      {past.length > 0 && (
        <Card title="Previous quotations">
          <ul className="space-y-4">
            {past.map((q) => (
              <li key={q.id}><details><summary className="flex cursor-pointer items-center justify-between gap-2 text-sm"><span className="font-medium">{q.reference}</span><span className="flex items-center gap-2">{formatMoney(q.total, q.currency)}<Badge tone={bookingTone(q.is_expired ? 'expired' : q.status)}>{q.is_expired ? 'expired' : q.status}</Badge></span></summary><div className="mt-3"><QuotationView q={q} /><div className="mt-2"><DocumentButton url={`/customer/bookings/${b.reference}/quotations/${q.id}/pdf`} fallbackName={`${q.reference}.pdf`}>Download PDF</DocumentButton></div></div></details></li>
            ))}
          </ul>
        </Card>
      )}

      <Card title="Status history"><HistoryList items={b.history ?? []} /></Card>

      <Modal open={!!declining} onClose={() => setDeclining(null)} title="Decline quotation"
        footer={<><Button variant="secondary" onClick={() => setDeclining(null)}>Cancel</Button><Button variant="danger" loading={respond.isPending} onClick={() => declining && respond.mutate({ q: declining, accept: false, note })}>Decline quotation</Button></>}>
        <Field label="Tell the agency why (optional)">{(p) => <Textarea {...p} value={note} maxLength={1000} onChange={(e) => setNote(e.target.value)} placeholder="For example: dates, budget or hotel preferences" />}</Field>
      </Modal>
    </div>
  )
}
