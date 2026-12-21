import type { SupportStatus } from '../../lib/types'

export const supportStatusTone: Record<SupportStatus, 'yellow' | 'blue' | 'green' | 'gray' | 'red'> = {
  open: 'yellow', in_progress: 'blue', waiting_on_agency: 'red', resolved: 'green', closed: 'gray',
}

export const priorityTone = { low: 'gray', normal: 'blue', high: 'yellow', urgent: 'red' } as const
