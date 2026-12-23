import { NavLink, Outlet } from 'react-router'
import { KeyRound, Luggage, Stamp, UserRound, Users } from 'lucide-react'
import { cx } from '../../components/ui'
import { useSession } from '../auth/session'
import { useAgencySite } from '../site/SiteProvider'

export default function AccountLayout() {
  const { data: session } = useSession()
  const { services } = useAgencySite()
  const items = [
    { to: '/account/bookings', label: 'Bookings', icon: Luggage },
    ...(services.some((s) => s.key === 'visa_assistance') ? [{ to: '/account/visa', label: 'Visa applications', icon: Stamp }] : []),
    { to: '/account/profile', label: 'Profile', icon: UserRound },
    { to: '/account/travellers', label: 'Saved travellers', icon: Users },
    { to: '/account/security', label: 'Password', icon: KeyRound },
  ]
  return (
    <div className="mx-auto max-w-6xl px-4 py-10 sm:px-6">
      <h1 className="text-2xl font-semibold text-slate-900">My account</h1>
      <p className="text-sm text-slate-500">Signed in as {session?.user.email}</p>
      <div className="mt-8 grid gap-8 md:grid-cols-4">
        <nav aria-label="Account" className="space-y-1">
          {items.map((i) => (
            <NavLink key={i.to} to={i.to} className={({ isActive }) => cx('flex items-center gap-2 rounded-lg px-3 py-2 text-sm font-medium', isActive ? 'bg-brand/10 text-brand' : 'text-slate-600 hover:bg-slate-100')}>
              <i.icon className="size-4" aria-hidden />{i.label}
            </NavLink>
          ))}
        </nav>
        <div className="md:col-span-3"><Outlet /></div>
      </div>
    </div>
  )
}
