import { useState } from 'react'
import { useQuery } from '@tanstack/react-query'
import { Megaphone, X } from 'lucide-react'
import { cx } from '../../components/ui'
import { get } from '../../lib/api'
import type { Announcement } from '../../lib/types'

const KEY = 'utp.dismissed-notices'
const read = (): number[] => { try { return JSON.parse(localStorage.getItem(KEY) ?? '[]') } catch { return [] } }

/** Platform notices for this agency. Information and warnings can be dismissed in this browser; critical notices stay until they end. */
export function PlatformNotices({ agencyUuid }: { agencyUuid: string }) {
  const q = useQuery({ queryKey: ['agency-announcements', agencyUuid], queryFn: () => get<Announcement[]>('/agency/announcements'), staleTime: 5 * 60_000 })
  const [dismissed, setDismissed] = useState<number[]>(read)
  const items = (q.data ?? []).filter((a) => a.level === 'critical' || !dismissed.includes(a.id))
  if (!items.length) return null
  const dismiss = (id: number) => {
    const next = [...dismissed, id].slice(-50)
    localStorage.setItem(KEY, JSON.stringify(next))
    setDismissed(next)
  }
  return (
    <div className="mb-6 space-y-3">
      {items.map((a) => (
        <section key={a.id} aria-label={`Platform notice: ${a.title}`} className={cx('flex gap-3 rounded-xl px-4 py-3 text-sm ring-1 ring-inset',
          a.level === 'critical' ? 'bg-red-50 text-red-900 ring-red-200' : a.level === 'warning' ? 'bg-amber-50 text-amber-900 ring-amber-200' : 'bg-sky-50 text-sky-900 ring-sky-200')}>
          <Megaphone className="mt-0.5 size-4 shrink-0" aria-hidden />
          <div className="min-w-0 flex-1">
            <p className="font-semibold">{a.title}</p>
            <p className="mt-0.5 whitespace-pre-line">{a.body}</p>
          </div>
          {a.level !== 'critical' && <button type="button" aria-label={`Dismiss notice ${a.title}`} className="self-start rounded p-1 hover:bg-black/5" onClick={() => dismiss(a.id)}><X className="size-4" aria-hidden /></button>}
        </section>
      ))}
    </div>
  )
}
