# Roadmap and incomplete functionality

Legend: ✅ done (backend, frontend, validation, authorisation and tests) · 🟡 partial · ⬜ not started.

## Milestone 1: Phases 1–2 (this delivery)

| Item | Status | Notes |
|---|---|---|
| Laravel API, MySQL, health check | ✅ | |
| React TypeScript app | ✅ | Type-checked, linted, built, tested |
| Secure authentication | ✅ | Staff, customer, platform; reset and invitations |
| Agency registration | ✅ | Self-service (pending verification) and by platform admin |
| Agency configuration | ✅ | Profile, branding, content, SEO (server-written page titles and link-preview tags, robots.txt, sitemap.xml: [seo.md](seo.md)), services, domains, compliance record |
| Tenant identification and isolation | ✅ | Tested at API, model, DB and queue level |
| Initial platform admin | ✅ | CLI installer and token-protected web installer |
| Initial HJS agency record | ✅ | `platform:initial-agency` |
| Roles and permissions | ✅ | 9 system roles + custom roles |
| Subscription plans and limits | ✅ | Limits enforced on the server (staff, bookings a month in the agency time zone, storage, services, custom domain, features). Lifecycle in milestone 5. **No billing**: see there. |
| Customers (CRM) | 🟡 | Customers CRUD with encrypted passport fields. Travellers exist in the schema and model (with the composite tenant FK) but have no API endpoints or UI yet. |
| Contact enquiries | ✅ | Website form → admin inbox |
| Customer portal | ✅ | Profile, password, e-mail confirmation, bookings (travellers, accept/decline quotations), online payment, payment history, receipts, invoice and quotation PDFs, refund requests |
| Audit log | ✅ | Agency and platform views |
| Hausa language (website and e-mails) | 🟡 | Agencies can offer the public website in Hausa; customers who choose it get their booking, payment, refund, visa and account e-mails (and SMS copies) in Hausa, with English fallback. The whole public website and the customer account area are translated; staff consoles, country names and server messages stay in English. **The Hausa text was written without a native speaker and must be reviewed before an agency switches it on.** |
| SMS / WhatsApp updates (Termii) | 🟡 | Opt-in short copies of customer e-mails through the agency's own Termii account; sandbox mode only logs; message log for staff. **Not exercised against a real Termii account**: the adapter follows Termii's documented send and balance endpoints and is tested with HTTP fakes, because this build environment cannot reach Termii and has no key. Check one real message in production mode before relying on it. |
| Online visa fee payment | ✅ | Staff request the fees from the application; the customer accepts the quotation and pays online through the linked booking (same verified checkout, receipts, refunds). |
| Saved travellers | ✅ | Customers keep up to 20 travellers (passport encrypted, shown masked) and fill booking travellers from them; the passport is copied on the server. Optional "save to my profile" from a booking. Staff see them read-only. |
| Booking confirmation PDF | ✅ | Once confirmed: trip, traveller names, itinerary, supplier references recorded by staff (airline, hotel; shown to the customer only after confirmation), payment summary. Staff and customer download; the confirmation e-mail points to it. |
| Finance exports | ✅ | CSV of bookings, payments and refunds for a period (agency time zone, up to a year), Operations → Exports; needs *View reports* plus the matching view permission; formula-safe cells; audit-logged. |
| Unused image clean-up | ✅ | Nightly `media:prune`: replaced or removed images are deleted from storage once nothing references them, so storage use (and the plan limit) reflects what is shown. |
| Error tracking | ✅ | Optional Sentry for server exceptions (off without a DSN), website crash reports through the platform's own API with a crash screen instead of a blank page; personal data scrubbed on the server before anything is logged or sent. |
| Two-step sign-in | ✅ | Staff and platform administrators: authenticator app (TOTP) with replay protection, 8 one-time recovery codes, password re-check for changes, requirement per agency and for platform administrators (setup screen until met), resets by managers, administrators or a server command, all audited. Customers do not use it. |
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
| Notifications | 🟡 | Queued e-mails for new requests, quotations, answers and key status changes, sent under the agency's name with replies going to the agency ([email.md](email.md)). No per-agency templates, SMS or WhatsApp. |
| Dashboard | ✅ | Live database metrics with date ranges and table views |
| Payment and confirmation | ✅ | See milestone 3. A booking can be confirmed only once the requested deposit (or the full amount) has been received; confirmation itself stays a manual staff decision, made after suppliers confirm. |

## Milestone 3: payments, refunds and documents

| Item | Status | Notes |
|---|---|---|
| Gateway settings per agency | ✅ | Paystack, Flutterwave, Stripe; test/live mode (live only for verified agencies); keys encrypted at rest, write-only (only the last 4 characters are shown); key-format check per mode; currency restriction; connection test; removal blocked while payments are open |
| Online payments (hosted checkout) | 🟡 | Full, deposit and balance payments; server-computed amounts; checkout reuse; verification on return, by webhook and by a scheduled reconcile job; amount/currency/transaction mismatches held for review. **Not yet exercised against real Paystack/Flutterwave/Stripe test accounts**: the adapters follow the providers' documented APIs and are tested with recorded-shape HTTP fakes, because this build environment cannot reach the gateways and has no keys. Run one full test-mode payment and refund per gateway before going live ([payments-go-live.md](payments-go-live.md)). |
| Webhooks | 🟡 | Signature verification per agency, idempotent event log, retries, re-verification through the API. Same caveat: signatures are tested against the documented algorithms, not against live gateway deliveries. |
| Manual payments | ✅ | Bank transfer, cash, POS, cheque, mobile money; clearly labelled as recorded by the agency; void with reason (audited) |
| Deposits and payment requests | ✅ | Staff request a deposit or the full amount; the customer is e-mailed; confirming requires the deposit |
| Refunds | 🟡 | Customer requests, staff approval/decline, partial refunds, gateway refunds with status polling, manual refunds. Gateway refunds share the caveat above. |
| PDFs | ✅ | Quotation, invoice (sequential `INV-YYYY-NNNNNN` per agency) and receipt (`RCT-…`) with agency branding; staff and customer downloads; booking confirmation PDFs are not built (no supplier confirmations yet) |
| Payment notifications | ✅ | E-mails for payment requested, received, failed, held for review, refund requested/completed/declined |
| Dashboard | ✅ | Collected (verified only), refunded, awaiting payment, refund requests and payments needing review |
| Multiple currencies | 🟡 | Each booking is paid in its own currency; no conversion |

## Milestone 4: advanced travel services

| Item | Status | Notes |
|---|---|---|
| Integrations framework | ✅ | Provider registry by category (flights, hotels, insurance), per-agency connections with encrypted write-only credentials, sandbox/production modes (production only for verified agencies, credential format checked per mode), one enabled provider per category, connection test, audit entries |
| Flight requests (enquiry mode) | ✅ | One-way, round trip and multi-city (up to 6 legs), airport lookup over 3,244 airports with scheduled service (OurAirports), passengers and cabin class, flexible dates and airline preference; staff dashboard, itinerary editing, itinerary on admin and customer booking pages |
| Live fare search (Duffel) | 🟡 | Public search only with a production connection; sandbox results are staff-only and labelled. A chosen fare is re-fetched from the provider and attached to the request; the agency still quotes. **Not exercised against a real Duffel account**: the adapter follows Duffel's documented v2 API and is tested with HTTP fakes, because this build environment cannot reach api.duffel.com and has no token. |
| Instant flight booking (order creation, ticketing) | ❌ | Deliberately not built: it needs the agency's Duffel balance or payment set-up and must be verified against a real account first. Flights stay enquiry → quotation → payment → manual confirmation. |
| Hotels (agency listings) | ✅ | Hotels with room types (capacity, bed, size, board, amenities, images, indicative nightly rate, availability status, visibility), public search by destination/standard/amenities and party size, hotel pages, stay requests for a listed room or any hotel in a destination, stay card for staff and customers. Availability is a status the agency maintains, not a live allotment: every request is confirmed with the hotel by staff. |
| External hotel inventory | ❌ | Contract defined (`HotelProvider`), no adapter: hotel APIs (e.g. wholesalers, channel managers) need commercial agreements and credentials that are not available here. |
| Visa assistance | ✅ | Visa services per destination country and visa type (requirements list, processing time, validity, entries, maximum stay, agency service fee, indicative government fee); applications by verified customers (or by staff for a customer) with encrypted passport numbers, private document uploads (PDF/JPG/PNG, 5 MB, 30 per application), per-document review, workflow Submitted → Under review ⇄ Documents required → Processing → Approved/Rejected → Completed (or Cancelled/withdrawn), status history, e-mails to applicant and agency, assignment and internal notes. Approved/Rejected record the authority's decision; the disclaimer that the authority decides is shown on every visa page and e-mail. Visa fees are not charged online yet: the agency invoices them through a booking or offline. Applications collect the details most visa forms ask for (sex, place of birth, passport issue date and country, home address, occupation, funding and sponsor, previous refusals, emergency contact), enforce a per-service passport validity rule, show a per-requirement document checklist, and can reuse the passport photo and data page kept on the customer's profile. |
| Visa provider / e-visa portals | ❌ | No integration: governments' e-visa portals and visa outsourcing centres offer no general agency API. Staff lodge applications themselves and record the outcome. |
| Travel insurance (agency plans) | ✅ | Plans with the underwriting insurer's name, plan type (single trip, annual multi-trip, student, pilgrimage, business), area of cover, cover limits, excess, exclusions, longest trip, age range, policy wording link and an indicative price (per traveller, per traveller per day or per policy). Public comparison page and quote requests (destination, area, cover dates up to 366 days, each traveller's age, pre-existing conditions flag) checked against the chosen plan; the server computes the indicative total. Requests are enquiries: the agency gets the insurer's quote and replies with a quotation. The disclaimer that the insurer underwrites cover and that cover starts only when the policy is issued is shown with every plan and request. |
| Insurer API (online quote, policy issue) | ❌ | Contract defined (`InsuranceProvider`), no adapter: insurer APIs require a distribution agreement and credentials that are not available here. No policy is issued or simulated by the platform. |

## Milestone 5: platform administration (Phase 10)

| Item | Status | Notes |
|---|---|---|
| Subscription lifecycle | ✅ | Agency owners upgrade, downgrade, switch billing cycle, request renewal, cancel at the period end and undo it (`/admin/subscription`). Each change applies now, at the period end, or waits for platform approval according to **configurable rules** (`/platform/subscriptions`): upgrade, downgrade and renewal modes, whether agencies may cancel, grace days, reminder days. A change the agency does not fit (more staff, storage, services, custom domains or features in use than the plan allows) is refused with the list of conflicts; a platform admin can force it. Hourly `subscriptions:process` applies scheduled changes (or blocks them if the agency no longer fits), ends trials, renews automatically when that rule is chosen, moves unrenewed periods into a grace period and then expires them, and sends renewal reminders. Every step is recorded in the subscription history, audit-logged where staff act, and e-mailed to the agency. |
| Subscription billing | ❌ | Deliberately not built: the platform has no payment account of its own. Each period records the plan's price; the operator collects it offline and approves renewals once paid. Screens and e-mails say so. |
| Feature limits | ✅ | Plan features `online_payments` (gateway settings and checkout) and `integrations` (provider connections and live search) are enforced in the services, not just hidden. Storage counts media and visa documents. Media are never deleted yet, so storage use only grows. |
| Platform settings and branding | ✅ | Platform name, support e-mail/phone, default time zone and currency for new agencies, whether agencies may self-register, logo/favicon/colours for the central site and console (`/platform/settings`). Changes are audit-logged with the changed values only. |
| Payment gateway management | ✅ | The platform chooses which gateways it offers (`/platform/payment-gateways`), with per-gateway counts of agencies configured and enabled (test/live) and 30-day payment totals. A withdrawn gateway cannot be newly enabled by agencies (403 `gateway_not_offered`) and is no longer offered at checkout; payments already started are still verified and refunds still work. Credentials stay per agency. |
| Domain management | ✅ | Every agency domain across the platform with search and filters, DNS re-check for custom domains, and removal of a custom domain with a reason (the agency is e-mailed). Platform subdomains cannot be removed. |
| Platform administrators | ✅ | Invite platform users with a platform role (e-mailed link to set a password), change role, suspend (sessions and tokens revoked) and reactivate, resend invitations. Nobody can change their own account, grant permissions they do not hold, or demote/suspend the last active super administrator. |
| Platform notices | ✅ | Notices (info / warning / critical) for all agencies or chosen plans, with an optional schedule. Published notices show as a banner in the agency console (critical ones cannot be dismissed); the platform can also e-mail them once to the contact address of each targeted active agency. Drafts can be deleted; published notices can be ended. |
| Support requests | ✅ | Agencies open requests (topic, priority) and follow the conversation (`/admin/support`); platform staff assign, prioritise, reply, add internal notes (never shown to agencies) and resolve (`/platform/support`). Platform staff appear to agencies as "{platform} support". E-mails go to the support address, the assignee and the agency; resolved requests close after 14 days (`support:close-resolved`). No file attachments yet. |
| Platform analytics | ✅ | `/platform` overview for the last 7 days, 30 days, 90 days or 12 months (platform time zone): agencies by status, trials and new agencies; subscriptions by plan, renewals and trials ending, past due, cancelling, and the plan prices recorded per month; customers; bookings (new, confirmed, cancelled, by service) with a per-day/week/month chart and table view; payments agencies received per currency (live gateway and staff-recorded only; test-mode payments shown apart; refunds; by gateway); agencies with the most bookings; and a list of what needs the platform team. All figures are live queries. There is no platform revenue to report: the platform takes no commission and no subscription payments. No currency conversion and no exports yet. |
| Impersonation | ❌ | Permission defined, not implemented: it needs a separate, audited session design. |

## Milestone 6: testing and security (Phase 11)

| Area | Status | Notes |
| --- | --- | --- |
| Security testing | ✅ | Route-table sweeps (authentication, permissions, rate limits), cross-tenant identifier sweep, permission-before-lookup, API and SPA security headers with a CSP verified on the production build. See [security.md](security.md). |
| Performance testing | ✅ | N+1 guard, query budget test over every list endpoint, bundle budget, synthetic-volume load test with index fixes. See [performance.md](performance.md). |
| Accessibility testing | ✅ | axe-core WCAG 2.1 A/AA scan of 68 page states (0 violations after contrast fixes), skip links, per-page titles and focus on navigation, contrast warnings for agency colours. No manual screen-reader audit yet. See [testing.md](testing.md). |
| Continuous integration | ✅ | GitHub Actions: backend tests on MySQL 8.4, Pint, `composer audit`; frontend type check, lint, tests, build, bundle budget, `npm audit`. |
| Dependency updates | ✅ | Dependabot: weekly grouped minor/patch pull requests for Composer and npm, majors one by one; monthly for Actions and Docker images. |
| Browser journey tests | ✅ | Playwright against the real backend: sign-up and e-mail confirmation, request, quotation, acceptance, card payment (Paystack stand-in, server-side verification, duplicate webhook counted once), staff confirmation and PDF; declined payment and forged webhook. Runs in CI. |
| Fuller API documentation | ✅ | Request bodies, parameters and success responses for all 239 operations, generated from the code (Scramble) and merged with the hand-written descriptions by `php artisan api:docs`; a test fails while the spec is out of date. |
| Optional Redis | ✅ | Cache, sessions and queue on Redis by setting three variables (the database stays the default); Docker profile `redis` with password, disk persistence and a safe eviction policy; Redis health and queue-age checks in the system status; tests on a real Redis server in CI. Queue `retry_after` raised above the worker timeout. |

## Milestone 7: deployment and operations (Phase 12)

| Item | Status | Notes |
| --- | --- | --- |
| Production environment | ✅ | Docker Compose stack: MySQL 8.4, PHP-FPM API, queue worker, scheduler, nginx, optional Caddy; private-documents volume; log rotation; restart policies; health checks; release tag (`APP_VERSION`). Production checklist and traditional-server instructions in [deployment.md](deployment.md). |
| Domains and SSL | ✅ | Caddy with automatic HTTPS, HTTP→HTTPS redirect and HSTS; on-demand certificates only for central domains and verified agency domains (`/api/v1/tls/ask`). The real client IP is passed through, and spoofed `X-Forwarded-For` is ignored. Verified with Caddy's internal CA; **real Let's Encrypt issuance not exercised** (the build environment has no public address). Wildcard certificates via DNS-01 are documented, not built in. |
| Database backups | ✅ | `backup:run` daily: consistent `mysqldump`, upload archive, age encryption to public keys only, SHA-256 manifest, retention, optional off-site copy to S3-compatible storage (tested against an S3 emulator, not a real provider). `backup:restore` refuses the live database, non-empty targets, damaged files and wrong keys, and compares the restored schema with the manifest. Restore drill documented and tested. |
| Queue workers and scheduler | ✅ | Worker with retries, timeout and hourly recycling; scheduler with a heartbeat and per-task outcome recording; failed-job pruning. |
| Logging | ✅ | JSON logs to stderr (Laravel, nginx, Caddy) with a request id, set by the proxy and returned as `X-Request-Id`; query strings are not logged; optional Slack error alerts. |
| Monitoring | ✅ | System status in the platform console (`platform.system.view`), `php artisan system:status` and `GET /api/v1/health/details` (bearer token, 503 on critical). Alerting is left to an external uptime monitor. |
| Documentation | ✅ | [deployment.md](deployment.md), [backup-restore.md](backup-restore.md), [operations.md](operations.md), [environment.md](environment.md). |

## Not started (later phases from the specification)

- Booking **instant mode**, inventory reservation and post-payment recovery (needs inventory providers)
- **PDFs**: booking confirmations, vouchers and itineraries (needs supplier confirmations)
- **Notifications**: templated e-mail/SMS/WhatsApp per agency; in-app notifications (fixed booking e-mails exist)
- **Reports**: exports (CSV/PDF), scheduled reports and currency conversion for the dashboards
- **CMS pages**, blog, FAQs, testimonials (only if real)
- Platform: impersonation (permission defined, not implemented), agency data export/deletion,
  subscription billing, support request attachments
- Per-agency data export and restore (backups cover the whole platform)
- Media on S3 (`MEDIA_DISK=s3`): the adapter is installed but serving uploads from S3 has not been exercised
- Multi-language content and currency conversion

## Needs external credentials or decisions

| Item | Needed for |
|---|---|
| SMTP (or e-mail API) credentials | Delivering invitations, password resets, enquiry alerts |
| DNS for the platform domain (wildcard), a public server and a Let's Encrypt account e-mail | Agency subdomains and custom domains in production (certificates are automatic with the `tls` profile) |
| An S3-compatible bucket and credentials | Off-site backup copies |
| An external uptime monitor | Alerting on `/api/v1/health/details` |
| Paystack / Flutterwave / Stripe test keys (per agency), and outbound access to their APIs | Verifying the payment adapters end to end in test mode; then live keys after platform verification of the agency |
| Flight / hotel inventory provider contracts and API keys | Instant booking (not built; refused today) |
| SMS / WhatsApp Business provider | Messaging (not built) |
| HJS owner: phone/WhatsApp, approved business description, any travel licences | Completing the HJS website truthfully (see compliance.md) |
