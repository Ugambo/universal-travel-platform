import { useState } from 'react'
import { useForm } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { z } from '../../lib/zod'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { Link } from 'react-router'
import { CheckCircle2, AlertTriangle } from 'lucide-react'
import { Alert, Button, Checkbox, Field, FullPageMessage, Input, Spinner } from '../../components/ui'
import { ensureCsrf, get, send, toApiError } from '../../lib/api'
import { applyServerErrors } from '../../lib/forms'
import { AuthCard } from '../auth/AuthCard'
import { browserTimezone, timezones } from './shared'

interface SetupStatus { installed: boolean; web_installer_enabled: boolean; checks: Array<{ key: string; label: string; ok: boolean; warning?: string | null }> }

const strongPassword = z.string().min(12, 'At least 12 characters').regex(/[a-z]/, 'Include a lowercase letter').regex(/[A-Z]/, 'Include an uppercase letter').regex(/[0-9]/, 'Include a number').regex(/[^A-Za-z0-9]/, 'Include a symbol')
const schema = z.object({
  setup_token: z.string().min(1, 'Required'),
  app_name: z.string().trim().min(1, 'Required').max(100),
  timezone: z.string().refine((t) => timezones.includes(t) || t === 'UTC', 'Choose a valid timezone'),
  admin_name: z.string().trim().min(1, 'Required').max(255),
  admin_email: z.email('Enter a valid e-mail'),
  admin_password: strongPassword,
  admin_password_confirmation: z.string(),
  allow_agency_self_registration: z.boolean(),
}).refine((v) => v.admin_password === v.admin_password_confirmation, { path: ['admin_password_confirmation'], message: 'Passwords do not match' })
type Values = z.infer<typeof schema>

export default function SetupPage() {
  const qc = useQueryClient()
  const status = useQuery({ queryKey: ['setup-status'], queryFn: () => get<SetupStatus>('/setup/status') })
  const [done, setDone] = useState<string | null>(null)
  const [formError, setFormError] = useState<string | null>(null)
  const { register, handleSubmit, setError, formState: { errors, isSubmitting } } = useForm<Values>({
    resolver: zodResolver(schema), defaultValues: { timezone: browserTimezone(), allow_agency_self_registration: true },
  })

  if (status.isPending) return <FullPageMessage><Spinner /></FullPageMessage>
  if (status.isError) return <FullPageMessage title="Setup unavailable">{toApiError(status.error).message}</FullPageMessage>
  if (done) return <FullPageMessage title="Installation complete">The platform administrator <strong>{done}</strong> has been created and the installer is now disabled. <Link to="/login" className="font-medium text-brand-ink underline">Sign in</Link></FullPageMessage>
  if (status.data.installed) return <FullPageMessage title="Already installed">This platform is already set up and the installer is disabled. <Link to="/login" className="font-medium text-brand-ink underline">Sign in</Link></FullPageMessage>

  const onSubmit = handleSubmit(async (v) => {
    setFormError(null)
    try {
      await ensureCsrf(true)
      const res = await send<{ admin_email: string }>('post', '/setup', v)
      setDone(res.admin_email)
      qc.invalidateQueries({ queryKey: ['site'] })
    } catch (e) { setFormError(applyServerErrors(e, setError).message) }
  })

  return (
    <div className="min-h-screen bg-slate-50 py-12">
      <AuthCard title="Platform setup" subtitle="Create the first platform administrator.">
        <ul className="mb-6 space-y-1.5 text-sm" aria-label="Environment checks">
          {status.data.checks.map((c) => (
            <li key={c.key} className="flex items-start gap-2">
              {c.ok ? <CheckCircle2 className="mt-0.5 size-4 text-emerald-600" aria-label="OK" /> : <AlertTriangle className="mt-0.5 size-4 text-amber-500" aria-label="Attention" />}
              <span>{c.label}{c.warning && <span className="block text-xs text-slate-500">{c.warning}</span>}</span>
            </li>
          ))}
        </ul>
        {!status.data.web_installer_enabled ? (
          <Alert tone="info" title="Web installer disabled">
            Run <code className="rounded bg-slate-100 px-1">php artisan platform:install</code> on the server, or set a <code className="rounded bg-slate-100 px-1">SETUP_TOKEN</code> of at least 32 random characters in the backend environment to enable this page.
          </Alert>
        ) : (
          <form onSubmit={onSubmit} noValidate className="space-y-4">
            {formError && <Alert>{formError}</Alert>}
            <Field label="Setup token" error={errors.setup_token?.message} hint="The SETUP_TOKEN value from the server environment." required>{(p) => <Input {...p} type="password" autoComplete="off" {...register('setup_token')} />}</Field>
            <Field label="Platform name" error={errors.app_name?.message} required>{(p) => <Input {...p} {...register('app_name')} />}</Field>
            <Field label="Timezone" error={errors.timezone?.message} required>{(p) => <><Input {...p} list="setup-tz" {...register('timezone')} /><datalist id="setup-tz">{timezones.map((t) => <option key={t} value={t} />)}</datalist></>}</Field>
            <Field label="Administrator name" error={errors.admin_name?.message} required>{(p) => <Input {...p} {...register('admin_name')} />}</Field>
            <Field label="Administrator e-mail" error={errors.admin_email?.message} required>{(p) => <Input {...p} type="email" {...register('admin_email')} />}</Field>
            <Field label="Password" error={errors.admin_password?.message} hint="12+ characters with upper and lower case letters, a number and a symbol." required>{(p) => <Input {...p} type="password" autoComplete="new-password" {...register('admin_password')} />}</Field>
            <Field label="Confirm password" error={errors.admin_password_confirmation?.message} required>{(p) => <Input {...p} type="password" autoComplete="new-password" {...register('admin_password_confirmation')} />}</Field>
            <Checkbox label="Allow travel agencies to register themselves" {...register('allow_agency_self_registration')} />
            <Button type="submit" className="w-full" loading={isSubmitting}>Install</Button>
          </form>
        )}
      </AuthCard>
    </div>
  )
}
