import { NavLink, Outlet } from 'react-router'
import { KeyRound, Luggage, Stamp, UserRound, Users } from 'lucide-react'
import { cx } from '../../components/ui'
import { Avatar } from '../auth/ProfilePhoto'
import { useSession } from '../auth/session'
import { useAgencySite } from '../site/SiteProvider'
import { useT } from '../../i18n/core'

export default function AccountLayout() {
  const t = useT()
  const { data: session } = useSession()
  const { services } = useAgencySite()
  const items = [
    { to: '/account/bookings', label: t('Bookings'), icon: Luggage },
    ...(services.some((s) => s.key === 'visa_assistance') ? [{ to: '/account/visa', label: t('Visa applications'), icon: Stamp }] : []),
    { to: '/account/profile', label: t('Profile'), icon: UserRound },
    { to: '/account/travellers', label: t('Saved travellers'), icon: Users },
    { to: '/account/security', label: t('Password'), icon: KeyRound },
  ]
  return (
    <div className="mx-auto max-w-6xl px-4 py-10 sm:px-6">
      <div className="flex items-center gap-4">
        {session && <Avatar name={session.user.name} url={session.user.avatar_url} size="md" />}
        <div>
          <h1 className="text-2xl font-semibold text-slate-900">{t('My account')}</h1>
          <p className="text-sm text-slate-500">{t('Signed in as')} {session?.user.email}</p>
        </div>
      </div>
      <div className="mt-8 grid gap-8 md:grid-cols-4">
        <nav aria-label={t('Account')} className="-mx-4 flex gap-1 overflow-x-auto px-4 pb-1 md:mx-0 md:block md:space-y-1 md:px-0 md:pb-0">
          {items.map((i) => (
            <NavLink key={i.to} to={i.to} className={({ isActive }) => cx('flex shrink-0 items-center gap-2 whitespace-nowrap rounded-lg px-3 py-2 text-sm font-medium', isActive ? 'bg-brand-soft text-brand-ink' : 'text-slate-600 hover:bg-slate-100')}>
              <i.icon className="size-4" aria-hidden />{i.label}
            </NavLink>
          ))}
        </nav>
        <div className="md:col-span-3"><Outlet /></div>
      </div>
    </div>
  )
}
