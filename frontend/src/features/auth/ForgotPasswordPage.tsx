import { useState } from 'react'
import { useForm } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { z } from '../../lib/zod'
import { Link, useSearchParams } from 'react-router'
import { Alert, Button, Field, Input } from '../../components/ui'
import { api, ensureCsrf } from '../../lib/api'
import { applyServerErrors } from '../../lib/forms'
import { AuthCard } from './AuthCard'

const schema = z.object({ email: z.email('Enter a valid e-mail address') })

export default function ForgotPasswordPage() {
  const [params] = useSearchParams()
  const portal = params.get('portal') === 'customer' ? 'customer' : 'staff'
  const [message, setMessage] = useState<string | null>(null)
  const [error, setFormError] = useState<string | null>(null)
  const { register, handleSubmit, setError, formState: { errors, isSubmitting } } = useForm<{ email: string }>({ resolver: zodResolver(schema) })

  const onSubmit = handleSubmit(async (values) => {
    setFormError(null)
    try {
      await ensureCsrf()
      const res = await api.post<{ message: string }>('/auth/forgot-password', { ...values, portal })
      setMessage(res.data.message)
    } catch (e) {
      setFormError(applyServerErrors(e, setError).message)
    }
  })

  return (
    <AuthCard title="Reset your password" subtitle="We'll e-mail you a secure link." footer={<Link className="font-medium text-brand hover:underline" to={`/login?portal=${portal}`}>Back to sign in</Link>}>
      {message ? <Alert tone="success">{message}</Alert> : (
        <form onSubmit={onSubmit} className="space-y-4" noValidate>
          {error && <Alert>{error}</Alert>}
          <Field label="E-mail" error={errors.email?.message} required>{(p) => <Input {...p} type="email" autoComplete="email" {...register('email')} />}</Field>
          <Button type="submit" loading={isSubmitting} className="w-full">Send reset link</Button>
        </form>
      )}
    </AuthCard>
  )
}
