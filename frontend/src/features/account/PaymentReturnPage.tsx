import { useEffect, useRef, useState } from 'react'
import { useMutation, useQueryClient } from '@tanstack/react-query'
import { Link, useParams, useSearchParams } from 'react-router'
import { ArrowLeft, CheckCircle2, Clock, XCircle } from 'lucide-react'
import { Alert, Button, Card, Spinner } from '../../components/ui'
import { send, toApiError } from '../../lib/api'
import { formatMoney } from '../../lib/format'
import type { Booking, Payment } from '../../lib/types'
import { DocumentButton } from '../payments/shared'
import { Trans, useT } from '../../i18n/core'

const MAX_AUTO_CHECKS = 6

/**
 * Where the gateway sends the customer back. The redirect itself proves nothing:
 * the page asks our server, which asks the gateway, what happened to the payment.
 */
export default function PaymentReturnPage() {
  const t = useT()
  const { reference } = useParams()
  const [params] = useSearchParams()
  const paymentRef = params.get('payment')
  const cancelled = params.get('cancelled') === '1'
  const qc = useQueryClient()
  const checks = useRef(0)
  const [data, setData] = useState<{ payment: Payment; booking: Booking } | null>(null)
  const verify = useMutation({
    mutationFn: () => send<{ payment: Payment; booking: Booking }>('post', `/customer/bookings/${reference}/payments/${paymentRef}/verify`),
    onSuccess: (d) => {
      setData(d)
      qc.setQueryData(['customer-booking', reference], d.booking)
      qc.invalidateQueries({ queryKey: ['customer-bookings'] })
    },
  })
  const { mutate } = verify

  useEffect(() => {
    if (paymentRef) { checks.current = 1; mutate() }
  }, [paymentRef, mutate])

  // Payments can take a moment to settle at the gateway: check again a few times.
  const status = data?.payment.status
  useEffect(() => {
    if (cancelled || !status || !['pending', 'processing'].includes(status) || checks.current >= MAX_AUTO_CHECKS) return
    const t = setTimeout(() => { checks.current += 1; mutate() }, 5000)
    return () => clearTimeout(t)
  }, [status, data, cancelled, mutate])

  const back = <Link to={`/account/bookings/${reference}`} className="inline-flex items-center gap-1 text-sm text-slate-600 hover:underline"><ArrowLeft className="size-4" />{t('Back to booking')} {reference}</Link>
  if (!paymentRef) return <div className="space-y-4">{back}<Alert>{t('This link is missing the payment reference.')}</Alert></div>

  const p = data?.payment
  let body
  if (!p && verify.isError) body = <Alert>{toApiError(verify.error).message}</Alert>
  else if (!p) body = <Spinner label={t('Checking your payment with the payment provider')} />
  else if (p.status === 'succeeded') body = (
    <div className="space-y-3">
      <p className="flex items-center gap-2 text-lg font-semibold text-emerald-700"><CheckCircle2 className="size-6" />{t('Payment received')}</p>
      <p className="text-sm text-slate-700">{p.receipt_number
        ? <Trans text="{gateway} confirmed your payment of {amount} (receipt {receipt})." values={{ gateway: p.gateway_label, amount: <strong>{formatMoney(p.amount, p.currency)}</strong>, receipt: p.receipt_number }} />
        : <Trans text="{gateway} confirmed your payment of {amount}." values={{ gateway: p.gateway_label, amount: <strong>{formatMoney(p.amount, p.currency)}</strong> }} />}</p>
      <p className="text-sm text-slate-600">{t('Your booking is not confirmed yet: the agency confirms it once your reservations are secured, and will let you know by e-mail.')}</p>
      {p.receipt_number && <DocumentButton variant="secondary" url={`/customer/bookings/${reference}/payments/${p.reference}/receipt`} fallbackName={`receipt-${p.reference}.pdf`}>{t('Download receipt')}</DocumentButton>}
    </div>
  )
  else if (p.status === 'pending' || p.status === 'processing') body = (
    <div className="space-y-3">
      <p className="flex items-center gap-2 text-lg font-semibold text-slate-900"><Clock className="size-6 text-amber-600" />{cancelled && p.status === 'pending' ? t('Payment not completed') : t('Waiting for confirmation')}</p>
      <p className="text-sm text-slate-700">{cancelled && p.status === 'pending'
        ? t('You left the payment page before the payment was completed. You can try again from your booking. If money did leave your account, contact the agency with this payment reference.')
        : t('{gateway} has not confirmed this payment yet. If you completed it, it will appear on your booking as soon as it is confirmed; you do not need to pay again.', { gateway: p.gateway_label })}</p>
      <Button variant="secondary" loading={verify.isPending} onClick={() => { checks.current += 1; verify.mutate() }}>{t('Check again')}</Button>
    </div>
  )
  else if (p.status === 'needs_review') body = (
    <div className="space-y-2">
      <p className="flex items-center gap-2 text-lg font-semibold text-slate-900"><Clock className="size-6 text-amber-600" />{t('Payment under review')}</p>
      <p className="text-sm text-slate-700">{t('The payment provider reported a payment that does not match this booking, so the agency will review it and contact you. Please do not pay again in the meantime.')}</p>
    </div>
  )
  else body = (
    <div className="space-y-2">
      <p className="flex items-center gap-2 text-lg font-semibold text-red-700"><XCircle className="size-6" />{t('Payment not completed')}</p>
      <p className="text-sm text-slate-700">{t('{gateway} reported that this payment did not go through, so it has not been applied to your booking. You can try again from your booking. If money did leave your account, contact the agency with this payment reference.', { gateway: p.gateway_label })}</p>
    </div>
  )

  return (
    <div className="space-y-4">
      {back}
      <Card title={t('Payment {reference}', { reference: paymentRef ?? '' })}>{body}</Card>
    </div>
  )
}
