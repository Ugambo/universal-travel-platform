import { createContext, useContext } from 'react'
import { useQuery } from '@tanstack/react-query'
import { activeAgency, get } from '../../lib/api'
import type { AgencyContext } from '../../lib/types'

export const agencyContextKey = () => ['agency-context', activeAgency.get()] as const

export function useAgencyContextQuery() {
  return useQuery({ queryKey: agencyContextKey(), queryFn: () => get<AgencyContext>('/agency/context') })
}

export const AdminContext = createContext<AgencyContext | null>(null)

export function useAdmin(): AgencyContext & { can: (permission: string) => boolean } {
  const ctx = useContext(AdminContext)
  if (!ctx) throw new Error('useAdmin outside AdminLayout')
  return { ...ctx, can: (p: string) => ctx.permissions.includes(p) }
}
