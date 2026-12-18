import { useQuery, useQueryClient } from '@tanstack/react-query'
import axios from 'axios'
import { api, ensureCsrf, send } from '../../lib/api'
import type { Session } from '../../lib/types'

export const sessionKey = ['session'] as const

async function fetchSession(): Promise<Session | null> {
  try {
    return (await api.get<{ data: Session }>('/auth/me')).data.data
  } catch (e) {
    if (axios.isAxiosError(e) && e.response?.status === 401) return null
    throw e
  }
}

export function useSession() {
  return useQuery({ queryKey: sessionKey, queryFn: fetchSession, staleTime: 60_000, retry: false })
}

export interface LoginInput {
  email: string
  password: string
  portal: 'staff' | 'customer'
  remember?: boolean
}

export function useAuthActions() {
  const qc = useQueryClient()
  return {
    async login(input: LoginInput) {
      await ensureCsrf(true)
      const session = await send<Session>('post', '/auth/login', input)
      qc.setQueryData(sessionKey, session)
      return session
    },
    async logout() {
      await send('post', '/auth/logout')
      qc.clear()
      qc.setQueryData(sessionKey, null)
      await ensureCsrf(true)
    },
    setSession(session: Session | null) {
      qc.setQueryData(sessionKey, session)
    },
  }
}

export function can(session: Session | null | undefined, permission: string): boolean {
  return !!session?.platform_permissions.includes(permission)
}
