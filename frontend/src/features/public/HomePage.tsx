import { useForm } from 'react-hook-form'
import { useQuery } from '@tanstack/react-query'
import { Link, useNavigate } from 'react-router'
import { ArrowRight, CalendarDays, ClipboardCheck, CreditCard, FileText, MapPin, MessageSquare, Search, Users } from 'lucide-react'
import { Button, Field, Input, Select } from '../../components/ui'
import { getPage } from '../../lib/api'
import type { Destination, TourPackage } from '../../lib/types'
import { useAgencySite } from '../site/SiteProvider'
import { PackageCard, useHasPackages } from './catalogue'
import { DestinationCard } from './DestinationsPage'
import { ServiceIcon } from './serviceIcons'
import { useT } from '../../i18n'

interface PlannerValues { service: string; destination: string; date: string; travellers: string }

/** "How booking works" describes the platform's enquiry workflow — not a claim about the agency. */
const steps = [
  { icon: MessageSquare, title: 'Tell us your plans', text: 'Share where and when you want to travel, and who is coming.' },
  { icon: FileText, title: 'Receive a quotation', text: 'The team prepares options and a clear, itemised quotation.' },
  { icon: CreditCard, title: 'Confirm and pay', text: 'Accept the quotation and pay securely through approved payment providers.' },
  { icon: ClipboardCheck, title: 'Travel with confidence', text: 'Receive your booking documents and updates in your account.' },
]

export default function HomePage() {
  const { agency, settings, services } = useAgencySite()
  const navigate = useNavigate()
  const t = useT()
  const { register, handleSubmit } = useForm<PlannerValues>({ defaultValues: { service: services[0]?.key ?? '', destination: '', date: '', travellers: '2' } })
  const today = new Date().toISOString().slice(0, 10)

  const onPlan = handleSubmit((v) => {
    const params = new URLSearchParams(Object.entries(v).filter(([, val]) => val) as [string, string][])
    navigate(`/book?${params.toString()}`)
  })
  const hasPackages = useHasPackages()
  const featured = useQuery({ queryKey: ['public-packages', 'featured'], queryFn: () => getPage<TourPackage>('/packages', { featured: 1, per_page: 6 }), enabled: hasPackages })
  const destinations = useQuery({ queryKey: ['public-destinations', 'featured'], queryFn: () => getPage<Destination>('/destinations', { featured: 1, per_page: 4 }), enabled: hasPackages })

  return (
    <>
      <section className="relative isolate overflow-hidden">
        {settings.website.hero_image_url ? (
          <>
            <img src={settings.website.hero_image_url} alt="" className="absolute inset-0 -z-10 h-full w-full object-cover" fetchPriority="high" />
            <div className="absolute inset-0 -z-10 bg-gradient-to-r from-slate-950/80 via-slate-900/50 to-slate-900/20" />
          </>
        ) : <div className="hero-pattern absolute inset-0 -z-10" />}
        <div className="mx-auto max-w-7xl px-4 pb-28 pt-24 sm:px-6 lg:pt-32">
          <div className="max-w-2xl text-white">
            {settings.website.tagline && <p className="mb-4 inline-block rounded-full bg-white/15 px-3 py-1 text-sm backdrop-blur">{settings.website.tagline}</p>}
            <h1 className="text-4xl font-bold tracking-tight sm:text-6xl">{settings.website.hero_headline || agency.name}</h1>
            {settings.website.hero_subheadline && <p className="mt-6 text-lg text-white/85">{settings.website.hero_subheadline}</p>}
          </div>
        </div>
      </section>

      <section aria-labelledby="planner-title" className="relative z-10 mx-auto -mt-16 max-w-6xl px-4 sm:px-6">
        <form onSubmit={onPlan} className="grid gap-4 rounded-2xl bg-surface p-5 shadow-xl ring-1 ring-slate-200 md:grid-cols-5 md:items-end">
          <h2 id="planner-title" className="sr-only">{t('Plan your trip')}</h2>
          <Field label={t('Service')}>{(p) => (
            <Select {...p} {...register('service')}>
              {services.map((s) => <option key={s.key} value={s.key}>{s.name}</option>)}
            </Select>
          )}</Field>
          <Field label={t('Destination')}>{(p) => <div className="relative"><MapPin className="pointer-events-none absolute left-3 top-2.5 size-4 text-slate-500" /><Input {...p} className="pl-9" placeholder={t('City or country')} {...register('destination')} /></div>}</Field>
          <Field label={t('Departure date')}>{(p) => <div className="relative"><CalendarDays className="pointer-events-none absolute left-3 top-2.5 size-4 text-slate-500" /><Input {...p} className="pl-9" type="date" min={today} {...register('date')} /></div>}</Field>
          <Field label={t('Travellers')}>{(p) => <div className="relative"><Users className="pointer-events-none absolute left-3 top-2.5 size-4 text-slate-500" /><Input {...p} className="pl-9" type="number" min={1} max={500} {...register('travellers')} /></div>}</Field>
          <Button type="submit" size="lg" icon={<Search className="size-4" />}>{t('Request options')}</Button>
        </form>
        <p className="mt-3 text-center text-xs text-slate-500">{t('Requests are handled as enquiries. Prices and availability are confirmed by the team in a quotation.')}</p>
      </section>

      {services.length > 0 && (
        <section className="mx-auto max-w-7xl px-4 py-20 sm:px-6" aria-labelledby="services-title">
          <div className="flex items-end justify-between gap-4">
            <div>
              <p className="text-sm font-semibold uppercase tracking-wider text-brand-ink">{t('What we offer')}</p>
              <h2 id="services-title" className="mt-2 text-3xl font-bold tracking-tight text-slate-900">{t('Our services')}</h2>
            </div>
            <Link to="/services" className="hidden items-center gap-1 text-sm font-medium text-brand-ink hover:underline sm:flex">{t('All services')} <ArrowRight className="size-4" /></Link>
          </div>
          <div className="mt-10 grid gap-6 sm:grid-cols-2 lg:grid-cols-4">
            {services.map((s) => (
              <Link key={s.key} to={`/services/${s.key}`} className="group rounded-2xl border border-slate-200 bg-surface p-6 transition hover:-translate-y-0.5 hover:shadow-lg">
                <span className="inline-flex rounded-xl bg-brand-soft p-3 text-brand-ink"><ServiceIcon k={s.key} className="size-6" /></span>
                <h3 className="mt-4 font-semibold text-slate-900">{s.name}</h3>
                <p className="mt-1 text-sm text-slate-500">{s.description}</p>
                <span className="mt-4 inline-flex items-center gap-1 text-sm font-medium text-brand-ink">{t('Learn more')} <ArrowRight className="size-4 transition group-hover:translate-x-0.5" /></span>
              </Link>
            ))}
          </div>
        </section>
      )}

      {!!featured.data?.data.length && (
        <section className="mx-auto max-w-7xl px-4 pb-20 sm:px-6" aria-labelledby="featured-title">
          <div className="flex items-end justify-between gap-4">
            <div>
              <p className="text-sm font-semibold uppercase tracking-wider text-brand-ink">{t('Packages')}</p>
              <h2 id="featured-title" className="mt-2 text-3xl font-bold tracking-tight text-slate-900">{t('Featured trips')}</h2>
            </div>
            <Link to="/packages" className="hidden items-center gap-1 text-sm font-medium text-brand-ink hover:underline sm:flex">{t('All packages')} <ArrowRight className="size-4" /></Link>
          </div>
          <div className="mt-10 grid gap-6 sm:grid-cols-2 lg:grid-cols-3">{featured.data.data.map((p) => <PackageCard key={p.id} pkg={p} />)}</div>
        </section>
      )}

      {!!destinations.data?.data.length && (
        <section className="mx-auto max-w-7xl px-4 pb-20 sm:px-6" aria-labelledby="destinations-title">
          <div className="flex items-end justify-between gap-4">
            <h2 id="destinations-title" className="text-3xl font-bold tracking-tight text-slate-900">{t('Popular destinations')}</h2>
            <Link to="/destinations" className="hidden items-center gap-1 text-sm font-medium text-brand-ink hover:underline sm:flex">{t('All destinations')} <ArrowRight className="size-4" /></Link>
          </div>
          <div className="mt-10 grid gap-6 sm:grid-cols-2 lg:grid-cols-4">{destinations.data.data.map((d) => <DestinationCard key={d.id} d={d} />)}</div>
        </section>
      )}

      <section className="bg-slate-50 py-20" aria-labelledby="how-title">
        <div className="mx-auto max-w-7xl px-4 sm:px-6">
          <p className="text-sm font-semibold uppercase tracking-wider text-brand-ink">{t('Simple process')}</p>
          <h2 id="how-title" className="mt-2 text-3xl font-bold tracking-tight text-slate-900">{t('How booking works')}</h2>
          <ol className="mt-10 grid gap-6 md:grid-cols-4">
            {steps.map((s, i) => (
              <li key={s.title} className="rounded-2xl bg-surface p-6 ring-1 ring-slate-200">
                <div className="flex items-center gap-3"><span className="flex size-8 items-center justify-center rounded-full bg-brand text-sm font-semibold text-on-brand">{i + 1}</span><s.icon className="size-5 text-brand-ink" aria-hidden /></div>
                <h3 className="mt-4 font-semibold text-slate-900">{t(s.title)}</h3>
                <p className="mt-1 text-sm text-slate-600">{t(s.text)}</p>
              </li>
            ))}
          </ol>
        </div>
      </section>

      {settings.website.about_summary && (
        <section className="mx-auto max-w-4xl px-4 py-20 text-center sm:px-6">
          <h2 className="text-3xl font-bold tracking-tight text-slate-900">{t('About {agency}', { agency: agency.name })}</h2>
          <p className="mt-6 whitespace-pre-line text-lg text-slate-600">{settings.website.about_summary}</p>
          <Link to="/about" className="mt-6 inline-flex items-center gap-1 font-medium text-brand-ink hover:underline">{t('Learn more')} <ArrowRight className="size-4" /></Link>
        </section>
      )}

      <section className="mx-auto max-w-7xl px-4 pb-20 sm:px-6">
        <div className="flex flex-col items-start justify-between gap-6 rounded-3xl bg-brand px-8 py-12 text-on-brand md:flex-row md:items-center">
          <div>
            <h2 className="text-2xl font-bold">{t('Ready to plan your next journey?')}</h2>
            <p className="mt-2 opacity-85">{t('Send your requirements and the {agency} team will reply with a quotation.', { agency: agency.name })}</p>
          </div>
          <Link to="/book" className="rounded-lg bg-surface px-6 py-3 font-medium text-slate-900 hover:bg-slate-100">{t('Request a booking')}</Link>
        </div>
      </section>
    </>
  )
}
