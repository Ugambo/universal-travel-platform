import { useState, type ReactNode } from 'react'
import { useMutation } from '@tanstack/react-query'
import { Ban, Banknote, RefreshCw, Send, Undo2 } from 'lucide-react'
import { Alert, Badge, Button, Card, Field, Input, Modal, Select, Textarea, useToast } from '../../components/ui'
import { send, toApiError, type ApiErrorShape } from '../../lib/api'
import { formatMoney } from '../../lib/format'
import type { Booking, BookingStatus, Payment, Refund } from '../../lib/types'
import { DocumentButton, PaymentsTable, RefundsList } from '../payments/shared'
import { methodLabels } from '../payments/labels'
import { useAdmin } from './context'

const PAYABLE: BookingStatus[] = ['awaiting_payment', 'payment_processing', 'pending_supplier_confirmation', 'confirmed', 'partially_cancelled']
const today = () => new Date().toISOString().slice(0, 10)

type Dialog =
  | { kind: 'record' }
  | { kind: 'request' }
  | { kind: 'void'; payment: Payment }
  | { kind: 'refund'; payment: Payment }
  | { kind: 'approve'; refund: Refund }
  | { kind: 'reject'; refund: Refund }

function FieldError({ error, name }: { error: ApiErrorShape | null; name: string }) {
  const msg = error?.fieldErrors[name]?.[0]
  return msg ? <p className="mt-1 text-xs text-red-600">{msg}</p> : null
}

/** One modal for every payment action: a small form, one request, errors shown in place. */
function ActionModal({ title, submitLabel, danger, onClose, onSubmit, children, intro }: {
  title: string; submitLabel: string; danger?: boolean; onClose: () => void; onSubmit: () => Promise<unknown>; children: (error: ApiErrorShape | null) => ReactNode; intro?: ReactNode
}) {
  const m = useMutation({ mutationFn: onSubmit, onSuccess: onClose })
  const error = m.isError ? toApiError(m.error) : null
  return (
    <Modal open onClose={onClose} title={title}
      footer={<><Button variant="secondary" onClick={onClose}>Back</Button><Button variant={danger ? 'danger' : 'primary'} loading={m.isPending} onClick={() => m.mutate()}>{submitLabel}</Button></>}>
      <div className="space-y-4">
        {intro && <div className="text-sm text-slate-600">{intro}</div>}
        {error && !Object.keys(error.fieldErrors).length && <Alert>{error.message}</Alert>}
        {children(error)}
      </div>
    </Modal>
  )
}

function RecordPaymentModal({ b, onDone, onClose }: { b: Booking; onDone: (msg: string) => void; onClose: () => void }) {
  const [v, setV] = useState({ amount: b.outstanding, method: 'bank_transfer', paid_at: today(), external_reference: '', note: '' })
  return (
    <ActionModal title="Record a payment" submitLabel="Record payment" onClose={onClose}
      intro={<>Use this only for money your agency has actually received outside the platform, such as a bank transfer you can see on your statement. It is shown to the customer as <em>recorded by the agency</em> and a receipt is issued.</>}
      onSubmit={async () => { const p = await send<Payment>('post', `/agency/bookings/${b.reference}/payments`, { ...v, external_reference: v.external_reference || null, note: v.note || null }); onDone(`Payment ${p.reference} recorded`) }}>
      {(e) => <>
        <div className="grid gap-4 sm:grid-cols-2">
          <Field label={`Amount (${b.currency})`} hint={`Outstanding ${formatMoney(b.outstanding, b.currency)}`}>{(p) => <><Input {...p} inputMode="decimal" value={v.amount} onChange={(x) => setV({ ...v, amount: x.target.value })} /><FieldError error={e} name="amount" /></>}</Field>
          <Field label="Received on">{(p) => <><Input {...p} type="date" max={today()} value={v.paid_at} onChange={(x) => setV({ ...v, paid_at: x.target.value })} /><FieldError error={e} name="paid_at" /></>}</Field>
        </div>
        <Field label="Method">{(p) => <Select {...p} value={v.method} onChange={(x) => setV({ ...v, method: x.target.value })}>{Object.entries(methodLabels).map(([k, l]) => <option key={k} value={k}>{l}</option>)}</Select>}</Field>
        <Field label="Bank or teller reference" hint="Helps reconcile with your statement">{(p) => <><Input {...p} maxLength={100} value={v.external_reference} onChange={(x) => setV({ ...v, external_reference: x.target.value })} /><FieldError error={e} name="external_reference" /></>}</Field>
        <Field label="Internal note">{(p) => <Textarea {...p} rows={2} maxLength={1000} value={v.note} onChange={(x) => setV({ ...v, note: x.target.value })} />}</Field>
      </>}
    </ActionModal>
  )
}

export function BookingPayments({ b, onChanged }: { b: Booking; onChanged: () => void }) {
  const { can } = useAdmin()
  const toast = useToast()
  const [dialog, setDialog] = useState<Dialog | null>(null)
  const [text, setText] = useState({ amount: '', reason: '', external_reference: '', payment: '' })
  const close = () => setDialog(null)
  const done = (msg: string) => { toast.success(msg); onChanged() }
  const open = (d: Dialog, init: Partial<typeof text> = {}) => { setText({ amount: '', reason: '', external_reference: '', payment: '', ...init }); setDialog(d) }

  const verify = useMutation({
    mutationFn: (p: Payment) => send<Payment>('post', `/agency/payments/${p.reference}/verify`),
    onSuccess: (p) => { toast.success(`Gateway reports: ${p.gateway_status ?? p.status}`); onChanged() }, onError: (e) => toast.error(toApiError(e).message),
  })
  const refresh = useMutation({
    mutationFn: (r: Refund) => send<Refund>('post', `/agency/refunds/${r.id}/refresh`),
    onSuccess: () => { toast.success('Refund status checked'); onChanged() }, onError: (e) => toast.error(toApiError(e).message),
  })

  const payments = b.payments ?? []
  const refunds = b.refunds ?? []
  const payable = PAYABLE.includes(b.status) && Number(b.outstanding) > 0
  const refundable = payments.filter((p) => p.status === 'succeeded' && Number(p.refundable ?? 0) > 0)
  const invoiceAvailable = !!b.accepted_quotation_id && Number(b.total) > 0 && (can('invoices.manage') || can('payments.view') || can('bookings.view'))
  const chosen = payments.find((p) => p.reference === text.payment)

  return (
    <Card title="Payments" actions={<div className="flex flex-wrap gap-2">
      {invoiceAvailable && <DocumentButton url={`/agency/bookings/${b.reference}/invoice`} fallbackName={`invoice-${b.reference}.pdf`} variant="secondary">Invoice</DocumentButton>}
      {can('payments.record') && payable && <Button size="sm" variant="secondary" icon={<Send className="size-4" />} onClick={() => open({ kind: 'request' }, { amount: b.deposit_amount ?? '' })}>Request payment</Button>}
      {can('payments.record') && payable && <Button size="sm" icon={<Banknote className="size-4" />} onClick={() => setDialog({ kind: 'record' })}>Record payment</Button>}
    </div>}>
      <dl className="mb-4 grid gap-3 text-sm sm:grid-cols-4">
        <div><dt className="text-slate-500">Total</dt><dd className="font-semibold tabular-nums text-slate-900">{Number(b.total) > 0 ? formatMoney(b.total, b.currency) : 'Not quoted'}</dd></div>
        <div><dt className="text-slate-500">Received</dt><dd className="tabular-nums">{formatMoney(b.amount_paid, b.currency)}</dd></div>
        <div><dt className="text-slate-500">Refunded</dt><dd className="tabular-nums">{formatMoney(b.amount_refunded, b.currency)}</dd></div>
        <div><dt className="text-slate-500">Outstanding</dt><dd className="tabular-nums">{formatMoney(b.outstanding, b.currency)}</dd></div>
      </dl>
      {b.deposit_amount && <p className="mb-4 text-sm text-slate-600">Deposit requested: {formatMoney(b.deposit_amount, b.currency)} <Badge tone={b.deposit_met ? 'green' : 'yellow'}>{b.deposit_met ? 'received' : 'not yet received'}</Badge></p>}
      {b.status === 'awaiting_payment' && !b.deposit_met && <p className="mb-4 text-sm text-slate-500">The booking can be confirmed once {b.deposit_amount ? 'the deposit' : 'full payment'} is received and verified.</p>}

      {payments.length === 0 ? <p className="text-sm text-slate-500">No payments yet.</p> : (
        <PaymentsTable staff payments={payments} actions={(p) => <>
          {p.status === 'succeeded' && p.receipt_number && (can('payments.view') || can('invoices.manage')) && <DocumentButton url={`/agency/payments/${p.reference}/receipt`} fallbackName={`receipt-${p.reference}.pdf`}>Receipt</DocumentButton>}
          {p.gateway !== 'manual' && ['pending', 'processing'].includes(p.status) && (can('payments.view') || can('payments.record')) &&
            <Button size="sm" variant="ghost" icon={<RefreshCw className="size-4" />} loading={verify.isPending && verify.variables?.reference === p.reference} onClick={() => verify.mutate(p)}>Check with gateway</Button>}
          {p.gateway === 'manual' && p.status === 'succeeded' && Number(p.refunded_amount) === 0 && can('payments.record') &&
            <Button size="sm" variant="ghost" icon={<Ban className="size-4" />} onClick={() => open({ kind: 'void', payment: p })}>Void</Button>}
          {p.status === 'succeeded' && Number(p.refundable ?? 0) > 0 && can('refunds.process') &&
            <Button size="sm" variant="ghost" icon={<Undo2 className="size-4" />} onClick={() => open({ kind: 'refund', payment: p }, { amount: p.refundable })}>Refund</Button>}
        </>} />
      )}
      {payments.some((p) => p.status === 'needs_review') && <div className="mt-4"><Alert tone="warning" title="A payment needs review">The gateway reported money received that did not match this booking (amount, currency or a reused transaction). It is not counted as paid. Check it in the gateway dashboard and refund or record it as appropriate.</Alert></div>}

      {refunds.length > 0 && <div className="mt-6"><h3 className="text-sm font-semibold text-slate-900">Refunds</h3>
        <RefundsList refunds={refunds} actions={(r) => can('refunds.process') ? <>
          {r.status === 'requested' && <Button size="sm" variant="secondary" disabled={!refundable.length} onClick={() => open({ kind: 'approve', refund: r }, { payment: refundable[0]?.reference ?? '', amount: refundable[0]?.refundable ?? '' })}>Refund…</Button>}
          {r.status === 'requested' && <Button size="sm" variant="ghost" onClick={() => open({ kind: 'reject', refund: r })}>Decline</Button>}
          {r.status === 'processing' && <Button size="sm" variant="ghost" icon={<RefreshCw className="size-4" />} loading={refresh.isPending && refresh.variables?.id === r.id} onClick={() => refresh.mutate(r)}>Check status</Button>}
        </> : null} />
      </div>}

      {dialog?.kind === 'record' && <RecordPaymentModal b={b} onClose={close} onDone={done} />}

      {dialog?.kind === 'request' && <ActionModal title="Request payment" submitLabel="Send request" onClose={close}
        intro={<>The customer is e-mailed a link to pay online with the gateways you have enabled, or to follow your bank transfer instructions. Optionally ask for a deposit first; the rest stays outstanding.</>}
        onSubmit={async () => { await send('post', `/agency/bookings/${b.reference}/payment-request`, { deposit_amount: text.amount || null }); done('Payment request sent') }}>
        {(e) => <Field label={`Deposit (${b.currency}, optional)`} hint={`Total ${formatMoney(b.total, b.currency)}. Leave empty to ask for the full amount.`}>{(p) => <><Input {...p} inputMode="decimal" value={text.amount} onChange={(x) => setText({ ...text, amount: x.target.value })} /><FieldError error={e} name="deposit_amount" /></>}</Field>}
      </ActionModal>}

      {dialog?.kind === 'void' && <ActionModal title={`Void ${dialog.payment.reference}`} submitLabel="Void payment" danger onClose={close}
        intro="Voiding removes a manual record that was entered by mistake. It stays in the history and the audit log. If money was actually received and returned, use Refund instead."
        onSubmit={async () => { await send('post', `/agency/payments/${dialog.payment.reference}/void`, { reason: text.reason }); done('Payment voided') }}>
        {(e) => <Field label="Reason (required)">{(p) => <><Textarea {...p} rows={2} maxLength={500} value={text.reason} onChange={(x) => setText({ ...text, reason: x.target.value })} /><FieldError error={e} name="reason" /></>}</Field>}
      </ActionModal>}

      {dialog?.kind === 'refund' && <ActionModal title={`Refund ${dialog.payment.reference}`} submitLabel="Issue refund" danger onClose={close}
        intro={dialog.payment.gateway === 'manual'
          ? 'Record a refund you have paid back to the customer yourself (for example by bank transfer).'
          : <>The refund is sent to {dialog.payment.gateway_label}. The money is returned only once the gateway reports the refund as processed.</>}
        onSubmit={async () => { await send('post', `/agency/payments/${dialog.payment.reference}/refunds`, { amount: text.amount, reason: text.reason, ...(dialog.payment.gateway === 'manual' ? { external_reference: text.external_reference || null } : {}) }); done('Refund issued') }}>
        {(e) => <>
          <Field label={`Amount (${dialog.payment.currency})`} hint={`Up to ${formatMoney(dialog.payment.refundable ?? '0', dialog.payment.currency)}`}>{(p) => <><Input {...p} inputMode="decimal" value={text.amount} onChange={(x) => setText({ ...text, amount: x.target.value })} /><FieldError error={e} name="amount" /></>}</Field>
          <Field label="Reason (required)">{(p) => <><Textarea {...p} rows={2} maxLength={1000} value={text.reason} onChange={(x) => setText({ ...text, reason: x.target.value })} /><FieldError error={e} name="reason" /></>}</Field>
          {dialog.payment.gateway === 'manual' && <Field label="Transfer reference">{(p) => <Input {...p} maxLength={100} value={text.external_reference} onChange={(x) => setText({ ...text, external_reference: x.target.value })} />}</Field>}
        </>}
      </ActionModal>}

      {dialog?.kind === 'approve' && <ActionModal title={`Refund request ${dialog.refund.reference}`} submitLabel="Issue refund" onClose={close}
        intro={dialog.refund.reason ? <>Customer’s reason: “{dialog.refund.reason}”</> : undefined}
        onSubmit={async () => { await send('post', `/agency/refunds/${dialog.refund.id}/approve`, { payment: text.payment, amount: text.amount, note: text.reason, external_reference: chosen?.gateway === 'manual' ? text.external_reference || null : null }); done('Refund issued') }}>
        {(e) => <>
          <Field label="Refund from payment">{(p) => <Select {...p} value={text.payment} onChange={(x) => { const pay = refundable.find((r) => r.reference === x.target.value); setText({ ...text, payment: x.target.value, amount: pay?.refundable ?? '' }) }}>
            {refundable.map((r) => <option key={r.reference} value={r.reference}>{r.reference} · {r.gateway_label} · up to {formatMoney(r.refundable ?? '0', r.currency)}</option>)}
          </Select>}</Field>
          <Field label="Amount">{(p) => <><Input {...p} inputMode="decimal" value={text.amount} onChange={(x) => setText({ ...text, amount: x.target.value })} /><FieldError error={e} name="amount" /></>}</Field>
          <Field label="Note to the customer (required)">{(p) => <><Textarea {...p} rows={2} maxLength={500} value={text.reason} onChange={(x) => setText({ ...text, reason: x.target.value })} /><FieldError error={e} name="note" /></>}</Field>
          {chosen?.gateway === 'manual' && <Field label="Transfer reference">{(p) => <Input {...p} maxLength={100} value={text.external_reference} onChange={(x) => setText({ ...text, external_reference: x.target.value })} />}</Field>}
        </>}
      </ActionModal>}

      {dialog?.kind === 'reject' && <ActionModal title={`Decline ${dialog.refund.reference}`} submitLabel="Decline request" danger onClose={close}
        intro="The customer is told by e-mail, with your note."
        onSubmit={async () => { await send('post', `/agency/refunds/${dialog.refund.id}/reject`, { note: text.reason }); done('Refund request declined') }}>
        {(e) => <Field label="Note to the customer (required)">{(p) => <><Textarea {...p} rows={2} maxLength={500} value={text.reason} onChange={(x) => setText({ ...text, reason: x.target.value })} /><FieldError error={e} name="note" /></>}</Field>}
      </ActionModal>}
    </Card>
  )
}
