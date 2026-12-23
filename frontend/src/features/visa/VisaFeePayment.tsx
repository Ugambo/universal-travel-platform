import { useState } from 'react'
import { Link } from 'react-router'
import { CreditCard, Send } from 'lucide-react'
import { Alert, Button, Card, Field, Input, Modal, Textarea } from '../../components/ui'
import { send, toApiError } from '../../lib/api'
import { formatMoney } from '../../lib/format'
import type { VisaApplication, VisaFeeBooking } from '../../lib/types'

const OPEN = ['submitted', 'under_review', 'documents_required', 'processing', 'approved']
const AWAITING_CUSTOMER = ['quotation_sent', 'awaiting_payment', 'payment_processing']

function FeeSummary({ fee }: { fee: VisaFeeBooking }) {
  return (
    <dl className="grid grid-cols-3 gap-3 text-sm">
      <div><dt className="text-slate-500">Total</dt><dd className="font-semibold tabular-nums text-slate-900">{Number(fee.total) > 0 ? formatMoney(fee.total, fee.currency) : 'Awaiting acceptance'}</dd></div>
      <div><dt className="text-slate-500">Paid</dt><dd className="tabular-nums">{formatMoney(fee.amount_paid, fee.currency)}</dd></div>
      <div><dt className="text-slate-500">Outstanding</dt><dd className="tabular-nums">{formatMoney(fee.outstanding, fee.currency)}</dd></div>
    </dl>
  )
}

/** Staff: request the application's fees as a quotation the customer accepts and pays online. */
export function StaffVisaFeesCard({ a, canRequest, onChanged }: { a: VisaApplication; canRequest: boolean; onChanged: (a: VisaApplication) => void }) {
  const [open, setOpen] = useState(false)
  const fee = a.fee_booking
  const canAsk = canRequest && OPEN.includes(a.status) && (!fee || fee.status === 'cancelled')
  if (!fee && !canAsk) return null
  return (
    <Card title="Fee payment" actions={canAsk && <Button size="sm" icon={<Send className="size-4" />} onClick={() => setOpen(true)}>{fee ? 'Request again' : 'Request payment'}</Button>}>
      {fee ? (
        <div className="space-y-3">
          <p className="text-sm">Booking <Link className="font-mono font-medium text-brand hover:underline" to={`/admin/bookings/${fee.reference}`}>{fee.reference}</Link> · {fee.status_label}</p>
          <FeeSummary fee={fee} />
          {fee.status === 'cancelled' && <p className="text-xs text-slate-500">This fee booking was cancelled. You can request the fees again.</p>}
        </div>
      ) : <p className="text-sm text-slate-600">Send the customer a quotation for the fees. They accept it and pay online (or you record a bank transfer) on the linked booking.</p>}
      {open && <RequestFeesDialog a={a} onClose={() => setOpen(false)} onDone={(n) => { setOpen(false); onChanged(n) }} />}
    </Card>
  )
}

function RequestFeesDialog({ a, onClose, onDone }: { a: VisaApplication; onClose: () => void; onDone: (a: VisaApplication) => void }) {
  const [serviceFee, setServiceFee] = useState(a.service.service_fee ?? '')
  const [governmentFee, setGovernmentFee] = useState(a.service.government_fee ?? '')
  const [notes, setNotes] = useState('')
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState<{ message: string; fields: Record<string, string[]> } | null>(null)
  const submit = async () => {
    setBusy(true)
    setError(null)
    try {
      onDone(await send<VisaApplication>('post', `/agency/visa-applications/${a.reference}/fee-request`, {
        service_fee: serviceFee || 0, government_fee: governmentFee || null, notes: notes.trim() || null,
      }))
    } catch (e) {
      const err = toApiError(e)
      setError({ message: err.message, fields: err.fieldErrors })
    } finally {
      setBusy(false)
    }
  }
  return (
    <Modal open title="Request fee payment" onClose={onClose}>
      <div className="space-y-4">
        <p className="text-sm text-slate-600">Amounts are in {a.service.currency}. The government fee on the service is indicative: check the current amount before sending. The customer receives a quotation by e-mail and can pay online once they accept it.</p>
        {error && !Object.keys(error.fields).length && <Alert>{error.message}</Alert>}
        <div className="grid gap-3 sm:grid-cols-2">
          <Field label="Service fee" required error={error?.fields.service_fee?.[0]}>{(p) => <Input {...p} inputMode="decimal" value={serviceFee} onChange={(e) => setServiceFee(e.target.value)} />}</Field>
          <Field label="Government / embassy fee" error={error?.fields.government_fee?.[0]}>{(p) => <Input {...p} inputMode="decimal" value={governmentFee} onChange={(e) => setGovernmentFee(e.target.value)} />}</Field>
        </div>
        <Field label="Note to the customer" hint="Optional">{(p) => <Textarea {...p} rows={3} value={notes} onChange={(e) => setNotes(e.target.value)} />}</Field>
        <div className="flex justify-end gap-2">
          <Button variant="secondary" onClick={onClose}>Cancel</Button>
          <Button loading={busy} onClick={() => void submit()}>Send quotation</Button>
        </div>
      </div>
    </Modal>
  )
}

/** Customer: where to review and pay the fees the agency requested. */
export function CustomerVisaFeesCard({ a }: { a: VisaApplication }) {
  const fee = a.fee_booking
  if (!fee || fee.status === 'cancelled') return null
  const due = AWAITING_CUSTOMER.includes(fee.status) && fee.payment_status !== 'paid'
  return (
    <Card title="Fees" actions={
      <Link to={`/account/bookings/${fee.reference}`} className={due ? 'inline-flex items-center gap-2 rounded-lg bg-brand px-3 py-1.5 text-sm font-medium text-on-brand hover:opacity-90' : 'inline-flex items-center gap-2 rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50'}>
        <CreditCard className="size-4" aria-hidden />{fee.status === 'quotation_sent' ? 'Review and pay' : due ? 'Pay fees' : 'View payment'}
      </Link>}>
      {fee.status === 'quotation_sent' && <p className="mb-3 text-sm text-slate-600">The agency has sent the fees for this application. Review and accept the quotation, then pay online.</p>}
      {fee.payment_status === 'paid' && <p className="mb-3 text-sm text-emerald-700">Fees paid. Thank you.</p>}
      <FeeSummary fee={fee} />
    </Card>
  )
}
