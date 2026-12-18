/** Display helpers. Amounts arrive from the API as exact decimal strings. */
export function formatMoney(amount: string | number | null | undefined, currency: string): string {
  if (amount === null || amount === undefined || amount === '') return '—'
  const n = typeof amount === 'number' ? amount : Number(amount)
  try {
    return new Intl.NumberFormat(undefined, { style: 'currency', currency, maximumFractionDigits: 2 }).format(n)
  } catch {
    return `${currency} ${n.toFixed(2)}`
  }
}

export function formatDate(value: string | null | undefined, opts: Intl.DateTimeFormatOptions = { dateStyle: 'medium' }): string {
  if (!value) return '—'
  // Plain dates (YYYY-MM-DD) are calendar dates: never shift them by time zone.
  const d = /^\d{4}-\d{2}-\d{2}$/.test(value) ? new Date(`${value}T00:00:00`) : new Date(value)
  return Number.isNaN(d.getTime()) ? value : new Intl.DateTimeFormat(undefined, opts).format(d)
}

export function formatDateTime(value: string | null | undefined): string {
  return formatDate(value, { dateStyle: 'medium', timeStyle: 'short' })
}

export function plural(n: number, one: string, many = `${one}s`): string {
  return `${n} ${n === 1 ? one : many}`
}

export const travelTypes: Record<string, string> = {
  individual: 'Individual', group: 'Group', family: 'Family', honeymoon: 'Honeymoon', adventure: 'Adventure',
  educational: 'Educational', corporate: 'Corporate', religious: 'Religious', weekend: 'Weekend getaway',
  international_holiday: 'International holiday', domestic: 'Domestic',
}

export const priceTypes: Record<string, string> = {
  adult: 'Adult', child: 'Child', infant: 'Infant', single_occupancy: 'Single occupancy', double_occupancy: 'Double occupancy', group: 'Group', other: 'Other',
}

export const packageServices = ['tour_packages', 'holiday_packages', 'group_travel', 'corporate_travel', 'educational_travel', 'pilgrimage_travel']

export const availabilityLabels: Record<string, string> = { available: 'Available', limited: 'Limited availability', sold_out: 'Sold out', on_request: 'On request' }

/** Badge tone for booking and quotation states. */
export function bookingTone(status: string): 'green' | 'yellow' | 'red' | 'gray' | 'blue' {
  if (['confirmed', 'completed', 'paid', 'accepted'].includes(status)) return 'green'
  if (['awaiting_payment', 'awaiting_customer', 'payment_processing', 'pending_supplier_confirmation', 'sent'].includes(status)) return 'yellow'
  if (['cancelled', 'failed', 'refunded', 'rejected', 'expired', 'partially_cancelled'].includes(status)) return 'red'
  if (['enquiry', 'quotation_sent'].includes(status)) return 'blue'
  return 'gray'
}

export function humanize(key: string): string {
  return key.replace(/_/g, ' ').replace(/^\w/, (c) => c.toUpperCase())
}
