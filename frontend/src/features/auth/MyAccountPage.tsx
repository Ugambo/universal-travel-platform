import { useEffect } from 'react'
import { useForm } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { useQueryClient } from '@tanstack/react-query'
import { z } from '../../lib/zod'
import { Button, Card, Field, Input, PageHeader, useToast } from '../../components/ui'
import { send } from '../../lib/api'
import { applyServerErrors, nullifyEmpty } from '../../lib/forms'
import type { Session } from '../../lib/types'
import { ChangePasswordForm } from '../account/SecurityPage'
import { ProfilePhoto } from './ProfilePhoto'
import { TwoFactorSettings } from './TwoFactorSettings'
import { sessionKey, useSession } from './session'

const schema = z.object({
  name: z.string().trim().min(1, 'Required').max(255),
  phone: z.string().max(50).optional(),
  date_of_birth: z.string().optional(),
  nin: z.string().trim().regex(/^(\d{11})?$/, 'A NIN is 11 digits.').optional(),
})
type Values = z.infer<typeof schema>

/** Staff and platform administrators: picture, name, phone, date of birth and NIN. */
function ProfileForm() {
  const qc = useQueryClient()
  const toast = useToast()
  const { data: session } = useSession()
  const { register, handleSubmit, reset, setError, formState: { errors, isSubmitting, isDirty } } = useForm<Values>({ resolver: zodResolver(schema) })
  const user = session?.user

  useEffect(() => {
    if (user) reset({ name: user.name, phone: user.phone ?? '', date_of_birth: user.date_of_birth ?? '', nin: user.nin ?? '' })
  }, [user, reset])
  if (!user) return null

  const onSubmit = handleSubmit(async (v) => {
    try {
      qc.setQueryData(sessionKey, await send<Session>('put', '/auth/profile', nullifyEmpty(v)))
      toast.success('Profile saved')
    } catch (e) {
      toast.error(applyServerErrors(e, setError).message)
    }
  })

  return (
    <Card title="Profile">
      <div className="space-y-6">
        <ProfilePhoto />
        <form onSubmit={onSubmit} noValidate className="space-y-4">
          <div className="grid gap-4 sm:grid-cols-2">
            <Field label="Full name" error={errors.name?.message} required>{(p) => <Input {...p} autoComplete="name" {...register('name')} />}</Field>
            <Field label="E-mail" hint="This is your sign-in address.">{(p) => <Input {...p} value={user.email} disabled />}</Field>
            <Field label="Phone" error={errors.phone?.message}>{(p) => <Input {...p} type="tel" autoComplete="tel" {...register('phone')} />}</Field>
            <Field label="Date of birth" error={errors.date_of_birth?.message}>{(p) => <Input {...p} type="date" {...register('date_of_birth')} />}</Field>
            <Field label="NIN (optional)" error={errors.nin?.message} hint="National Identification Number, 11 digits. Stored encrypted and visible only to you. It is not checked with NIMC.">
              {(p) => <Input {...p} inputMode="numeric" maxLength={11} autoComplete="off" {...register('nin')} />}
            </Field>
          </div>
          <Button type="submit" loading={isSubmitting} disabled={!isDirty}>Save profile</Button>
        </form>
      </div>
    </Card>
  )
}

/** Staff and platform administrators: their own profile, password and two-step sign-in. */
export default function MyAccountPage() {
  const { data: session } = useSession()
  const required = !!session?.two_factor?.required_by_platform || !!session?.memberships.some((m) => m.agency.require_two_factor)
  return (
    <div className="space-y-6">
      <PageHeader title="My account" description={session ? `${session.user.name} · ${session.user.email}` : undefined} />
      <ProfileForm />
      <TwoFactorSettings required={required} />
      <ChangePasswordForm />
    </div>
  )
}

/** Shown instead of a console when its agency or the platform requires two-step sign-in and it is off. */
export function TwoFactorGate({ who }: { who: string }) {
  const qc = useQueryClient()
  return (
    <div className="mx-auto max-w-3xl space-y-6 py-6">
      <PageHeader title="Set up two-step sign-in" description={`${who} requires two-step sign-in for everyone who uses this console. It takes about a minute: you need your phone with an authenticator app.`} />
      <TwoFactorSettings required onEnabled={() => void qc.invalidateQueries()} />
    </div>
  )
}
