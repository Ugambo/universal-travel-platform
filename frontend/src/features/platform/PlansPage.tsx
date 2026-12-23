import { useState } from 'react'
import { useMutation, useQueryClient } from '@tanstack/react-query'
import { Plus } from 'lucide-react'
import { Alert, Badge, Button, Card, Checkbox, Field, Input, Modal, PageHeader, Spinner, Textarea, useToast } from '../../components/ui'
import { send, toApiError } from '../../lib/api'
import type { Plan, PlanFeature } from '../../lib/types'
import { can, useSession } from '../auth/session'
import { formatMoney, useAdminPlans, type CatalogService } from './shared'

type Draft = Omit<Plan, 'id'> & { id?: number }
const blank: Draft = { key: '', name: '', description: '', price_monthly: '0', price_annual: '0', currency: '', trial_days: 0, max_staff: null, max_bookings_per_month: null, storage_mb: null, custom_domain_allowed: false, services: null, features: {}, is_public: true, is_active: true }

function PlanEditor({ plan, catalogue, features, onDone }: { plan: Draft; catalogue: CatalogService[]; features: PlanFeature[]; onDone: () => void }) {
  const qc = useQueryClient()
  const toast = useToast()
  const [d, setD] = useState<Draft>(plan)
  const [errors, setErrors] = useState<Record<string, string[]>>({})
  const [formError, setFormError] = useState<string | null>(null)
  const num = (v: string) => (v === '' ? null : Number(v))
  const save = useMutation({
    mutationFn: () => {
      const { id, ...body } = d
      return send(id ? 'put' : 'post', id ? `/admin/plans/${id}` : '/admin/plans', { ...body, currency: body.currency.trim() ? body.currency.trim().toUpperCase() : undefined, description: body.description || null })
    },
    onSuccess: () => { toast.success('Plan saved'); qc.invalidateQueries({ queryKey: ['plans'] }); onDone() },
    onError: (e) => { const err = toApiError(e); setErrors(err.fieldErrors); setFormError(err.message) },
  })
  const err = (k: string) => errors[k]?.[0]
  return (
    <form onSubmit={(e) => { e.preventDefault(); save.mutate() }} className="space-y-4" noValidate>
      {formError && <Alert>{formError}</Alert>}
      <div className="grid gap-4 sm:grid-cols-2">
        <Field label="Key" error={err('key')} hint="Lowercase identifier; cannot be reused." required>{(p) => <Input {...p} value={d.key} disabled={!!d.id} onChange={(e) => setD({ ...d, key: e.target.value })} />}</Field>
        <Field label="Name" error={err('name')} required>{(p) => <Input {...p} value={d.name} onChange={(e) => setD({ ...d, name: e.target.value })} />}</Field>
      </div>
      <Field label="Description" error={err('description')}>{(p) => <Textarea {...p} rows={2} value={d.description ?? ''} onChange={(e) => setD({ ...d, description: e.target.value })} />}</Field>
      <div className="grid gap-4 sm:grid-cols-4">
        <Field label="Currency" error={err('currency')} hint={d.id ? undefined : 'Leave empty for the platform currency.'}>{(p) => <Input {...p} maxLength={3} placeholder="NGN" value={d.currency} onChange={(e) => setD({ ...d, currency: e.target.value })} />}</Field>
        <Field label="Monthly price" error={err('price_monthly')}>{(p) => <Input {...p} type="number" min={0} step="0.01" value={d.price_monthly} onChange={(e) => setD({ ...d, price_monthly: e.target.value })} />}</Field>
        <Field label="Annual price" error={err('price_annual')}>{(p) => <Input {...p} type="number" min={0} step="0.01" value={d.price_annual} onChange={(e) => setD({ ...d, price_annual: e.target.value })} />}</Field>
        <Field label="Trial days" error={err('trial_days')}>{(p) => <Input {...p} type="number" min={0} max={365} value={d.trial_days} onChange={(e) => setD({ ...d, trial_days: Number(e.target.value) })} />}</Field>
      </div>
      <div className="grid gap-4 sm:grid-cols-3">
        <Field label="Max staff" error={err('max_staff')} hint="Blank = unlimited">{(p) => <Input {...p} type="number" min={1} value={d.max_staff ?? ''} onChange={(e) => setD({ ...d, max_staff: num(e.target.value) })} />}</Field>
        <Field label="Bookings / month" error={err('max_bookings_per_month')} hint="Blank = unlimited">{(p) => <Input {...p} type="number" min={1} value={d.max_bookings_per_month ?? ''} onChange={(e) => setD({ ...d, max_bookings_per_month: num(e.target.value) })} />}</Field>
        <Field label="Storage (MB)" error={err('storage_mb')} hint="Blank = unlimited">{(p) => <Input {...p} type="number" min={1} value={d.storage_mb ?? ''} onChange={(e) => setD({ ...d, storage_mb: num(e.target.value) })} />}</Field>
      </div>
      <div className="flex flex-wrap gap-6">
        <Checkbox label="Custom domains" checked={d.custom_domain_allowed} onChange={(e) => setD({ ...d, custom_domain_allowed: e.target.checked })} />
        <Checkbox label="Shown on pricing page" checked={d.is_public} onChange={(e) => setD({ ...d, is_public: e.target.checked })} />
        <Checkbox label="Active" checked={d.is_active} onChange={(e) => setD({ ...d, is_active: e.target.checked })} />
      </div>
      <fieldset className="rounded-lg border border-slate-200 p-4">
        <legend className="px-1 text-sm font-semibold">Features</legend>
        <div className="space-y-3">
          {features.map((f) => <Checkbox key={f.key} label={f.name} description={f.description} checked={Boolean(d.features[f.key])} onChange={(e) => setD({ ...d, features: { ...d.features, [f.key]: e.target.checked } })} />)}
        </div>
        {err('features') && <p className="mt-1 text-sm text-red-600">{err('features')}</p>}
      </fieldset>
      <fieldset className="rounded-lg border border-slate-200 p-4">
        <legend className="px-1 text-sm font-semibold">Services</legend>
        <Checkbox label="All services" checked={d.services === null} onChange={(e) => setD({ ...d, services: e.target.checked ? null : [] })} />
        {d.services !== null && (
          <div className="mt-3 grid gap-2 sm:grid-cols-2">
            {catalogue.map((s) => <Checkbox key={s.key} label={s.name} checked={d.services!.includes(s.key)} onChange={(e) => setD({ ...d, services: e.target.checked ? [...d.services!, s.key] : d.services!.filter((k) => k !== s.key) })} />)}
          </div>
        )}
        {err('services') && <p className="mt-1 text-sm text-red-600">{err('services')}</p>}
      </fieldset>
      <div className="flex justify-end gap-2"><Button variant="secondary" onClick={onDone}>Cancel</Button><Button type="submit" loading={save.isPending}>Save plan</Button></div>
    </form>
  )
}

export default function PlansPage() {
  const { data: session } = useSession()
  const q = useAdminPlans()
  const [editing, setEditing] = useState<Draft | null>(null)
  const manage = can(session, 'platform.plans.manage')
  return (
    <>
      <PageHeader title="Subscription plans" description="Limits defined here are enforced by the server for every agency on the plan."
        actions={manage && <Button icon={<Plus className="size-4" />} onClick={() => setEditing(blank)}>New plan</Button>} />
      {q.isPending ? <Spinner /> : q.isError ? <Alert>{toApiError(q.error).message}</Alert> : (
        <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
          {q.data.data.map((p) => (
            <Card key={p.id} title={<span className="flex items-center gap-2">{p.name}{!p.is_active && <Badge tone="red">Inactive</Badge>}{!p.is_public && <Badge>Hidden</Badge>}</span>}
              actions={manage && <Button size="sm" variant="ghost" onClick={() => setEditing({ ...p })}>Edit</Button>}>
              <p className="text-sm text-slate-500">{p.description}</p>
              <p className="mt-3 text-2xl font-semibold">{formatMoney(p.price_monthly, p.currency)}<span className="text-sm font-normal text-slate-500"> / month</span></p>
              <ul className="mt-3 space-y-1 text-sm text-slate-600">
                <li>Staff: {p.max_staff ?? 'unlimited'}</li>
                <li>Trial: {p.trial_days ? `${p.trial_days} days` : 'none'}</li>
                <li>Custom domain: {p.custom_domain_allowed ? 'yes' : 'no'}</li>
                <li>Services: {p.services ? p.services.length : 'all'}</li>
                <li>Storage: {p.storage_mb ? `${p.storage_mb} MB` : 'unlimited'}</li>
                {q.data.meta.features.map((f) => <li key={f.key}>{f.name}: {p.features[f.key] ? 'yes' : 'no'}</li>)}
              </ul>
            </Card>
          ))}
        </div>
      )}
      <Modal open={editing !== null} onClose={() => setEditing(null)} title={editing?.id ? 'Edit plan' : 'New plan'} size="lg">
        {editing && <PlanEditor plan={editing} catalogue={q.data?.meta.services ?? []} features={q.data?.meta.features ?? []} onDone={() => setEditing(null)} />}
      </Modal>
    </>
  )
}
