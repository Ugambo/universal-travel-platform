import { useEffect, useState, type FocusEvent, type MouseEvent, type ReactNode } from 'react'
import { Link, NavLink, Outlet, useLocation, useNavigate } from 'react-router'
import { LogOut, Menu, PanelLeftClose, PanelLeftOpen, UserCog, X, type LucideIcon } from 'lucide-react'
import { cx } from '../ui'
import { RouteAnnouncer } from './RouteAnnouncer'
import { ThemeToggle } from '../ThemeToggle'
import { Avatar } from '../../features/auth/ProfilePhoto'
import { useAuthActions, useSession } from '../../features/auth/session'

export interface NavItem { to: string; label: string; icon: LucideIcon; end?: boolean }
export interface NavGroup { label?: string; items: NavItem[] }

const COLLAPSED_KEY = 'utp-sidebar-collapsed'
const readCollapsed = () => { try { return localStorage.getItem(COLLAPSED_KEY) === '1' } catch { return false } }

/**
 * Professional SaaS shell: sidebar, top bar, user menu. Used by agency and platform consoles.
 * On large screens the sidebar collapses to a rail of icons (remembered in this browser); each
 * icon keeps its name for screen readers and shows it in a tooltip on hover or keyboard focus.
 */
export function ConsoleLayout({ brand, groups, topbar, children, accountTo }: { brand: ReactNode; groups: NavGroup[]; topbar?: ReactNode; children?: ReactNode; accountTo?: string }) {
  const [open, setOpen] = useState(false)
  const [collapsed, setCollapsed] = useState(readCollapsed)
  const [tip, setTip] = useState<{ label: string; top: number } | null>(null)
  const { data: session } = useSession()
  const { logout } = useAuthActions()
  const navigate = useNavigate()
  const { pathname } = useLocation()

  useEffect(() => { setOpen(false); setTip(null) }, [pathname])
  useEffect(() => {
    if (!open) return
    const onKey = (e: KeyboardEvent) => e.key === 'Escape' && setOpen(false)
    document.addEventListener('keydown', onKey)
    return () => document.removeEventListener('keydown', onKey)
  }, [open])

  const toggle = () => {
    const next = !collapsed
    setCollapsed(next)
    setTip(null)
    try { localStorage.setItem(COLLAPSED_KEY, next ? '1' : '0') } catch { /* storage blocked */ }
  }

  const showTip = (label: string) => (e: MouseEvent<HTMLElement> | FocusEvent<HTMLElement>) => {
    const r = e.currentTarget.getBoundingClientRect()
    setTip({ label, top: r.top + r.height / 2 })
  }

  const nav = (rail: boolean) => (
    <nav aria-label="Console" className={cx('flex min-h-0 flex-1 flex-col overflow-y-auto overflow-x-hidden py-4', rail ? 'gap-3 px-2' : 'gap-5 px-3')} onScroll={() => setTip(null)}>
      {groups.filter((g) => g.items.length).map((g, i) => (
        <div key={g.label ?? i}>
          {g.label && (rail
            ? i > 0 && <hr className="mx-2 mb-3 border-slate-200" />
            : <p className="mb-1.5 px-3 text-[11px] font-semibold uppercase tracking-[0.08em] text-slate-500">{g.label}</p>)}
          <ul className="space-y-0.5">
            {g.items.map((item) => (
              <li key={item.to}>
                <NavLink to={item.to} end={item.end} onClick={() => setOpen(false)}
                  aria-label={rail ? item.label : undefined}
                  onMouseEnter={rail ? showTip(item.label) : undefined} onMouseLeave={rail ? () => setTip(null) : undefined}
                  onFocus={rail ? showTip(item.label) : undefined} onBlur={rail ? () => setTip(null) : undefined}
                  className={({ isActive }) => cx(
                    'group flex items-center rounded-lg text-sm font-medium transition-colors',
                    rail ? 'justify-center p-2.5' : 'gap-3 px-3 py-2',
                    isActive ? 'bg-brand-soft text-brand-ink' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900',
                  )}>
                  {({ isActive }) => <>
                    <item.icon className={cx('size-[18px] shrink-0', isActive ? 'text-brand-ink' : 'text-slate-500 group-hover:text-slate-700')} aria-hidden />
                    {!rail && <span className="truncate">{item.label}</span>}
                  </>}
                </NavLink>
              </li>
            ))}
          </ul>
        </div>
      ))}
    </nav>
  )

  return (
    <div className="min-h-screen bg-page">
      <a href="#main" className="sr-only focus:not-sr-only focus:fixed focus:left-4 focus:top-4 focus:z-50 focus:rounded focus:bg-surface focus:px-3 focus:py-2 focus:shadow">Skip to content</a>

      <aside data-collapsed={collapsed} className={cx('group/side fixed inset-y-0 left-0 z-30 hidden flex-col border-r border-slate-200 bg-surface transition-[width] duration-200 lg:flex', collapsed ? 'w-[4.5rem]' : 'w-64')}>
        <div className={cx('flex h-16 shrink-0 items-center border-b border-slate-200/70', collapsed ? 'justify-center px-2' : 'px-5')}>{brand}</div>
        {nav(collapsed)}
        <div className={cx('shrink-0 border-t border-slate-200/70 p-2', collapsed && 'flex justify-center')}>
          <button type="button" onClick={toggle} aria-expanded={!collapsed} aria-label={collapsed ? 'Expand sidebar' : 'Collapse sidebar'}
            onMouseEnter={collapsed ? showTip('Expand sidebar') : undefined} onMouseLeave={() => setTip(null)}
            onFocus={collapsed ? showTip('Expand sidebar') : undefined} onBlur={() => setTip(null)}
            className={cx('flex items-center gap-3 rounded-lg text-sm font-medium text-slate-500 transition-colors hover:bg-slate-100 hover:text-slate-900', collapsed ? 'p-2.5' : 'w-full px-3 py-2')}>
            {collapsed ? <PanelLeftOpen className="size-[18px]" aria-hidden /> : <><PanelLeftClose className="size-[18px]" aria-hidden />Collapse sidebar</>}
          </button>
        </div>
      </aside>
      {tip && collapsed && (
        <div role="tooltip" className="pointer-events-none fixed left-[4.9rem] z-50 hidden -translate-y-1/2 whitespace-nowrap rounded-md bg-slate-900 px-2.5 py-1.5 text-xs font-medium text-slate-50 shadow-lg lg:block" style={{ top: tip.top }}>
          {tip.label}
        </div>
      )}

      {open && (
        <div className="fixed inset-0 z-40 lg:hidden">
          <div className="absolute inset-0 bg-black/50" onClick={() => setOpen(false)} />
          <aside className="absolute inset-y-0 left-0 flex w-72 max-w-[85vw] flex-col bg-surface shadow-xl">
            <div className="flex h-16 shrink-0 items-center justify-between gap-2 border-b border-slate-200/70 px-5">{brand}<button className="rounded-lg p-2 text-slate-500 hover:bg-slate-100" onClick={() => setOpen(false)} aria-label="Close menu"><X className="size-5" /></button></div>
            {nav(false)}
          </aside>
        </div>
      )}

      <div className={cx('transition-[padding] duration-200', collapsed ? 'lg:pl-[4.5rem]' : 'lg:pl-64')}>
        <header className="sticky top-0 z-20 flex h-16 items-center gap-3 border-b border-slate-200 bg-surface/85 px-4 backdrop-blur sm:px-6">
          <button className="rounded-lg p-2 text-slate-600 hover:bg-slate-100 lg:hidden" onClick={() => setOpen(true)} aria-label="Open menu" aria-expanded={open}><Menu className="size-5" /></button>
          <div className="flex min-w-0 flex-1 items-center gap-3">{topbar}</div>
          <div className="flex items-center gap-1 sm:gap-2">
            <ThemeToggle />
            {session && <>
              <div className="ml-1 hidden text-right text-sm sm:block">
                <p className="font-medium text-slate-900">{session.user.name}</p>
                <p className="text-xs text-slate-500">{session.user.email}</p>
              </div>
              <Avatar name={session.user.name} url={session.user.avatar_url} />
              {accountTo && (
                <Link to={accountTo} className="rounded-lg p-2 text-slate-500 hover:bg-slate-100 hover:text-slate-900" aria-label="My account" title="My account">
                  <UserCog className="size-5" />
                </Link>
              )}
              <button className="rounded-lg p-2 text-slate-500 hover:bg-slate-100 hover:text-slate-900" aria-label="Sign out" title="Sign out"
                onClick={async () => { await logout(); navigate('/login', { replace: true }) }}>
                <LogOut className="size-5" />
              </button>
            </>}
          </div>
        </header>
        <RouteAnnouncer />
        <main id="main" className="mx-auto max-w-7xl px-4 py-8 sm:px-6 lg:px-8">{children ?? <Outlet />}</main>
      </div>
    </div>
  )
}

/** Agency or platform name with its logo. In the collapsed rail only the logo (or initial) shows. */
export function ConsoleBrand({ name, logo, to = '/' }: { name: string; logo?: string | null; to?: string }) {
  return (
    <Link to={to} className="flex min-w-0 items-center gap-2.5 font-semibold text-slate-900">
      {logo
        ? <img src={logo} alt="" className="brand-logo h-7 w-auto max-w-40 object-contain object-left group-data-[collapsed=true]/side:max-w-10" />
        : <span className="flex size-8 shrink-0 items-center justify-center rounded-lg bg-brand text-sm text-on-brand shadow-sm">{name.slice(0, 1)}</span>}
      <span className="truncate group-data-[collapsed=true]/side:sr-only">{name}</span>
    </Link>
  )
}
