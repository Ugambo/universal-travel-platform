# Architecture

## Overview

```
Browser ──► nginx (SPA static files)
            ├─ /api/*, /sanctum/*  ──► Laravel (PHP-FPM)  ──► MySQL
            └─ /storage/*          ──► public media volume
                                      Laravel queue worker ─┘ (mail, notifications)
                                      Laravel scheduler
```

The SPA and the API share one origin per agency domain (`https://agency.example/` and
`https://agency.example/api/v1`). Sessions are therefore first-party, host-only cookies: a session on
one agency's domain is never sent to another's.

## Backend: modular monolith

Code is grouped by business module under `backend/app/Modules`:

| Module | Responsibility |
|---|---|
| `Tenancy` | `TenantContext`, `TenantResolver`, `AgencyScope`, `BelongsToAgency`, tenant middleware |
| `Agencies` | Agency, domains, settings schema, services catalogue, registration and lifecycle |
| `Identity` | Users, roles, permissions, memberships, auth, password reset, staff management |
| `Platform` | Subscription plans, limits and features (`SubscriptionService`, `SubscriptionUsage`, `FeatureCatalog`), lifecycle (`SubscriptionLifecycle`: changes, renewals, cancellation, grace, expiry, configurable `SubscriptionRules`), subscription e-mails, installer, platform console endpoints; platform settings and branding (`PlatformSettings`), platform analytics (`PlatformAnalytics`: live cross-agency queries), platform users (`PlatformUserService`), notices (`PlatformAnnouncement`, `SendAnnouncementEmails`) |
| `Customers` | Customers and travellers (CRM), customer portal |
| `Enquiries` | Public enquiry form and agency inbox |
| `Media` | Validated uploads with per-agency storage prefixes |
| `Audit` | Append-only audit log |
| `Operations` | Encrypted backups and restores (`BackupService`), heartbeats of background work (`Heartbeats`, `SystemHeartbeat`), the scheduled task list (`ScheduledTasks`), the system status report (`SystemStatus`) and its console and monitoring endpoints |
| `Support` | Support requests between agencies and the platform (`SupportService`, `SupportPresenter`: internal notes and platform staff names never reach agencies) |
| `Website` | Site bootstrap payload for the SPA |
| `Catalogue` | Destinations, package categories, packages, itineraries, pricing options, public catalogue |
| `Bookings` | Bookings, travellers, status history, quotations, notifications, dashboard metrics |
| `Integrations` | Per-agency provider connections (`IntegrationConnection`, encrypted credentials), `IntegrationRegistry` of provider adapters by category, connection checks; providers in `Providers/` (Duffel for flights, Termii for SMS / WhatsApp) |
| `Messaging` | `TextNotifier` (a short SMS / WhatsApp copy of customer e-mails, only for customers who opted in; sandbox mode logs and never sends), `SendTextMessage` job (claimed once, never retried), `text_messages` log |
| `Flights` | Airport reference data, flight search and offer re-pricing through the connected provider, flight request details (`FlightRequestDetails`) |
| `Hotels` | Agency-managed hotels and room types, public hotel search (capacity-aware), hotel stay request details (`HotelRequestDetails`). No external hotel provider adapter yet: `Integrations\\Contracts\\HotelProvider` defines the contract |
| `Visa` | Visa services (`VisaServiceManager`), applications with their own `VA-` references, workflow (`VisaStatus`), private documents and status history (`VisaApplicationService`), e-mails (`VisaNotifier`). Applications are not bookings: they carry applicant identity data and documents that bookings never hold |
| `Insurance` | Agency travel insurance plans (`InsurancePlanService`), public plan list, quote request details (`InsuranceRequestDetails`). No insurer adapter yet: `Integrations\\Contracts\\InsuranceProvider` defines the contract |
| `Payments` | Gateway adapters (`Gateways/`: Paystack, Flutterwave, Stripe behind `GatewayAdapter`), gateway settings, payments, ledger, refunds, webhooks, reconcile job, PDF documents |

Each module holds its own `Models`, `Services`, `Http/Controllers`, `Http/Requests` and `Http/Resources`.
Controllers stay thin: validation is in requests, business rules in services, authorisation in
middleware and services (never in the frontend).

Shared conventions:

- JSON envelope `{data, meta}`; errors `{message, code, details}` (`App\Support\Http\ApiException`).
- Listing endpoints use `App\Support\Query\ListQuery`: whitelisted search and sort, `per_page` ≤ 100.
- Service-specific request data (a flight itinerary, a hotel stay, insurance cover) is
  validated by a `ServiceDetailsHandler` registered in `Bookings\\Support\\ServiceDetailsRegistry` and
  stored as JSON in `bookings.service_details`; the booking keeps its common columns (dates,
  destination text, party) derived from it.
- Settings are typed key/value pairs described by `AgencySettingsSchema`; only public groups reach
  the public site payload.

## Frontend

`frontend/src` is organised by feature:

| Path | Contents |
|---|---|
| `app/` | App shell, query client, router built per site kind |
| `features/site` | Loads `/site`, applies branding CSS variables and meta tags |
| `features/public` | Agency website (home, services, about, contact) |
| `features/auth` | Login, registration, password reset/invitation, route guard |
| `features/account` | Customer portal |
| `features/admin` | Agency console |
| `features/payments` | Payment and refund components shared by the console and the portal |
| `features/platform` | Platform landing, signup, installer, platform console |
| `features/support` | Support request thread, reply box and status badges shared by both consoles |
| `components/ui` | Accessible design-system components |
| `components/charts` | Accessible charts (column chart with keyboard readout and table view) |
| `i18n/` | Website languages: English text as the key, Hausa in `ha.ts`, English fallback |
| `lib/` | API client (CSRF, errors), branding, forms, list state |

The router depends on what `/site` returns for the current host: `platform` (central domain),
`agency` (live agency website) or `agency_unavailable` (pending or suspended agency, 503).
Route guards are a UX convenience only: every endpoint enforces authorisation server-side.

Branding is applied through CSS custom properties (`--brand-primary`, `--brand-secondary`,
`--brand-accent`, `--brand-on-primary`, …) mapped into Tailwind tokens (`bg-brand`,
`text-on-brand`). Text colour on brand surfaces is chosen for WCAG contrast.

### Languages

An agency can offer its public website in Hausa as well as English (Content & SEO → Languages,
`settings.manage`). Visitors then get an English / Hausa switcher. The choice is kept in the
browser (a `?lang=ha` link sets it too) and, for a signed-in customer, saved as the language of
their e-mails; a customer who chose Hausa starts in Hausa on a new device (`locale` in
`GET /auth/me`) unless that browser has a choice of its own.

All public pages, the sign-in and e-mail pages and the customer account area are translated,
including the shared booking, payment, visa, flight, hotel and insurance components they use.
The staff and platform consoles are always English (`<EnglishOnly>` in `app/routes.tsx`), even
where they reuse those components. Still English: country names, messages written by the server
(validation and error text from the API), and text the agency writes itself (headline, company
profile, service, package, hotel and room names, quotation lines), which is shown as written.

Customer-facing text is wrapped in `t('…')`, or `<Trans text="… {link} …">` for a sentence with a
link inside it, so each whole sentence is translated. `src/test/i18n-coverage.test.ts` fails when
customer-facing text has no Hausa entry, and checks that every `{placeholder}` is kept. The Hausa
dictionary is downloaded only when a visitor chooses Hausa. The Hausa text, here and in
`backend/lang/ha.json`, needs review by a native speaker: `tools/hausa-review/` makes a review
sheet for the reviewer and applies the corrections they send back.

## Data model (current)

`agencies`, `agency_domains`, `agency_settings`, `agency_modules`, `subscription_plans`,
`agency_subscriptions`, `subscription_changes`, `subscription_events`, `platform_settings`, `platform_announcements`, `support_tickets`, `support_messages`, `users`, `roles`, `permissions`, `role_permissions`,
`agency_user` (memberships), `user_password_resets`, `sessions`, `media`, `audit_logs`, `customers`,
`travellers`, `contact_enquiries`, `destinations`, `package_categories`, `tour_packages`,
`package_itinerary_days`, `package_prices`, `bookings`, `booking_travellers`,
`booking_status_history`, `quotations`, `quotation_items`, `payment_gateways`, `payments`, `refunds`,
`payment_events`, `document_sequences`, `integration_connections`, `hotels`, `hotel_rooms`, `visa_services`, `visa_applications`, `visa_application_documents`, `visa_application_status_history`, `insurance_plans`, `airports` (global reference
data loaded from `database/data/airports.csv`), plus Laravel's `cache`, `jobs` and `personal_access_tokens` tables.

All tenant-owned tables carry `agency_id` with an index. Child tables reference their parent through
a composite foreign key `(agency_id, parent_id)`, so the database itself rejects cross-agency links.

## Payments flow

1. Staff send a quotation; the customer accepts it → booking *awaiting payment* (total fixed by the server).
2. Optionally staff request a deposit (`deposit_amount`); the customer is e-mailed.
3. The customer picks deposit/full/balance and a gateway; the API creates a `payments` row with a
   unique `PAY-` reference and the server-computed amount, then asks the gateway for a hosted checkout
   URL (HTTP call outside the database transaction).
4. The customer pays on the gateway's page. Any of three paths then calls the gateway's verify API
   with the agency's key: the return page, the signed webhook, or `payments:reconcile`.
5. `PaymentService::apply` locks the booking and payment, checks amount, currency and transaction id,
   marks the payment, assigns a receipt number and lets `BookingLedger` recompute `amount_paid`,
   `amount_refunded`, `payment_status` and the system status transitions (*payment processing*, *paid*,
   *refunded*). Each change is in the status history and audit log.
6. Confirmation stays a staff action (needs the deposit or full payment); payment never confirms a
   booking by itself because supplier reservations are not automated.
