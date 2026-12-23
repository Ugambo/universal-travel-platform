import { useState } from 'react'
import { useForm } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { z } from '../../lib/zod'
import { Link, Navigate, useNavigate } from 'react-router'
import { Alert, Button, Checkbox, Field, Input } from '../../components/ui'
import { activeAgency, ensureCsrf, send } from '../../lib/api'
import { applyServerErrors, passwordRule } from '../../lib/forms'
import type { Session } from '../../lib/types'
import { AuthCard } from '../auth/AuthCard'
import { useAuthActions } from '../auth/session'
import { useSite } from '../site/SiteProvider'
import { browserTimezone, slugify, timezones } from './shared'

const schema = z.object({
  agency: z.object({
    name: z.string().trim().min(2, 'Required').max(150),
    slug: z.string().regex(/^[a-z0-9](?:[a-z0-9-]{1,61}[a-z0-9])$/, 'Lowercase letters, numbers and hyphens (3–63)'),
    country_code: z.string().regex(/^[A-Za-z]{2}$/, '2-letter country code, e.g. NG'),
    default_currency: z.string().regex(/^[A-Za-z]{3}$/, '3-letter currency, e.g. NGN'),
    timezone: z.string().refine((t) => timezones.includes(t) || t === 'UTC', 'Choose a valid timezone'),
    email: z.email('Enter a valid e-mail'),
    phone: z.string().max(50).optional(),
  }),
  owner: z.object({
    name: z.string().trim().min(1, 'Required').max(255),
    email: z.email('Enter a valid e-mail'),
    password: passwordRule,
    password_confirmation: z.string(),
  }).refine((v) => v.password === v.password_confirmation, { path: ['password_confirmation'], message: 'Passwords do not match' }),
  accept_terms: z.literal(true, { error: 'You must accept the terms' }),
})
type Values = z.infer<typeof schema>

export default function SignupPage() {
  const site = useSite()
  const navigate = useNavigate()
  const { setSession } = useAuthActions()
  const [formError, setFormError] = useState<string | null>(null)
  const [slugTouched, setSlugTouched] = useState(false)
  const { register, handleSubmit, setError, setValue, formState: { errors, isSubmitting } } = useForm<Values>({
    resolver: zodResolver(schema),
    defaultValues: { agency: { timezone: site.kind === 'platform' && site.platform.defaults ? site.platform.defaults.timezone : browserTimezone(), default_currency: site.kind === 'platform' ? site.platform.defaults?.currency : undefined } },
  })

  if (site.kind !== 'platform' || !site.platform.self_registration) return <Navigate to="/" replace />

  const onSubmit = handleSubmit(async (v) => {
    setFormError(null)
    try {
      await ensureCsrf(true)
      const res = await send<Session & { agency: { uuid: string } }>('post', '/agencies/register', {
        ...v, agency: { ...v.agency, country_code: v.agency.country_code.toUpperCase(), default_currency: v.agency.default_currency.toUpperCase(), phone: v.agency.phone || null },
      })
      await ensureCsrf(true)
      activeAgency.set(res.agency.uuid)
      setSession(res)
      navigate('/admin', { replace: true })
    } catch (e) {
      setFormError(applyServerErrors(e, setError).message)
    }
  })

  const nameField = register('agency.name')
  return (
    <div className="min-h-screen bg-slate-50 py-12">
      <AuthCard title="Register your travel agency" subtitle="Set up your agency workspace. Your public website goes live after the platform team verifies your agency."
        footer={<>Already registered? <Link to="/login" className="font-medium text-brand-ink">Sign in</Link></>}>
        <form onSubmit={onSubmit} noValidate className="space-y-6">
          {formError && <Alert>{formError}</Alert>}
          <fieldset className="space-y-4">
            <legend className="mb-2 text-sm font-semibold text-slate-900">Agency</legend>
            <Field label="Agency name" error={errors.agency?.name?.message} required>{(p) => <Input {...p} {...nameField} onChange={(e) => { nameField.onChange(e); if (!slugTouched) setValue('agency.slug', slugify(e.target.value)) }} />}</Field>
            <Field label="Website address" error={errors.agency?.slug?.message} hint="Used for your subdomain. You can add your own domain later." required>{(p) => <Input {...p} {...register('agency.slug', { onChange: () => setSlugTouched(true) })} />}</Field>
            <div className="grid gap-4 sm:grid-cols-2">
              <Field label="Country (ISO code)" error={errors.agency?.country_code?.message} required>{(p) => <Input {...p} maxLength={2} placeholder="NG" {...register('agency.country_code')} />}</Field>
              <Field label="Currency" error={errors.agency?.default_currency?.message} required>{(p) => <Input {...p} maxLength={3} placeholder="NGN" {...register('agency.default_currency')} />}</Field>
            </div>
            <Field label="Timezone" error={errors.agency?.timezone?.message} required>{(p) => <><Input {...p} list="signup-tz" {...register('agency.timezone')} /><datalist id="signup-tz">{timezones.map((t) => <option key={t} value={t} />)}</datalist></>}</Field>
            <div className="grid gap-4 sm:grid-cols-2">
              <Field label="Agency e-mail" error={errors.agency?.email?.message} required>{(p) => <Input {...p} type="email" {...register('agency.email')} />}</Field>
              <Field label="Phone" error={errors.agency?.phone?.message}>{(p) => <Input {...p} type="tel" {...register('agency.phone')} />}</Field>
            </div>
          </fieldset>
          <fieldset className="space-y-4">
            <legend className="mb-2 text-sm font-semibold text-slate-900">Your owner account</legend>
            <Field label="Full name" error={errors.owner?.name?.message} required>{(p) => <Input {...p} autoComplete="name" {...register('owner.name')} />}</Field>
            <Field label="E-mail" error={errors.owner?.email?.message} required>{(p) => <Input {...p} type="email" autoComplete="email" {...register('owner.email')} />}</Field>
            <Field label="Password" error={errors.owner?.password?.message} hint="At least 10 characters with letters and numbers." required>{(p) => <Input {...p} type="password" autoComplete="new-password" {...register('owner.password')} />}</Field>
            <Field label="Confirm password" error={errors.owner?.password_confirmation?.message} required>{(p) => <Input {...p} type="password" autoComplete="new-password" {...register('owner.password_confirmation')} />}</Field>
          </fieldset>
          <div>
            <Checkbox label="I accept the platform terms of service and privacy policy" {...register('accept_terms')} />
            {errors.accept_terms && <p className="mt-1 text-sm text-red-600">{errors.accept_terms.message}</p>}
          </div>
          <Button type="submit" className="w-full" loading={isSubmitting}>Create agency</Button>
        </form>
      </AuthCard>
    </div>
  )
}
