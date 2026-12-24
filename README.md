# Universal Travel Platform

A multi-tenant, white-label platform for travel agencies. One codebase runs either as a
**SaaS** (many agencies, each on its own subdomain or verified custom domain) or as a
**standalone** install for a single agency.

- **Backend:** Laravel 13 · PHP 8.3 · MySQL 8 · Sanctum SPA auth · queues and scheduler
- **Frontend:** React 19 · TypeScript · Vite · Tailwind CSS 4 · React Router · TanStack Query · React Hook Form · Zod
- **Ops:** Docker Compose (nginx + PHP-FPM + queue worker + scheduler + MySQL)

> **Status:** Phases 1–2 (foundation, multi-tenant core) are complete, plus authentication, RBAC,
> agency configuration, branding, public agency website, contact enquiries, customer records, the
> platform console, the **package catalogue** and the **enquiry-mode booking workflow** (request →
> quotation → customer acceptance), and **payments**: per-agency Paystack/Flutterwave/Stripe
> settings, hosted checkout with server-side verification and signed webhooks, manual payments,
> deposits, refunds, and quotation/invoice/receipt PDFs, and **subscription management** (plan changes, renewals and cancellation under configurable rules, server-enforced feature and storage limits; no subscription billing). The gateway adapters follow the providers'
> documented APIs but **have not yet been run against real test-mode accounts** (see
> [docs/roadmap.md](docs/roadmap.md)). Flight booking runs as enquiries (optional Duffel fare search, unverified against a real account); hotels, visa assistance and travel insurance are agency-managed, with no external hotel, visa or insurer API. No external
> integration is simulated.

## What works today

| Area | Highlights |
|---|---|
| Tenancy | Agency resolved from the verified Host only; fail-closed model scope; cross-tenant writes refused; composite FKs; tenant context carried into queued jobs |
| Auth | Staff, customer and platform accounts; SPA cookie sessions (host-only); password reset and invitations linked to the agency's own domain; rate limits |
| RBAC | 9 system roles + custom roles; privilege-escalation guards; last-owner protection |
| Agencies | Self-registration (pending verification), platform verification/suspension, plans with server-enforced limits |
| Subscriptions | Agency owners change, renew or cancel their plan; changes apply now, at the period end or after platform approval per configurable rules; usage checked against the target plan; trials, grace periods, expiry and reminders run hourly. Prices are recorded, not charged |
| Website | Per-agency branding (logo, colours, font), content, SEO, services; public site with contact form |
| Domains | Platform subdomains + custom domains verified via DNS TXT record; platform-wide domain list, DNS re-check and removal |
| Platform console | Live analytics (agencies, subscriptions, customers, bookings, verified payments per currency, attention list), settings and branding, offered payment gateways, platform administrators (invite, roles, suspend), notices to agencies (banner and optional e-mail), support requests with internal notes |
| CRM | Customer records; passport fields and NIN encrypted at rest and masked without permission |
| Catalogue | Destinations, package categories, tour/holiday packages with itinerary builder, pricing options and galleries; public listing with filters |
| Bookings | Website/staff booking requests with unique references, controlled status transitions and history, travellers, versioned quotations, customer accept/decline in the portal, e-mail notifications, live dashboard metrics |
| Payments | Per-agency gateway keys (encrypted, write-only), hosted checkout, verification by API/webhook/reconcile job, manual payments, deposits, refunds, payment dashboard and history |
| Flights | Flight request form (one-way, round trip, multi-city; airport lookup; passengers and class) handled as an enquiry; optional live fare search through the agency's own Duffel account; flight request dashboard and itinerary editing for staff |
| Hotels | Agency-managed hotel listings with room types, images, amenities, indicative nightly rates and availability status; public search by destination, dates and party; stay requests for a listed hotel/room or any hotel in a destination |
| Visa assistance | Visa services per destination and type (requirements, processing information, service and indicative government fees); applications by signed-in customers with private document uploads, staff review of each document, a status workflow with history and e-mails, and the statement that visa decisions are made by the authority, not the agency |
| Travel insurance | Agency-managed plans naming their insurer (cover limits, area, ages, trip length, excess, exclusions, policy wording link, indicative price); public plan comparison and quote requests with travellers' ages, handled as enquiries; the statement that the insurer, not the agency, underwrites cover |
| Integrations | Per-agency provider connections with encrypted, write-only credentials, sandbox/production modes and connection tests |
| Documents | Branded quotation, invoice and receipt PDFs with sequential numbers per agency |
| Enquiries | Website enquiries → agency inbox with status, assignee and internal notes |
| Audit | Append-only audit log with sensitive-value redaction |
| Installer | `php artisan platform:install` (prompted password) or a token-protected web installer that disables itself |
| Operations | Docker stack with automatic HTTPS (Caddy; on-demand certificates only for verified agency domains); daily age-encrypted backups of the database and uploads with off-site copy, checksums and a checked restore command; system status (database, migrations, queue, scheduler and each scheduled task, backups, storage, production settings) in the platform console, on the CLI and as a token-protected monitoring endpoint; JSON logs with request ids ([deployment](docs/deployment.md), [operations](docs/operations.md)) |
| Quality | CI on every pull request; route-table security and cross-tenant sweeps, query budgets for every list, CSP and security headers, bundle budget, axe-core WCAG 2.1 AA scan with skip links and per-page titles ([testing](docs/testing.md), [performance](docs/performance.md)) |

## Quick start (development)

New here? Follow [docs/step-by-step-guide.md](docs/step-by-step-guide.md): one ordered path from
running the platform in VS Code on Windows to a live site on cPanel, with a check after each step. Already live? [docs/cpanel-update.md](docs/cpanel-update.md) installs a new version.

Step-by-step guide for running the platform on your own computer in VS Code, with Docker Desktop
(easiest on Windows) or natively: [docs/local-development.md](docs/local-development.md).

Requirements: PHP 8.3 with `pdo_mysql intl gd zip mbstring`, Composer, Node 22, MySQL 8.

```bash
# 1. Database
mysql -uroot -e "CREATE DATABASE utp; CREATE DATABASE utp_testing; CREATE DATABASE utp_e2e; CREATE USER 'utp'@'localhost' IDENTIFIED BY 'choose-a-password'; GRANT ALL ON utp.* TO 'utp'@'localhost'; GRANT ALL ON utp_testing.* TO 'utp'@'localhost'; GRANT ALL ON utp_e2e.* TO 'utp'@'localhost';"

# 2. Backend
cd backend
cp .env.example .env            # set DB_PASSWORD
composer install
php artisan key:generate
php artisan storage:link        # serves uploaded images (logos, package photos)
php artisan migrate --seed      # dev data: prints one-time random passwords
php artisan serve --host=127.0.0.1 --port=8000

# 3. Frontend (second terminal)
cd frontend
npm ci
npm run dev                     # http://localhost:5173
```

Development seeding creates a platform admin, the HJS GLOBAL BRIDGE LTD agency and a "Demo Voyages"
agency, and prints their credentials once. Open:

- Platform: <http://localhost:5173> (console at `/platform`)
- HJS website: <http://hjs-global-bridge.localhost:5173> (admin at `/admin`)
- Demo Voyages: <http://demo-voyages.localhost:5173>

`*.localhost` resolves to 127.0.0.1 in Chromium and Firefox. Elsewhere, set
`TENANCY_TRUST_TENANT_HEADER=true` (development only) and open
`http://localhost:5173/?tenant=hjs-global-bridge.localhost`.

For a clean install without demo data, run `php artisan migrate`, then `php artisan platform:install`
and `php artisan platform:initial-agency --owner-name="…" --owner-email=…`.

## Tests

```bash
cd backend && php artisan test        # 250 tests, MySQL database utp_testing (backup tests need mysqldump and age)
cd frontend && npm test               # 116 tests (Vitest + Testing Library)
cd frontend && npm run test:e2e       # browser journeys (Playwright), database utp_e2e, see docs/testing.md
cd frontend && npm run typecheck && npm run lint && npm run build
```

## Deployment

Production runs as a Docker Compose stack. It contains:
- MySQL 8.4;
- the Laravel API on PHP-FPM;
- a queue worker;
- a scheduler, which also runs the daily encrypted backup;
- nginx serving the SPA;
- optionally Caddy, which provides HTTPS with automatic certificates, including on-demand
  certificates for verified agency domains.

```bash
cp .env.docker.example .env           # domains, APP_KEY, DB passwords, SMTP, backup key, monitoring token
docker compose build
docker compose --profile tls up -d    # without --profile tls when another proxy terminates TLS
docker compose exec app php artisan platform:install
docker compose exec app php artisan system:status
```

- [docs/deployment.md](docs/deployment.md) is the production deployment guide. It covers the server,
  DNS, TLS, custom domains, standalone mode, upgrades and a checklist.
- [docs/backup-restore.md](docs/backup-restore.md) covers encrypted backups, off-site copies,
  restores and restore drills.
- [docs/operations.md](docs/operations.md) covers the system status, external monitoring, logs,
  the queue, the scheduler and a runbook.

## Documentation

- [Architecture](docs/architecture.md)
- [Multi-tenancy and isolation](docs/tenancy.md)
- [Security](docs/security.md) · [Performance](docs/performance.md) · [Testing and accessibility](docs/testing.md)
- [Running locally in VS Code](docs/local-development.md)
- [HJS GLOBAL BRIDGE LTD agency user guide (PowerPoint)](docs/guides/HJS-Global-Bridge-Agency-User-Guide.pptx): for agency staff, covering every page of the public website, the customer account and the agency console, updated for two-step sign-in, Hausa, saved travellers, confirmations, visa fees, exports, SMS/WhatsApp, profile pictures, dark mode, passport files on the profile and the visa document checklist
- [Deployment](docs/deployment.md) · [Shared hosting / cPanel](docs/cpanel-deployment.md) · [Backup and restore](docs/backup-restore.md) · [Operations and monitoring](docs/operations.md)
- [Environment variables](docs/environment.md) · [E-mail sender name and delivery (SPF, DKIM, DMARC)](docs/email.md)
- [Link previews, robots.txt and sitemap.xml](docs/seo.md)
- [Payments: test checklist before going live](docs/payments-go-live.md)
- [API](docs/api.md) · [OpenAPI spec](docs/openapi.json)
- [Initial agency and content compliance](docs/compliance.md)
- [Roadmap and incomplete functionality](docs/roadmap.md)

## Repository layout

```
backend/    Laravel API (app/Modules/<Module>/…), migrations, tests
frontend/   React SPA (src/features/<area>/…), Vitest tests
docker/     nginx, PHP-FPM and Caddy configuration for the container images
docs/       Documentation and OpenAPI specification
```
