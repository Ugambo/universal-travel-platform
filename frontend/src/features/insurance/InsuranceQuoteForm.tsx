import { useState } from 'react'
import { Link } from 'react-router'
import { CheckCircle2, ShieldCheck } from 'lucide-react'
import { Alert, Button, Checkbox, Field, Input, Select, Textarea } from '../../components/ui'
import { api, ensureCsrf, toApiError } from '../../lib/api'
import { formatMoney } from '../../lib/format'
import type { InsurancePlan } from '../../lib/types'
import { useSession } from '../auth/session'
import { useAgencySite } from '../site/SiteProvider'
import { coverDays, indicativeTotal, planProblem } from './labels'
import { Trans, useT } from '../../i18n/core'

const today = () => new Date().toISOString().slice(0, 10)

/**
 * Travel insurance quote request. Sent as a booking enquiry: the agency gets
 * the insurer's quote and replies with a quotation. Nothing here buys cover.
 */
export function InsuranceQuoteForm({ plans, plan, onPlanChange, regions, maxTravellers }: {
  plans: InsurancePlan[]; plan: InsurancePlan | null; onPlanChange: (slug: string) => void; regions: Record<string, string>; maxTravellers: number
}) {
  const t = useT()
  const { agency } = useAgencySite()
  const { data: session } = useSession()
  const customer = session?.user.type === 'customer' ? session.user : null
  const [first, ...rest] = (customer?.name ?? '').split(' ')
  const [v, setV] = useState({
    destination: '', region: '', start_date: '', end_date: '', adults: '1', children: '0', infants: '0', pre_existing_conditions: false,
    first_name: first ?? '', last_name: rest.join(' '), email: customer?.email ?? '', phone: customer?.phone ?? '', special_requests: '', website: '',
  })
  const [ages, setAges] = useState<string[]>([''])
  const [errors, setErrors] = useState<Record<string, string>>({})
  const [formError, setFormError] = useState<string | null>(null)
  const [busy, setBusy] = useState(false)
  const [done, setDone] = useState<{ reference: string; message: string } | null>(null)

  const count = (k: 'adults' | 'children' | 'infants') => Math.max(0, Math.floor(Number(v[k]) || 0))
  const travellers = count('adults') + count('children') + count('infants')
  const setParty = (k: 'adults' | 'children' | 'infants') => (e: React.ChangeEvent<HTMLInputElement>) => {
    const next = { ...v, [k]: e.target.value }
    const total = Math.min(maxTravellers, ['adults', 'children', 'infants'].reduce((s, key) => s + Math.max(0, Math.floor(Number(next[key as 'adults']) || 0)), 0))
    setV(next)
    setAges((a) => (total > a.length ? [...a, ...Array<string>(total - a.length).fill('')] : a.slice(0, total)))
  }
  const set = (k: keyof typeof v) => (e: React.ChangeEvent<HTMLInputElement | HTMLSelectElement | HTMLTextAreaElement>) => setV({ ...v, [k]: e.target.value })

  const days = coverDays(v.start_date, v.end_date)
  const knownAges = ages.filter((a) => a !== '').map(Number)
  const problem = plan && days && knownAges.length ? planProblem(plan, knownAges, days) : null
  const estimate = plan && days ? indicativeTotal(plan, travellers, days) : null

  async function submit(e: React.FormEvent) {
    e.preventDefault()
    setBusy(true); setErrors({}); setFormError(null)
    try {
      await ensureCsrf()
      const res = await api.post<{ message: string; data: { reference: string } }>('/bookings', {
        service_key: 'travel_insurance', adults: count('adults'), children: count('children'), infants: count('infants'),
        first_name: v.first_name, last_name: v.last_name, email: v.email, phone: v.phone || null, special_requests: v.special_requests || null, website: v.website,
        details: {
          plan_slug: plan?.slug ?? null, destination: v.destination, region: v.region || null, start_date: v.start_date, end_date: v.end_date,
          traveller_ages: ages.map((a) => (a === '' ? null : Number(a))), pre_existing_conditions: v.pre_existing_conditions,
        },
      })
      setDone({ reference: res.data.data.reference, message: res.data.message })
    } catch (err) {
      const apiErr = toApiError(err)
      const fields = Object.fromEntries(Object.entries(apiErr.fieldErrors).map(([k, m]) => [k.replace(/^details\./, '').replace(/^traveller_ages\.\d+$/, 'traveller_ages'), m[0]]))
      setErrors(fields)
      if (!Object.keys(apiErr.fieldErrors).length || apiErr.fieldErrors.details) setFormError(apiErr.fieldErrors.details?.[0] ?? apiErr.message)
    } finally { setBusy(false) }
  }

  if (done) {
    return (
      <div role="status" className="rounded-2xl border border-emerald-200 bg-emerald-50 p-6">
        <CheckCircle2 className="size-8 text-emerald-600" aria-hidden />
        <h3 className="mt-3 text-lg font-semibold text-slate-900">{t('Quote request received')}</h3>
        <p className="mt-1 text-slate-700">{t('Your reference is')} <strong className="font-mono">{done.reference}</strong>.</p>
        <p className="mt-2 text-sm text-slate-600">{done.message} {t('You are not insured yet: cover starts only when the insurer issues your policy.')}</p>
        {customer
          ? <Link to={`/account/bookings/${done.reference}`} className="mt-4 inline-block font-medium text-brand-ink hover:underline">{t('Track it in your account')}</Link>
          : <p className="mt-3 text-sm text-slate-600"><Trans text="To track it online, {link} with the same e-mail address." values={{ link: <Link to="/register" className="font-medium text-brand-ink hover:underline">{t('create an account')}</Link> }} /></p>}
      </div>
    )
  }

  return (
    <form onSubmit={submit} noValidate aria-label={t('Insurance quote request')} className="grid gap-4 sm:grid-cols-2">
      {formError && <div className="sm:col-span-2"><Alert>{formError}</Alert></div>}
      <Field label={t('Plan')} error={errors.plan_slug} className="sm:col-span-2">{(p) => (
        <Select {...p} value={plan?.slug ?? ''} onChange={(e) => onPlanChange(e.target.value)}>
          <option value="">{t('Recommend a plan for me')}</option>
          {plans.map((pl) => <option key={pl.slug} value={pl.slug}>{pl.name} ({pl.insurer_name})</option>)}
        </Select>
      )}</Field>
      <Field label={t('Where are you travelling?')} error={errors.destination} required>{(p) => <Input {...p} placeholder={t('Country or countries')} value={v.destination} onChange={set('destination')} />}</Field>
      <Field label={t('Area of cover')} error={errors.region}>{(p) => (
        <Select {...p} value={v.region} onChange={set('region')}><option value="">{t('Not sure')}</option>{Object.entries(regions).map(([k, l]) => <option key={k} value={k}>{l}</option>)}</Select>
      )}</Field>
      <Field label={t('Cover starts')} error={errors.start_date} required>{(p) => <Input {...p} type="date" min={today()} value={v.start_date} onChange={set('start_date')} />}</Field>
      <Field label={t('Cover ends')} error={errors.end_date} required hint={days ? t(days === 1 ? '{n} day of cover' : '{n} days of cover', { n: days }) : undefined}>{(p) => <Input {...p} type="date" min={v.start_date || today()} value={v.end_date} onChange={set('end_date')} />}</Field>
      <div className="grid grid-cols-3 gap-3 sm:col-span-2">
        <Field label={t('Adults')} error={errors.adults} required>{(p) => <Input {...p} type="number" min={1} max={maxTravellers} value={v.adults} onChange={setParty('adults')} />}</Field>
        <Field label={t('Children')} error={errors.children} hint="2–11">{(p) => <Input {...p} type="number" min={0} max={maxTravellers} value={v.children} onChange={setParty('children')} />}</Field>
        <Field label={t('Infants')} error={errors.infants} hint={t('Under 2')}>{(p) => <Input {...p} type="number" min={0} max={maxTravellers} value={v.infants} onChange={setParty('infants')} />}</Field>
      </div>
      <fieldset className="sm:col-span-2">
        <legend className="text-sm font-medium text-slate-700">{t('Age of each traveller on the start date')} <span className="text-red-600">*</span></legend>
        <p className="text-xs text-slate-500">{t('Insurers price and accept cover by age.')}{travellers > maxTravellers && ` ${t('At most {n} travellers per request.', { n: maxTravellers })}`}</p>
        <div className="mt-2 flex flex-wrap gap-3">
          {ages.map((a, i) => (
            <label key={i} className="w-24 text-xs text-slate-600">{t('Traveller')} {i + 1}
              <Input type="number" min={0} max={120} value={a} aria-invalid={Boolean(errors.traveller_ages)} onChange={(e) => { setAges(ages.map((x, j) => (j === i ? e.target.value : x))); setErrors((errs) => { const next = { ...errs }; delete next.traveller_ages; return next }) }} />
            </label>
          ))}
        </div>
        {errors.traveller_ages && <p className="mt-1 text-sm text-red-600" role="alert">{errors.traveller_ages}</p>}
      </fieldset>
      <div className="sm:col-span-2">
        <Checkbox label={t('A traveller has a pre-existing medical condition to declare')} checked={v.pre_existing_conditions} onChange={(e) => setV({ ...v, pre_existing_conditions: e.target.checked })} />
        <p className="mt-1 text-xs text-slate-500">{t('Do not describe it here. The agency will ask the insurer how to declare it; undeclared conditions can make a claim fail.')}</p>
      </div>
      {problem && <div className="sm:col-span-2"><Alert tone="warning">{problem} {t('Choose another plan or ask us to recommend one.')}</Alert></div>}
      {estimate !== null && plan && !problem && (
        <p className="rounded-lg bg-slate-50 px-3 py-2 text-sm text-slate-700 sm:col-span-2">
          <Trans text="About {amount} at the listed price. Indicative only: the insurer sets the final premium, which we confirm in a quotation." values={{ amount: <strong>{formatMoney(estimate, plan.currency)}</strong> }} />
        </p>
      )}
      <Field label={t('First name')} error={errors.first_name} required>{(p) => <Input {...p} autoComplete="given-name" value={v.first_name} onChange={set('first_name')} />}</Field>
      <Field label={t('Last name')} error={errors.last_name} required>{(p) => <Input {...p} autoComplete="family-name" value={v.last_name} onChange={set('last_name')} />}</Field>
      <Field label={t('E-mail')} error={errors.email} required>{(p) => <Input {...p} type="email" autoComplete="email" value={v.email} onChange={set('email')} />}</Field>
      <Field label={t('Phone')} error={errors.phone}>{(p) => <Input {...p} type="tel" autoComplete="tel" value={v.phone} onChange={set('phone')} />}</Field>
      <Field label={t('Anything else?')} error={errors.special_requests} className="sm:col-span-2">{(p) => <Textarea {...p} rows={3} placeholder={t('Activities such as skiing or diving, cover you need…')} value={v.special_requests} onChange={set('special_requests')} />}</Field>
      <div className="hidden" aria-hidden><label>{t('Website')}<input tabIndex={-1} autoComplete="off" value={v.website} onChange={set('website')} /></label></div>
      <div className="sm:col-span-2">
        <Button type="submit" size="lg" loading={busy} icon={<ShieldCheck className="size-4" />}>{t('Request a quote')}</Button>
        <p className="mt-3 text-xs text-slate-500">{t("This is a quote request, not a policy. {agency} will send you the insurer's quote; you are covered only once the insurer issues your policy.", { agency: agency.name })}</p>
      </div>
    </form>
  )
}
