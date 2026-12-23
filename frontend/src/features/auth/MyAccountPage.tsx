import { useQueryClient } from '@tanstack/react-query'
import { PageHeader } from '../../components/ui'
import { ChangePasswordForm } from '../account/SecurityPage'
import { TwoFactorSettings } from './TwoFactorSettings'
import { useSession } from './session'

/** Staff and platform administrators: their own password and two-step sign-in. */
export default function MyAccountPage() {
  const { data: session } = useSession()
  const required = !!session?.two_factor?.required_by_platform || !!session?.memberships.some((m) => m.agency.require_two_factor)
  return (
    <div className="space-y-6">
      <PageHeader title="My account" description={session ? `${session.user.name} · ${session.user.email}` : undefined} />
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
