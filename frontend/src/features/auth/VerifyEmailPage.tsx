import { useQuery, useQueryClient } from '@tanstack/react-query'
import { Link, useSearchParams } from 'react-router'
import { CheckCircle2 } from 'lucide-react'
import { Alert, Spinner } from '../../components/ui'
import { send, toApiError } from '../../lib/api'
import { AuthCard } from './AuthCard'
import { sessionKey } from './session'

export default function VerifyEmailPage() {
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
    <AuthCard title="Confirm e-mail address">
      {!token ? <Alert>This link is incomplete. Open the link from your e-mail again.</Alert>
        : result.isPending ? <Spinner label="Confirming" />
        : result.isError ? <><Alert>{toApiError(result.error).message}</Alert><p className="mt-4 text-sm"><Link to="/account" className="font-medium text-brand hover:underline">Go to your account</Link> to request a new link.</p></>
        : (
          <div role="status">
            <CheckCircle2 className="size-8 text-emerald-600" aria-hidden />
            <p className="mt-3 text-slate-700"><strong>{result.data.email}</strong> is confirmed. Your bookings and quotations are now available in your account.</p>
            <Link to="/account/bookings" className="mt-4 inline-block rounded-lg bg-brand px-4 py-2 font-medium text-on-brand hover:brightness-110">View my bookings</Link>
          </div>
        )}
    </AuthCard>
  )
}
