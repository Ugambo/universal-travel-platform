import { useQuery } from '@tanstack/react-query'
import { api, get } from '../../lib/api'
import type { Plan, PlanFeature } from '../../lib/types'

export interface CatalogService { key: string; name: string; description: string; instant_capable: boolean }

export const browserTimezone = () => Intl.DateTimeFormat().resolvedOptions().timeZone || 'UTC'
export const timezones: string[] = Intl.supportedValuesOf?.('timeZone') ?? ['UTC']

export function usePublicPlans() {
  return useQuery({ queryKey: ['plans', 'public'], queryFn: () => get<Plan[]>('/plans'), staleTime: 10 * 60_000 })
}

export function useAdminPlans() {
  return useQuery({
    queryKey: ['plans', 'admin'],
    queryFn: () => api.get<{ data: Plan[]; meta: { services: CatalogService[]; features: PlanFeature[] } }>('/admin/plans').then((r) => r.data),
  })
}

export function formatMoney(amount: string | number, currency: string) {
  const n = Number(amount)
  try {
    return new Intl.NumberFormat(undefined, { style: 'currency', currency, maximumFractionDigits: n % 1 ? 2 : 0 }).format(n)
  } catch {
    return `${currency} ${n.toLocaleString()}`
  }
}

/** URL-safe slug suggestion from an agency name (the server validates and may reject it). */
export function slugify(value: string) {
  return value.toLowerCase().normalize('NFKD').replace(/[\u0300-\u036f]/g, '').replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '').slice(0, 63)
}
