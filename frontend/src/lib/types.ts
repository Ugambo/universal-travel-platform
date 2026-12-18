export interface Branding {
  logo_url: string | null
  logo_dark_url: string | null
  favicon_url: string | null
  primary_color: string
  secondary_color: string
  accent_color: string
  background_color: string
  text_color: string
  font_family: string
}

export interface WebsiteSettings {
  title: string | null
  description: string | null
  tagline: string | null
  hero_headline: string | null
  hero_subheadline: string | null
  hero_image_url: string | null
  about_summary: string | null
  footer_text: string | null
  office_hours: string | null
  google_maps_embed_url: string | null
}

export type SocialSettings = Record<'facebook' | 'instagram' | 'x' | 'linkedin' | 'youtube' | 'tiktok', string | null>

export interface SeoSettings {
  meta_title: string | null
  meta_description: string | null
  og_image_url: string | null
  allow_indexing: boolean
}

export interface ComplianceSettings {
  business_description_approved: boolean
  travel_services_authorised: boolean
  licence_details: string | null
  notes: string | null
}

export interface AgencySettings {
  branding: Branding
  website: WebsiteSettings
  social: SocialSettings
  seo: SeoSettings
  localization: { supported_currencies: string[]; supported_languages: string[] }
  compliance?: ComplianceSettings
}

export interface ServiceItem {
  key: string
  name: string
  default_name: string
  description: string
  enabled: boolean
  booking_mode: 'enquiry' | 'instant'
  instant_capable: boolean
  allowed_by_plan: boolean
}

export interface PublicAgency {
  uuid: string
  name: string
  slug: string
  country_code: string | null
  default_currency: string
  timezone: string
  locale: string
  contact: { email: string | null; phone: string | null; whatsapp: string | null; address: string[] }
}

export type Site =
  | { kind: 'platform'; platform: { name: string; self_registration: boolean; installed: boolean } }
  | { kind: 'agency'; agency: PublicAgency; settings: AgencySettings; services: ServiceItem[] }
  | { kind: 'agency_unavailable'; agency: { name: string; status: 'pending' | 'suspended' } }

export interface User {
  id: number
  type: 'platform' | 'staff' | 'customer'
  name: string
  email: string
  phone: string | null
  status: string
  email_verified: boolean
  last_login_at: string | null
  created_at: string
}

export interface Membership {
  agency: { uuid: string; name: string; slug: string; status: string }
  role: { key: string; name: string }
  permissions: string[]
}

export interface Session {
  user: User
  platform_permissions: string[]
  memberships: Membership[]
  customer_agency: { uuid: string; name: string; slug: string } | null
}

export interface Agency {
  uuid: string
  slug: string
  name: string
  legal_name: string | null
  registration_number: string | null
  status: 'pending_verification' | 'active' | 'suspended'
  country_code: string | null
  default_currency: string
  timezone: string
  locale: string
  email: string | null
  phone: string | null
  whatsapp: string | null
  address_line1: string | null
  address_line2: string | null
  city: string | null
  state: string | null
  postal_code: string | null
  verified_at: string | null
  suspended_at: string | null
  suspension_reason: string | null
  primary_domain?: string | null
  created_at: string
}

export interface SubscriptionSummary {
  status: string
  billing_cycle: string | null
  starts_at: string | null
  ends_at: string | null
  plan: null | {
    key: string
    name: string
    max_staff: number | null
    max_bookings_per_month: number | null
    storage_mb: number | null
    custom_domain_allowed: boolean
    services: string[] | null
  }
}

export interface AgencyContext {
  agency: Agency
  role: { key: string; name: string }
  permissions: string[]
  subscription: SubscriptionSummary
  services: ServiceItem[]
  settings: AgencySettings
}

export interface Customer {
  id: number
  reference: string
  first_name: string
  last_name: string
  full_name: string
  email: string | null
  phone: string | null
  country_code: string | null
  city: string | null
  date_of_birth: string | null
  nationality: string | null
  has_portal_account: boolean
  passport_number: string | null
  passport_expiry: string | null
  source: string
  status: 'active' | 'inactive'
  notes: string | null
  marketing_opt_in: boolean
  created_at: string
  updated_at: string
}

export interface Domain {
  id: number
  domain: string
  type: 'subdomain' | 'custom'
  is_primary: boolean
  verified: boolean
  verified_at: string | null
  last_checked_at: string | null
  last_check_error: string | null
  verification: null | { type: string; host: string; value: string }
}

export interface StaffMember {
  id: number
  user: { id: number; name: string; email: string; last_login_at: string | null }
  role: { id: number; key: string; name: string }
  status: 'active' | 'invited' | 'disabled'
  job_title: string | null
  joined_at: string | null
}

export interface Role {
  id: number
  key: string
  name: string
  description: string | null
  is_system: boolean
  permissions: string[]
}

export interface AuditEntry {
  id: number
  action: string
  subject_type: string | null
  subject_id: number | null
  user: { id: number; name: string; email: string } | null
  old_values: Record<string, unknown> | null
  new_values: Record<string, unknown> | null
  context: Record<string, unknown> | null
  ip_address: string | null
  created_at: string
}

export interface Plan {
  id: number
  key: string
  name: string
  description: string | null
  price_monthly: string
  price_annual: string
  currency: string
  trial_days: number
  max_staff: number | null
  max_bookings_per_month: number | null
  storage_mb: number | null
  custom_domain_allowed: boolean
  services: string[] | null
  is_public: boolean
  is_active: boolean
}
