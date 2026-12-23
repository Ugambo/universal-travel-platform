import type { ReactNode } from 'react'
import { Link } from 'react-router'
import { useSite } from '../site/SiteProvider'

export function AuthCard({ title, subtitle, children, footer }: { title: string; subtitle?: ReactNode; children: ReactNode; footer?: ReactNode }) {
  const site = useSite()
  const brand = site.kind === 'platform' ? site.platform.name : site.agency.name
  const logo = site.kind === 'agency' ? site.settings.branding.logo_url : null
  const wrapper = site.kind === 'agency' ? 'py-16' : 'min-h-screen py-16 bg-slate-50'
  return (
    <main className={`flex items-center justify-center px-4 ${wrapper}`}>
      <div className="w-full max-w-md">
        {site.kind !== 'agency' && (
          <Link to="/" className="mb-6 flex items-center justify-center gap-2 text-lg font-semibold text-slate-900">
            {logo ? <img src={logo} alt="" className="h-8" /> : null}{brand}
          </Link>
        )}
        <div className="rounded-2xl border border-slate-200 bg-surface p-8 shadow-sm">
          <h1 className="text-2xl font-semibold tracking-tight text-slate-900">{title}</h1>
          {subtitle && <p className="mt-1 text-sm text-slate-500">{subtitle}</p>}
          <div className="mt-6">{children}</div>
        </div>
        {footer && <div className="mt-4 text-center text-sm text-slate-600">{footer}</div>}
      </div>
    </main>
  )
}
