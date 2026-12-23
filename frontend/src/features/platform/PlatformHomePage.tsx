import { Link } from 'react-router'
import { Building2, CheckCircle2, Globe2, LayoutDashboard, Palette, ShieldCheck, Users } from 'lucide-react'
import { Badge, Spinner } from '../../components/ui'
import { useSite } from '../site/SiteProvider'
import { useSession } from '../auth/session'
import { formatMoney, usePublicPlans } from './shared'

const features = [
  { icon: Palette, title: 'Your brand, your website', text: 'Logo, colours, fonts and content for a public agency website on your own subdomain or verified custom domain.' },
  { icon: Users, title: 'Team roles', text: 'Invite staff with role-based permissions: owners, managers, consultants, finance, content editors and more.' },
  { icon: LayoutDashboard, title: 'Enquiries & customers', text: 'Collect enquiries from your website and keep customer and traveller records in one secure place.' },
  { icon: ShieldCheck, title: 'Isolated & audited', text: "Every agency's data is isolated from every other agency, and important actions are recorded in an audit log." },
  { icon: Globe2, title: 'Built for any market', text: 'Per-agency currency, timezone and services. Configure only what your agency actually offers.' },
  { icon: Building2, title: 'Grows with you', text: 'Plans with clear limits on staff, services and custom domains, enforced consistently.' },
]

export default function PlatformHomePage() {
  const site = useSite()
  const { data: session } = useSession()
  const plans = usePublicPlans()
  const platform = site.kind === 'platform' ? site.platform : null
  const consoleLink = session?.user.type === 'platform' ? '/platform' : session?.user.type === 'staff' ? '/admin' : null

  return (
    <div className="min-h-screen bg-surface text-slate-800">
      <header className="border-b border-slate-100">
        <div className="mx-auto flex h-16 max-w-6xl items-center justify-between px-4">
          <Link to="/" className="flex items-center gap-2 font-semibold text-slate-900">{platform?.branding?.logo_url ? <img src={platform.branding.logo_url} alt="" className="h-8 w-auto" /> : <Globe2 className="size-6 text-brand-ink" aria-hidden />}{platform?.name}</Link>
          <nav className="flex items-center gap-2 text-sm">
            <a href="#plans" className="hidden rounded-lg px-3 py-2 hover:bg-slate-50 sm:block">Plans</a>
            {consoleLink ? <Link to={consoleLink} className="rounded-lg bg-brand px-4 py-2 font-medium text-on-brand">Open console</Link> : (
              <>
                <Link to="/login" className="rounded-lg px-3 py-2 hover:bg-slate-50">Sign in</Link>
                {platform?.self_registration && <Link to="/signup" className="rounded-lg bg-brand px-4 py-2 font-medium text-on-brand">Register your agency</Link>}
              </>
            )}
          </nav>
        </div>
      </header>
      <main>
        {platform && !platform.installed && (
          <div className="bg-amber-50 px-4 py-3 text-center text-sm text-amber-900">This platform has not been set up yet. <Link to="/setup" className="font-medium underline">Open the setup guide</Link>.</div>
        )}
        <section className="hero-pattern bg-brand-secondary px-4 py-24 text-white">
          <div className="mx-auto max-w-4xl text-center">
            <h1 className="text-4xl font-bold tracking-tight sm:text-5xl">Run your travel agency online, under your own brand</h1>
            <p className="mx-auto mt-6 max-w-2xl text-lg text-white/75">A white-label platform for travel agencies: a branded website, enquiry handling, customer records and team management, with each agency's data kept separate.</p>
            <div className="mt-10 flex flex-wrap justify-center gap-3">
              {platform?.self_registration && <Link to="/signup" className="rounded-lg bg-surface px-6 py-3 font-semibold text-slate-900">Register your agency</Link>}
              <a href="#plans" className="rounded-lg border border-white/30 px-6 py-3 font-semibold">See plans</a>
            </div>
          </div>
        </section>
        <section className="mx-auto max-w-6xl px-4 py-20">
          <h2 className="text-center text-3xl font-bold text-slate-900">What's included</h2>
          <div className="mt-12 grid gap-8 sm:grid-cols-2 lg:grid-cols-3">
            {features.map((f) => (
              <div key={f.title} className="rounded-xl border border-slate-200 p-6">
                <f.icon className="size-8 text-brand-ink" aria-hidden />
                <h3 className="mt-4 font-semibold text-slate-900">{f.title}</h3>
                <p className="mt-2 text-sm text-slate-600">{f.text}</p>
              </div>
            ))}
          </div>
        </section>
        <section id="plans" className="bg-slate-50 px-4 py-20">
          <div className="mx-auto max-w-6xl">
            <h2 className="text-center text-3xl font-bold text-slate-900">Plans</h2>
            {plans.isPending ? <div className="mt-8"><Spinner /></div> : plans.isError ? <p className="mt-8 text-center text-slate-500">Plans could not be loaded.</p> : (
              <div className="mt-12 grid gap-6 md:grid-cols-2 lg:grid-cols-4">
                {plans.data.map((p) => (
                  <div key={p.key} className="flex flex-col rounded-xl border border-slate-200 bg-surface p-6">
                    <h3 className="font-semibold text-slate-900">{p.name}</h3>
                    {p.description && <p className="mt-1 text-sm text-slate-500">{p.description}</p>}
                    <p className="mt-4 text-3xl font-bold text-slate-900">{Number(p.price_monthly) === 0 ? 'Free' : formatMoney(p.price_monthly, p.currency)}{Number(p.price_monthly) > 0 && <span className="text-sm font-normal text-slate-500"> / month</span>}</p>
                    {p.trial_days > 0 && <Badge tone="blue">{p.trial_days}-day trial</Badge>}
                    <ul className="mt-6 flex-1 space-y-2 text-sm text-slate-600">
                      <li className="flex gap-2"><CheckCircle2 className="size-4 shrink-0 text-emerald-600" aria-hidden />{p.max_staff ? `Up to ${p.max_staff} staff accounts` : 'Unlimited staff accounts'}</li>
                      <li className="flex gap-2"><CheckCircle2 className="size-4 shrink-0 text-emerald-600" aria-hidden />{p.services ? `${p.services.length} travel services` : 'All travel services'}</li>
                      <li className="flex gap-2"><CheckCircle2 className="size-4 shrink-0 text-emerald-600" aria-hidden />{p.custom_domain_allowed ? 'Custom domain' : 'Platform subdomain'}</li>
                    </ul>
                  </div>
                ))}
              </div>
            )}
          </div>
        </section>
      </main>
      <footer className="border-t border-slate-100 px-4 py-8 text-center text-sm text-slate-500">
        © {new Date().getFullYear()} {platform?.name}
        {platform?.support?.email && <> · <a className="hover:text-slate-700" href={`mailto:${platform.support.email}`}>{platform.support.email}</a></>}
        {platform?.support?.phone && <> · {platform.support.phone}</>}
      </footer>
    </div>
  )
}
