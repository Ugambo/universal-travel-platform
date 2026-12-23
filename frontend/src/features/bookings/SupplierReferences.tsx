import { useState } from 'react'
import { Pencil, Plus, Trash2 } from 'lucide-react'
import { Alert, Button, Card, Input } from '../../components/ui'
import { send, toApiError } from '../../lib/api'
import type { Booking, SupplierReference } from '../../lib/types'
import { DocumentButton } from '../payments/shared'
import { useT } from '../../i18n/core'

export function SupplierReferencesList({ refs }: { refs: SupplierReference[] }) {
  return (
    <ul className="divide-y divide-slate-100 text-sm">
      {refs.map((r, i) => (
        <li key={i} className="flex flex-wrap items-baseline justify-between gap-x-4 py-2">
          <span className="text-slate-600">{r.label}</span>
          <span className="font-mono font-semibold text-slate-900">{r.reference}</span>
          {r.note && <span className="w-full text-xs text-slate-500">{r.note}</span>}
        </li>
      ))}
    </ul>
  )
}

/**
 * Staff: airline, hotel or other references from suppliers. They appear on the
 * booking confirmation and, once the booking is confirmed, to the customer.
 */
export function SupplierReferencesCard({ b, editable, onSaved }: { b: Booking; editable: boolean; onSaved: (b: Booking) => void }) {
  const t = useT()
  const refs = b.supplier_references ?? []
  const [rows, setRows] = useState<SupplierReference[] | null>(null)
  const [saving, setSaving] = useState(false)
  const [error, setError] = useState<string | null>(null)

  const save = async () => {
    if (!rows) return
    setSaving(true)
    setError(null)
    try {
      const filled = rows.filter((r) => r.label.trim() || r.reference.trim() || r.note?.trim())
      onSaved(await send<Booking>('put', `/agency/bookings/${b.reference}/supplier-references`, { references: filled }))
      setRows(null)
    } catch (e) {
      const err = toApiError(e)
      setError(Object.values(err.fieldErrors)[0]?.[0] ?? err.message)
    } finally {
      setSaving(false)
    }
  }
  const set = (i: number, patch: Partial<SupplierReference>) => setRows((rs) => rs!.map((r, j) => (j === i ? { ...r, ...patch } : r)))

  return (
    <Card title={t('Supplier references')} actions={<div className="flex gap-2">
      {b.has_confirmation && <DocumentButton url={`/agency/bookings/${b.reference}/confirmation`} fallbackName={`Confirmation-${b.reference}.pdf`} variant="secondary">{t('Confirmation')}</DocumentButton>}
      {editable && !rows && <Button size="sm" variant="secondary" icon={<Pencil className="size-4" />} onClick={() => setRows(refs.length ? refs.map((r) => ({ ...r })) : [{ label: '', reference: '' }])}>{t('Edit')}</Button>}
    </div>}>
      {rows ? (
        <div className="space-y-3">
          {rows.map((r, i) => (
            <div key={i} className="grid gap-2 sm:grid-cols-[1fr_1fr_1.4fr_auto]">
              <Input aria-label={`For (row ${i + 1})`} placeholder={t('For, e.g. Emirates EK 784')} value={r.label} maxLength={80} onChange={(e) => set(i, { label: e.target.value })} />
              <Input aria-label={`Reference (row ${i + 1})`} placeholder={t('Reference, e.g. XK7Q2B')} value={r.reference} maxLength={80} onChange={(e) => set(i, { reference: e.target.value })} />
              <Input aria-label={`Note (row ${i + 1})`} placeholder={t('Note (optional)')} value={r.note ?? ''} maxLength={200} onChange={(e) => set(i, { note: e.target.value })} />
              <Button size="sm" variant="ghost" aria-label={`Remove row ${i + 1}`} icon={<Trash2 className="size-4" />} onClick={() => setRows(rows.filter((_, j) => j !== i))} />
            </div>
          ))}
          {rows.length < 10 && <Button size="sm" variant="ghost" icon={<Plus className="size-4" />} onClick={() => setRows([...rows, { label: '', reference: '' }])}>{t('Add reference')}</Button>}
          {error && <Alert>{error}</Alert>}
          <div className="flex gap-2">
            <Button size="sm" loading={saving} onClick={() => void save()}>{t('Save')}</Button>
            <Button size="sm" variant="secondary" onClick={() => { setRows(null); setError(null) }}>{t('Cancel')}</Button>
          </div>
        </div>
      ) : refs.length ? <SupplierReferencesList refs={refs} /> : (
        <p className="text-sm text-slate-500">{t('None yet. Add the airline booking reference, hotel confirmation number or other supplier references once you have them. They are printed on the booking confirmation')}{b.has_confirmation ? '' : t(' and shown to the customer once you confirm the booking')}.</p>
      )}
    </Card>
  )
}

/** Customer: the confirmation document and the references the agency recorded. */
export function CustomerConfirmationCard({ b }: { b: Booking }) {
  const t = useT()
  if (!b.has_confirmation) return null
  const refs = b.supplier_references ?? []
  return (
    <Card title={t('Your confirmation')} actions={<DocumentButton url={`/customer/bookings/${b.reference}/confirmation`} fallbackName={`Confirmation-${b.reference}.pdf`} variant="secondary">{t('Download confirmation')}</DocumentButton>}>
      {refs.length ? <SupplierReferencesList refs={refs} /> : <p className="text-sm text-slate-500">{t('Airline or hotel references will appear here when the agency adds them.')}</p>}
    </Card>
  )
}
