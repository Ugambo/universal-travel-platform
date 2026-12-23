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
  payments?: { bank_transfer_instructions: string | null; invoice_terms: string | null }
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
  | { kind: 'platform'; platform: PlatformSite }
  | { kind: 'agency'; agency: PublicAgency; settings: AgencySettings; services: ServiceItem[] }
  | { kind: 'agency_unavailable'; agency: { name: string; status: 'pending' | 'suspended' } }

export interface User {
  id: number
  type: 'platform' | 'staff' | 'customer'
  name: string
  email: string
  phone: string | null
  /** Address of the profile picture, or null. Same-origin and cookie-authenticated. */
  avatar_url?: string | null
  /** Only on the signed-in user's own session; customers keep these on their customer record. */
  date_of_birth?: string | null
  nin?: string | null
  status: string
  email_verified: boolean
  last_login_at: string | null
  created_at: string
}

export interface Membership {
  agency: { uuid: string; name: string; slug: string; status: string; require_two_factor?: boolean }
  role: { key: string; name: string }
  permissions: string[]
}

export interface Session {
  user: User
  platform_permissions: string[]
  memberships: Membership[]
  customer_agency: { uuid: string; name: string; slug: string } | null
  /** Customers only: the language they chose for e-mails and the website. */
  locale?: string | null
  /** Staff and administrators only (null for customers). */
  two_factor?: { enabled: boolean; required_by_platform: boolean } | null
}

export interface TwoFactorStatus {
  enabled: boolean
  pending_setup: boolean
  recovery_codes_left: number
  confirmed_at: string | null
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
  require_two_factor?: boolean
  primary_domain?: string | null
  created_at: string
}

export interface SubscriptionSummary {
  status: string
  billing_cycle: string | null
  price?: string | null
  currency?: string | null
  starts_at: string | null
  ends_at: string | null
  grace_ends_at?: string | null
  cancel_requested_at?: string | null
  plan: null | {
    key: string
    name: string
    max_staff: number | null
    max_bookings_per_month: number | null
    storage_mb: number | null
    custom_domain_allowed: boolean
    services: string[] | null
    features?: Record<string, boolean>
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
  /** National Identification Number: in full for the customer and staff with customers.view_sensitive, else masked. */
  nin?: string | null
  avatar_url?: string | null
  /** Which identity documents are on file. Opening one needs the customer's session or customers.view_sensitive. */
  documents?: Record<CustomerDocumentType, CustomerDocumentInfo | null>
  source: string
  status: 'active' | 'inactive'
  notes: string | null
  marketing_opt_in: boolean
  text_updates?: boolean
  locale?: string | null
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
  user: { id: number; name: string; email: string; last_login_at: string | null; two_factor_enabled?: boolean }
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
  features: Record<string, boolean>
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

export interface SavedTraveller {
  id: number
  title: string | null
  first_name: string
  last_name: string
  relationship: string | null
  date_of_birth: string | null
  gender: string | null
  nationality: string | null
  has_passport: boolean
  /** Masked (last three characters) unless staff may see sensitive data. */
  passport_number: string | null
  passport_expiry: string | null
}

export interface SupplierReference { label: string; reference: string; note?: string }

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
  amount_refunded: string
  outstanding: string
  deposit_amount: string | null
  deposit_met: boolean
  invoice_number: string | null
  service_details?: Record<string, unknown> | null
  payments?: Payment[]
  refunds?: Refund[]
  contact_name: string
  contact_email: string
  contact_phone: string | null
  can_edit_travellers: boolean
  supplier_references?: SupplierReference[]
  has_confirmation?: boolean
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

// ------------------------------------------------------------------- Payments
export type PaymentStatus = 'pending' | 'processing' | 'succeeded' | 'failed' | 'cancelled' | 'needs_review' | 'voided'
export type GatewayKey = 'paystack' | 'flutterwave' | 'stripe'

export interface Payment {
  reference: string
  booking_reference?: string | null
  gateway: GatewayKey | 'manual'
  gateway_label: string
  method: string | null
  purpose: 'full' | 'deposit' | 'balance' | 'manual'
  currency: string
  amount: string
  refunded_amount: string
  status: PaymentStatus
  receipt_number: string | null
  paid_at: string | null
  created_at: string
  // staff only
  mode?: 'test' | 'live' | null
  gateway_transaction_id?: string | null
  gateway_status?: string | null
  gateway_message?: string | null
  external_reference?: string | null
  note?: string | null
  failure_reason?: string | null
  actor_type?: string | null
  initiated_by?: string | null
  verified_at?: string | null
  last_checked_at?: string | null
  voided_at?: string | null
  void_reason?: string | null
  refundable?: string
  customer?: { id: number; full_name: string } | null
}

export type RefundStatus = 'requested' | 'processing' | 'succeeded' | 'failed' | 'rejected'

export interface Refund {
  id: number
  reference: string
  booking_reference?: string | null
  payment_reference?: string | null
  currency: string
  amount: string | null
  status: RefundStatus
  reason: string | null
  requested_via: 'customer' | 'staff'
  decision_note: string | null
  created_at: string
  completed_at: string | null
  // staff only
  payment_id?: number | null
  gateway_refund_id?: string | null
  gateway_status?: string | null
  external_reference?: string | null
  failure_reason?: string | null
  requested_by?: string | null
  processed_by?: string | null
  processed_at?: string | null
  last_checked_at?: string | null
}

export interface CheckoutOptions {
  payable: boolean
  in_progress: boolean
  currency: string
  outstanding: string
  options: { purpose: 'full' | 'deposit' | 'balance'; amount: string }[]
  gateways: { key: GatewayKey; label: string; test_mode: boolean }[]
  bank_transfer_instructions: string | null
}

export interface GatewaySetting {
  gateway: GatewayKey
  label: string
  configured: boolean
  is_enabled: boolean
  /** false when the platform has withdrawn this gateway */
  offered?: boolean
  mode: 'test' | 'live'
  public_key: string | null
  secret_key_hint: string | null
  webhook_secret_hint: string | null
  webhook_secret_label: string | null
  currencies: string[]
  supported_currencies: string[] | null
  webhook_url: string
  last_checked_at: string | null
  last_check_ok: boolean | null
  last_check_message: string | null
}

// ---- Flights & integrations ----
export type TripType = 'one_way' | 'round_trip' | 'multi_city'
export type CabinClass = 'economy' | 'premium_economy' | 'business' | 'first'

export interface Airport { iata: string; name: string; city: string; country_code: string }

export interface FlightAvailability {
  /** enquiry: no provider; sandbox: staff-only test fares; live: production provider. */
  mode: 'enquiry' | 'sandbox' | 'live'
  provider: string | null
  cabins: Record<CabinClass, string>
  max_passengers: number
}

export interface FlightSegmentRequest { origin: string; destination: string; date: string; origin_name?: string; destination_name?: string }

export interface FlightOfferSegment {
  origin: string | null; destination: string | null; departing_at: string | null; arriving_at: string | null
  carrier: string | null; carrier_name: string | null; flight_number: string | null; operating_carrier: string | null
}
export interface FlightOfferSlice {
  origin: string | null; destination: string | null; departing_at: string | null; arriving_at: string | null
  duration: string | null; stops: number; segments: FlightOfferSegment[]
}
export interface FlightOffer {
  id: string; provider: string; total_amount: string; currency: string; base_amount: string | null; tax_amount: string | null
  airline: string | null; airline_code: string | null; cabin_class: string | null; slices: FlightOfferSlice[]
  expires_at: string | null; live: boolean; refundable: boolean | null; changeable: boolean | null
  // present on the snapshot stored with a booking
  provider_label?: string; sandbox?: boolean; fetched_at?: string
}
export interface FlightSearchResult { provider: string; sandbox: boolean; searched_at: string; offers: FlightOffer[] }

export interface FlightDetails {
  trip_type: TripType
  cabin_class: CabinClass
  segments: FlightSegmentRequest[]
  flexible_dates?: boolean
  preferred_airline?: string | null
  offer?: FlightOffer
}

export interface IntegrationField {
  name: string; label: string; secret: boolean; required: boolean; hint: string | null; value: string | null; saved_hint: string | null
  options?: { value: string; label: string }[] | null
}
export interface TextMessage {
  id: number; provider: string; channel: 'sms' | 'whatsapp'; mode: 'sandbox' | 'production'; to: string; event: string; body: string
  status: 'sandbox' | 'queued' | 'sending' | 'sent' | 'failed'; error: string | null; sent_at: string | null; created_at: string
}
export interface Integration {
  provider: string; label: string; category: string; category_label: string; description: string
  configured: boolean; is_enabled: boolean; mode: 'sandbox' | 'production'
  fields: IntegrationField[]
  last_checked_at: string | null; last_check_ok: boolean | null; last_check_message: string | null
}

// ---- Hotels ----
export type RoomAvailability = 'available' | 'limited' | 'on_request' | 'sold_out'
export interface HotelRoom {
  id?: number
  name: string
  description: string | null
  max_adults: number
  max_children: number
  bed_type: string | null
  size_sqm: number | null
  board_basis: string
  board_basis_label?: string
  amenities: string[]
  images: string[]
  price_per_night: string | null
  availability: RoomAvailability
  availability_label?: string
  is_active: boolean
}
export interface Hotel {
  id: number
  name: string
  slug: string
  property_type: string
  property_type_label: string
  star_rating: number | null
  address: string | null
  city: string
  country_code: string
  destination?: { id: number; name: string; slug: string } | null
  destination_id?: number | null
  short_description: string | null
  description: string | null
  featured_image_url: string | null
  gallery: string[]
  amenities: string[]
  check_in_time: string | null
  check_out_time: string | null
  policies: string | null
  cancellation_policy: string | null
  currency: string
  price_from?: string | null
  matching_rooms?: number
  is_featured: boolean
  seo_title: string | null
  seo_description: string | null
  rooms?: HotelRoom[]
  rooms_count?: number
  status?: 'draft' | 'published' | 'archived'
  sort_order?: number
  updated_at?: string
}
export interface HotelOptions {
  property_types: Record<string, string>
  board_basis: Record<string, string>
  availability: Record<RoomAvailability, string>
  amenities: Record<string, string>
  mode: 'listings'
}
export interface HotelStayDetails {
  check_in: string
  check_out: string
  nights: number
  rooms: number
  hotel: { id: number; slug: string; name: string; city: string; country_code: string; star_rating: number | null } | null
  room: { id: number; name: string; board_basis: string } | null
  destination: string | null
  star_rating: number | null
  board_basis: string | null
  indicative: { currency: string; price_per_night: string; total: string } | null
}

// --- Visa assistance -------------------------------------------------------
export type VisaStatus = 'submitted' | 'under_review' | 'documents_required' | 'processing' | 'approved' | 'rejected' | 'completed' | 'cancelled'
export type VisaDocumentStatus = 'pending_review' | 'accepted' | 'rejected'

export type VisaRequirementKind = 'passport_data_page' | 'passport_photo' | 'other'
export interface VisaRequirement { label: string; description: string | null; required: boolean; kind?: VisaRequirementKind }
export type VisaChecklistStatus = 'missing' | 'pending_review' | 'accepted' | 'rejected'
export interface VisaChecklistItem { label: string; description: string | null; required: boolean; kind: VisaRequirementKind; status: VisaChecklistStatus; documents_count: number }
export type VisaGender = 'female' | 'male' | 'unspecified'
export type VisaFundingSource = 'self' | 'sponsor' | 'employer' | 'other'

export interface VisaService {
  id: number
  name: string
  slug: string
  country_code: string
  visa_category: string
  visa_category_label: string
  short_description: string | null
  description: string | null
  requirements: VisaRequirement[]
  processing_time: string | null
  validity: string | null
  entry_type: string | null
  entry_type_label: string | null
  max_stay: string | null
  /** Months the passport must stay valid after the return date; null = only "not expired". */
  passport_validity_months: number | null
  service_fee: string | null
  government_fee: string | null
  currency: string
  important_notes: string | null
  is_featured: boolean
  disclaimer: string
  status?: 'draft' | 'published' | 'archived'
  sort_order?: number
  applications_count?: number | null
  created_at?: string
  updated_at?: string
}

export interface VisaOptions {
  categories: Record<string, string>
  entry_types: Record<string, string>
  statuses: Record<VisaStatus, string>
  transitions: Record<VisaStatus, VisaStatus[]>
  note_required: VisaStatus[]
  document_types: string[]
  document_max_kb: number
  max_documents: number
  disclaimer: string
  requirement_kinds: Record<VisaRequirementKind, string>
  common_requirements: Required<VisaRequirement>[]
}

export interface VisaDocument {
  id: number
  requirement: string | null
  source: 'upload' | 'profile'
  original_name: string
  mime_type: string
  size: number
  uploaded_by_type: 'customer' | 'staff'
  uploaded_by_name: string | null
  status: VisaDocumentStatus
  review_note: string | null
  reviewed_at: string | null
  reviewed_by_name: string | null
  created_at: string
  can_remove: boolean
}

export interface VisaHistoryEntry {
  id: number
  from_status: VisaStatus | null
  to_status: VisaStatus
  to_label: string
  actor_type: 'staff' | 'customer' | 'system'
  actor_name: string | null
  note: string | null
  created_at: string
}

export interface VisaApplication {
  id?: number
  reference: string
  status: VisaStatus
  status_label: string
  destination_country: string
  visa_category: string
  visa_category_label: string
  service: {
    name: string
    slug: string
    country_code: string
    visa_category: string
    processing_time: string | null
    validity: string | null
    entry_type: string | null
    service_fee: string | null
    government_fee: string | null
    currency: string
    requirements: VisaRequirement[]
    passport_validity_months?: number | null
    current_slug: string | null
  }
  applicant: {
    first_name: string
    last_name: string
    gender: VisaGender | null
    gender_label: string | null
    email: string
    phone: string | null
    home_address: string | null
    occupation: string | null
    employer: string | null
    date_of_birth: string | null
    place_of_birth: string | null
    marital_status: string | null
    marital_status_label: string | null
    nationality: string
    passport_number: string | null
    passport_issuing_country: string | null
    passport_issue_date: string | null
    passport_expiry: string | null
    emergency_contact_name: string | null
    emergency_contact_phone: string | null
  }
  travel_date: string | null
  return_date: string | null
  purpose: string | null
  accommodation: string | null
  funding_source: VisaFundingSource | null
  funding_source_label: string | null
  sponsor_details: string | null
  previous_refusal: boolean | null
  refusal_details: string | null
  checklist?: VisaChecklistItem[]
  /** Whether the customer's profile holds each passport file (customer, or staff with sensitive access). */
  profile_documents?: Record<CustomerDocumentType, boolean>
  submitted_at: string | null
  decided_at: string | null
  completed_at: string | null
  cancelled_at: string | null
  created_at: string
  updated_at: string
  disclaimer: string
  documents_count: number | null
  documents?: VisaDocument[]
  history?: VisaHistoryEntry[]
  can_upload: boolean
  can_withdraw?: boolean
  can_resubmit?: boolean
  next_statuses?: VisaStatus[]
  customer?: { id: number; reference: string; full_name: string } | null
  assigned_to?: number | null
  assignee?: { id: number; name: string } | null
  internal_notes?: string | null
  passport_visible?: boolean
  /** The booking through which the fees are quoted and paid. */
  fee_booking?: VisaFeeBooking | null
}

export interface VisaFeeBooking {
  reference: string
  status: BookingStatus
  status_label: string
  payment_status: string
  currency: string
  total: string
  amount_paid: string
  outstanding: string
}

// ── Travel insurance ──────────────────────────────────────────────

export type InsurancePlanStatus = 'draft' | 'published' | 'archived'

export interface InsuranceBenefit { label: string; limit: string }

export interface InsurancePlan {
  id: number
  name: string
  slug: string
  insurer_name: string
  plan_type: string
  plan_type_label: string
  regions: string[]
  summary: string | null
  description: string | null
  benefits: InsuranceBenefit[]
  excess: string | null
  exclusions: string | null
  max_trip_days: number | null
  min_age: number | null
  max_age: number | null
  price: string | null
  price_basis: string
  price_basis_label: string
  currency: string
  policy_wording_url: string | null
  is_featured: boolean
  status?: InsurancePlanStatus
  sort_order?: number
  created_at?: string
  updated_at?: string
}

export interface InsuranceOptions {
  plan_types: Record<string, string>
  regions: Record<string, string>
  price_basis: Record<string, string>
  disclaimer: string
  mode: 'plans'
  provider: string | null
}

export interface InsuranceMeta {
  plan_types: Record<string, string>
  regions: Record<string, string>
  max_travellers: number
  disclaimer: string
  mode: 'plans'
}

export interface InsuranceCoverDetails {
  plan: { id: number; slug: string; name: string; insurer_name: string; plan_type: string } | null
  destination: string
  region: string | null
  start_date: string
  end_date: string
  days: number
  traveller_ages: number[]
  pre_existing_conditions: boolean
  indicative: { currency: string; price: string; price_basis: string; total: string } | null
}

// ── Subscriptions ─────────────────────────────────────────────────

export interface PlanFeature { key: string; name: string; description: string }

export interface SubscriptionUsage {
  staff: { used: number; limit: number | null }
  bookings_this_month: { used: number; limit: number | null }
  storage_mb: { used: number; limit: number | null }
  custom_domains: { used: number; allowed: boolean }
  features_in_use: Record<string, number>
}

export interface PlanConflict { code: string; key: string | null; message: string }

export type ChangeKind = 'upgrade' | 'downgrade' | 'change' | 'renewal'
export type ChangeMode = 'request' | 'immediate' | 'period_end'

export interface PlanOption {
  plan: Plan
  cycles: Record<'monthly' | 'annual', { kind: ChangeKind; mode: ChangeMode; price: string } | null>
  conflicts: PlanConflict[]
}

export interface SubscriptionChange {
  id: number
  kind: ChangeKind
  billing_cycle: string
  status: 'pending' | 'scheduled' | 'applied' | 'rejected' | 'withdrawn'
  effective_at: string | null
  note: string | null
  decision_note: string | null
  from_plan: { key: string; name: string } | null
  to_plan: { key: string; name: string; price: string; currency: string }
  requested_at: string
  decided_at: string | null
  agency?: { uuid: string; name: string; slug: string; status: string } | null
  requested_by?: { id: number; name: string; email: string } | null
}

export interface SubscriptionEvent {
  id: number
  event: string
  label: string
  plan: string | null
  data: Record<string, unknown>
  actor_type: 'agency' | 'platform' | 'system'
  actor: string | null
  created_at: string
}

export interface AgencySubscriptionState {
  subscription: SubscriptionSummary
  usage: SubscriptionUsage
  options: PlanOption[]
  open_change: SubscriptionChange | null
  rules: { allow_cancel: boolean; renewal_mode: 'request' | 'automatic'; grace_days: number }
  features: PlanFeature[]
  history: SubscriptionEvent[]
}

export interface SubscriptionRules {
  upgrade_mode: 'request' | 'immediate'
  downgrade_mode: 'request' | 'period_end' | 'immediate'
  renewal_mode: 'request' | 'automatic'
  allow_cancel: boolean
  grace_days: number
  reminder_days: number
}

// ── Platform administration ───────────────────────────────────────

export interface PlatformBranding { logo_url: string | null; favicon_url: string | null; primary_color: string | null; accent_color: string | null }

export interface PlatformSite {
  name: string
  self_registration: boolean
  installed: boolean
  branding?: PlatformBranding
  support?: { email: string | null; phone: string | null }
  defaults?: { timezone: string; currency: string }
}

export interface PlatformSettingsState {
  general: { name: string; support_email: string | null; support_phone: string | null; default_timezone: string; default_currency: string; allow_agency_self_registration: boolean; require_admin_two_factor?: boolean }
  branding: PlatformBranding
  payment_gateways: Record<string, boolean>
  meta: { currencies: string[]; gateways: Array<{ key: string; label: string }>; base_domain: string; central_domains: string[] }
}

export interface PlatformGatewayRow {
  gateway: string
  label: string
  offered: boolean
  agencies_configured: number
  agencies_enabled_test: number
  agencies_enabled_live: number
  payments_30d: { succeeded: number; total: number }
  supported_currencies: string[] | null
}

export interface PlatformDomain {
  id: number
  domain: string
  type: 'subdomain' | 'custom'
  is_primary: boolean
  verified_at: string | null
  last_checked_at: string | null
  last_check_error: string | null
  created_at: string
  agency: { uuid: string; name: string; slug: string; status: string } | null
}

export interface PlatformUser {
  id: number
  name: string
  email: string
  status: 'active' | 'suspended'
  role: { key: string; name: string } | null
  invitation_pending: boolean
  last_login_at: string | null
  created_at: string
  two_factor_enabled?: boolean
  is_you: boolean
}

export interface PlatformRoleInfo { key: string; name: string; description: string | null; permissions: string[] }

export type NoticeLevel = 'info' | 'warning' | 'critical'

export interface Announcement {
  id: number
  title: string
  body: string
  level: NoticeLevel
  starts_at: string | null
  ends_at: string | null
  published_at: string | null
  state?: 'draft' | 'scheduled' | 'showing' | 'ended'
  plan_keys?: string[] | null
  emailed_at?: string | null
  emailed_count?: number
  author?: string | null
  created_at?: string
}

export type SupportStatus = 'open' | 'in_progress' | 'waiting_on_agency' | 'resolved' | 'closed'

export interface SupportMessage { id: number; author_type: 'agency' | 'platform'; author: string; body: string; is_internal: boolean; created_at: string }

export interface SupportTicket {
  reference: string
  subject: string
  category: string
  category_label: string
  priority: 'low' | 'normal' | 'high' | 'urgent'
  status: SupportStatus
  status_label: string
  opened_by: string | null
  last_reply_by: 'agency' | 'platform' | null
  last_activity_at: string | null
  resolved_at: string | null
  closed_at: string | null
  created_at: string
  agency?: { uuid: string; name: string; slug: string; status: string } | null
  assigned_to?: { id: number; name: string } | null
  messages?: SupportMessage[]
}

export interface SupportMeta {
  categories: Record<string, string>
  priorities: Record<string, string>
  statuses: Record<string, string>
  assignees?: Array<{ id: number; name: string }>
}

export type CustomerDocumentType = 'passport_photo' | 'passport_data_page'
export interface CustomerDocumentInfo { mime_type: string; size: number; uploaded_by: 'customer' | 'staff'; uploaded_at: string | null; version: string }
