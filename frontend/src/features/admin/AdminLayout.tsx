import { useEffect } from 'react'
import { useQueryClient } from '@tanstack/react-query'
import { Navigate, Outlet } from 'react-router'
import { BedDouble, Building2, ClipboardList, CreditCard, Landmark, Gem, Globe2, Inbox, LifeBuoy, Luggage, Map as MapIcon, Package, LayoutDashboard, Plane, PlugZap, Palette, PenSquare, Settings, ShieldCheck, Shapes, Stamp, Umbrella, Users, UsersRound, FileSpreadsheet } from 'lucide-react'
import { ConsoleBrand, ConsoleLayout, type NavGroup } from '../../components/layout/ConsoleLayout'
import { Alert, Badge, FullPageMessage, Select, Spinner } from '../../components/ui'
import { activeAgency, toApiError } from '../../lib/api'
import { applyBranding, setDocumentMeta } from '../../lib/branding'
import { useSession } from '../auth/session'
import { useSite } from '../site/SiteProvider'
import { AdminContext, useAgencyContextQuery } from './context'
import { PlatformNotices } from './Notices'
import { TwoFactorGate } from '../auth/MyAccountPage'

export default function AdminLayout() {
  const site = useSite()
  const { data: session } = useSession()
  const qc = useQueryClient()
  const isCentral = site.kind === 'platform'

  // On the central host, pick an agency the user belongs to (server re-verifies membership).
  const memberships = session?.memberships ?? []
  if (isCentral && memberships.length && !memberships.some((m) => m.agency.uuid === activeAgency.get())) {
    activeAgency.set(memberships[0].agency.uuid)
  }
  const query = useAgencyContextQuery()

  useEffect(() => {
    setDocumentMeta({ title: query.data ? `${query.data.agency.name} · Admin` : 'Admin', noindex: true, site: true })
    if (query.data) applyBranding(query.data.settings.branding)
  }, [query.data])

  if (isCentral && memberships.length === 0) {
    return <FullPageMessage title="No agency access">Your account is not a member of any agency yet. Ask an agency owner to invite you.</FullPageMessage>
  }
  // The agency requires two-step sign-in and this person has not set it up: only the setup is available.
  const activeUuid = site.kind === 'agency' ? site.agency.uuid : activeAgency.get()
  const active = memberships.find((m) => m.agency.uuid === activeUuid)
  const setupError = query.isError && toApiError(query.error).code === 'two_factor_setup_required'
  if ((active?.agency.require_two_factor && !session?.two_factor?.enabled) || setupError) {
    const name = active?.agency.name ?? (site.kind === 'agency' ? site.agency.name : 'This agency')
    return <ConsoleLayout brand={<ConsoleBrand name={name} to="/admin" />} groups={[]}><TwoFactorGate who={name} /></ConsoleLayout>
  }
  if (query.isPending) return <FullPageMessage><Spinner label="Loading agency" /></FullPageMessage>
  if (query.isError) {
    const err = toApiError(query.error)
    if (err.status === 401) return <Navigate to="/login?portal=staff" replace />
    return <FullPageMessage title="Unable to open the dashboard">{err.message}</FullPageMessage>
  }

  const ctx = query.data
  const can = (p: string) => ctx.permissions.includes(p)
  const groups: NavGroup[] = [
    { items: [{ to: '/admin', label: 'Dashboard', icon: LayoutDashboard, end: true }] },
    { label: 'Operations', items: [
      ...(can('bookings.view') ? [{ to: '/admin/bookings', label: 'Bookings', icon: Luggage }] : []),
      ...(can('bookings.view') && ctx.services.some((s) => s.key === 'flights' && s.enabled) ? [{ to: '/admin/flights', label: 'Flight requests', icon: Plane }] : []),
      ...(can('visa.manage') && ctx.services.some((s) => s.key === 'visa_assistance' && s.allowed_by_plan) ? [{ to: '/admin/visa/applications', label: 'Visa applications', icon: Stamp }] : []),
      ...(can('customers.view') || can('bookings.view') ? [{ to: '/admin/enquiries', label: 'Enquiries', icon: Inbox }] : []),
      ...(can('payments.view') || can('refunds.process') ? [{ to: '/admin/payments', label: 'Payments', icon: CreditCard }] : []),
      ...(can('customers.view') ? [{ to: '/admin/customers', label: 'Customers', icon: UsersRound }] : []),
      ...(can('reports.view') && (can('bookings.view') || can('payments.view')) ? [{ to: '/admin/exports', label: 'Exports', icon: FileSpreadsheet }] : []),
    ] },
    { label: 'Catalogue', items: [
      ...(can('packages.manage') ? [{ to: '/admin/packages', label: 'Tour packages', icon: Package }] : []),
      ...(can('destinations.manage') ? [{ to: '/admin/destinations', label: 'Destinations', icon: MapIcon }] : []),
      ...((can('services.manage') || can('bookings.view')) && ctx.services.some((s) => s.key === 'hotels' && s.allowed_by_plan) ? [{ to: '/admin/hotels', label: 'Hotels', icon: BedDouble }] : []),
      ...((can('services.manage') || can('visa.manage')) && ctx.services.some((s) => s.key === 'visa_assistance' && s.allowed_by_plan) ? [{ to: '/admin/visa/services', label: 'Visa services', icon: Stamp }] : []),
      ...((can('services.manage') || can('bookings.view')) && ctx.services.some((s) => s.key === 'travel_insurance' && s.allowed_by_plan) ? [{ to: '/admin/insurance', label: 'Insurance plans', icon: Umbrella }] : []),
    ] },
    { label: 'Website', items: [
      ...(can('appearance.manage') || can('settings.manage') ? [{ to: '/admin/website/branding', label: 'Appearance', icon: Palette }] : []),
      ...(can('content.manage') || can('settings.manage') ? [{ to: '/admin/website/content', label: 'Content & SEO', icon: PenSquare }] : []),
      { to: '/admin/services', label: 'Services', icon: Shapes },
      ...(can('settings.manage') ? [{ to: '/admin/domains', label: 'Domains', icon: Globe2 }] : []),
    ] },
    { label: 'Team', items: [
      ...(can('staff.view') || can('staff.manage') ? [{ to: '/admin/staff', label: 'Staff', icon: Users }] : []),
      ...(can('staff.view') || can('roles.manage') ? [{ to: '/admin/roles', label: 'Roles & permissions', icon: ShieldCheck }] : []),
    ] },
    { label: 'Agency', items: [
      { to: '/admin/settings', label: 'Agency settings', icon: Settings },
      ...(can('subscription.manage') ? [{ to: '/admin/subscription', label: 'Subscription', icon: Gem }] : []),
      ...(can('payment_gateways.manage') ? [{ to: '/admin/payment-settings', label: 'Payment settings', icon: Landmark }] : []),
      ...(can('integrations.manage') ? [{ to: '/admin/integrations', label: 'Integrations', icon: PlugZap }] : []),
      ...(can('audit.view') ? [{ to: '/admin/audit-log', label: 'Audit log', icon: ClipboardList }] : []),
      ...(can('support.request') ? [{ to: '/admin/support', label: 'Support', icon: LifeBuoy }] : []),
    ] },
  ]

  const switcher = isCentral && memberships.length > 1 ? (
    <label className="flex items-center gap-2 text-sm">
      <Building2 className="size-4 text-slate-500" aria-hidden />
      <span className="sr-only">Active agency</span>
      <Select className="w-56" value={ctx.agency.uuid} onChange={(e) => { activeAgency.set(e.target.value); qc.removeQueries({ predicate: (q) => q.queryKey[0] !== 'session' && q.queryKey[0] !== 'site' }); qc.invalidateQueries() }}>
        {memberships.map((m) => <option key={m.agency.uuid} value={m.agency.uuid}>{m.agency.name}</option>)}
      </Select>
    </label>
  ) : <span className="text-sm text-slate-500">{ctx.role.name}</span>

  return (
    <AdminContext.Provider value={ctx}>
      <ConsoleLayout brand={<ConsoleBrand name={ctx.agency.name} logo={ctx.settings.branding.logo_url} to="/admin" />} groups={groups} accountTo="/admin/account"
        topbar={<>{switcher}{ctx.agency.status !== 'active' && <Badge tone={ctx.agency.status === 'suspended' ? 'red' : 'yellow'}>{ctx.agency.status === 'pending_verification' ? 'Awaiting platform verification' : ctx.agency.status}</Badge>}</>}>
        {ctx.agency.status === 'pending_verification' && (
          <div className="mb-6"><Alert tone="info" title="Your agency is awaiting verification">You can configure everything now. Your public website goes live once the platform team verifies your agency.</Alert></div>
        )}
        <PlatformNotices agencyUuid={ctx.agency.uuid} />
        <Outlet />
      </ConsoleLayout>
    </AdminContext.Provider>
  )
}
