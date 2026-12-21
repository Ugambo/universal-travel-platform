import type { ChangeKind, ChangeMode, SubscriptionChange } from '../../lib/types'

export const kindLabels: Record<ChangeKind, string> = { upgrade: 'Upgrade', downgrade: 'Downgrade', change: 'Change', renewal: 'Renewal' }

export const statusLabels: Record<string, string> = {
  trialing: 'Free trial', active: 'Active', past_due: 'Period ended (grace)', cancelled: 'Cancelled', expired: 'Expired', inactive: 'No active plan',
}

export const changeStatusLabels: Record<SubscriptionChange['status'], string> = {
  pending: 'Waiting for the platform', scheduled: 'Scheduled', applied: 'Applied', rejected: 'Declined', withdrawn: 'Withdrawn',
}

export const changeStatusTone: Record<SubscriptionChange['status'], 'yellow' | 'blue' | 'green' | 'red' | 'gray'> = {
  pending: 'yellow', scheduled: 'blue', applied: 'green', rejected: 'red', withdrawn: 'gray',
}

/** What pressing the button will do, in the agency's words. */
export function modeText(mode: ChangeMode): string {
  if (mode === 'immediate') return 'Applies now'
  if (mode === 'period_end') return 'Applies when the current period ends'
  return 'Sent to the platform for confirmation'
}

export const modeOptions: Record<string, Record<string, string>> = {
  upgrade_mode: { request: 'Agency requests, platform confirms', immediate: 'Applies immediately' },
  downgrade_mode: { request: 'Agency requests, platform confirms', period_end: 'Applies at the end of the current period', immediate: 'Applies immediately' },
  renewal_mode: { request: 'Agency requests, platform confirms', automatic: 'Renews automatically at the period end' },
}

export const usagePercent = (used: number, limit: number | null) => (limit ? Math.min(100, Math.round((used / limit) * 100)) : 0)
