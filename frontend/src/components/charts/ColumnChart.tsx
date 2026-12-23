import { useId, useState, type KeyboardEvent } from 'react'

/** One series over time. The server sends every bucket, zeros included, so nothing is guessed here. */
export interface Column { key: string; label: string; value: number }

// Single series: validated palette slot 1, stepped per theme in index.css (≥3:1 on both surfaces). Text never takes this colour.
const SERIES = 'var(--chart-1)'
const SERIES_ACTIVE = 'color-mix(in oklab, var(--chart-1) 78%, var(--color-slate-900))'

function niceStep(max: number): number {
  const rough = Math.max(1, max) / 4
  const pow = 10 ** Math.floor(Math.log10(rough))
  const step = [1, 2, 5, 10].map((m) => m * pow).find((s) => s >= rough) ?? 10 * pow
  return Math.max(1, Math.ceil(step))
}

/**
 * Accessible column chart: hairline grid, ≤24px columns with rounded data ends, a
 * hover/keyboard readout (arrow keys move between columns), and a table view with
 * every value so nothing depends on hovering.
 */
export function ColumnChart({ columns, unit, caption, height = 160 }: { columns: Column[]; unit: [string, string]; caption: string; height?: number }) {
  const [active, setActive] = useState<number | null>(null)
  const [table, setTable] = useState(false)
  const id = useId()
  const max = Math.max(0, ...columns.map((c) => c.value))
  const step = niceStep(max)
  const top = Math.max(step, Math.ceil(max / step) * step)
  const ticks = Array.from({ length: Math.round(top / step) + 1 }, (_, i) => i * step)
  const total = columns.reduce((n, c) => n + c.value, 0)
  const noun = (n: number) => `${n.toLocaleString()} ${n === 1 ? unit[0] : unit[1]}`
  const current = active === null ? null : columns[active]

  const onKey = (e: KeyboardEvent) => {
    if (!columns.length) return
    const i = active ?? -1
    if (e.key === 'ArrowRight') { e.preventDefault(); setActive(Math.min(columns.length - 1, i + 1)) }
    else if (e.key === 'ArrowLeft') { e.preventDefault(); setActive(Math.max(0, i < 0 ? columns.length - 1 : i - 1)) }
    else if (e.key === 'Home') { e.preventDefault(); setActive(0) }
    else if (e.key === 'End') { e.preventDefault(); setActive(columns.length - 1) }
    else if (e.key === 'Escape') setActive(null)
  }

  return (
    <div>
      <div className="mb-2 flex items-center justify-between gap-3">
        <p className="text-sm text-slate-600" aria-live="polite" data-testid="chart-readout">
          {current ? <><span className="font-semibold text-slate-900 tabular-nums">{noun(current.value)}</span> · {current.label}</> : <>Total <span className="font-semibold text-slate-900 tabular-nums">{noun(total)}</span></>}
        </p>
        <button type="button" className="text-xs font-medium text-brand-ink hover:underline" onClick={() => setTable(!table)} aria-controls={id}>{table ? 'Show chart' : 'Show as table'}</button>
      </div>
      <div id={id}>
        {table ? (
          <div className="max-h-64 overflow-y-auto">
            <table className="w-full text-sm">
              <caption className="sr-only">{caption}</caption>
              <thead><tr className="text-left text-slate-500"><th scope="col" className="py-1 font-medium">Period</th><th scope="col" className="py-1 text-right font-medium">{unit[1][0].toUpperCase() + unit[1].slice(1)}</th></tr></thead>
              <tbody className="divide-y divide-slate-100">{columns.map((c) => <tr key={c.key}><td className="py-1">{c.label}</td><td className="py-1 text-right tabular-nums">{c.value.toLocaleString()}</td></tr>)}</tbody>
            </table>
          </div>
        ) : (
          <div className="flex gap-2">
            <div className="relative w-8 shrink-0 text-right text-xs tabular-nums text-slate-500" style={{ height }} aria-hidden>
              {ticks.map((t) => <span key={t} className="absolute right-0" style={{ bottom: `${(t / top) * 100}%`, transform: 'translateY(50%)' }}>{t.toLocaleString()}</span>)}
            </div>
            <div className="min-w-0 flex-1">
              <div
                role="img" tabIndex={0} aria-label={`${caption}. ${noun(total)} in total, highest ${noun(max)}. Use the arrow keys to read each period, or show the table.`}
                onKeyDown={onKey} onBlur={() => setActive(null)} onMouseLeave={() => setActive(null)}
                className="relative rounded-sm outline-none focus-visible:ring-2 focus-visible:ring-brand-ink/40" style={{ height }}>
                {ticks.map((t) => <div key={t} aria-hidden className="pointer-events-none absolute inset-x-0 border-t border-slate-200" style={{ bottom: `${(t / top) * 100}%` }} />)}
                <div className="absolute inset-0 flex items-end">
                  {columns.map((c, i) => (
                    <div key={c.key} className="flex h-full min-w-0 flex-1 items-end justify-center px-px" onMouseEnter={() => setActive(i)} data-testid="column">
                      <div className="w-full max-w-6 rounded-t-[4px]" style={{ height: c.value ? `max(2px, ${(c.value / top) * 100}%)` : 0, background: active === i ? SERIES_ACTIVE : SERIES }} />
                    </div>
                  ))}
                </div>
                {current && active !== null && (
                  <div aria-hidden className="pointer-events-none absolute inset-y-0 border-l border-slate-400/60" style={{ left: `${((active + 0.5) / columns.length) * 100}%` }} />
                )}
              </div>
              <div className="mt-1 flex justify-between text-xs text-slate-500" aria-hidden>
                <span>{columns[0]?.label}</span>
                {columns.length > 2 && <span>{columns[Math.floor(columns.length / 2)].label}</span>}
                <span>{columns[columns.length - 1]?.label}</span>
              </div>
            </div>
          </div>
        )}
      </div>
    </div>
  )
}
