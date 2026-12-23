import { useState } from 'react'
import { useFieldArray, useForm } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { z } from '../../lib/zod'
import { Plus, Trash2 } from 'lucide-react'
import { Alert, Badge, Button, Checkbox, Field, Input, Select } from '../../components/ui'
import { send } from '../../lib/api'
import { applyServerErrors } from '../../lib/forms'
import { bookingTone, formatDate, formatDateTime, formatMoney, humanize } from '../../lib/format'
import type { Booking, BookingHistoryEntry, BookingTraveller, Quotation, SavedTraveller } from '../../lib/types'
import { translate, useT, type Translate } from '../../i18n/core'

export function StatusBadge({ status, label }: { status: string; label?: string }) {
  const t = useT()
  return <Badge tone={bookingTone(status)}>{t(label ?? humanize(status))}</Badge>
}

export function travellerSummary(b: Pick<Booking, 'adults' | 'children' | 'infants'>, t: Translate = (s, v) => translate(null, s, v)): string {
  const count = (n: number, one: string, many: string) => t(n === 1 ? one : many, { n })
  return [count(b.adults, '{n} adult', '{n} adults'), b.children ? count(b.children, '{n} child', '{n} children') : null, b.infants ? count(b.infants, '{n} infant', '{n} infants') : null].filter(Boolean).join(', ')
}

export function QuotationView({ q }: { q: Quotation }) {
  const t = useT()
  return (
    <div>
      <table className="w-full text-sm">
        <caption className="sr-only">{t('Quotation')} {q.reference}</caption>
        <thead><tr className="text-left text-slate-500"><th className="py-2 font-medium">{t('Item')}</th><th className="py-2 text-right font-medium">{t('Qty')}</th><th className="py-2 text-right font-medium">{t('Unit')}</th><th className="py-2 text-right font-medium">{t('Amount')}</th></tr></thead>
        <tbody className="divide-y divide-slate-100">
          {q.items.map((i, n) => (
            <tr key={i.id ?? n}><td className="py-2 text-slate-800">{i.description}</td><td className="py-2 text-right">{i.quantity}</td><td className="py-2 text-right">{formatMoney(i.unit_price, q.currency)}</td><td className="py-2 text-right">{formatMoney(i.amount ?? null, q.currency)}</td></tr>
          ))}
        </tbody>
        <tfoot className="text-slate-600">
          <tr><td colSpan={3} className="pt-3 text-right">{t('Subtotal')}</td><td className="pt-3 text-right">{formatMoney(q.subtotal, q.currency)}</td></tr>
          {Number(q.taxes) > 0 && <tr><td colSpan={3} className="text-right">{t('Taxes')}</td><td className="text-right">{formatMoney(q.taxes, q.currency)}</td></tr>}
          {Number(q.fees) > 0 && <tr><td colSpan={3} className="text-right">{t('Fees')}</td><td className="text-right">{formatMoney(q.fees, q.currency)}</td></tr>}
          {Number(q.discount) > 0 && <tr><td colSpan={3} className="text-right">{t('Discount')}</td><td className="text-right">−{formatMoney(q.discount, q.currency)}</td></tr>}
          <tr className="text-base font-semibold text-slate-900"><td colSpan={3} className="pt-2 text-right">{t('Total')}</td><td className="pt-2 text-right">{formatMoney(q.total, q.currency)}</td></tr>
        </tfoot>
      </table>
      {q.valid_until && <p className="mt-3 text-sm text-slate-500">{t('Valid until')} {formatDate(q.valid_until)}{q.is_expired && t(' (expired)')}</p>}
      {q.notes && <p className="mt-3 whitespace-pre-line text-sm text-slate-700">{q.notes}</p>}
      {q.terms && <details className="mt-3 text-sm"><summary className="cursor-pointer font-medium text-slate-700">{t('Terms')}</summary><p className="mt-2 whitespace-pre-line text-slate-600">{q.terms}</p></details>}
      {q.response_note && <p className="mt-3 text-sm text-slate-600">{t('Response note:')} {q.response_note}</p>}
    </div>
  )
}

export function HistoryList({ items, statusLabels }: { items: BookingHistoryEntry[]; statusLabels?: Record<string, string> }) {
  const t = useT()
  return (
    <ol className="space-y-4">
      {[...items].reverse().map((h, i) => (
        <li key={i} className="flex gap-3 text-sm">
          <span className="mt-1.5 size-2 shrink-0 rounded-full bg-brand" aria-hidden />
          <div>
            <p className="font-medium text-slate-900">{t(statusLabels?.[h.to_status] ?? humanize(h.to_status))}</p>
            <p className="text-xs text-slate-500">{formatDateTime(h.created_at)}{h.actor ? ` · ${h.actor}` : h.actor_type ? ` · ${h.actor_type}` : ''}</p>
            {h.note && <p className="mt-1 text-slate-600">{h.note}</p>}
          </div>
        </li>
      ))}
    </ol>
  )
}

const iso2 = z.string().regex(/^([A-Za-z]{2})?$/, '2 letters').optional()
const travellerSchema = z.object({
  travellers: z.array(z.object({
    id: z.number().optional(),
    traveller_type: z.enum(['adult', 'child', 'infant']),
    title: z.string().optional(),
    first_name: z.string().trim().min(1, 'Required').max(100),
    last_name: z.string().trim().min(1, 'Required').max(100),
    date_of_birth: z.string().optional(),
    gender: z.string().optional(),
    nationality: iso2,
    passport_number: z.string().regex(/^[A-Za-z0-9]*$/, 'Letters and numbers only').max(30).optional(),
    passport_expiry: z.string().optional(),
    masked: z.string().optional(),
    saved_traveller_id: z.number().optional(),
  })),
})
type TravellerValues = z.infer<typeof travellerSchema>

/**
 * Traveller list editor. A stored passport number is shown masked as a
 * placeholder; leaving the field empty keeps it (the key is not sent).
 */
export function TravellersEditor({ booking, endpoint, showFullPassport, onSaved, onCancel, saved }: {
  booking: Booking; endpoint: string; showFullPassport: boolean; onSaved: (b: Booking) => void; onCancel: () => void
  /** Customer only: their saved travellers, to fill a row from (the passport is copied on the server). */
  saved?: SavedTraveller[]
}) {
  const t = useT()
  const [formError, setFormError] = useState<string | null>(null)
  const [saveToProfile, setSaveToProfile] = useState(false)
  const max = booking.adults + booking.children + booking.infants
  const initial = (booking.travellers ?? []).map((t) => ({
    id: t.id, traveller_type: t.traveller_type, title: t.title ?? '', first_name: t.first_name, last_name: t.last_name,
    date_of_birth: t.date_of_birth ?? '', gender: t.gender ?? '', nationality: t.nationality ?? '',
    passport_number: showFullPassport ? t.passport_number ?? '' : '', passport_expiry: t.passport_expiry ?? '', masked: showFullPassport ? '' : t.passport_number ?? '',
  }))
  const { register, control, handleSubmit, setError, setValue, watch, formState: { errors, isSubmitting } } = useForm<TravellerValues>({
    resolver: zodResolver(travellerSchema),
    defaultValues: { travellers: initial.length ? initial : [{ traveller_type: 'adult', first_name: '', last_name: '' }] },
  })
  const { fields, append, remove } = useFieldArray({ control, name: 'travellers' })
  const rows = watch('travellers')

  const fillFrom = (i: number, id: string) => {
    const s = saved?.find((t) => String(t.id) === id)
    if (!s) { setValue(`travellers.${i}.saved_traveller_id`, undefined); return }
    const opts = { shouldDirty: true }
    setValue(`travellers.${i}.saved_traveller_id`, s.id, opts)
    setValue(`travellers.${i}.title`, s.title ?? '', opts)
    setValue(`travellers.${i}.first_name`, s.first_name, { ...opts, shouldValidate: true })
    setValue(`travellers.${i}.last_name`, s.last_name, { ...opts, shouldValidate: true })
    setValue(`travellers.${i}.date_of_birth`, s.date_of_birth ?? '', opts)
    setValue(`travellers.${i}.gender`, s.gender ?? '', opts)
    setValue(`travellers.${i}.nationality`, s.nationality ?? '', opts)
    setValue(`travellers.${i}.passport_expiry`, s.passport_expiry ?? '', opts)
    // The number itself never reaches the browser: left empty, the server copies it.
    setValue(`travellers.${i}.passport_number`, '', opts)
    setValue(`travellers.${i}.masked`, s.passport_number ?? '', opts)
  }

  const onSubmit = handleSubmit(async (v) => {
    setFormError(null)
    const travellers = v.travellers.map(({ masked, passport_number, ...t }) => {
      const row: Record<string, unknown> = Object.fromEntries(Object.entries(t).map(([k, val]) => [k, val === '' ? null : val]))
      if (passport_number || showFullPassport || !masked) row.passport_number = passport_number || null
      return row
    })
    try {
      onSaved(await send<Booking>('put', endpoint, saved ? { travellers, save_to_profile: saveToProfile } : { travellers }))
    } catch (e) {
      const err = applyServerErrors(e, setError as never)
      setFormError(err.message)
    }
  })

  return (
    <form onSubmit={onSubmit} noValidate className="space-y-4">
      {formError && <Alert>{formError}</Alert>}
      {fields.map((f, i) => {
        const e = errors.travellers?.[i]
        return (
          <fieldset key={f.id} className="rounded-xl border border-slate-200 p-4">
            <legend className="px-1 text-sm font-semibold text-slate-700">{t('Traveller')} {i + 1}{i === 0 && t(' (lead)')}</legend>
            {saved && saved.length > 0 && (
              <div className="mb-3 max-w-sm">
                <Field label={t('Fill from saved traveller')}>{(p) => (
                  <Select {...p} value={rows?.[i]?.saved_traveller_id ? String(rows[i].saved_traveller_id) : ''} onChange={(ev) => fillFrom(i, ev.target.value)}>
                    <option value="">—</option>
                    {saved.map((s) => <option key={s.id} value={s.id}>{s.first_name} {s.last_name}{s.relationship ? ` (${s.relationship})` : ''}</option>)}
                  </Select>
                )}</Field>
              </div>
            )}
            <div className="grid gap-3 sm:grid-cols-4">
              <Field label={t('Type')}>{(p) => <Select {...p} {...register(`travellers.${i}.traveller_type`)}><option value="adult">{t('Adult')}</option><option value="child">{t('Child')}</option><option value="infant">{t('Infant')}</option></Select>}</Field>
              <Field label={t('Title')}>{(p) => <Select {...p} {...register(`travellers.${i}.title`)}><option value="">—</option>{['Mr', 'Mrs', 'Ms', 'Miss', 'Mstr', 'Dr', 'Prof', 'Alhaji', 'Hajia'].map((t) => <option key={t}>{t}</option>)}</Select>}</Field>
              <Field label={t('First name')} error={e?.first_name?.message} required>{(p) => <Input {...p} {...register(`travellers.${i}.first_name`)} />}</Field>
              <Field label={t('Last name')} error={e?.last_name?.message} required>{(p) => <Input {...p} {...register(`travellers.${i}.last_name`)} />}</Field>
              <Field label={t('Date of birth')}>{(p) => <Input {...p} type="date" {...register(`travellers.${i}.date_of_birth`)} />}</Field>
              <Field label={t('Gender')}>{(p) => <Select {...p} {...register(`travellers.${i}.gender`)}><option value="">—</option><option value="female">{t('Female')}</option><option value="male">{t('Male')}</option><option value="other">{t('Other')}</option><option value="unspecified">{t('Prefer not to say')}</option></Select>}</Field>
              <Field label={t('Nationality')} error={e?.nationality?.message} hint={t('2-letter code')}>{(p) => <Input {...p} maxLength={2} {...register(`travellers.${i}.nationality`)} />}</Field>
              <Field label={t('Passport number')} error={e?.passport_number?.message} hint={rows?.[i]?.masked ? t('Leave empty to keep the saved number') : undefined}>{(p) => <Input {...p} autoComplete="off" placeholder={rows?.[i]?.masked || ''} {...register(`travellers.${i}.passport_number`)} />}</Field>
              <Field label={t('Passport expiry')}>{(p) => <Input {...p} type="date" {...register(`travellers.${i}.passport_expiry`)} />}</Field>
            </div>
            {fields.length > 1 && <div className="mt-3 text-right"><Button size="sm" variant="ghost" onClick={() => remove(i)} icon={<Trash2 className="size-4 text-red-600" />}>{t('Remove')}</Button></div>}
          </fieldset>
        )
      })}
      <div className="flex flex-wrap items-center justify-between gap-3">
        <Button variant="secondary" disabled={fields.length >= max} onClick={() => append({ traveller_type: 'adult', first_name: '', last_name: '' })} icon={<Plus className="size-4" />}>{t('Add traveller')}</Button>
        <div className="flex gap-2"><Button variant="secondary" onClick={onCancel}>{t('Cancel')}</Button><Button type="submit" loading={isSubmitting}>{t('Save travellers')}</Button></div>
      </div>
      {saved && <Checkbox label={t('Also save these travellers to my profile')} description={t('So you can fill them in on your next booking. A traveller with the same name and date of birth is updated, not added twice.')} checked={saveToProfile} onChange={(e) => setSaveToProfile(e.target.checked)} />}
      <p className="text-xs text-slate-500">{t(max === 1 ? 'Up to {n} traveller for this booking. Passport numbers are encrypted when stored.' : 'Up to {n} travellers for this booking. Passport numbers are encrypted when stored.', { n: max })}</p>
    </form>
  )
}

export function TravellersTable({ travellers }: { travellers: BookingTraveller[] }) {
  const t = useT()
  if (!travellers.length) return <p className="text-sm text-slate-500">{t('No traveller details yet.')}</p>
  return (
    <ul className="divide-y divide-slate-100 text-sm">
      {travellers.map((tr) => (
        <li key={tr.id} className="flex flex-wrap items-center justify-between gap-2 py-2">
          <span className="font-medium text-slate-900">{[tr.title, tr.first_name, tr.last_name].filter(Boolean).join(' ')} {tr.is_lead && <Badge tone="blue">{t('lead')}</Badge>}</span>
          <span className="text-slate-500">{t(humanize(tr.traveller_type))}{tr.date_of_birth && ` · ${t('born {date}', { date: formatDate(tr.date_of_birth) })}`}{tr.passport_number && ` · ${t('passport {number}', { number: tr.passport_number })}`}</span>
        </li>
      ))}
    </ul>
  )
}
