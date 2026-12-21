import { useState } from 'react'
import { useForm } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { z } from '../../lib/zod'
import { Link, useNavigate } from 'react-router'
import { Alert, Button, Checkbox, Field, Input } from '../../components/ui'
import { applyServerErrors, passwordRule } from '../../lib/forms'
import { ensureCsrf, send } from '../../lib/api'
import type { Session } from '../../lib/types'
import { useAgencySite } from '../site/SiteProvider'
import { AuthCard } from './AuthCard'
import { useAuthActions } from './session'

const schema = z.object({
  first_name: z.string().trim().min(1, 'Required').max(100),
  last_name: z.string().trim().min(1, 'Required').max(100),
  email: z.email('Enter a valid e-mail address'),
  phone: z.string().max(50).optional(),
  password: passwordRule,
  password_confirmation: z.string(),
  marketing_opt_in: z.boolean().optional(),
}).refine((v) => v.password === v.password_confirmation, { path: ['password_confirmation'], message: 'Passwords do not match' })
type Values = z.infer<typeof schema>

export default function RegisterPage() {
  const site = useAgencySite()
  const navigate = useNavigate()
  const { setSession } = useAuthActions()
  const [formError, setFormError] = useState<string | null>(null)
  const { register, handleSubmit, setError, formState: { errors, isSubmitting } } = useForm<Values>({ resolver: zodResolver(schema) })

  const onSubmit = handleSubmit(async (values) => {
    setFormError(null)
    try {
      await ensureCsrf(true)
      setSession(await send<Session>('post', '/auth/register', values))
      navigate('/account', { replace: true })
    } catch (e) {
      const err = applyServerErrors(e, setError)
      if (!Object.keys(err.fieldErrors).length) setFormError(err.message)
    }
  })

  return (
    <AuthCard title="Create your account" subtitle={`Book and manage your trips with ${site.agency.name}`}
      footer={<>Already registered? <Link className="font-medium text-brand hover:underline" to="/login">Sign in</Link></>}>
      <form onSubmit={onSubmit} className="space-y-4" noValidate>
        {formError && <Alert>{formError}</Alert>}
        <div className="grid grid-cols-2 gap-3">
          <Field label="First name" error={errors.first_name?.message} required>{(p) => <Input {...p} autoComplete="given-name" {...register('first_name')} />}</Field>
          <Field label="Last name" error={errors.last_name?.message} required>{(p) => <Input {...p} autoComplete="family-name" {...register('last_name')} />}</Field>
        </div>
        <Field label="E-mail" error={errors.email?.message} required>{(p) => <Input {...p} type="email" autoComplete="email" {...register('email')} />}</Field>
        <Field label="Phone" error={errors.phone?.message}>{(p) => <Input {...p} type="tel" autoComplete="tel" {...register('phone')} />}</Field>
        <Field label="Password" error={errors.password?.message} hint="At least 10 characters with letters and numbers" required>{(p) => <Input {...p} type="password" autoComplete="new-password" {...register('password')} />}</Field>
        <Field label="Confirm password" error={errors.password_confirmation?.message} required>{(p) => <Input {...p} type="password" autoComplete="new-password" {...register('password_confirmation')} />}</Field>
        <Checkbox label="Send me travel offers and news" {...register('marketing_opt_in')} />
        <Button type="submit" loading={isSubmitting} className="w-full">Create account</Button>
      </form>
    </AuthCard>
  )
}
