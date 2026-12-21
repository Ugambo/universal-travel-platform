import { useEffect } from 'react'
import { Link, Outlet } from 'react-router'
import { Building2, ClipboardList, Repeat, CreditCard, Globe2, LayoutDashboard } from 'lucide-react'
import { ConsoleLayout, type NavGroup } from '../../components/layout/ConsoleLayout'
import { setDocumentMeta } from '../../lib/branding'
import { can, useSession } from '../auth/session'
import { useSite } from '../site/SiteProvider'

export default function PlatformLayout() {
  const { data: session } = useSession()
  const site = useSite()
  const name = site.kind === 'platform' ? site.platform.name : 'Platform'
  useEffect(() => setDocumentMeta({ title: `${name} · Platform console`, noindex: true }), [name])

  const groups: NavGroup[] = [
    { items: [
      ...(can(session, 'platform.dashboard.view') ? [{ to: '/platform', label: 'Overview', icon: LayoutDashboard, end: true }] : []),
      ...(can(session, 'platform.agencies.view') ? [{ to: '/platform/agencies', label: 'Agencies', icon: Building2 }] : []),
      ...(can(session, 'platform.plans.manage') || can(session, 'platform.agencies.view') ? [{ to: '/platform/plans', label: 'Plans', icon: CreditCard }] : []),
      ...(can(session, 'platform.subscriptions.manage') ? [{ to: '/platform/subscriptions', label: 'Subscriptions', icon: Repeat }] : []),
      ...(can(session, 'platform.audit.view') ? [{ to: '/platform/audit-log', label: 'Audit log', icon: ClipboardList }] : []),
    ] },
  ]
  return (
    <ConsoleLayout groups={groups}
      brand={<Link to="/platform" className="flex items-center gap-2 font-semibold text-slate-900"><Globe2 className="size-5 text-brand" aria-hidden />{name}</Link>}
      topbar={<span className="text-sm text-slate-500">Platform console</span>}>
      <Outlet />
    </ConsoleLayout>
  )
}
