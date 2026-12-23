import { useState } from 'react'
import { useMutation } from '@tanstack/react-query'
import { MailCheck } from 'lucide-react'
import { Alert, Button } from '../../components/ui'
import { send, toApiError, type ApiErrorShape } from '../../lib/api'
import { useSession } from '../auth/session'
import { Trans, useT } from '../../i18n/core'

export const needsVerification = (error: unknown): boolean => toApiError(error).code === 'email_verification_required'

/** Shown wherever the portal refuses data until the address is confirmed. */
export function VerifyNotice({ error }: { error?: ApiErrorShape }) {
  const t = useT()
  const { data: session } = useSession()
  const [sent, setSent] = useState(false)
  const resend = useMutation({ mutationFn: () => send('post', '/auth/verify-email/resend'), onSuccess: () => setSent(true) })
  return (
    <div className="rounded-2xl border border-amber-200 bg-amber-50 p-6">
      <MailCheck className="size-7 text-amber-600" aria-hidden />
      <h2 className="mt-3 font-semibold text-slate-900">{t('Confirm your e-mail address')}</h2>
      <p className="mt-1 text-sm text-slate-700">{error?.message ?? t('Confirm your e-mail address to continue.')} <Trans text="We sent a link to {email}. For your security, bookings stay hidden until you confirm it." values={{ email: <strong>{session?.user.email}</strong> }} /></p>
      <div className="mt-4">
        {sent ? <Alert tone="success">{t('A new confirmation link is on its way. Check your inbox and spam folder.')}</Alert>
          : <Button variant="secondary" loading={resend.isPending} onClick={() => resend.mutate()}>{t('Send a new link')}</Button>}
        {resend.isError && <div className="mt-3"><Alert>{toApiError(resend.error).message}</Alert></div>}
      </div>
    </div>
  )
}
