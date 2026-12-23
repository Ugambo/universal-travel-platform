import { useEffect, useState } from 'react'
import { Link, NavLink, Outlet, ScrollRestoration } from 'react-router'
import { Mail, MapPin, Menu, MessageCircle, Phone, X } from 'lucide-react'
import { cx } from '../../components/ui'
import { RouteAnnouncer } from '../../components/layout/RouteAnnouncer'
import { useAgencySite } from '../site/SiteProvider'
import { useSession } from '../auth/session'
import { useHasPackages } from './catalogue'
import { LanguageSwitcher, useLanguage } from '../../i18n'
import { ThemeToggle } from '../../components/ThemeToggle'

export function whatsappLink(number: string, text?: string) {
  const digits = number.replace(/[^0-9]/g, '')
  return `https://wa.me/${digits}${text ? `?text=${encodeURIComponent(text)}` : ''}`
}

export function PublicLayout() {
  const site = useAgencySite()
  const { agency, settings } = site
  const { data: session } = useSession()
  const [open, setOpen] = useState(false)
  const hasPackages = useHasPackages()
  const { lang, t } = useLanguage()
  // Only the public pages follow the website language; staff screens stay English.
  useEffect(() => {
    document.documentElement.lang = lang
    return () => { document.documentElement.lang = 'en' }
  }, [lang])
  const nav = [
    { to: '/', label: t('Home'), end: true },
    ...(hasPackages ? [{ to: '/packages', label: t('Packages') }, { to: '/destinations', label: t('Destinations') }] : []),
    { to: '/services', label: t('Services') },
    ...(settings.website.about_summary ? [{ to: '/about', label: t('About') }] : []),
    { to: '/contact', label: t('Contact') },
  ]
  const account = session?.user.type === 'customer' ? { to: '/account', label: t('My account') } : session?.user.type === 'staff' ? { to: '/admin', label: t('Dashboard') } : { to: '/login', label: t('Sign in') }
  const social = Object.entries(settings.social).filter(([, url]) => url) as [string, string][]
  const socialLabels: Record<string, string> = { facebook: 'Facebook', instagram: 'Instagram', x: 'X', linkedin: 'LinkedIn', youtube: 'YouTube', tiktok: 'TikTok' }

  return (
    <div className="flex min-h-screen flex-col">
      <a href="#main" className="sr-only focus:not-sr-only focus:absolute focus:left-4 focus:top-4 focus:z-50 focus:rounded focus:bg-surface focus:px-3 focus:py-2">{t('Skip to content')}</a>
      <header className="sticky top-0 z-40 border-b border-slate-200/70 bg-surface/90 backdrop-blur">
        <div className="mx-auto flex h-16 max-w-7xl items-center justify-between px-4 sm:px-6">
          <Link to="/" className="flex items-center gap-2 font-semibold tracking-tight text-slate-900">
            {settings.branding.logo_url ? <img src={settings.branding.logo_url} alt={agency.name} className="brand-logo h-9 w-auto" /> : <span className="text-lg">{agency.name}</span>}
          </Link>
          <nav aria-label="Main" className="hidden items-center gap-1 md:flex">
            {nav.map((n) => (
              <NavLink key={n.to} to={n.to} end={n.end} className={({ isActive }) => cx('rounded-lg px-3 py-2 text-sm font-medium', isActive ? 'bg-brand-soft text-brand-ink' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900')}>{n.label}</NavLink>
            ))}
            <LanguageSwitcher className="ml-2 flex items-center gap-1" />
            <ThemeToggle />
            <Link to={account.to} className="ml-2 rounded-lg bg-brand px-4 py-2 text-sm font-medium text-on-brand hover:brightness-110">{account.label}</Link>
          </nav>
          <div className="flex items-center gap-1 md:hidden">
          <LanguageSwitcher className="flex items-center gap-1" />
          <ThemeToggle />
          <button type="button" className="rounded-lg p-2 text-slate-700 hover:bg-slate-100" onClick={() => setOpen(!open)} aria-expanded={open} aria-controls="mobile-nav" aria-label={t('Toggle menu')}>
            {open ? <X className="size-6" /> : <Menu className="size-6" />}
          </button>
          </div>
        </div>
        {open && (
          <nav id="mobile-nav" aria-label="Mobile" className="border-t border-slate-100 px-4 pb-4 md:hidden">
            {[...nav, account].map((n) => (
              <NavLink key={n.to} to={n.to} onClick={() => setOpen(false)} className="block rounded-lg px-3 py-2 text-slate-700 hover:bg-slate-50">{n.label}</NavLink>
            ))}
          </nav>
        )}
      </header>

      <RouteAnnouncer />
      <main id="main" className="flex-1"><Outlet /></main>

      <footer className="bg-brand-secondary text-white/80">
        <div className="mx-auto grid max-w-7xl gap-10 px-4 py-14 sm:px-6 md:grid-cols-4">
          <div className="md:col-span-2">
            <p className="text-lg font-semibold text-white">{agency.name}</p>
            {(settings.website.footer_text || settings.website.tagline) && <p className="mt-3 max-w-md text-sm">{settings.website.footer_text || settings.website.tagline}</p>}
            {social.length > 0 && (
              <div className="mt-5 flex flex-wrap gap-2">
                {social.map(([network, url]) => (
                  <a key={network} href={url} target="_blank" rel="noopener noreferrer" className="rounded-full bg-white/10 px-3 py-1.5 text-xs font-medium hover:bg-white/20">{socialLabels[network] ?? network}</a>
                ))}
              </div>
            )}
          </div>
          <div>
            <p className="font-semibold text-white">{t('Services')}</p>
            <ul className="mt-3 space-y-2 text-sm">
              {site.services.slice(0, 6).map((s) => <li key={s.key}><Link className="hover:text-white" to={`/services/${s.key}`}>{s.name}</Link></li>)}
            </ul>
          </div>
          <div>
            <p className="font-semibold text-white">{t('Contact')}</p>
            <ul className="mt-3 space-y-2 text-sm">
              {agency.contact.address.length > 0 && <li className="flex gap-2"><MapPin className="mt-0.5 size-4 shrink-0" aria-hidden />{agency.contact.address.join(', ')}</li>}
              {agency.contact.phone && <li className="flex gap-2"><Phone className="mt-0.5 size-4 shrink-0" aria-hidden /><a href={`tel:${agency.contact.phone}`} className="hover:text-white">{agency.contact.phone}</a></li>}
              {agency.contact.email && <li className="flex gap-2"><Mail className="mt-0.5 size-4 shrink-0" aria-hidden /><a href={`mailto:${agency.contact.email}`} className="break-all hover:text-white">{agency.contact.email}</a></li>}
            </ul>
          </div>
        </div>
        <div className="border-t border-white/10 py-5 text-center text-xs text-white/60">© {new Date().getFullYear()} {agency.name}. {t('All rights reserved.')}</div>
      </footer>

      {agency.contact.whatsapp && (
        <a href={whatsappLink(agency.contact.whatsapp, t('Hello {agency}, I would like to make an enquiry.', { agency: agency.name }))} target="_blank" rel="noopener noreferrer"
          className="fixed bottom-5 right-5 z-40 flex items-center gap-2 rounded-full bg-[#25D366] px-4 py-3 font-medium text-white shadow-lg hover:brightness-105" aria-label={t('Chat with us on WhatsApp')}>
          <MessageCircle className="size-5" aria-hidden /><span className="hidden sm:inline">WhatsApp</span>
        </a>
      )}
      <ScrollRestoration />
    </div>
  )
}
