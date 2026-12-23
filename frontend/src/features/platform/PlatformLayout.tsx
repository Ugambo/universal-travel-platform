import { useEffect } from 'react'
import { Link, Outlet } from 'react-router'
import { Activity, Building2, ClipboardList, CreditCard, Globe2, Landmark, LayoutDashboard, LifeBuoy, Megaphone, Repeat, Settings, UserCog } from 'lucide-react'
import { ConsoleBrand, ConsoleLayout, type NavGroup } from '../../components/layout/ConsoleLayout'
import { setDocumentMeta } from '../../lib/branding'
import { can, useSession } from '../auth/session'
import { useSite } from '../site/SiteProvider'
import { TwoFactorGate } from '../auth/MyAccountPage'

export default function PlatformLayout() {
  const { data: session } = useSession()
  const site = useSite()
  const name = site.kind === 'platform' ? site.platform.name : 'Platform'
  const logo = site.kind === 'platform' ? site.platform.branding?.logo_url ?? null : null
  useEffect(() => setDocumentMeta({ title: `${name} · Platform console`, noindex: true, site: true }), [name])

  const groups: NavGroup[] = [
    { items: [
      ...(can(session, 'platform.dashboard.view') ? [{ to: '/platform', label: 'Overview', icon: LayoutDashboard, end: true }] : []),
      ...(can(session, 'platform.agencies.view') ? [{ to: '/platform/agencies', label: 'Agencies', icon: Building2 }] : []),
      ...(can(session, 'platform.plans.manage') || can(session, 'platform.agencies.view') ? [{ to: '/platform/plans', label: 'Plans', icon: CreditCard }] : []),
      ...(can(session, 'platform.subscriptions.manage') ? [{ to: '/platform/subscriptions', label: 'Subscriptions', icon: Repeat }] : []),
      ...(can(session, 'platform.support.manage') ? [{ to: '/platform/support', label: 'Support requests', icon: LifeBuoy }] : []),
    ] },
    { label: 'Platform', items: [
      ...(can(session, 'platform.notifications.manage') ? [{ to: '/platform/notices', label: 'Notices', icon: Megaphone }] : []),
      ...(can(session, 'platform.agencies.view') ? [{ to: '/platform/domains', label: 'Domains', icon: Globe2 }] : []),
      ...(can(session, 'platform.settings.manage') ? [{ to: '/platform/payment-gateways', label: 'Payment gateways', icon: Landmark }] : []),
      ...(can(session, 'platform.users.manage') ? [{ to: '/platform/users', label: 'Administrators', icon: UserCog }] : []),
      ...(can(session, 'platform.settings.manage') ? [{ to: '/platform/settings', label: 'Settings', icon: Settings }] : []),
      ...(can(session, 'platform.audit.view') ? [{ to: '/platform/audit-log', label: 'Audit log', icon: ClipboardList }] : []),
      ...(can(session, 'platform.system.view') ? [{ to: '/platform/system', label: 'System status', icon: Activity }] : []),
    ] },
  ]
  const brand = logo ? <ConsoleBrand name={name} logo={logo} to="/platform" /> : <Link to="/platform" className="flex items-center gap-2 font-semibold text-slate-900"><Globe2 className="size-5 text-brand-ink" aria-hidden />{name}</Link>
  if (session?.two_factor?.required_by_platform && !session.two_factor.enabled) {
    return <ConsoleLayout groups={[]} brand={brand}><TwoFactorGate who={name} /></ConsoleLayout>
  }
  return (
    <ConsoleLayout groups={groups} accountTo="/platform/account"
      brand={brand}
      topbar={<span className="text-sm text-slate-500">Platform console</span>}>
      <Outlet />
    </ConsoleLayout>
  )
}
