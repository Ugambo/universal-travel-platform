import { useState } from 'react'
import { Download } from 'lucide-react'
import { Alert, Button, Card, Field, Input, PageHeader } from '../../components/ui'
import { downloadDocument } from '../../lib/download'
import { useAdmin } from './context'

type ExportType = 'bookings' | 'payments' | 'refunds'

const EXPORTS: Array<{ type: ExportType; title: string; description: string; permission: string }> = [
  { type: 'bookings', title: 'Bookings', permission: 'bookings.view',
    description: 'Every booking created in the period: status, service, contact, travel dates and amounts (total, paid, refunded).' },
  { type: 'payments', title: 'Payments', permission: 'payments.view',
    description: 'Payments received in the period (and attempts that were never paid): method, gateway, test or live mode, amount, receipt and references.' },
  { type: 'refunds', title: 'Refunds', permission: 'payments.view',
    description: 'Refunds completed or requested in the period: amount, payment, reason, who processed it and references.' },
]

/** yyyy-mm-dd in the browser's local calendar. */
const iso = (d: Date) => `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`

function presets(today = new Date()) {
  const y = today.getFullYear()
  const m = today.getMonth()
  return [
    { label: 'This month', from: iso(new Date(y, m, 1)), to: iso(today) },
    { label: 'Last month', from: iso(new Date(y, m - 1, 1)), to: iso(new Date(y, m, 0)) },
    { label: 'This year', from: iso(new Date(y, 0, 1)), to: iso(today) },
    { label: 'Last year', from: iso(new Date(y - 1, 0, 1)), to: iso(new Date(y - 1, 11, 31)) },
  ]
}

export default function ExportsPage() {
  const { can, agency } = useAdmin()
  const [range, setRange] = useState(() => presets()[0])
  const [busy, setBusy] = useState<ExportType | null>(null)
  const [error, setError] = useState<string | null>(null)
  const available = EXPORTS.filter((e) => can(e.permission))

  const download = async (type: ExportType) => {
    setBusy(type)
    setError(null)
    try {
      const qs = new URLSearchParams({ from: range.from, to: range.to })
      await downloadDocument(`/agency/exports/${type}?${qs}`, `${type}-${range.from}-to-${range.to}.csv`, 'text/csv')
    } catch (e) {
      setError((e as { message?: string }).message ?? 'Could not create the export.')
    } finally {
      setBusy(null)
    }
  }

  return (
    <>
      <PageHeader title="Exports" description={`Spreadsheet files (CSV) for your bookkeeping. Dates are in ${agency.timezone || 'UTC'}; up to one year at a time. Each download is recorded in the audit log.`} />
      <Card title="Period">
        <div className="flex flex-wrap items-end gap-4">
          <Field label="From">{(p) => <Input {...p} type="date" value={range.from} max={range.to} onChange={(e) => setRange({ ...range, label: '', from: e.target.value })} />}</Field>
          <Field label="To">{(p) => <Input {...p} type="date" value={range.to} min={range.from} onChange={(e) => setRange({ ...range, label: '', to: e.target.value })} />}</Field>
          <div className="flex flex-wrap gap-2 pb-1">
            {presets().map((p) => (
              <Button key={p.label} size="sm" variant={range.label === p.label ? 'secondary' : 'ghost'} aria-pressed={range.label === p.label} onClick={() => setRange(p)}>{p.label}</Button>
            ))}
          </div>
        </div>
      </Card>
      {error && <div className="mt-4"><Alert>{error}</Alert></div>}
      <div className="mt-6 grid gap-4 md:grid-cols-3">
        {available.map((e) => (
          <Card key={e.type} title={e.title}>
            <p className="text-sm text-slate-600">{e.description}</p>
            <Button className="mt-4" variant="secondary" loading={busy === e.type} disabled={!range.from || !range.to} onClick={() => void download(e.type)}>
              <Download className="size-4" aria-hidden /> Download {e.title.toLowerCase()}
            </Button>
          </Card>
        ))}
      </div>
      {available.length === 0 && <p className="mt-6 text-sm text-slate-600">Your role cannot export bookings or payments.</p>}
      <p className="mt-6 text-xs text-slate-500">Files open in Excel, Google Sheets or LibreOffice. Amounts are exact decimals in the booking currency; payments marked <em>test</em> are not real money.</p>
    </>
  )
}
