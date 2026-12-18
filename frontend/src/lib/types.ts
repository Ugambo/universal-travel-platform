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

// ------------------------------------------------------------------ Catalogue
export interface Destination {
  id: number
  name: string
  slug: string
  country_code: string
  city: string | null
  scope: 'domestic' | 'international'
  summary: string | null
  description: string | null
  featured_image_url: string | null
  gallery: string[]
  attractions: string[]
  best_season: string | null
  travel_info: string | null
  seo_title: string | null
  seo_description: string | null
  is_featured: boolean
  status: 'draft' | 'published'
  sort_order: number
  packages_count?: number
  packages?: TourPackage[]
  created_at: string
  updated_at: string
}

export interface PackageCategory { id: number; name: string; slug: string; description: string | null; sort_order?: number; packages_count?: number }

export interface ItineraryDay { id?: number; day_number: number; title: string; description: string | null; meals: string | null; accommodation: string | null }
export interface PackagePrice { id?: number; price_type: string; label: string; amount: string; min_travellers: number | null }

export interface TourPackage {
  id: number
  title: string
  slug: string
  service_key: string
  travel_type: string | null
  short_description: string | null
  description: string | null
  featured_image_url: string | null
  gallery: string[]
  currency: string
  price: string
  discounted_price: string | null
  effective_price: string
  duration_days: number
  duration_nights: number
  departure_location: string | null
  departure_date: string | null
  return_date: string | null
  min_group_size: number | null
  max_group_size: number | null
  accommodation: string | null
  inclusions: string[]
  exclusions: string[]
  important_info: string | null
  cancellation_policy: string | null
  booking_mode: 'enquiry' | 'instant'
  availability: 'available' | 'limited' | 'sold_out' | 'on_request'
  seats_available: number | null
  is_featured: boolean
  status: 'draft' | 'published' | 'archived'
  seo_title: string | null
  seo_description: string | null
  destination_id: number | null
  category_id: number | null
  destination?: { id: number; name: string; slug: string; country_code: string; city: string | null } | null
  category?: { id: number; name: string; slug: string } | null
  itinerary?: ItineraryDay[]
  prices?: PackagePrice[]
  created_at: string
  updated_at: string
}

// ------------------------------------------------------------------- Bookings
export type BookingStatus =
  | 'draft' | 'enquiry' | 'quotation_sent' | 'awaiting_customer' | 'awaiting_payment' | 'payment_processing' | 'paid'
  | 'pending_supplier_confirmation' | 'confirmed' | 'partially_cancelled' | 'cancelled' | 'completed' | 'refunded' | 'failed'

export interface QuotationItem { id?: number; description: string; quantity: number; unit_price: string; amount?: string }

export interface Quotation {
  id: number
  reference: string
  version: number
  status: 'draft' | 'sent' | 'accepted' | 'rejected' | 'expired' | 'superseded'
  is_expired: boolean
  currency: string
  subtotal: string
  taxes: string
  fees: string
  discount: string
  total: string
  valid_until: string | null
  notes: string | null
  terms: string | null
  sent_at: string | null
  responded_at: string | null
  response_note: string | null
  items: QuotationItem[]
  created_at: string
}

export interface BookingTraveller {
  id?: number
  traveller_type: 'adult' | 'child' | 'infant'
  title: string | null
  first_name: string
  last_name: string
  date_of_birth: string | null
  gender: string | null
  nationality: string | null
  passport_number?: string | null
  passport_expiry: string | null
  is_lead?: boolean
}

export interface BookingHistoryEntry { from_status?: string | null; to_status: BookingStatus; actor_type?: string; actor?: string | null; note?: string | null; created_at: string }

export interface Booking {
  reference: string
  id?: number
  status: BookingStatus
  status_label: string
  payment_status: string
  service_key: string
  package_title: string | null
  package_slug?: string | null
  package_id?: number | null
  destination_text: string | null
  travel_date: string | null
  return_date: string | null
  adults: number
  children: number
  infants: number
  special_requests: string | null
  currency: string
  subtotal: string
  taxes: string
  fees: string
  discount: string
  total: string
  amount_paid: string
  outstanding: string
  contact_name: string
  contact_email: string
  contact_phone: string | null
  can_edit_travellers: boolean
  confirmed_at: string | null
  cancelled_at: string | null
  cancellation_reason: string | null
  created_at: string
  updated_at: string
  // staff only
  source?: string
  internal_notes?: string | null
  accepted_quotation_id?: number | null
  allowed_transitions?: BookingStatus[]
  customer?: { id: number; reference: string; full_name: string; email: string | null; phone: string | null; has_portal_account: boolean } | null
  assigned_to?: number | null
  assignee?: { id: number; name: string } | null
  travellers?: BookingTraveller[]
  history?: BookingHistoryEntry[]
  quotations?: Quotation[]
}
