import { useState } from 'react'
import { useForm } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Pencil, Plus, Trash2 } from 'lucide-react'
import { z } from '../../lib/zod'
import { Alert, Button, Card, Checkbox, ConfirmDialog, Field, Input, Modal, Select, Spinner, useToast } from '../../components/ui'
import { get, send, toApiError } from '../../lib/api'
import { applyServerErrors } from '../../lib/forms'
import { formatDate } from '../../lib/format'
import type { SavedTraveller } from '../../lib/types'

const TITLES = ['Mr', 'Mrs', 'Ms', 'Miss', 'Mstr', 'Dr', 'Prof', 'Alhaji', 'Hajia']
const schema = z.object({
  title: z.string().optional(),
  first_name: z.string().trim().min(1, 'Required').max(100),
  last_name: z.string().trim().min(1, 'Required').max(100),
  relationship: z.string().max(50).optional(),
  date_of_birth: z.string().optional(),
  gender: z.string().optional(),
  nationality: z.string().regex(/^([A-Za-z]{2})?$/, 'Use a 2-letter country code').optional(),
  passport_number: z.string().regex(/^[A-Za-z0-9]*$/, 'Letters and numbers only').max(30).optional(),
  passport_expiry: z.string().optional(),
  clear_passport: z.boolean().optional(),
})
type Values = z.infer<typeof schema>

/** People the customer often books for. Passport numbers are only ever shown masked here. */
export default function TravellersPage() {
  const qc = useQueryClient()
  const toast = useToast()
  const query = useQuery({ queryKey: ['saved-travellers'], queryFn: () => get<SavedTraveller[]>('/customer/travellers') })
  const [editing, setEditing] = useState<SavedTraveller | 'new' | null>(null)
  const [deleting, setDeleting] = useState<SavedTraveller | null>(null)
  const remove = useMutation({
    mutationFn: (t: SavedTraveller) => send('delete', `/customer/travellers/${t.id}`),
    onSuccess: () => { setDeleting(null); qc.invalidateQueries({ queryKey: ['saved-travellers'] }); toast.success('Traveller removed') },
    onError: (e) => toast.error(toApiError(e).message),
  })

  if (query.isPending) return <Spinner />
  if (query.isError) return <Alert>{toApiError(query.error).message}</Alert>
  const list = query.data

  return (
    <Card title="Saved travellers" actions={list.length < 20 && <Button size="sm" icon={<Plus className="size-4" />} onClick={() => setEditing('new')}>Add traveller</Button>}>
      <p className="mb-4 text-sm text-slate-600">Save the people you often travel with. When you add travellers to a booking you can fill their details from here instead of typing them again. Passport numbers are encrypted and shown only partly.</p>
      {list.length === 0 ? <p className="text-sm text-slate-500">No saved travellers yet.</p> : (
        <ul className="divide-y divide-slate-100 text-sm">
          {list.map((t) => (
            <li key={t.id} className="flex flex-wrap items-center justify-between gap-2 py-3">
              <div>
                <p className="font-medium text-slate-900">{[t.title, t.first_name, t.last_name].filter(Boolean).join(' ')}{t.relationship && <span className="font-normal text-slate-500"> · {t.relationship}</span>}</p>
                <p className="text-slate-500">
                  {[t.date_of_birth && `born ${formatDate(t.date_of_birth)}`, t.nationality, t.passport_number && `passport ${t.passport_number}${t.passport_expiry ? `, expires ${formatDate(t.passport_expiry)}` : ''}`].filter(Boolean).join(' · ') || 'No other details'}
                </p>
              </div>
              <div className="flex gap-1">
                <Button size="sm" variant="ghost" icon={<Pencil className="size-4" />} onClick={() => setEditing(t)}>Edit</Button>
                <Button size="sm" variant="ghost" icon={<Trash2 className="size-4 text-red-600" />} onClick={() => setDeleting(t)}>Remove</Button>
              </div>
            </li>
          ))}
        </ul>
      )}
      {editing && <TravellerForm traveller={editing === 'new' ? null : editing} onClose={() => setEditing(null)}
        onSaved={() => { setEditing(null); qc.invalidateQueries({ queryKey: ['saved-travellers'] }); toast.success('Traveller saved') }} />}
      <ConfirmDialog open={!!deleting} title="Remove saved traveller?" message={deleting ? `${deleting.first_name} ${deleting.last_name} will be removed from your saved travellers. Bookings already made are not changed.` : ''}
        confirmLabel="Remove" loading={remove.isPending} onConfirm={() => deleting && remove.mutate(deleting)} onCancel={() => setDeleting(null)} />
    </Card>
  )
}

function TravellerForm({ traveller, onClose, onSaved }: { traveller: SavedTraveller | null; onClose: () => void; onSaved: () => void }) {
  const [formError, setFormError] = useState<string | null>(null)
  const { register, handleSubmit, setError, watch, formState: { errors, isSubmitting } } = useForm<Values>({
    resolver: zodResolver(schema),
    defaultValues: {
      title: traveller?.title ?? '', first_name: traveller?.first_name ?? '', last_name: traveller?.last_name ?? '', relationship: traveller?.relationship ?? '',
      date_of_birth: traveller?.date_of_birth ?? '', gender: traveller?.gender ?? '', nationality: traveller?.nationality ?? '',
      passport_number: '', passport_expiry: traveller?.passport_expiry ?? '', clear_passport: false,
    },
  })
  const clearing = watch('clear_passport')

  const onSubmit = handleSubmit(async (v) => {
    setFormError(null)
    const body: Record<string, unknown> = Object.fromEntries(Object.entries(v).map(([k, val]) => [k, val === '' ? null : val]))
    if (traveller) {
      if (!v.passport_number) delete body.passport_number // keeps the stored number
    } else {
      delete body.clear_passport
    }
    try {
      await send(traveller ? 'put' : 'post', traveller ? `/customer/travellers/${traveller.id}` : '/customer/travellers', body)
      onSaved()
    } catch (e) {
      setFormError(applyServerErrors(e, setError as never).message)
    }
  })

  return (
    <Modal open title={traveller ? 'Edit traveller' : 'Add traveller'} onClose={onClose}>
      <form onSubmit={onSubmit} noValidate className="space-y-4">
        {formError && <Alert>{formError}</Alert>}
        <div className="grid gap-3 sm:grid-cols-2">
          <Field label="Title">{(p) => <Select {...p} {...register('title')}><option value="">—</option>{TITLES.map((t) => <option key={t}>{t}</option>)}</Select>}</Field>
          <Field label="Relationship" hint="e.g. Spouse, Son" error={errors.relationship?.message}>{(p) => <Input {...p} {...register('relationship')} />}</Field>
          <Field label="First name" required error={errors.first_name?.message}>{(p) => <Input {...p} {...register('first_name')} />}</Field>
          <Field label="Last name" required error={errors.last_name?.message}>{(p) => <Input {...p} {...register('last_name')} />}</Field>
          <Field label="Date of birth" error={errors.date_of_birth?.message}>{(p) => <Input {...p} type="date" {...register('date_of_birth')} />}</Field>
          <Field label="Gender">{(p) => <Select {...p} {...register('gender')}><option value="">—</option><option value="female">Female</option><option value="male">Male</option><option value="other">Other</option><option value="unspecified">Prefer not to say</option></Select>}</Field>
          <Field label="Nationality" hint="2-letter code" error={errors.nationality?.message}>{(p) => <Input {...p} maxLength={2} {...register('nationality')} />}</Field>
          <Field label="Passport number" error={errors.passport_number?.message} hint={traveller?.has_passport ? 'Leave empty to keep the saved number' : undefined}>
            {(p) => <Input {...p} autoComplete="off" disabled={clearing} placeholder={traveller?.passport_number ?? ''} {...register('passport_number')} />}
          </Field>
          <Field label="Passport expiry" error={errors.passport_expiry?.message}>{(p) => <Input {...p} type="date" disabled={clearing} {...register('passport_expiry')} />}</Field>
        </div>
        {traveller?.has_passport && <Checkbox label="Remove the saved passport details" {...register('clear_passport')} />}
        <div className="flex justify-end gap-2">
          <Button variant="secondary" onClick={onClose}>Cancel</Button>
          <Button type="submit" loading={isSubmitting}>Save</Button>
        </div>
      </form>
    </Modal>
  )
}
