import { useState } from 'react'
import { Link } from 'react-router'
import { CreditCard, Send } from 'lucide-react'
import { Alert, Button, Card, Field, Input, Modal, Textarea } from '../../components/ui'
import { send, toApiError } from '../../lib/api'
import { formatMoney } from '../../lib/format'
import type { VisaApplication, VisaFeeBooking } from '../../lib/types'
import { useT } from '../../i18n/core'

const OPEN = ['submitted', 'under_review', 'documents_required', 'processing', 'approved']
const AWAITING_CUSTOMER = ['quotation_sent', 'awaiting_payment', 'payment_processing']

function FeeSummary({ fee }: { fee: VisaFeeBooking }) {
  const t = useT()
  return (
    <dl className="grid grid-cols-3 gap-3 text-sm">
      <div><dt className="text-slate-500">{t('Total')}</dt><dd className="font-semibold tabular-nums text-slate-900">{Number(fee.total) > 0 ? formatMoney(fee.total, fee.currency) : t('Awaiting acceptance')}</dd></div>
      <div><dt className="text-slate-500">{t('Paid')}</dt><dd className="tabular-nums">{formatMoney(fee.amount_paid, fee.currency)}</dd></div>
      <div><dt className="text-slate-500">{t('Outstanding')}</dt><dd className="tabular-nums">{formatMoney(fee.outstanding, fee.currency)}</dd></div>
    </dl>
  )
}

/** Staff: request the application's fees as a quotation the customer accepts and pays online. */
export function StaffVisaFeesCard({ a, canRequest, onChanged }: { a: VisaApplication; canRequest: boolean; onChanged: (a: VisaApplication) => void }) {
  const t = useT()
  const [open, setOpen] = useState(false)
  const fee = a.fee_booking
  const canAsk = canRequest && OPEN.includes(a.status) && (!fee || fee.status === 'cancelled')
  if (!fee && !canAsk) return null
  return (
    <Card title={t('Fee payment')} actions={canAsk && <Button size="sm" icon={<Send className="size-4" />} onClick={() => setOpen(true)}>{fee ? t('Request again') : t('Request payment')}</Button>}>
      {fee ? (
        <div className="space-y-3">
          <p className="text-sm">{t('Booking')} <Link className="font-mono font-medium text-brand-ink hover:underline" to={`/admin/bookings/${fee.reference}`}>{fee.reference}</Link> · {fee.status_label}</p>
          <FeeSummary fee={fee} />
          {fee.status === 'cancelled' && <p className="text-xs text-slate-500">{t('This fee booking was cancelled. You can request the fees again.')}</p>}
        </div>
      ) : <p className="text-sm text-slate-600">{t('Send the customer a quotation for the fees. They accept it and pay online (or you record a bank transfer) on the linked booking.')}</p>}
      {open && <RequestFeesDialog a={a} onClose={() => setOpen(false)} onDone={(n) => { setOpen(false); onChanged(n) }} />}
    </Card>
  )
}

function RequestFeesDialog({ a, onClose, onDone }: { a: VisaApplication; onClose: () => void; onDone: (a: VisaApplication) => void }) {
  const t = useT()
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
    <Modal open title={t('Request fee payment')} onClose={onClose}>
      <div className="space-y-4">
        <p className="text-sm text-slate-600">{t('Amounts are in')} {a.service.currency}{t('. The government fee on the service is indicative: check the current amount before sending. The customer receives a quotation by e-mail and can pay online once they accept it.')}</p>
        {error && !Object.keys(error.fields).length && <Alert>{error.message}</Alert>}
        <div className="grid gap-3 sm:grid-cols-2">
          <Field label={t('Service fee')} required error={error?.fields.service_fee?.[0]}>{(p) => <Input {...p} inputMode="decimal" value={serviceFee} onChange={(e) => setServiceFee(e.target.value)} />}</Field>
          <Field label={t('Government / embassy fee')} error={error?.fields.government_fee?.[0]}>{(p) => <Input {...p} inputMode="decimal" value={governmentFee} onChange={(e) => setGovernmentFee(e.target.value)} />}</Field>
        </div>
        <Field label={t('Note to the customer')} hint={t('Optional')}>{(p) => <Textarea {...p} rows={3} value={notes} onChange={(e) => setNotes(e.target.value)} />}</Field>
        <div className="flex justify-end gap-2">
          <Button variant="secondary" onClick={onClose}>{t('Cancel')}</Button>
          <Button loading={busy} onClick={() => void submit()}>{t('Send quotation')}</Button>
        </div>
      </div>
    </Modal>
  )
}

/** Customer: where to review and pay the fees the agency requested. */
export function CustomerVisaFeesCard({ a }: { a: VisaApplication }) {
  const t = useT()
  const fee = a.fee_booking
  if (!fee || fee.status === 'cancelled') return null
  const due = AWAITING_CUSTOMER.includes(fee.status) && fee.payment_status !== 'paid'
  return (
    <Card title={t('Fees')} actions={
      <Link to={`/account/bookings/${fee.reference}`} className={due ? 'inline-flex items-center gap-2 rounded-lg bg-brand px-3 py-1.5 text-sm font-medium text-on-brand hover:opacity-90' : 'inline-flex items-center gap-2 rounded-lg border border-slate-300 bg-surface px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50'}>
        <CreditCard className="size-4" aria-hidden />{fee.status === 'quotation_sent' ? t('Review and pay') : due ? t('Pay fees') : t('View payment')}
      </Link>}>
      {fee.status === 'quotation_sent' && <p className="mb-3 text-sm text-slate-600">{t('The agency has sent the fees for this application. Review and accept the quotation, then pay online.')}</p>}
      {fee.payment_status === 'paid' && <p className="mb-3 text-sm text-emerald-700">{t('Fees paid. Thank you.')}</p>}
      <FeeSummary fee={fee} />
    </Card>
  )
}
