import { useState, type ReactNode } from 'react'
import { FileDown } from 'lucide-react'
import { Badge, Button, useToast } from '../../components/ui'
import { downloadDocument } from '../../lib/download'
import { formatDate, formatMoney, humanize } from '../../lib/format'
import type { Payment, PaymentStatus, Refund, RefundStatus } from '../../lib/types'
import { paymentMethod, paymentStatusLabels, paymentTones, purposeLabels, refundStatusLabels, refundTones } from './labels'
import { useT } from '../../i18n/core'

export function PaymentStatusBadge({ status }: { status: PaymentStatus }) {
  const t = useT()
  return <Badge tone={paymentTones[status]}>{t(paymentStatusLabels[status] ?? humanize(status))}</Badge>
}
export function RefundStatusBadge({ status }: { status: RefundStatus }) {
  const t = useT()
  return <Badge tone={refundTones[status]}>{t(refundStatusLabels[status] ?? humanize(status))}</Badge>
}

/** A button that downloads a generated PDF and reports failures in a toast. */
export function DocumentButton({ url, fallbackName, children, size = 'sm', variant = 'ghost' }: { url: string; fallbackName: string; children: ReactNode; size?: 'sm' | 'md'; variant?: 'ghost' | 'secondary' }) {
  const toast = useToast()
  const t = useT()
  const [busy, setBusy] = useState(false)
  return (
    <Button size={size} variant={variant} icon={<FileDown className="size-4" />} loading={busy} onClick={async () => {
      setBusy(true)
      try { await downloadDocument(url, fallbackName) } catch (e) { toast.error((e as { message?: string }).message ?? t('Could not download the document.')) } finally { setBusy(false) }
    }}>{children}</Button>
  )
}

/** Payment rows for a booking; `actions` adds per-row controls (receipt, refund, …). */
export function PaymentsTable({ payments, actions, staff }: { payments: Payment[]; actions?: (p: Payment) => ReactNode; staff?: boolean }) {
  const t = useT()
  return (
    <div className="overflow-x-auto">
      <table className="w-full text-sm">
        <caption className="sr-only">{t('Payments')}</caption>
        <thead><tr className="text-left text-slate-500">
          <th className="py-2 pr-3 font-medium">{t('Payment')}</th><th className="py-2 pr-3 font-medium">{t('Method')}</th><th className="py-2 pr-3 text-right font-medium">{t('Amount')}</th><th className="py-2 pr-3 font-medium">{t('Status')}</th>{actions && <th className="py-2"><span className="sr-only">{t('Actions')}</span></th>}
        </tr></thead>
        <tbody className="divide-y divide-slate-100">
          {payments.map((p) => (
            <tr key={p.reference} className="align-top">
              <td className="py-2 pr-3">
                <p className="font-mono text-xs text-slate-500">{p.reference}</p>
                <p className="text-slate-800">{t(purposeLabels[p.purpose] ?? humanize(p.purpose))}</p>
                <p className="text-xs text-slate-500">{formatDate(p.paid_at ?? p.created_at)}{p.receipt_number && ` · ${p.receipt_number}`}</p>
              </td>
              <td className="py-2 pr-3">
                <p>{paymentMethod(p)}</p>
                {staff && p.mode === 'test' && <Badge tone="yellow">{t('Test mode')}</Badge>}
                {staff && p.external_reference && <p className="text-xs text-slate-500">{t('Ref.')} {p.external_reference}</p>}
                {staff && p.gateway_transaction_id && <p className="text-xs text-slate-500">{t('Txn')} {p.gateway_transaction_id}</p>}
              </td>
              <td className="py-2 pr-3 text-right tabular-nums">
                {formatMoney(p.amount, p.currency)}
                {Number(p.refunded_amount) > 0 && <p className="text-xs text-slate-500">{t('refunded {amount}', { amount: formatMoney(p.refunded_amount, p.currency) })}</p>}
              </td>
              <td className="py-2 pr-3">
                <PaymentStatusBadge status={p.status} />
                {staff && (p.failure_reason || p.void_reason) && <p className="mt-1 max-w-56 text-xs text-slate-500">{p.failure_reason ?? p.void_reason}</p>}
              </td>
              {actions && <td className="py-2 text-right"><div className="flex flex-wrap justify-end gap-1">{actions(p)}</div></td>}
            </tr>
          ))}
        </tbody>
      </table>
    </div>
  )
}

export function RefundsList({ refunds, actions }: { refunds: Refund[]; actions?: (r: Refund) => ReactNode }) {
  const t = useT()
  return (
    <ul className="divide-y divide-slate-100">
      {refunds.map((r) => (
        <li key={r.id} className="flex flex-wrap items-start justify-between gap-3 py-3 text-sm">
          <div className="min-w-0">
            <p className="flex flex-wrap items-center gap-2"><span className="font-mono text-xs text-slate-500">{r.reference}</span><RefundStatusBadge status={r.status} /></p>
            <p className="mt-1 text-slate-800">{r.amount ? formatMoney(r.amount, r.currency) : t('Amount to be decided')}{r.payment_reference && <span className="text-slate-500"> {t('· from')} {r.payment_reference}</span>}</p>
            {r.reason && <p className="text-slate-600">“{r.reason}”</p>}
            {r.decision_note && <p className="text-slate-500">{t('Agency:')} {r.decision_note}</p>}
            {r.failure_reason && <p className="text-red-700">{r.failure_reason}</p>}
            <p className="text-xs text-slate-500">{r.requested_via === 'customer' ? t('Requested by the customer') : (r.processed_by ? t('Issued by {name}', { name: r.processed_by }) : t('Issued by the agency'))} · {formatDate(r.created_at)}{r.completed_at && ` · ${t('completed {date}', { date: formatDate(r.completed_at) })}`}</p>
          </div>
          {actions && <div className="flex flex-wrap gap-1">{actions(r)}</div>}
        </li>
      ))}
    </ul>
  )
}
