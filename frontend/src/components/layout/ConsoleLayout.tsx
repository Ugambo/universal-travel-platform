import { useState, type ReactNode } from 'react'
import { Link, NavLink, Outlet, useNavigate } from 'react-router'
import { LogOut, Menu, UserCog, X, type LucideIcon } from 'lucide-react'
import { cx } from '../ui'
import { RouteAnnouncer } from './RouteAnnouncer'
import { useAuthActions, useSession } from '../../features/auth/session'

export interface NavItem { to: string; label: string; icon: LucideIcon; end?: boolean }
export interface NavGroup { label?: string; items: NavItem[] }

/** Professional SaaS shell: sidebar, top bar, user menu. Used by agency and platform consoles. */
export function ConsoleLayout({ brand, groups, topbar, children, accountTo }: { brand: ReactNode; groups: NavGroup[]; topbar?: ReactNode; children?: ReactNode; accountTo?: string }) {
  const [open, setOpen] = useState(false)
  const { data: session } = useSession()
  const { logout } = useAuthActions()
  const navigate = useNavigate()

  const sidebar = (
    <nav aria-label="Console" className="flex min-h-0 flex-1 flex-col gap-6 overflow-y-auto px-3 py-5">
      {groups.filter((g) => g.items.length).map((g, i) => (
        <div key={g.label ?? i}>
          {g.label && <p className="mb-2 px-3 text-xs font-semibold uppercase tracking-wider text-slate-500">{g.label}</p>}
          <ul className="space-y-0.5">
            {g.items.map((item) => (
              <li key={item.to}>
                <NavLink to={item.to} end={item.end} onClick={() => setOpen(false)}
                  className={({ isActive }) => cx('flex items-center gap-3 rounded-lg px-3 py-2 text-sm font-medium', isActive ? 'bg-brand/10 text-brand' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900')}>
                  <item.icon className="size-4" aria-hidden />{item.label}
                </NavLink>
              </li>
            ))}
          </ul>
        </div>
      ))}
    </nav>
  )

  return (
    <div className="min-h-screen bg-slate-50">
      <a href="#main" className="sr-only focus:not-sr-only focus:fixed focus:left-4 focus:top-4 focus:z-50 focus:rounded focus:bg-white focus:px-3 focus:py-2 focus:shadow">Skip to content</a>
      <aside className="fixed inset-y-0 left-0 hidden w-64 flex-col border-r border-slate-200 bg-white lg:flex">
        <div className="flex h-16 shrink-0 items-center border-b border-slate-100 px-5">{brand}</div>
        {sidebar}
      </aside>
      {open && (
        <div className="fixed inset-0 z-40 lg:hidden">
          <div className="absolute inset-0 bg-slate-900/40" onClick={() => setOpen(false)} />
          <aside className="absolute inset-y-0 left-0 flex w-72 flex-col bg-white shadow-xl">
            <div className="flex h-16 shrink-0 items-center justify-between border-b border-slate-100 px-5">{brand}<button onClick={() => setOpen(false)} aria-label="Close menu"><X className="size-5" /></button></div>
            {sidebar}
          </aside>
        </div>
      )}
      <div className="lg:pl-64">
        <header className="sticky top-0 z-30 flex h-16 items-center gap-3 border-b border-slate-200 bg-white/90 px-4 backdrop-blur sm:px-6">
          <button className="rounded-lg p-2 lg:hidden" onClick={() => setOpen(true)} aria-label="Open menu"><Menu className="size-5" /></button>
          <div className="flex flex-1 items-center gap-3">{topbar}</div>
          {session && (
            <div className="flex items-center gap-3">
              <div className="hidden text-right text-sm sm:block">
                <p className="font-medium text-slate-900">{session.user.name}</p>
                <p className="text-xs text-slate-500">{session.user.email}</p>
              </div>
              <span className="flex size-9 items-center justify-center rounded-full bg-brand text-sm font-semibold text-on-brand" aria-hidden>{session.user.name.slice(0, 1).toUpperCase()}</span>
              {accountTo && (
                <Link to={accountTo} className="rounded-lg p-2 text-slate-500 hover:bg-slate-100" aria-label="My account" title="My account">
                  <UserCog className="size-5" />
                </Link>
              )}
              <button className="rounded-lg p-2 text-slate-500 hover:bg-slate-100" aria-label="Sign out" title="Sign out"
                onClick={async () => { await logout(); navigate('/login', { replace: true }) }}>
                <LogOut className="size-5" />
              </button>
            </div>
          )}
        </header>
        <RouteAnnouncer />
        <main id="main" className="mx-auto max-w-7xl px-4 py-8 sm:px-6">{children ?? <Outlet />}</main>
      </div>
    </div>
  )
}

export function ConsoleBrand({ name, logo, to = '/' }: { name: string; logo?: string | null; to?: string }) {
  return (
    <Link to={to} className="flex min-w-0 items-center gap-2 font-semibold text-slate-900">
      {logo ? <img src={logo} alt="" className="h-7 w-auto" /> : <span className="flex size-7 items-center justify-center rounded-lg bg-brand text-xs text-on-brand">{name.slice(0, 1)}</span>}
      <span className="truncate">{name}</span>
    </Link>
  )
}
