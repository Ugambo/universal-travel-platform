import { useState } from 'react'
import { Lock } from 'lucide-react'
import { Badge, Button, Checkbox, Field, Select, Textarea, cx } from '../../components/ui'
import { formatDateTime } from '../../lib/format'
import type { SupportTicket } from '../../lib/types'
import { priorityTone, supportStatusTone } from './labels'


export function SupportStatusBadge({ ticket }: { ticket: Pick<SupportTicket, 'status' | 'status_label'> }) {
  return <Badge tone={supportStatusTone[ticket.status]}>{ticket.status_label}</Badge>
}

/** The conversation, oldest first. `side` is whose view it is, so their own messages sit on the right. */
export function SupportThread({ ticket, side }: { ticket: SupportTicket; side: 'agency' | 'platform' }) {
  return (
    <ol aria-label="Conversation" className="space-y-4">
      {(ticket.messages ?? []).map((m) => {
        const mine = m.author_type === side
        return (
          <li key={m.id} aria-label={`${m.is_internal ? 'Internal note' : 'Message'} from ${m.author}`} className={cx('flex', mine ? 'justify-end' : 'justify-start')}>
            <div className={cx('max-w-2xl rounded-2xl px-4 py-3 text-sm', m.is_internal ? 'border border-dashed border-amber-300 bg-amber-50' : mine ? 'bg-brand-soft' : 'border border-slate-200 bg-surface')}>
              <p className="mb-1 flex items-center gap-1.5 text-xs text-slate-500">
                {m.is_internal && <Lock className="size-3" aria-hidden />}
                <span className="font-medium text-slate-700">{m.author}</span> · {formatDateTime(m.created_at)}{m.is_internal && ' · internal note, not shown to the agency'}
              </p>
              <p className="whitespace-pre-line text-slate-800">{m.body}</p>
            </div>
          </li>
        )
      })}
    </ol>
  )
}

export type ReplyInput = { body: string; internal: boolean; status: string }

export function ReplyBox({ side, loading, onSend, disabled }: { side: 'agency' | 'platform'; loading: boolean; disabled?: boolean; onSend: (r: ReplyInput, reset: () => void) => void }) {
  const [body, setBody] = useState('')
  const [internal, setInternal] = useState(false)
  const [status, setStatus] = useState('waiting_on_agency')
  const reset = () => { setBody(''); setInternal(false) }
  return (
    <form aria-label="Reply" className="space-y-3" onSubmit={(e) => { e.preventDefault(); if (body.trim()) onSend({ body: body.trim(), internal, status }, reset) }}>
      <Field label={internal ? 'Internal note' : 'Your reply'}>{(p) => <Textarea {...p} rows={4} maxLength={10000} disabled={disabled} value={body} onChange={(e) => setBody(e.target.value)} />}</Field>
      <div className="flex flex-wrap items-center justify-between gap-3">
        {side === 'platform' ? (
          <div className="flex flex-wrap items-center gap-4">
            <Checkbox label="Internal note" checked={internal} onChange={(e) => setInternal(e.target.checked)} />
            {!internal && (
              <label className="flex items-center gap-2 text-sm text-slate-600">After sending
                <Select aria-label="Status after reply" className="w-52" value={status} onChange={(e) => setStatus(e.target.value)}>
                  <option value="waiting_on_agency">Wait for the agency</option><option value="in_progress">Keep in progress</option><option value="resolved">Mark resolved</option>
                </Select>
              </label>
            )}
          </div>
        ) : <span className="text-xs text-slate-500">The platform team is notified by e-mail.</span>}
        <Button type="submit" disabled={disabled || !body.trim()} loading={loading}>{internal ? 'Add note' : 'Send reply'}</Button>
      </div>
    </form>
  )
}

export function TicketFacts({ ticket, extra }: { ticket: SupportTicket; extra?: React.ReactNode }) {
  return (
    <dl className="space-y-2 text-sm">
      <div className="flex justify-between gap-2"><dt className="text-slate-500">Reference</dt><dd className="font-mono">{ticket.reference}</dd></div>
      <div className="flex justify-between gap-2"><dt className="text-slate-500">Topic</dt><dd>{ticket.category_label}</dd></div>
      <div className="flex justify-between gap-2"><dt className="text-slate-500">Priority</dt><dd><Badge tone={priorityTone[ticket.priority]}>{ticket.priority}</Badge></dd></div>
      <div className="flex justify-between gap-2"><dt className="text-slate-500">Opened</dt><dd>{formatDateTime(ticket.created_at)}{ticket.opened_by && ` by ${ticket.opened_by}`}</dd></div>
      {ticket.resolved_at && <div className="flex justify-between gap-2"><dt className="text-slate-500">Resolved</dt><dd>{formatDateTime(ticket.resolved_at)}</dd></div>}
      {ticket.closed_at && <div className="flex justify-between gap-2"><dt className="text-slate-500">Closed</dt><dd>{formatDateTime(ticket.closed_at)}</dd></div>}
      {extra}
    </dl>
  )
}
