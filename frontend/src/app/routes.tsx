import { lazy, Suspense, type ReactNode } from 'react'
import { createBrowserRouter, Navigate, type RouteObject } from 'react-router'
import type { Site } from '../lib/types'
import { FullPageMessage, Spinner } from '../components/ui'
import { RequireAuth } from '../features/auth/RequireAuth'
import { PublicLayout } from '../features/public/PublicLayout'
import { NotFoundPage } from '../features/public/NotFoundPage'
import { RouteError } from './RouteError'
import { EnglishOnly } from '../i18n/core'

const HomePage = lazy(() => import('../features/public/HomePage'))
const ServicesPage = lazy(() => import('../features/public/ServicesPage'))
const ServiceDetailPage = lazy(() => import('../features/public/ServiceDetailPage'))
const AboutPage = lazy(() => import('../features/public/AboutPage'))
const ContactPage = lazy(() => import('../features/public/ContactPage'))
const UnavailablePage = lazy(() => import('../features/public/UnavailablePage'))
const PackagesPage = lazy(() => import('../features/public/PackagesPage'))
const PackageDetailPage = lazy(() => import('../features/public/PackageDetailPage'))
const DestinationsPage = lazy(() => import('../features/public/DestinationsPage'))
const DestinationDetailPage = lazy(() => import('../features/public/DestinationDetailPage'))
const BookPage = lazy(() => import('../features/public/BookPage'))
const FlightsPage = lazy(() => import('../features/public/FlightsPage'))
const HotelsPage = lazy(() => import('../features/public/HotelsPage'))
const HotelDetailPage = lazy(() => import('../features/public/HotelDetailPage'))
const VisaPage = lazy(() => import('../features/public/VisaPage'))
const InsurancePage = lazy(() => import('../features/public/InsurancePage'))
const VisaDetailPage = lazy(() => import('../features/public/VisaDetailPage'))
const AccountVisaApplicationsPage = lazy(() => import('../features/account/VisaApplicationsPage'))
const AccountVisaApplyPage = lazy(() => import('../features/account/VisaApplyPage'))
const AccountVisaApplicationPage = lazy(() => import('../features/account/VisaApplicationPage'))
const VerifyEmailPage = lazy(() => import('../features/auth/VerifyEmailPage'))
const AccountBookingsPage = lazy(() => import('../features/account/BookingsPage'))
const AccountBookingDetailPage = lazy(() => import('../features/account/BookingDetailPage'))
const PaymentReturnPage = lazy(() => import('../features/account/PaymentReturnPage'))

const LoginPage = lazy(() => import('../features/auth/LoginPage'))
const RegisterPage = lazy(() => import('../features/auth/RegisterPage'))
const ForgotPasswordPage = lazy(() => import('../features/auth/ForgotPasswordPage'))
const ResetPasswordPage = lazy(() => import('../features/auth/ResetPasswordPage'))

const AccountLayout = lazy(() => import('../features/account/AccountLayout'))
const AccountProfilePage = lazy(() => import('../features/account/ProfilePage'))
const AccountSecurityPage = lazy(() => import('../features/account/SecurityPage'))
const AccountTravellersPage = lazy(() => import('../features/account/TravellersPage'))
const ExportsPage = lazy(() => import('../features/admin/ExportsPage'))
const MyAccountPage = lazy(() => import('../features/auth/MyAccountPage'))

const PlatformHomePage = lazy(() => import('../features/platform/PlatformHomePage'))
const SignupPage = lazy(() => import('../features/platform/SignupPage'))
const SetupPage = lazy(() => import('../features/platform/SetupPage'))
const PlatformLayout = lazy(() => import('../features/platform/PlatformLayout'))
const PlatformOverviewPage = lazy(() => import('../features/platform/OverviewPage'))
const PlatformAgenciesPage = lazy(() => import('../features/platform/AgenciesPage'))
const PlatformAgencyDetailPage = lazy(() => import('../features/platform/AgencyDetailPage'))
const PlatformPlansPage = lazy(() => import('../features/platform/PlansPage'))
const PlatformAuditPage = lazy(() => import('../features/platform/AuditPage'))
const PlatformSystemStatusPage = lazy(() => import('../features/platform/SystemStatusPage'))
const PlatformSubscriptionsPage = lazy(() => import('../features/platform/SubscriptionsPage'))
const PlatformSupportPage = lazy(() => import('../features/platform/SupportPage'))
const PlatformSupportDetailPage = lazy(() => import('../features/platform/SupportDetailPage'))
const PlatformNoticesPage = lazy(() => import('../features/platform/NoticesPage'))
const PlatformDomainsPage = lazy(() => import('../features/platform/DomainsPage'))
const PlatformUsersPage = lazy(() => import('../features/platform/UsersPage'))
const PlatformSettingsPage = lazy(() => import('../features/platform/SettingsPage'))
const PlatformPaymentGatewaysPage = lazy(() => import('../features/platform/PaymentGatewaysPage'))
const AdminSupportPage = lazy(() => import('../features/admin/SupportPage'))
const AdminSupportDetailPage = lazy(() => import('../features/admin/SupportDetailPage'))

const AdminLayout = lazy(() => import('../features/admin/AdminLayout'))
const DashboardPage = lazy(() => import('../features/admin/DashboardPage'))
const EnquiriesPage = lazy(() => import('../features/admin/EnquiriesPage'))
const CustomersPage = lazy(() => import('../features/admin/CustomersPage'))
const BrandingPage = lazy(() => import('../features/admin/BrandingPage'))
const ContentPage = lazy(() => import('../features/admin/ContentPage'))
const ServicesSettingsPage = lazy(() => import('../features/admin/ServicesSettingsPage'))
const DomainsPage = lazy(() => import('../features/admin/DomainsPage'))
const StaffPage = lazy(() => import('../features/admin/StaffPage'))
const RolesPage = lazy(() => import('../features/admin/RolesPage'))
const AgencySettingsPage = lazy(() => import('../features/admin/AgencySettingsPage'))
const AuditLogPage = lazy(() => import('../features/admin/AuditLogPage'))
const AdminInsurancePlansPage = lazy(() => import('../features/admin/InsurancePlansPage'))
const InsurancePlanEditorPage = lazy(() => import('../features/admin/InsurancePlanEditorPage'))
const AdminSubscriptionPage = lazy(() => import('../features/admin/SubscriptionPage'))
const AdminBookingsPage = lazy(() => import('../features/admin/BookingsPage'))
const AdminBookingDetailPage = lazy(() => import('../features/admin/BookingDetailPage'))
const AdminPackagesPage = lazy(() => import('../features/admin/PackagesPage'))
const PackageEditorPage = lazy(() => import('../features/admin/PackageEditorPage'))
const PackageCategoriesPage = lazy(() => import('../features/admin/PackageCategoriesPage'))
const AdminDestinationsPage = lazy(() => import('../features/admin/DestinationsPage'))
const AdminPaymentsPage = lazy(() => import('../features/admin/PaymentsPage'))
const PaymentGatewaysPage = lazy(() => import('../features/admin/PaymentGatewaysPage'))
const IntegrationsPage = lazy(() => import('../features/admin/IntegrationsPage'))
const FlightRequestsPage = lazy(() => import('../features/admin/FlightRequestsPage'))
const AdminHotelsPage = lazy(() => import('../features/admin/HotelsPage'))
const HotelEditorPage = lazy(() => import('../features/admin/HotelEditorPage'))
const AdminVisaServicesPage = lazy(() => import('../features/admin/VisaServicesPage'))
const VisaServiceEditorPage = lazy(() => import('../features/admin/VisaServiceEditorPage'))
const AdminVisaApplicationsPage = lazy(() => import('../features/admin/VisaApplicationsPage'))
const AdminVisaApplicationNewPage = lazy(() => import('../features/admin/VisaApplicationNewPage'))
const AdminVisaApplicationDetailPage = lazy(() => import('../features/admin/VisaApplicationDetailPage'))

const page = (node: ReactNode) => <Suspense fallback={<FullPageMessage><Spinner /></FullPageMessage>}>{node}</Suspense>

const authRoutes: RouteObject[] = [
  { path: 'login', element: page(<LoginPage />) },
  { path: 'forgot-password', element: page(<ForgotPasswordPage />) },
  { path: 'reset-password', element: page(<ResetPasswordPage mode="reset" />) },
  { path: 'set-password', element: page(<ResetPasswordPage mode="set" />) },
]

const adminRoutes: RouteObject = {
  path: 'admin',
  element: <EnglishOnly><RequireAuth type="staff">{page(<AdminLayout />)}</RequireAuth></EnglishOnly>,
  children: [
    { index: true, element: page(<DashboardPage />) },
    { path: 'bookings', element: page(<AdminBookingsPage />) },
    { path: 'bookings/:reference', element: page(<AdminBookingDetailPage />) },
    { path: 'payments', element: page(<AdminPaymentsPage />) },
    { path: 'payment-settings', element: page(<PaymentGatewaysPage />) },
    { path: 'integrations', element: page(<IntegrationsPage />) },
    { path: 'flights', element: page(<FlightRequestsPage />) },
    { path: 'hotels', element: page(<AdminHotelsPage />) },
    { path: 'hotels/new', element: page(<HotelEditorPage />) },
    { path: 'hotels/:id', element: page(<HotelEditorPage />) },
    { path: 'subscription', element: page(<AdminSubscriptionPage />) },
    { path: 'support', element: page(<AdminSupportPage />) },
    { path: 'support/:reference', element: page(<AdminSupportDetailPage />) },
    { path: 'insurance', element: page(<AdminInsurancePlansPage />) },
    { path: 'insurance/new', element: page(<InsurancePlanEditorPage />) },
    { path: 'insurance/:id', element: page(<InsurancePlanEditorPage />) },
    { path: 'visa/services', element: page(<AdminVisaServicesPage />) },
    { path: 'visa/services/new', element: page(<VisaServiceEditorPage />) },
    { path: 'visa/services/:id', element: page(<VisaServiceEditorPage />) },
    { path: 'visa/applications', element: page(<AdminVisaApplicationsPage />) },
    { path: 'visa/applications/new', element: page(<AdminVisaApplicationNewPage />) },
    { path: 'visa/applications/:reference', element: page(<AdminVisaApplicationDetailPage />) },
    { path: 'packages', element: page(<AdminPackagesPage />) },
    { path: 'packages/new', element: page(<PackageEditorPage />) },
    { path: 'packages/:id', element: page(<PackageEditorPage />) },
    { path: 'package-categories', element: page(<PackageCategoriesPage />) },
    { path: 'destinations', element: page(<AdminDestinationsPage />) },
    { path: 'enquiries', element: page(<EnquiriesPage />) },
    { path: 'customers', element: page(<CustomersPage />) },
    { path: 'website/branding', element: page(<BrandingPage />) },
    { path: 'website/content', element: page(<ContentPage />) },
    { path: 'services', element: page(<ServicesSettingsPage />) },
    { path: 'domains', element: page(<DomainsPage />) },
    { path: 'staff', element: page(<StaffPage />) },
    { path: 'roles', element: page(<RolesPage />) },
    { path: 'settings', element: page(<AgencySettingsPage />) },
    { path: 'audit-log', element: page(<AuditLogPage />) },
    { path: 'exports', element: page(<ExportsPage />) },
    { path: 'account', element: page(<MyAccountPage />) },
  ],
}

export function routesFor(kind: Site['kind']): RouteObject[] {
  if (kind === 'agency_unavailable') {
    return [adminRoutes, ...authRoutes.map((r) => ({ ...r })), { path: '*', element: page(<UnavailablePage />) }]
  }

  if (kind === 'platform') {
    return [
      { path: '/', element: page(<PlatformHomePage />) },
      { path: 'signup', element: page(<SignupPage />) },
      { path: 'setup', element: page(<SetupPage />) },
      ...authRoutes,
      {
        path: 'platform',
        element: <EnglishOnly><RequireAuth type="platform">{page(<PlatformLayout />)}</RequireAuth></EnglishOnly>,
        children: [
          { index: true, element: page(<PlatformOverviewPage />) },
          { path: 'agencies', element: page(<PlatformAgenciesPage />) },
          { path: 'agencies/:uuid', element: page(<PlatformAgencyDetailPage />) },
          { path: 'plans', element: page(<PlatformPlansPage />) },
          { path: 'subscriptions', element: page(<PlatformSubscriptionsPage />) },
          { path: 'support', element: page(<PlatformSupportPage />) },
          { path: 'support/:reference', element: page(<PlatformSupportDetailPage />) },
          { path: 'notices', element: page(<PlatformNoticesPage />) },
          { path: 'domains', element: page(<PlatformDomainsPage />) },
          { path: 'users', element: page(<PlatformUsersPage />) },
          { path: 'settings', element: page(<PlatformSettingsPage />) },
          { path: 'payment-gateways', element: page(<PlatformPaymentGatewaysPage />) },
          { path: 'audit-log', element: page(<PlatformAuditPage />) },
          { path: 'system', element: page(<PlatformSystemStatusPage />) },
          { path: 'account', element: page(<MyAccountPage />) },
        ],
      },
      adminRoutes,
      { path: '*', element: <NotFoundPage /> },
    ]
  }

  return [
    {
      path: '/',
      element: <PublicLayout />,
      children: [
        { index: true, element: page(<HomePage />) },
        { path: 'services', element: page(<ServicesPage />) },
        { path: 'services/:key', element: page(<ServiceDetailPage />) },
        { path: 'about', element: page(<AboutPage />) },
        { path: 'contact', element: page(<ContactPage />) },
        { path: 'packages', element: page(<PackagesPage />) },
        { path: 'packages/:slug', element: page(<PackageDetailPage />) },
        { path: 'destinations', element: page(<DestinationsPage />) },
        { path: 'destinations/:slug', element: page(<DestinationDetailPage />) },
        { path: 'book', element: page(<BookPage />) },
        { path: 'flights', element: page(<FlightsPage />) },
        { path: 'hotels', element: page(<HotelsPage />) },
        { path: 'hotels/:slug', element: page(<HotelDetailPage />) },
        { path: 'visa', element: page(<VisaPage />) },
        { path: 'visa/:slug', element: page(<VisaDetailPage />) },
        { path: 'insurance', element: page(<InsurancePage />) },
        ...authRoutes,
        { path: 'register', element: page(<RegisterPage />) },
        { path: 'verify-email', element: page(<VerifyEmailPage />) },
        {
          path: 'account',
          element: <RequireAuth type="customer">{page(<AccountLayout />)}</RequireAuth>,
          children: [
            { index: true, element: <Navigate to="bookings" replace /> },
            { path: 'bookings', element: page(<AccountBookingsPage />) },
            { path: 'bookings/:reference', element: page(<AccountBookingDetailPage />) },
            { path: 'bookings/:reference/payment', element: page(<PaymentReturnPage />) },
            { path: 'visa', element: page(<AccountVisaApplicationsPage />) },
            { path: 'visa/new', element: page(<AccountVisaApplyPage />) },
            { path: 'visa/:reference', element: page(<AccountVisaApplicationPage />) },
            { path: 'profile', element: page(<AccountProfilePage />) },
            { path: 'security', element: page(<AccountSecurityPage />) },
            { path: 'travellers', element: page(<AccountTravellersPage />) },
          ],
        },
        { path: '*', element: <NotFoundPage /> },
      ],
    },
    adminRoutes,
  ]
}

export function createAppRouter(kind: Site['kind']) {
  // Every top-level route gets the error screen, so a crash never leaves a blank page.
  return createBrowserRouter(routesFor(kind).map((route) => ({ ...route, errorElement: <RouteError /> })))
}
