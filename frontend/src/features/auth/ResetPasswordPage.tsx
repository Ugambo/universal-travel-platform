import { useState } from 'react'
import { useForm } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { z } from '../../lib/zod'
import { Link, useSearchParams } from 'react-router'
import { Alert, Button, Field, Input } from '../../components/ui'
import { api, ensureCsrf } from '../../lib/api'
import { applyServerErrors } from '../../lib/forms'
import { AuthCard } from './AuthCard'
import { passwordRule } from '../../lib/forms'

const schema = z.object({ password: passwordRule, password_confirmation: z.string() })
  .refine((v) => v.password === v.password_confirmation, { path: ['password_confirmation'], message: 'Passwords do not match' })
type Values = z.infer<typeof schema>

export default function ResetPasswordPage({ mode }: { mode: 'reset' | 'set' }) {
  const [params] = useSearchParams()
  const uid = params.get('uid')
  const token = params.get('token')
  const [done, setDone] = useState(false)
  const [error, setFormError] = useState<string | null>(null)
  const { register, handleSubmit, setError, formState: { errors, isSubmitting } } = useForm<Values>({ resolver: zodResolver(schema) })

  const onSubmit = handleSubmit(async (values) => {
    setFormError(null)
    try {
      await ensureCsrf()
      await api.post('/auth/reset-password', { ...values, uid: Number(uid), token })
      setDone(true)
    } catch (e) {
      const err = applyServerErrors(e, setError)
      setFormError(err.fieldErrors.token?.[0] ?? err.message)
    }
  })

  const title = mode === 'set' ? 'Set your password' : 'Choose a new password'
  if (!uid || !token) return <AuthCard title={title}><Alert>This link is incomplete. Request a new one from the “Forgot password” page.</Alert></AuthCard>

  return (
    <AuthCard title={title}>
      {done ? (
        <Alert tone="success" title="Password saved">You can now <Link className="font-semibold underline" to="/login">sign in</Link>.</Alert>
      ) : (
        <form onSubmit={onSubmit} className="space-y-4" noValidate>
          {error && <Alert>{error}</Alert>}
          <Field label="New password" error={errors.password?.message} hint="At least 10 characters with letters and numbers" required>{(p) => <Input {...p} type="password" autoComplete="new-password" {...register('password')} />}</Field>
          <Field label="Confirm password" error={errors.password_confirmation?.message} required>{(p) => <Input {...p} type="password" autoComplete="new-password" {...register('password_confirmation')} />}</Field>
          <Button type="submit" loading={isSubmitting} className="w-full">Save password</Button>
        </form>
      )}
    </AuthCard>
  )
}
