import { useState } from 'react'
import { useForm } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { z } from '../../lib/zod'
import { Link, useSearchParams } from 'react-router'
import { Alert, Button, Field, Input } from '../../components/ui'
import { api, ensureCsrf } from '../../lib/api'
import { applyServerErrors } from '../../lib/forms'
import { AuthCard } from './AuthCard'
import { useT } from '../../i18n'

const schema = z.object({ email: z.email('Enter a valid e-mail address') })

export default function ForgotPasswordPage() {
  const [params] = useSearchParams()
  const t = useT()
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
    <AuthCard title={t('Reset your password')} subtitle={t("We'll e-mail you a secure link.")} footer={<Link className="font-medium text-brand-ink hover:underline" to={`/login?portal=${portal}`}>{t('Back to sign in')}</Link>}>
      {message ? <Alert tone="success">{message}</Alert> : (
        <form onSubmit={onSubmit} className="space-y-4" noValidate>
          {error && <Alert>{error}</Alert>}
          <Field label={t('E-mail')} error={errors.email?.message ? t(errors.email.message) : undefined} required>{(p) => <Input {...p} type="email" autoComplete="email" {...register('email')} />}</Field>
          <Button type="submit" loading={isSubmitting} className="w-full">{t('Send reset link')}</Button>
        </form>
      )}
    </AuthCard>
  )
}
