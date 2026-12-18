# Roadmap and incomplete functionality

Legend: ✅ done (backend, frontend, validation, authorisation and tests) · 🟡 partial · ⬜ not started.

## Milestone 1: Phases 1–2 (this delivery)

| Item | Status | Notes |
|---|---|---|
| Laravel API, MySQL, health check | ✅ | |
| React TypeScript app | ✅ | Type-checked, linted, built, tested |
| Secure authentication | ✅ | Staff, customer, platform; reset and invitations |
| Agency registration | ✅ | Self-service (pending verification) and by platform admin |
| Agency configuration | ✅ | Profile, branding, content, SEO, services, domains, compliance record |
| Tenant identification and isolation | ✅ | Tested at API, model, DB and queue level |
| Initial platform admin | ✅ | CLI installer and token-protected web installer |
| Initial HJS agency record | ✅ | `platform:initial-agency` |
| Roles and permissions | ✅ | 9 system roles + custom roles |
| Subscription plans and limits | 🟡 | Limits enforced. **No billing**: plan changes are recorded, not charged. `max_bookings_per_month` is enforced (agency time zone); `storage_mb` is stored but not yet enforced (no storage accounting yet). |
| Customers (CRM) | 🟡 | Customers CRUD with encrypted passport fields. Travellers exist in the schema and model (with the composite tenant FK) but have no API endpoints or UI yet. |
| Contact enquiries | ✅ | Website form → admin inbox |
| Customer portal | 🟡 | Profile, password, e-mail confirmation and bookings (view, travellers, accept/decline quotations). No documents or payments yet. |
| Audit log | ✅ | Agency and platform views |
| Docker / deployment | ✅ | Compose stack verified locally |
| OpenAPI | 🟡 | Every endpoint, auth, permission and error documented; request/response bodies are generic objects |

## Milestone 2: catalogue and booking workflow (enquiry mode)

| Item | Status | Notes |
|---|---|---|
| Destinations and package categories | ✅ | Admin CRUD, public pages, unique per-agency slugs |
| Tour/holiday packages | ✅ | Itinerary builder, pricing options, gallery, SEO, inclusions; publishing requires the service to be enabled; public listing with search, price/duration/date filters and sorting |
| Package availability | 🟡 | Manual availability label and seat count only; no inventory reservation |
| Booking requests | ✅ | From package pages, `/book` (any enabled service) and by staff; unique `BK-` references; plan limit enforced |
| Booking workflow | ✅ | Controlled transitions with per-target permissions, status history, audit log; payment states can only be set by the system |
| Quotations | ✅ | Versioned, itemised, exact integer-cent totals, validity dates, superseding, daily expiry job |
| Customer acceptance | ✅ | Portal accept/decline; staff can record an answer received by phone with a required note |
| Travellers | 🟡 | Per-booking traveller details with encrypted, masked passports. Not yet linked to the reusable CRM `travellers` table. |
| Notifications | 🟡 | Queued e-mails for new requests, quotations, answers and key status changes. No per-agency templates, SMS or WhatsApp. |
| Dashboard | ✅ | Live database metrics with date ranges and table views |
| **Payment and confirmation** | ⬜ | Accepted bookings stop at *awaiting payment*. Staff cannot confirm an unpaid booking, and nothing marks a booking paid. |

## Not started (later phases from the specification)

- Booking **instant mode**, inventory reservation and post-payment recovery (needs payments and providers)
- **Payments**: Paystack, Flutterwave and Stripe adapters with server-side verification and
  signed, idempotent webhooks; manual/bank-transfer recording; refunds
- **PDFs**: quotations, invoices, receipts, booking confirmations (dompdf is installed, unused)
- **Notifications**: templated e-mail/SMS/WhatsApp per agency; in-app notifications (fixed booking e-mails exist)
- **Flights, hotels, visa, insurance** modules and provider integrations
- **Reports** and dashboards beyond live counts; data exports
- **CMS pages**, blog, FAQs, testimonials (only if real)
- Platform: impersonation (permission defined, not implemented), platform user management,
  platform settings UI, agency data export/deletion, billing
- Per-agency backups; Caddy on-demand TLS `ask` endpoint for custom domains
- Multi-language content and currency conversion
- Two-factor authentication

## Needs external credentials or decisions

| Item | Needed for |
|---|---|
| SMTP (or e-mail API) credentials | Delivering invitations, password resets, enquiry alerts |
| DNS for the platform domain (wildcard) and TLS certificates | Agency subdomains and custom domains in production |
| Paystack / Flutterwave / Stripe keys (per agency) | Payments (not built) |
| Flight / hotel inventory provider contracts and API keys | Instant booking (not built; refused today) |
| SMS / WhatsApp Business provider | Messaging (not built) |
| HJS owner: phone/WhatsApp, approved business description, any travel licences | Completing the HJS website truthfully (see compliance.md) |
