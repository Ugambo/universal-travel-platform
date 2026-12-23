import { useState } from 'react'
import { useMutation, useQuery } from '@tanstack/react-query'
import { CreditCard, Undo2 } from 'lucide-react'
import { Alert, Badge, Button, Card, Field, Modal, Spinner, Textarea } from '../../components/ui'
import { get, send, toApiError } from '../../lib/api'
import { formatMoney } from '../../lib/format'
import { browser } from '../../lib/redirect'
import type { Booking, CheckoutOptions, Refund } from '../../lib/types'
import { DocumentButton, PaymentsTable, RefundsList } from '../payments/shared'
import { purposeLabels } from '../payments/labels'
import { useT } from '../../i18n/core'

const PAYABLE = ['awaiting_payment', 'payment_processing', 'pending_supplier_confirmation', 'confirmed', 'partially_cancelled']

/** Lets the customer pay what is due through one of the agency's enabled gateways. */
export function PayCard({ b }: { b: Booking }) {
  const t = useT()
  const enabled = PAYABLE.includes(b.status) && Number(b.outstanding) > 0
  const options = useQuery({ queryKey: ['payment-options', b.reference, b.amount_paid], queryFn: () => get<CheckoutOptions>(`/customer/bookings/${b.reference}/payment-options`), enabled })
  const [purpose, setPurpose] = useState<string | null>(null)
  const [gateway, setGateway] = useState<string | null>(null)
  const start = useMutation({
    mutationFn: () => send<{ reference: string; checkout_url: string }>('post', `/customer/bookings/${b.reference}/payments`, { purpose: chosenPurpose, gateway: chosenGateway }),
    // Leave for the gateway's hosted checkout. Nothing is marked paid until the server verifies it.
    onSuccess: (r) => browser.leaveTo(r.checkout_url),
  })
  if (!enabled) return null
  if (options.isPending) return <Card title={t('Payment')}><Spinner /></Card>
  if (options.isError) return <Card title={t('Payment')}><Alert>{toApiError(options.error).message}</Alert></Card>
  const o = options.data
  const chosenPurpose = purpose ?? o.options[0]?.purpose
  const chosenGateway = gateway ?? o.gateways[0]?.key
  const amount = o.options.find((x) => x.purpose === chosenPurpose)?.amount
  const testMode = o.gateways.find((g) => g.key === chosenGateway)?.test_mode

  return (
    <Card title={t('Payment')}>
      <p className="text-sm text-slate-600">{t('Amount outstanding:')} <strong className="text-slate-900">{formatMoney(o.outstanding, o.currency)}</strong></p>
      {o.in_progress && <div className="mt-4"><Alert tone="info" title={t('A payment is being processed')}>{t('We are waiting for the payment provider to confirm an earlier payment. This page updates once it is confirmed; please do not pay twice.')}</Alert></div>}

      {!o.in_progress && o.payable && o.gateways.length > 0 && (
        <div className="mt-4 space-y-4">
          {o.options.length > 1 && (
            <fieldset><legend className="mb-2 text-sm font-medium text-slate-700">{t('How much would you like to pay?')}</legend>
              <div className="flex flex-wrap gap-2">{o.options.map((x) => (
                <label key={x.purpose} className="flex cursor-pointer items-center gap-2 rounded-lg border border-slate-200 px-3 py-2 text-sm has-[:checked]:border-brand has-[:checked]:bg-slate-50">
                  <input type="radio" name="purpose" value={x.purpose} checked={chosenPurpose === x.purpose} onChange={() => setPurpose(x.purpose)} />
                  {t(purposeLabels[x.purpose])} · {formatMoney(x.amount, o.currency)}
                </label>
              ))}</div>
            </fieldset>
          )}
          {o.gateways.length > 1 && (
            <fieldset><legend className="mb-2 text-sm font-medium text-slate-700">{t('Pay with')}</legend>
              <div className="flex flex-wrap gap-2">{o.gateways.map((g) => (
                <label key={g.key} className="flex cursor-pointer items-center gap-2 rounded-lg border border-slate-200 px-3 py-2 text-sm has-[:checked]:border-brand has-[:checked]:bg-slate-50">
                  <input type="radio" name="gateway" value={g.key} checked={chosenGateway === g.key} onChange={() => setGateway(g.key)} />{g.label}
                </label>
              ))}</div>
            </fieldset>
          )}
          {testMode && <Alert tone="warning" title={t('Test mode')}>{t('This agency’s payment gateway is in test mode: use the provider’s test card details. No real money is taken and the payment does not pay for your trip.')}</Alert>}
          {start.isError && <Alert>{toApiError(start.error).message}</Alert>}
          <Button icon={<CreditCard className="size-4" />} loading={start.isPending} onClick={() => start.mutate()}>
            {o.gateways.length === 1 ? t('Pay {amount} with {gateway}', { amount: amount ? formatMoney(amount, o.currency) : '', gateway: o.gateways[0].label }) : t('Pay {amount}', { amount: amount ? formatMoney(amount, o.currency) : '' })}
          </Button>
          <p className="text-xs text-slate-500">{t('You will be taken to the payment provider’s secure page. Card details are entered there and never reach this website. Your booking is confirmed only after payment is verified and the agency confirms your reservations.')}</p>
        </div>
      )}
      {!o.in_progress && o.gateways.length === 0 && !o.bank_transfer_instructions && <p className="mt-3 text-sm text-slate-600">{t('Online payment is not available for this booking. The agency will contact you with payment instructions.')}</p>}
      {o.bank_transfer_instructions && (
        <div className="mt-5 rounded-lg bg-slate-50 p-4 text-sm">
          <p className="font-medium text-slate-900">{o.gateways.length ? t('Or pay by bank transfer') : t('Pay by bank transfer')}</p>
          <p className="mt-1 whitespace-pre-line text-slate-700">{o.bank_transfer_instructions}</p>
          <p className="mt-2 text-xs text-slate-500">{t('Quote your booking reference {reference}. The agency records the payment once it arrives in their account.', { reference: b.reference })}</p>
        </div>
      )}
    </Card>
  )
}

/** Payment and refund history, documents and the refund request form. */
export function PaymentHistoryCard({ b, onChanged }: { b: Booking; onChanged: (r: Refund) => void }) {
  const t = useT()
  const [requesting, setRequesting] = useState(false)
  const [reason, setReason] = useState('')
  const request = useMutation({
    mutationFn: () => send<Refund>('post', `/customer/bookings/${b.reference}/refund-requests`, { reason }),
    onSuccess: (r) => { setRequesting(false); onChanged(r) },
  })
  const payments = b.payments ?? []
  const refunds = b.refunds ?? []
  const net = Number(b.amount_paid) - Number(b.amount_refunded)
  const canRequest = net > 0 && !refunds.some((r) => r.status === 'requested' || r.status === 'processing')
  const accepted = b.quotations?.some((q) => q.status === 'accepted') && Number(b.total) > 0
  if (!payments.length && !refunds.length && !accepted) return null

  return (
    <Card title={t('Payments & documents')} actions={<div className="flex flex-wrap gap-2">
      {accepted && <DocumentButton url={`/customer/bookings/${b.reference}/invoice`} fallbackName={`invoice-${b.reference}.pdf`} variant="secondary">{t('Invoice')}</DocumentButton>}
      {canRequest && <Button size="sm" variant="ghost" icon={<Undo2 className="size-4" />} onClick={() => { setReason(''); request.reset(); setRequesting(true) }}>{t('Request a refund')}</Button>}
    </div>}>
      {payments.length === 0 ? <p className="text-sm text-slate-500">{t('No payments yet.')}</p> : (
        <PaymentsTable payments={payments} actions={(p) => p.status === 'succeeded' && p.receipt_number
          ? <DocumentButton url={`/customer/bookings/${b.reference}/payments/${p.reference}/receipt`} fallbackName={`receipt-${p.reference}.pdf`}>{t('Receipt')}</DocumentButton> : null} />
      )}
      {Number(b.amount_refunded) > 0 && <p className="mt-3 text-sm text-slate-600">{t('Refunded so far:')} <Badge tone="green">{formatMoney(b.amount_refunded, b.currency)}</Badge></p>}
      {refunds.length > 0 && <div className="mt-4"><h3 className="text-sm font-semibold text-slate-900">{t('Refund requests')}</h3><RefundsList refunds={refunds} /></div>}

      <Modal open={requesting} onClose={() => setRequesting(false)} title={t('Request a refund')}
        footer={<><Button variant="secondary" onClick={() => setRequesting(false)}>{t('Cancel')}</Button><Button loading={request.isPending} disabled={reason.trim().length < 5} onClick={() => request.mutate()}>{t('Send request')}</Button></>}>
        <div className="space-y-3">
          <p className="text-sm text-slate-600">{t('The agency reviews refund requests under its cancellation policy and replies by e-mail. Sending a request does not cancel your booking.')}</p>
          {request.isError && <Alert>{toApiError(request.error).message}</Alert>}
          <Field label={t('Why are you asking for a refund?')}>{(p) => <Textarea {...p} rows={3} maxLength={1000} value={reason} onChange={(e) => setReason(e.target.value)} />}</Field>
        </div>
      </Modal>
    </Card>
  )
}
