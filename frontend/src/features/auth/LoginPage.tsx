import { useState, type FormEvent } from 'react'
import { useForm } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { z } from '../../lib/zod'
import { Link, useNavigate, useSearchParams } from 'react-router'
import { Alert, Button, Checkbox, Field, Input, cx } from '../../components/ui'
import { applyServerErrors } from '../../lib/forms'
import { activeAgency, toApiError } from '../../lib/api'
import type { Session } from '../../lib/types'
import { useSite } from '../site/SiteProvider'
import { AuthCard } from './AuthCard'
import { needsTwoFactor, useAuthActions } from './session'
import { useT } from '../../i18n'

const schema = z.object({
  email: z.email('Enter a valid e-mail address'),
  password: z.string().min(1, 'Enter your password'),
  remember: z.boolean().optional(),
})
type Values = z.infer<typeof schema>

/** Only same-site relative paths are accepted as redirect targets. */
function safeNext(next: string | null): string | null {
  return next && next.startsWith('/') && !next.startsWith('//') ? next : null
}

export default function LoginPage() {
  const site = useSite()
  const [params] = useSearchParams()
  const isAgencySite = site.kind === 'agency'
  const t = useT()
  const e = (m?: string) => (m ? t(m) : undefined)
  const [portal, setPortal] = useState<'customer' | 'staff'>(isAgencySite && params.get('portal') !== 'staff' ? 'customer' : 'staff')
  const [formError, setFormError] = useState<string | null>(null)
  const [codeStep, setCodeStep] = useState(false)
  const { login } = useAuthActions()
  const navigate = useNavigate()
  const { register, handleSubmit, setError, formState: { errors, isSubmitting } } = useForm<Values>({ resolver: zodResolver(schema) })

  const enter = (session: Session) => {
    const next = safeNext(params.get('next'))
    if (session.user.type === 'platform') return navigate(next ?? '/platform', { replace: true })
    if (session.user.type === 'customer') return navigate(next ?? '/account', { replace: true })
    if (site.kind === 'platform' && session.memberships[0] && !session.memberships.some((m) => m.agency.uuid === activeAgency.get())) {
      activeAgency.set(session.memberships[0].agency.uuid)
    }
    navigate(next ?? '/admin', { replace: true })
  }

  const onSubmit = handleSubmit(async (values) => {
    setFormError(null)
    try {
      const result = await login({ ...values, portal })
      if (needsTwoFactor(result)) return setCodeStep(true)
      enter(result)
    } catch (e) {
      const err = applyServerErrors(e, setError)
      if (!Object.keys(err.fieldErrors).length) setFormError(err.message)
    }
  })

  if (codeStep) {
    return (
      <AuthCard title="Two-step sign-in" subtitle="Enter the 6-digit code from your authenticator app">
        <TwoFactorStep onDone={enter} onRestart={(message) => { setCodeStep(false); setFormError(message) }} />
      </AuthCard>
    )
  }

  return (
    <AuthCard
      title={t('Sign in')}
      subtitle={isAgencySite ? t('Welcome back to {agency}', { agency: site.agency.name }) : 'Platform and agency staff sign-in'}
      footer={portal === 'customer' ? <>{t('New here?')} <Link className="font-medium text-brand-ink hover:underline" to="/register">{t('Create an account')}</Link></> : site.kind === 'platform' ? <>Running a travel agency? <Link className="font-medium text-brand-ink hover:underline" to="/signup">Register your agency</Link></> : null}
    >
      {isAgencySite && (
        <div role="tablist" aria-label={t('Account type')} className="mb-6 grid grid-cols-2 rounded-lg bg-slate-100 p-1 text-sm">
          {(['customer', 'staff'] as const).map((p) => (
            <button key={p} role="tab" type="button" aria-selected={portal === p} onClick={() => setPortal(p)}
              className={cx('rounded-md py-1.5 font-medium', portal === p ? 'bg-surface text-slate-900 shadow-sm' : 'text-slate-600 hover:text-slate-900')}>
              {t(p === 'customer' ? 'Customer' : 'Agency staff')}
            </button>
          ))}
        </div>
      )}
      <form onSubmit={onSubmit} className="space-y-4" noValidate>
        {formError && <Alert>{formError}</Alert>}
        <Field label={t('E-mail')} error={e(errors.email?.message)} required>
          {(p) => <Input {...p} type="email" autoComplete="email" {...register('email')} />}
        </Field>
        <Field label={t('Password')} error={e(errors.password?.message)} required>
          {(p) => <Input {...p} type="password" autoComplete="current-password" {...register('password')} />}
        </Field>
        <div className="flex items-center justify-between">
          <Checkbox label={t('Remember me')} {...register('remember')} />
          <Link to={`/forgot-password?portal=${portal}`} className="text-sm font-medium text-brand-ink hover:underline">{t('Forgot password?')}</Link>
        </div>
        <Button type="submit" loading={isSubmitting} className="w-full">{t('Sign in')}</Button>
      </form>
    </AuthCard>
  )
}

/** Second step of sign-in: a code from the authenticator app, or a recovery code. */
export function TwoFactorStep({ onDone, onRestart }: { onDone: (session: Session) => void; onRestart: (message: string | null) => void }) {
  const { completeTwoFactor } = useAuthActions()
  const [recovery, setRecovery] = useState(false)
  const [value, setValue] = useState('')
  const [error, setError] = useState<string | null>(null)
  const [busy, setBusy] = useState(false)

  const submit = async (e: FormEvent) => {
    e.preventDefault()
    const entered = value.trim()
    if (!entered) return setError(recovery ? 'Enter one of your recovery codes' : 'Enter the code from your app')
    setBusy(true)
    setError(null)
    try {
      onDone(await completeTwoFactor(recovery ? { recovery_code: entered } : { code: entered.replace(/\s+/g, '') }))
    } catch (err) {
      const apiError = toApiError(err)
      if (apiError.code === 'two_factor_expired') return onRestart(apiError.message)
      setError(Object.values(apiError.fieldErrors)[0]?.[0] ?? apiError.message)
      setValue('')
    } finally {
      setBusy(false)
    }
  }

  return (
    <form onSubmit={submit} className="space-y-4" noValidate>
      <Field label={recovery ? 'Recovery code' : 'Authentication code'} error={error ?? undefined} required
        hint={recovery ? 'Each recovery code works once. Format: xxxxx-xxxxx.' : 'The code changes every 30 seconds.'}>
        {(p) => recovery
          ? <Input {...p} key="recovery" autoComplete="off" autoCapitalize="none" spellCheck={false} value={value} onChange={(e) => setValue(e.target.value)} autoFocus />
          : <Input {...p} key="code" inputMode="numeric" autoComplete="one-time-code" pattern="[0-9 ]*" maxLength={7} value={value} onChange={(e) => setValue(e.target.value)} className="tracking-widest" autoFocus />}
      </Field>
      <Button type="submit" loading={busy} className="w-full">Verify and sign in</Button>
      <div className="flex items-center justify-between text-sm">
        <button type="button" className="font-medium text-brand-ink hover:underline" onClick={() => { setRecovery(!recovery); setValue(''); setError(null) }}>
          {recovery ? 'Use the code from my app' : 'Lost your phone? Use a recovery code'}
        </button>
        <button type="button" className="text-slate-600 hover:text-slate-900 hover:underline" onClick={() => onRestart(null)}>Start again</button>
      </div>
    </form>
  )
}
