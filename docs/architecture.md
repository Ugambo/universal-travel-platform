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
| `Platform` | Subscription plans and limits, installer, platform console endpoints |
| `Customers` | Customers and travellers (CRM), customer portal |
| `Enquiries` | Public enquiry form and agency inbox |
| `Media` | Validated uploads with per-agency storage prefixes |
| `Audit` | Append-only audit log |
| `Website` | Site bootstrap payload for the SPA |
| `Catalogue` | Destinations, package categories, packages, itineraries, pricing options, public catalogue |
| `Bookings` | Bookings, travellers, status history, quotations, notifications, dashboard metrics |

Each module holds its own `Models`, `Services`, `Http/Controllers`, `Http/Requests` and `Http/Resources`.
Controllers stay thin: validation is in requests, business rules in services, authorisation in
middleware and services (never in the frontend).

Shared conventions:

- JSON envelope `{data, meta}`; errors `{message, code, details}` (`App\Support\Http\ApiException`).
- Listing endpoints use `App\Support\Query\ListQuery`: whitelisted search and sort, `per_page` ≤ 100.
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
| `features/platform` | Platform landing, signup, installer, platform console |
| `components/ui` | Accessible design-system components |
| `lib/` | API client (CSRF, errors), branding, forms, list state |

The router depends on what `/site` returns for the current host: `platform` (central domain),
`agency` (live agency website) or `agency_unavailable` (pending or suspended agency, 503).
Route guards are a UX convenience only: every endpoint enforces authorisation server-side.

Branding is applied through CSS custom properties (`--brand-primary`, `--brand-secondary`,
`--brand-accent`, `--brand-on-primary`, …) mapped into Tailwind tokens (`bg-brand`,
`text-on-brand`). Text colour on brand surfaces is chosen for WCAG contrast.

## Data model (current)

`agencies`, `agency_domains`, `agency_settings`, `agency_modules`, `subscription_plans`,
`agency_subscriptions`, `platform_settings`, `users`, `roles`, `permissions`, `role_permissions`,
`agency_user` (memberships), `user_password_resets`, `sessions`, `media`, `audit_logs`, `customers`,
`travellers`, `contact_enquiries`, `destinations`, `package_categories`, `tour_packages`,
`package_itinerary_days`, `package_prices`, `bookings`, `booking_travellers`,
`booking_status_history`, `quotations`, `quotation_items`, plus Laravel's `cache`, `jobs` and `personal_access_tokens` tables.

All tenant-owned tables carry `agency_id` with an index. Child tables reference their parent through
a composite foreign key `(agency_id, parent_id)`, so the database itself rejects cross-agency links.
