import { useState } from 'react'
import { Lock } from 'lucide-react'
import { Badge, Card, Input, PageHeader, Select, useToast } from '../../components/ui'
import { send, toApiError } from '../../lib/api'
import type { ServiceItem } from '../../lib/types'
import { ServiceIcon } from '../public/serviceIcons'
import { useAdmin } from './context'
import { useSettingsActions } from './settingsApi'

function ServiceRow({ service, editable }: { service: ServiceItem; editable: boolean }) {
  const { refresh } = useSettingsActions()
  const toast = useToast()
  const [busy, setBusy] = useState(false)
  const [name, setName] = useState(service.name === service.default_name ? '' : service.name)
  const update = async (data: Record<string, unknown>) => {
    setBusy(true)
    try { await send('put', `/agency/services/${service.key}`, data); await refresh(); toast.success('Service updated') } catch (e) { toast.error(toApiError(e).message) } finally { setBusy(false) }
  }
  const locked = !service.allowed_by_plan
  return (
    <li className="flex flex-col gap-4 py-4 sm:flex-row sm:items-center">
      <span className="inline-flex w-fit rounded-xl bg-brand-soft p-3 text-brand-ink"><ServiceIcon k={service.key} className="size-5" /></span>
      <div className="flex-1">
        <p className="font-medium text-slate-900">{service.default_name} {locked && <Badge tone="gray"><Lock className="mr-1 size-3" />Not in your plan</Badge>}</p>
        <p className="text-sm text-slate-500">{service.description}</p>
        {editable && service.enabled && (
          <Input aria-label={`Display name for ${service.default_name}`} className="mt-2 max-w-xs" placeholder="Custom display name (optional)" value={name}
            onChange={(e) => setName(e.target.value)} onBlur={() => name !== (service.name === service.default_name ? '' : service.name) && update({ display_name: name || null })} />
        )}
      </div>
      {editable && service.instant_capable && service.enabled && (
        <Select aria-label={`Booking mode for ${service.default_name}`} className="w-56" value={service.booking_mode} disabled={busy} onChange={(e) => update({ booking_mode: e.target.value })}>
          <option value="enquiry">Enquiry based</option>
          <option value="instant" disabled>Instant booking (connect a provider first)</option>
        </Select>
      )}
      <label className="inline-flex cursor-pointer items-center gap-2 text-sm">
        <input type="checkbox" role="switch" className="peer sr-only" checked={service.enabled} disabled={!editable || busy || (locked && !service.enabled)} onChange={(e) => update({ enabled: e.target.checked })} />
        <span className="relative h-6 w-11 rounded-full bg-slate-300 transition peer-checked:bg-brand peer-disabled:opacity-50 after:absolute after:left-0.5 after:top-0.5 after:size-5 after:rounded-full after:bg-surface after:transition peer-checked:after:translate-x-5" aria-hidden />
        <span className="w-16">{service.enabled ? 'Enabled' : 'Disabled'}</span>
      </label>
    </li>
  )
}

export default function ServicesSettingsPage() {
  const { services, can } = useAdmin()
  return (
    <>
      <PageHeader title="Services" description="Choose which travel services appear on your website. Instant booking requires a connected inventory provider and payment gateway; until then requests are handled as enquiries." />
      <Card>
        <ul className="divide-y divide-slate-100">{services.map((s) => <ServiceRow key={s.key} service={s} editable={can('settings.manage')} />)}</ul>
      </Card>
    </>
  )
}
