import { useState } from 'react'
import { useFieldArray, useForm } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { z } from '../../lib/zod'
import { Plus, Trash2 } from 'lucide-react'
import { Alert, Button, Field, Input, Textarea } from '../../components/ui'
import { send } from '../../lib/api'
import { applyServerErrors } from '../../lib/forms'
import { formatMoney } from '../../lib/format'
import type { Booking, Quotation } from '../../lib/types'

const money = z.string().regex(/^\d{1,10}(\.\d{1,2})?$/, 'Amount with up to 2 decimals')
const optMoney = z.union([z.literal(''), money])
const schema = z.object({
  items: z.array(z.object({ description: z.string().trim().min(1, 'Required').max(255), quantity: z.string().regex(/^[1-9]\d*$/, '≥ 1'), unit_price: money })).min(1, 'Add at least one item'),
  taxes: optMoney, fees: optMoney, discount: optMoney,
  currency: z.string().regex(/^[A-Za-z]{3}$/, '3-letter code'),
  valid_until: z.string().optional(),
  notes: z.string().max(10000).optional(),
  terms: z.string().max(10000).optional(),
})
type Values = z.infer<typeof schema>

/** Integer minor units, so the preview matches the server's exact arithmetic. */
const cents = (v: string | undefined) => {
  const m = /^(\d+)(?:\.(\d{1,2}))?$/.exec((v ?? '').trim())
  return m ? Number(m[1]) * 100 + Number((m[2] ?? '0').padEnd(2, '0')) : 0
}

export function QuotationEditor({ booking, quotation, onSaved, onCancel }: { booking: Booking; quotation: Quotation | null; onSaved: () => void; onCancel: () => void }) {
  const [formError, setFormError] = useState<string | null>(null)
  const q = quotation
  const today = new Date().toISOString().slice(0, 10)
  const { register, control, handleSubmit, watch, setError, formState: { errors, isSubmitting } } = useForm<Values>({
    resolver: zodResolver(schema),
    defaultValues: {
      items: q?.items.map((i) => ({ description: i.description, quantity: String(i.quantity), unit_price: i.unit_price })) ?? [{ description: booking.package_title ?? '', quantity: String(booking.adults + booking.children), unit_price: '' }],
      taxes: q && Number(q.taxes) ? q.taxes : '', fees: q && Number(q.fees) ? q.fees : '', discount: q && Number(q.discount) ? q.discount : '',
      currency: q?.currency ?? booking.currency, valid_until: q?.valid_until ?? '', notes: q?.notes ?? '', terms: q?.terms ?? '',
    },
  })
  const items = useFieldArray({ control, name: 'items' })
  const v = watch()
  const subtotal = v.items.reduce((sum, i) => sum + cents(i.unit_price) * (Number(i.quantity) || 0), 0)
  const total = subtotal + cents(v.taxes) + cents(v.fees) - cents(v.discount)
  const currency = /^[A-Za-z]{3}$/.test(v.currency) ? v.currency.toUpperCase() : booking.currency

  const onSubmit = handleSubmit(async (values) => {
    setFormError(null)
    const body = {
      items: values.items.map((i) => ({ description: i.description, quantity: Number(i.quantity), unit_price: i.unit_price })),
      taxes: values.taxes || '0', fees: values.fees || '0', discount: values.discount || '0', currency: values.currency.toUpperCase(),
      valid_until: values.valid_until || null, notes: values.notes || null, terms: values.terms || null,
    }
    try {
      await send(q ? 'put' : 'post', q ? `/agency/quotations/${q.id}` : `/agency/bookings/${booking.reference}/quotations`, body)
      onSaved()
    } catch (e) {
      const err = applyServerErrors(e, setError)
      setFormError(Object.keys(err.fieldErrors).length ? 'Some fields need attention.' : err.message)
    }
  })

  return (
    <form onSubmit={onSubmit} noValidate className="space-y-5">
      {formError && <Alert>{formError}</Alert>}
      <div className="space-y-3">
        {items.fields.map((f, i) => (
          <div key={f.id} className="grid items-end gap-3 sm:grid-cols-[1fr_5rem_8rem_auto]">
            <Field label={i === 0 ? 'Item' : `Item ${i + 1}`} error={errors.items?.[i]?.description?.message}>{(p) => <Input {...p} {...register(`items.${i}.description`)} />}</Field>
            <Field label="Qty" error={errors.items?.[i]?.quantity?.message}>{(p) => <Input {...p} type="number" min={1} {...register(`items.${i}.quantity`)} />}</Field>
            <Field label="Unit price" error={errors.items?.[i]?.unit_price?.message}>{(p) => <Input {...p} inputMode="decimal" {...register(`items.${i}.unit_price`)} />}</Field>
            <Button variant="ghost" aria-label={`Remove item ${i + 1}`} disabled={items.fields.length === 1} onClick={() => items.remove(i)} icon={<Trash2 className="size-4 text-red-600" />} />
          </div>
        ))}
        <Button size="sm" variant="secondary" icon={<Plus className="size-4" />} onClick={() => items.append({ description: '', quantity: '1', unit_price: '' })}>Add item</Button>
      </div>
      <div className="grid gap-3 sm:grid-cols-4">
        <Field label="Taxes" error={errors.taxes?.message}>{(p) => <Input {...p} inputMode="decimal" {...register('taxes')} />}</Field>
        <Field label="Fees" error={errors.fees?.message}>{(p) => <Input {...p} inputMode="decimal" {...register('fees')} />}</Field>
        <Field label="Discount" error={errors.discount?.message}>{(p) => <Input {...p} inputMode="decimal" {...register('discount')} />}</Field>
        <Field label="Currency" error={errors.currency?.message}>{(p) => <Input {...p} maxLength={3} {...register('currency')} />}</Field>
      </div>
      <div className="rounded-xl bg-slate-50 p-4 text-sm">
        <p className="flex justify-between"><span>Subtotal</span><span>{formatMoney(subtotal / 100, currency)}</span></p>
        <p className="mt-1 flex justify-between text-base font-semibold text-slate-900"><span>Total</span><span>{formatMoney(total / 100, currency)}</span></p>
        {total < 0 && <p className="mt-1 text-red-600">The discount is larger than the total.</p>}
        <p className="mt-1 text-xs text-slate-500">Preview. The server recalculates the totals when you save.</p>
      </div>
      <div className="grid gap-3 sm:grid-cols-2">
        <Field label="Valid until" error={errors.valid_until?.message}>{(p) => <Input {...p} type="date" min={today} {...register('valid_until')} />}</Field>
        <div />
        <Field label="Notes to the customer" className="sm:col-span-2">{(p) => <Textarea {...p} rows={3} {...register('notes')} />}</Field>
        <Field label="Terms" className="sm:col-span-2">{(p) => <Textarea {...p} rows={3} {...register('terms')} />}</Field>
      </div>
      <div className="flex justify-end gap-2"><Button variant="secondary" onClick={onCancel}>Cancel</Button><Button type="submit" loading={isSubmitting}>{q ? 'Save draft' : 'Create draft'}</Button></div>
    </form>
  )
}
