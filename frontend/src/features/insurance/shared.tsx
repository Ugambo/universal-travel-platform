import { FileText, ShieldCheck, ShieldAlert } from 'lucide-react'
import { Badge } from '../../components/ui'
import { formatDate, formatMoney, plural } from '../../lib/format'
import type { InsuranceCoverDetails, InsurancePlan } from '../../lib/types'
import { ageRange, priceBasisShort, regionLabels } from './labels'

/** Always shown with plans: the insurer, not the agency, underwrites cover. */
export function InsuranceDisclaimer({ text, compact }: { text: string; compact?: boolean }) {
  return (
    <div role="note" aria-label="Who provides the cover" className={compact ? 'flex gap-2 text-xs text-slate-600' : 'flex gap-3 rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-slate-800'}>
      <ShieldAlert className={compact ? 'mt-0.5 size-3.5 shrink-0 text-amber-600' : 'mt-0.5 size-5 shrink-0 text-amber-600'} aria-hidden />
      <p>{text}</p>
    </div>
  )
}

export function PlanPrice({ plan }: { plan: Pick<InsurancePlan, 'price' | 'price_basis' | 'currency'> }) {
  if (plan.price === null) return <span className="text-slate-700">Price on request</span>
  return <span className="text-slate-900">From <strong>{formatMoney(plan.price, plan.currency)}</strong> <span className="text-slate-500">{priceBasisShort[plan.price_basis] ?? plan.price_basis}</span></span>
}

/** A plan as customers see it: insurer, cover limits, conditions. */
export function PlanCard({ plan, selected, onSelect }: { plan: InsurancePlan; selected?: boolean; onSelect?: () => void }) {
  const ages = ageRange(plan)
  return (
    <article aria-label={plan.name} className={`flex flex-col rounded-2xl border bg-white p-5 ${selected ? 'border-brand ring-2 ring-brand/30' : 'border-slate-200'}`}>
      <div className="flex items-start justify-between gap-2">
        <p className="text-sm font-medium text-slate-500">Insurer: {plan.insurer_name}</p>
        <Badge tone="blue">{plan.plan_type_label}</Badge>
      </div>
      <h3 className="mt-2 flex items-center gap-2 font-semibold text-slate-900"><ShieldCheck className="size-4 text-slate-500" aria-hidden />{plan.name}</h3>
      {plan.summary && <p className="mt-2 text-sm text-slate-600">{plan.summary}</p>}
      {plan.benefits.length > 0 && (
        <table className="mt-4 w-full text-sm">
          <caption className="sr-only">Cover limits</caption>
          <tbody>
            {plan.benefits.map((b) => <tr key={b.label} className="border-t border-slate-100"><th scope="row" className="py-1.5 pr-2 text-left font-normal text-slate-600">{b.label}</th><td className="py-1.5 text-right font-medium text-slate-900">{b.limit}</td></tr>)}
          </tbody>
        </table>
      )}
      <dl className="mt-4 grid grid-cols-2 gap-2 text-xs">
        {plan.regions.length > 0 && <div className="col-span-2"><dt className="text-slate-500">Area</dt><dd className="text-slate-800">{plan.regions.map((r) => regionLabels[r] ?? r).join(', ')}</dd></div>}
        {plan.max_trip_days && <div><dt className="text-slate-500">{plan.plan_type === 'annual_multi_trip' ? 'Longest single trip' : 'Longest trip'}</dt><dd className="text-slate-800">{plural(plan.max_trip_days, 'day')}</dd></div>}
        {ages && <div><dt className="text-slate-500">Traveller ages</dt><dd className="text-slate-800">{ages}</dd></div>}
        {plan.excess && <div className="col-span-2"><dt className="text-slate-500">Excess</dt><dd className="text-slate-800">{plan.excess}</dd></div>}
      </dl>
      {plan.exclusions && <details className="mt-3 text-xs text-slate-600"><summary className="cursor-pointer font-medium text-slate-700">Main exclusions</summary><p className="mt-1 whitespace-pre-line">{plan.exclusions}</p></details>}
      <div className="mt-auto space-y-3 pt-4">
        <p className="text-sm"><PlanPrice plan={plan} /></p>
        <div className="flex flex-wrap items-center gap-3">
          {onSelect && <button type="button" onClick={onSelect} aria-pressed={selected} className={`rounded-lg px-3 py-2 text-sm font-medium ${selected ? 'bg-brand text-on-brand' : 'border border-slate-300 text-slate-800 hover:bg-slate-50'}`}>{selected ? 'Selected' : 'Request a quote'}</button>}
          {plan.policy_wording_url && <a href={plan.policy_wording_url} target="_blank" rel="noreferrer noopener" className="inline-flex items-center gap-1 text-sm font-medium text-brand hover:underline"><FileText className="size-4" aria-hidden />Policy wording</a>}
        </div>
      </div>
    </article>
  )
}

/** The cover captured with an insurance quote request. */
export function InsuranceCover({ details, staff = false }: { details: InsuranceCoverDetails; staff?: boolean }) {
  const d = details
  return (
    <div className="space-y-3 text-sm">
      <div className="flex flex-wrap items-center gap-2">
        <ShieldCheck className="size-4 text-slate-500" aria-hidden />
        {d.plan
          ? <span className="font-medium text-slate-900">{d.plan.name} <span className="font-normal text-slate-500">· insurer {d.plan.insurer_name}</span></span>
          : <span className="font-medium text-slate-900">No plan chosen: recommend one</span>}
      </div>
      <dl className="grid gap-3 sm:grid-cols-2">
        <div><dt className="text-slate-500">Destination</dt><dd className="font-medium text-slate-900">{d.destination}{d.region && ` (${regionLabels[d.region] ?? d.region})`}</dd></div>
        <div><dt className="text-slate-500">Cover dates</dt><dd className="font-medium text-slate-900">{formatDate(d.start_date)} – {formatDate(d.end_date)} ({plural(d.days, 'day')})</dd></div>
        <div><dt className="text-slate-500">Traveller ages</dt><dd className="font-medium text-slate-900">{d.traveller_ages.join(', ')}</dd></div>
        <div><dt className="text-slate-500">Pre-existing medical conditions</dt><dd className="font-medium text-slate-900">{d.pre_existing_conditions ? 'Yes, to declare' : 'None declared'}</dd></div>
      </dl>
      {d.pre_existing_conditions && staff && <p className="rounded-lg bg-amber-50 px-3 py-2 text-amber-900">The customer has conditions to declare. The insurer must screen them before quoting; undeclared conditions can void cover.</p>}
      {d.indicative && (
        <p className="rounded-lg bg-slate-50 px-3 py-2 text-slate-700">
          Listed price {formatMoney(d.indicative.price, d.indicative.currency)} {priceBasisShort[d.indicative.price_basis] ?? ''} · about {formatMoney(d.indicative.total, d.indicative.currency)} for this trip.{' '}
          <span className="text-slate-500">{staff ? 'Your listed price at the time of the request; get the insurer\'s quote before quoting the customer.' : 'Indicative only: the final premium is set by the insurer and confirmed in your quotation.'}</span>
        </p>
      )}
    </div>
  )
}
