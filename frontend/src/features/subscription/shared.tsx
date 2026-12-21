import { Badge } from '../../components/ui'
import { formatDate, formatDateTime } from '../../lib/format'
import type { PlanConflict, SubscriptionChange, SubscriptionEvent, SubscriptionUsage } from '../../lib/types'
import { changeStatusLabels, changeStatusTone, kindLabels, usagePercent } from './labels'

function Meter({ label, used, limit, unit = '' }: { label: string; used: number; limit: number | null; unit?: string }) {
  const pct = usagePercent(used, limit)
  const tone = pct >= 100 ? 'bg-red-500' : pct >= 80 ? 'bg-amber-500' : 'bg-brand'
  return (
    <div>
      <div className="flex justify-between text-sm"><span className="text-slate-600">{label}</span><span className="font-medium text-slate-900">{used}{unit}{limit !== null ? ` of ${limit}${unit}` : ' (no limit)'}</span></div>
      {limit !== null && (
        <div className="mt-1.5 h-2 rounded-full bg-slate-100" role="meter" aria-label={label} aria-valuemin={0} aria-valuemax={limit} aria-valuenow={used}>
          <div className={`h-2 rounded-full ${tone}`} style={{ width: `${pct}%` }} />
        </div>
      )}
    </div>
  )
}

/** Plan limits against live usage. */
export function UsageMeters({ usage }: { usage: SubscriptionUsage }) {
  return (
    <div className="space-y-4">
      <Meter label="Staff accounts" used={usage.staff.used} limit={usage.staff.limit} />
      <Meter label="Bookings this month" used={usage.bookings_this_month.used} limit={usage.bookings_this_month.limit} />
      <Meter label="File storage" used={usage.storage_mb.used} limit={usage.storage_mb.limit} unit=" MB" />
      <p className="flex justify-between text-sm"><span className="text-slate-600">Custom domains</span><span className="font-medium text-slate-900">{usage.custom_domains.allowed ? `${usage.custom_domains.used} in use` : usage.custom_domains.used ? `${usage.custom_domains.used} (not included)` : 'Not included'}</span></p>
    </div>
  )
}

export function ConflictList({ conflicts }: { conflicts: PlanConflict[] }) {
  return <ul className="list-disc space-y-1 pl-5 text-sm">{conflicts.map((c, i) => <li key={i}>{c.message}</li>)}</ul>
}

export function ChangeLine({ change }: { change: SubscriptionChange }) {
  return (
    <div className="space-y-1 text-sm">
      <p className="flex flex-wrap items-center gap-2">
        <Badge tone={changeStatusTone[change.status]}>{changeStatusLabels[change.status]}</Badge>
        <span className="font-medium text-slate-900">{kindLabels[change.kind]}: {change.kind === 'renewal' ? change.to_plan.name : `${change.from_plan?.name ?? 'No plan'} → ${change.to_plan.name}`}</span>
        <span className="text-slate-500">({change.billing_cycle})</span>
      </p>
      {change.status === 'scheduled' && change.effective_at && <p className="text-slate-600">Takes effect on {formatDate(change.effective_at)}.</p>}
      {change.note && <p className="text-slate-600">Note: {change.note}</p>}
      {change.decision_note && <p className="text-slate-600">Platform: {change.decision_note}</p>}
    </div>
  )
}

export function SubscriptionHistory({ events }: { events: SubscriptionEvent[] }) {
  if (events.length === 0) return <p className="text-sm text-slate-500">No history yet.</p>
  return (
    <ol className="space-y-3" aria-label="Subscription history">
      {events.map((e) => (
        <li key={e.id} className="flex gap-3 text-sm">
          <span className="mt-1.5 size-2 shrink-0 rounded-full bg-slate-300" aria-hidden />
          <div>
            <p className="font-medium text-slate-900">{e.label}{e.plan && <span className="font-normal text-slate-600"> · {e.plan}</span>}</p>
            <p className="text-xs text-slate-500">{formatDateTime(e.created_at)}{e.actor && ` · ${e.actor}`}</p>
            {typeof e.data.ends_at === 'string' && <p className="text-xs text-slate-500">Until {formatDate(e.data.ends_at)}</p>}
            {typeof e.data.reason === 'string' && <p className="text-xs text-slate-500">{e.data.reason}</p>}
            {typeof e.data.note === 'string' && <p className="text-xs text-slate-500">{e.data.note}</p>}
          </div>
        </li>
      ))}
    </ol>
  )
}
