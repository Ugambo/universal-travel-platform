import { Link } from 'react-router'
import { useState } from 'react'
import { useForm } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { z } from '../../lib/zod'
import { useQueryClient } from '@tanstack/react-query'
import { Alert, Badge, Button, Card, Checkbox, Field, Input, PageHeader, Textarea, statusTone, useToast } from '../../components/ui'
import { send } from '../../lib/api'
import { applyServerErrors, nullifyEmpty } from '../../lib/forms'
import { toApiError } from '../../lib/api'
import { useSession } from '../auth/session'
import { agencyContextKey, useAdmin } from './context'
import { useSettingsActions } from './settingsApi'

const timezones = Intl.supportedValuesOf?.('timeZone') ?? ['UTC']
const profileSchema = z.object({
  name: z.string().trim().min(1, 'Required').max(150),
  legal_name: z.string().max(200).optional(),
  registration_number: z.string().max(100).optional(),
  country_code: z.string().regex(/^([A-Za-z]{2})?$/, '2-letter code').optional(),
  default_currency: z.string().regex(/^[A-Za-z]{3}$/, '3-letter currency code'),
  timezone: z.string().refine((t) => timezones.includes(t) || t === 'UTC', 'Choose a valid timezone'),
  email: z.union([z.literal(''), z.email('Invalid e-mail')]).optional(),
  phone: z.string().max(50).optional(),
  whatsapp: z.string().regex(/^(\+?[0-9 ]{6,20})?$/, 'Digits and spaces, optional leading +').optional(),
  address_line1: z.string().max(255).optional(),
  address_line2: z.string().max(255).optional(),
  city: z.string().max(120).optional(),
  state: z.string().max(120).optional(),
  postal_code: z.string().max(30).optional(),
})
type ProfileValues = z.infer<typeof profileSchema>

/** Agency-wide rule: every staff member must use two-step sign-in. */
function SecurityCard() {
  const { agency, can } = useAdmin()
  const { data: session } = useSession()
  const qc = useQueryClient()
  const toast = useToast()
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState<string | null>(null)
  // Shows the new value at once while it saves; falls back to the saved value on error.
  const [pending, setPending] = useState<boolean | null>(null)
  const required = pending ?? !!agency.require_two_factor
  const toggle = async (value: boolean) => {
    setBusy(true)
    setPending(value)
    setError(null)
    try {
      await send('put', '/agency/security', { require_two_factor: value })
      await qc.invalidateQueries({ queryKey: agencyContextKey() })
      await qc.invalidateQueries({ queryKey: ['session'] })
      toast.success(value ? 'Two-step sign-in is now required for all staff' : 'Two-step sign-in is now optional')
    } catch (e) {
      const err = toApiError(e)
      setError(err.fieldErrors.require_two_factor?.[0] ?? err.message)
    } finally {
      setPending(null)
      setBusy(false)
    }
  }
  return (
    <Card title="Sign-in security">
      <div className="space-y-3 text-sm text-slate-600">
        <p>Your own password and two-step sign-in are in <Link to="/admin/account" className="font-medium text-brand-ink hover:underline">My account</Link>.</p>
        {can('settings.manage') && (
          <>
            <Checkbox label="Require two-step sign-in for all staff" checked={required} disabled={busy} onChange={(e) => void toggle(e.target.checked)}
              description="Staff without it are asked to set it up (with an authenticator app) before they can use this console." />
            {!required && !session?.two_factor?.enabled && <p className="text-xs text-slate-500">Turn it on for your own account first.</p>}
            {error && <Alert>{error}</Alert>}
          </>
        )}
      </div>
    </Card>
  )
}

function ComplianceCard() {
  const { settings, can } = useAdmin()
  const { save } = useSettingsActions()
  const toast = useToast()
  const c = settings.compliance!
  const [state, setState] = useState({ business_description_approved: c.business_description_approved, travel_services_authorised: c.travel_services_authorised, licence_details: c.licence_details ?? '', notes: c.notes ?? '' })
  const [busy, setBusy] = useState(false)
  return (
    <Card title="Compliance & claims">
      <p className="mb-4 text-sm text-slate-500">Internal record of what your agency is authorised to claim publicly. Not shown on your website.</p>
      <fieldset disabled={!can('settings.manage')} className="space-y-4">
        <Checkbox label="Business description approved by the owner" checked={state.business_description_approved} onChange={(e) => setState({ ...state, business_description_approved: e.target.checked })} />
        <Checkbox label="Travel services are covered by our registration / licences" description="Tick only when you hold the required documentation." checked={state.travel_services_authorised} onChange={(e) => setState({ ...state, travel_services_authorised: e.target.checked })} />
        <Field label="Licence / accreditation details">{(p) => <Textarea {...p} rows={2} value={state.licence_details} onChange={(e) => setState({ ...state, licence_details: e.target.value })} />}</Field>
        <Field label="Notes">{(p) => <Textarea {...p} rows={3} value={state.notes} onChange={(e) => setState({ ...state, notes: e.target.value })} />}</Field>
        <Button loading={busy} onClick={async () => {
          setBusy(true)
          try { await save({ compliance: { ...state, licence_details: state.licence_details || null, notes: state.notes || null } }); toast.success('Compliance record saved') } catch { toast.error('Could not save') } finally { setBusy(false) }
        }}>Save</Button>
      </fieldset>
    </Card>
  )
}

export default function AgencySettingsPage() {
  const { agency, can, subscription, settings } = useAdmin()
  const qc = useQueryClient()
  const toast = useToast()
  const [error, setFormError] = useState<string | null>(null)
  const s = (v: string | null) => v ?? ''
  const { register, handleSubmit, setError, reset, formState: { errors, isSubmitting, isDirty } } = useForm<ProfileValues>({
    resolver: zodResolver(profileSchema),
    defaultValues: { name: agency.name, legal_name: s(agency.legal_name), registration_number: s(agency.registration_number), country_code: s(agency.country_code), default_currency: agency.default_currency, timezone: agency.timezone, email: s(agency.email), phone: s(agency.phone), whatsapp: s(agency.whatsapp), address_line1: s(agency.address_line1), address_line2: s(agency.address_line2), city: s(agency.city), state: s(agency.state), postal_code: s(agency.postal_code) },
  })
  const onSubmit = handleSubmit(async (v) => {
    setFormError(null)
    try {
      await send('put', '/agency/profile', nullifyEmpty({ ...v, default_currency: v.default_currency.toUpperCase(), country_code: v.country_code?.toUpperCase() }))
      await Promise.all([qc.invalidateQueries({ queryKey: ['agency-context'] }), qc.invalidateQueries({ queryKey: ['site'] })])
      reset(v)
      toast.success('Agency profile saved')
    } catch (e) { setFormError(applyServerErrors(e, setError).message) }
  })
  const editable = can('settings.manage')

  return (
    <>
      <PageHeader title="Agency settings" description="Your agency's identity, contact details and regional defaults." />
      <div className="grid gap-6 lg:grid-cols-3">
        <form onSubmit={onSubmit} noValidate className="lg:col-span-2">
          <Card title="Profile & contact" actions={editable && <Button type="submit" size="sm" loading={isSubmitting} disabled={!isDirty}>Save</Button>}>
            {error && <div className="mb-4"><Alert>{error}</Alert></div>}
            <fieldset disabled={!editable} className="grid gap-4 sm:grid-cols-2">
              <Field label="Agency name" error={errors.name?.message} required>{(p) => <Input {...p} {...register('name')} />}</Field>
              <Field label="Legal name" error={errors.legal_name?.message}>{(p) => <Input {...p} {...register('legal_name')} />}</Field>
              <Field label="Registration number" error={errors.registration_number?.message}>{(p) => <Input {...p} {...register('registration_number')} />}</Field>
              <Field label="Country (ISO)" error={errors.country_code?.message}>{(p) => <Input {...p} maxLength={2} {...register('country_code')} />}</Field>
              <Field label="Default currency" error={errors.default_currency?.message} required>{(p) => <Input {...p} maxLength={3} {...register('default_currency')} />}</Field>
              <Field label="Timezone" error={errors.timezone?.message} required>{(p) => <><Input {...p} list="tz-list" {...register('timezone')} /><datalist id="tz-list">{timezones.map((t) => <option key={t} value={t} />)}</datalist></>}</Field>
              <Field label="Public e-mail" error={errors.email?.message}>{(p) => <Input {...p} type="email" {...register('email')} />}</Field>
              <Field label="Phone" error={errors.phone?.message}>{(p) => <Input {...p} type="tel" {...register('phone')} />}</Field>
              <Field label="WhatsApp number" error={errors.whatsapp?.message} hint="International format, e.g. +234 803 000 0000">{(p) => <Input {...p} type="tel" {...register('whatsapp')} />}</Field>
              <Field label="Address line 1" error={errors.address_line1?.message}>{(p) => <Input {...p} {...register('address_line1')} />}</Field>
              <Field label="Address line 2" error={errors.address_line2?.message}>{(p) => <Input {...p} {...register('address_line2')} />}</Field>
              <Field label="City" error={errors.city?.message}>{(p) => <Input {...p} {...register('city')} />}</Field>
              <Field label="State / region" error={errors.state?.message}>{(p) => <Input {...p} {...register('state')} />}</Field>
              <Field label="Postal code" error={errors.postal_code?.message}>{(p) => <Input {...p} {...register('postal_code')} />}</Field>
            </fieldset>
          </Card>
        </form>
        <div className="space-y-6">
          <Card title="Subscription">
            <p className="text-lg font-semibold">{subscription.plan?.name ?? 'No active plan'}</p>
            <Badge tone={statusTone(subscription.status)}>{subscription.status}</Badge>
            <dl className="mt-4 space-y-1 text-sm text-slate-600">
              <div className="flex justify-between"><dt>Staff accounts</dt><dd>{subscription.plan?.max_staff ?? 'Unlimited'}</dd></div>
              <div className="flex justify-between"><dt>Custom domain</dt><dd>{subscription.plan?.custom_domain_allowed ? 'Included' : 'Not included'}</dd></div>
              {subscription.ends_at && <div className="flex justify-between"><dt>{subscription.status === 'trialing' ? 'Trial ends' : 'Current period ends'}</dt><dd>{new Date(subscription.ends_at).toLocaleDateString()}</dd></div>}
            </dl>
            {can('subscription.manage')
              ? <Link to="/admin/subscription" className="mt-3 inline-block text-sm font-medium text-brand-ink hover:underline">Manage subscription</Link>
              : <p className="mt-3 text-xs text-slate-500">The agency owner manages the subscription.</p>}
          </Card>
          <SecurityCard />
          {settings.compliance && <ComplianceCard />}
        </div>
      </div>
    </>
  )
}
