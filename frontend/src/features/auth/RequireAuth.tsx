import type { ReactNode } from 'react'
import { Navigate, useLocation } from 'react-router'
import { FullPageMessage, Spinner } from '../../components/ui'
import { useSession } from './session'

/**
 * Client-side route guard for UX only. Every API endpoint enforces
 * authentication and authorisation on the server.
 */
export function RequireAuth({ type, children }: { type: 'platform' | 'staff' | 'customer'; children: ReactNode }) {
  const { data: session, isPending } = useSession()
  const location = useLocation()

  if (isPending) return <FullPageMessage><Spinner /></FullPageMessage>
  if (!session) {
    const portal = type === 'customer' ? 'customer' : 'staff'
    return <Navigate to={`/login?portal=${portal}&next=${encodeURIComponent(location.pathname + location.search)}`} replace />
  }
  if (session.user.type !== type) {
    return (
      <FullPageMessage title="Access denied">
        This area is for {type === 'platform' ? 'platform administrators' : type === 'staff' ? 'agency staff' : 'customers'}. You are signed in as {session.user.email}.
      </FullPageMessage>
    )
  }
  return <>{children}</>
}
