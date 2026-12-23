import { useForm } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { z } from '../../lib/zod'
import { Button, Card, Field, Input, useToast } from '../../components/ui'
import { send } from '../../lib/api'
import { applyServerErrors } from '../../lib/forms'
import { passwordRule } from '../../lib/forms'
import { useT } from '../../i18n/core'

const schema = z.object({ current_password: z.string().min(1, 'Required'), password: passwordRule, password_confirmation: z.string() })
  .refine((v) => v.password === v.password_confirmation, { path: ['password_confirmation'], message: 'Passwords do not match' })
type Values = z.infer<typeof schema>

export function ChangePasswordForm() {
  const t = useT()
  const toast = useToast()
  const { register, handleSubmit, setError, reset, formState: { errors, isSubmitting } } = useForm<Values>({ resolver: zodResolver(schema) })
  const onSubmit = handleSubmit(async (v) => {
    try {
      await send('put', '/auth/password', v)
      reset({ current_password: '', password: '', password_confirmation: '' })
      toast.success(t('Password updated'))
    } catch (e) {
      applyServerErrors(e, setError)
    }
  })
  return (
    <Card title={t('Change password')}>
      <form onSubmit={onSubmit} noValidate className="max-w-md space-y-4">
        <Field label={t('Current password')} error={errors.current_password?.message} required>{(p) => <Input {...p} type="password" autoComplete="current-password" {...register('current_password')} />}</Field>
        <Field label={t('New password')} error={errors.password?.message} required>{(p) => <Input {...p} type="password" autoComplete="new-password" {...register('password')} />}</Field>
        <Field label={t('Confirm new password')} error={errors.password_confirmation?.message} required>{(p) => <Input {...p} type="password" autoComplete="new-password" {...register('password_confirmation')} />}</Field>
        <Button type="submit" loading={isSubmitting}>{t('Update password')}</Button>
      </form>
    </Card>
  )
}

export default function SecurityPage() {
  return <ChangePasswordForm />
}
