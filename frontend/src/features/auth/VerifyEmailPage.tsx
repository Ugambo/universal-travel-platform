import { useQuery, useQueryClient } from '@tanstack/react-query'
import { Link, useSearchParams } from 'react-router'
import { CheckCircle2 } from 'lucide-react'
import { Alert, Spinner } from '../../components/ui'
import { send, toApiError } from '../../lib/api'
import { AuthCard } from './AuthCard'
import { sessionKey } from './session'
import { Trans, useT } from '../../i18n/core'

export default function VerifyEmailPage() {
  const t = useT()
  const [params] = useSearchParams()
  const token = params.get('token') ?? ''
  const qc = useQueryClient()
  const result = useQuery({
    queryKey: ['verify-email', token],
    queryFn: async () => {
      const r = await send<{ email: string }>('post', '/auth/verify-email', { token })
      await qc.invalidateQueries({ queryKey: sessionKey })
      return r
    },
    enabled: token !== '',
    staleTime: Infinity,
    gcTime: Infinity,
  })

  return (
    <AuthCard title={t('Confirm e-mail address')}>
      {!token ? <Alert>{t('This link is incomplete. Open the link from your e-mail again.')}</Alert>
        : result.isPending ? <Spinner label={t('Confirming')} />
        : result.isError ? <><Alert>{toApiError(result.error).message}</Alert><p className="mt-4 text-sm"><Trans text="{link} to request a new link." values={{ link: <Link to="/account" className="font-medium text-brand-ink hover:underline">{t('Go to your account')}</Link> }} /></p></>
        : (
          <div role="status">
            <CheckCircle2 className="size-8 text-emerald-600" aria-hidden />
            <p className="mt-3 text-slate-700"><Trans text="{email} is confirmed. Your bookings and quotations are now available in your account." values={{ email: <strong>{result.data.email}</strong> }} /></p>
            <Link to="/account/bookings" className="mt-4 inline-block rounded-lg bg-brand px-4 py-2 font-medium text-on-brand hover:brightness-110">{t('View my bookings')}</Link>
          </div>
        )}
    </AuthCard>
  )
}
