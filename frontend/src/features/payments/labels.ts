import type { Payment, PaymentStatus, RefundStatus } from '../../lib/types'

export const paymentStatusLabels: Record<PaymentStatus, string> = {
  pending: 'Awaiting payment', processing: 'Processing', succeeded: 'Paid', failed: 'Failed', cancelled: 'Cancelled', needs_review: 'Needs review', voided: 'Voided',
}
export const refundStatusLabels: Record<RefundStatus, string> = {
  requested: 'Requested', processing: 'Processing', succeeded: 'Refunded', failed: 'Failed', rejected: 'Declined',
}
export const purposeLabels: Record<string, string> = { full: 'Full payment', deposit: 'Deposit', balance: 'Balance', manual: 'Payment' }
export const methodLabels: Record<string, string> = { bank_transfer: 'Bank transfer', cash: 'Cash', pos: 'Card terminal (POS)', cheque: 'Cheque', mobile_money: 'Mobile money', other: 'Other' }

export type Tone = 'green' | 'yellow' | 'red' | 'gray' | 'blue'
export const paymentTones: Record<PaymentStatus, Tone> = { pending: 'gray', processing: 'yellow', succeeded: 'green', failed: 'red', cancelled: 'gray', needs_review: 'red', voided: 'gray' }
export const refundTones: Record<RefundStatus, Tone> = { requested: 'blue', processing: 'yellow', succeeded: 'green', failed: 'red', rejected: 'gray' }

export function paymentMethod(p: Pick<Payment, 'gateway' | 'gateway_label' | 'method'>): string {
  return p.gateway === 'manual' ? `${methodLabels[p.method ?? ''] ?? 'Other'} · recorded by the agency` : p.gateway_label
}

