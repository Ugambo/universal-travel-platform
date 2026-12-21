import type { InsuranceCoverDetails, InsurancePlan } from '../../lib/types'

export const regionLabels: Record<string, string> = {
  worldwide: 'Worldwide', worldwide_excl_americas: 'Worldwide excl. USA, Canada & Caribbean', schengen: 'Schengen area', europe: 'Europe',
  africa: 'Africa', middle_east: 'Middle East', asia: 'Asia', americas: 'Americas', oceania: 'Oceania', domestic: 'Domestic',
}

export const priceBasisShort: Record<string, string> = { per_traveller: 'per traveller', per_traveller_per_day: 'per traveller per day', per_policy: 'per policy' }

export function coverDetails(details: Record<string, unknown> | null | undefined): InsuranceCoverDetails | null {
  if (!details || typeof details.start_date !== 'string' || !Array.isArray(details.traveller_ages)) return null
  return details as unknown as InsuranceCoverDetails
}

/** Inclusive number of cover days between two Y-m-d dates, or 0. Mirrors the server. */
export function coverDays(start: string, end: string): number {
  if (!start || !end) return 0
  const n = Math.round((Date.parse(`${end}T00:00:00Z`) - Date.parse(`${start}T00:00:00Z`)) / 86_400_000) + 1
  return Number.isFinite(n) && n > 0 ? n : 0
}

/** The plan's listed price for this trip, or null. Mirrors the server's indicative total. */
export function indicativeTotal(plan: Pick<InsurancePlan, 'price' | 'price_basis'>, travellers: number, days: number): number | null {
  if (plan.price === null || travellers < 1 || days < 1) return null
  const unit = Math.round(Number(plan.price) * 100)
  const minor = plan.price_basis === 'per_traveller_per_day' ? unit * travellers * days : plan.price_basis === 'per_policy' ? unit : unit * travellers
  return minor / 100
}

/** Why this plan cannot cover the trip, or null. Mirrors the server checks. */
export function planProblem(plan: InsurancePlan, ages: number[], days: number): string | null {
  if (plan.max_trip_days && plan.plan_type !== 'annual_multi_trip' && days > plan.max_trip_days) return `${plan.name} covers trips of up to ${plan.max_trip_days} days.`
  if (ages.some((a) => (plan.min_age !== null && a < plan.min_age) || (plan.max_age !== null && a > plan.max_age))) {
    return `${plan.name} accepts travellers aged ${plan.min_age ?? 0}–${plan.max_age ?? 120}.`
  }
  return null
}

export function ageRange(plan: Pick<InsurancePlan, 'min_age' | 'max_age'>): string | null {
  if (plan.min_age === null && plan.max_age === null) return null
  if (plan.min_age === null) return `Up to ${plan.max_age}`
  if (plan.max_age === null) return `${plan.min_age}+`
  return `${plan.min_age}–${plan.max_age}`
}
