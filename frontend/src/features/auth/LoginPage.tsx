import { useState } from 'react'
import { useForm } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { z } from '../../lib/zod'
import { Link, useNavigate, useSearchParams } from 'react-router'
import { Alert, Button, Checkbox, Field, Input, cx } from '../../components/ui'
import { applyServerErrors } from '../../lib/forms'
import { activeAgency } from '../../lib/api'
import { useSite } from '../site/SiteProvider'
import { AuthCard } from './AuthCard'
import { useAuthActions } from './session'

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
  const [portal, setPortal] = useState<'customer' | 'staff'>(isAgencySite && params.get('portal') !== 'staff' ? 'customer' : 'staff')
  const [formError, setFormError] = useState<string | null>(null)
  const { login } = useAuthActions()
  const navigate = useNavigate()
  const { register, handleSubmit, setError, formState: { errors, isSubmitting } } = useForm<Values>({ resolver: zodResolver(schema) })

  const onSubmit = handleSubmit(async (values) => {
    setFormError(null)
    try {
      const session = await login({ ...values, portal })
      const next = safeNext(params.get('next'))
      if (session.user.type === 'platform') return navigate(next ?? '/platform', { replace: true })
      if (session.user.type === 'customer') return navigate(next ?? '/account', { replace: true })
      if (site.kind === 'platform' && session.memberships[0] && !session.memberships.some((m) => m.agency.uuid === activeAgency.get())) {
        activeAgency.set(session.memberships[0].agency.uuid)
      }
      navigate(next ?? '/admin', { replace: true })
    } catch (e) {
      const err = applyServerErrors(e, setError)
      if (!Object.keys(err.fieldErrors).length) setFormError(err.message)
    }
  })

  return (
    <AuthCard
      title="Sign in"
      subtitle={isAgencySite ? `Welcome back to ${site.agency.name}` : 'Platform and agency staff sign-in'}
      footer={portal === 'customer' ? <>New here? <Link className="font-medium text-brand hover:underline" to="/register">Create an account</Link></> : site.kind === 'platform' ? <>Running a travel agency? <Link className="font-medium text-brand hover:underline" to="/signup">Register your agency</Link></> : null}
    >
      {isAgencySite && (
        <div role="tablist" aria-label="Account type" className="mb-6 grid grid-cols-2 rounded-lg bg-slate-100 p-1 text-sm">
          {(['customer', 'staff'] as const).map((p) => (
            <button key={p} role="tab" type="button" aria-selected={portal === p} onClick={() => setPortal(p)}
              className={cx('rounded-md py-1.5 font-medium', portal === p ? 'bg-white text-slate-900 shadow-sm' : 'text-slate-600 hover:text-slate-900')}>
              {p === 'customer' ? 'Customer' : 'Agency staff'}
            </button>
          ))}
        </div>
      )}
      <form onSubmit={onSubmit} className="space-y-4" noValidate>
        {formError && <Alert>{formError}</Alert>}
        <Field label="E-mail" error={errors.email?.message} required>
          {(p) => <Input {...p} type="email" autoComplete="email" {...register('email')} />}
        </Field>
        <Field label="Password" error={errors.password?.message} required>
          {(p) => <Input {...p} type="password" autoComplete="current-password" {...register('password')} />}
        </Field>
        <div className="flex items-center justify-between">
          <Checkbox label="Remember me" {...register('remember')} />
          <Link to={`/forgot-password?portal=${portal}`} className="text-sm font-medium text-brand hover:underline">Forgot password?</Link>
        </div>
        <Button type="submit" loading={isSubmitting} className="w-full">Sign in</Button>
      </form>
    </AuthCard>
  )
}
