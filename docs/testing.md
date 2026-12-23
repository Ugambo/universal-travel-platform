# Testing

## Running the tests

```bash
# Backend: needs MySQL with an empty utp_testing database the app user can write to
cd backend
php artisan test
vendor/bin/pint --test
composer analyse     # Larastan (PHPStan for Laravel), level 5
composer audit
```

Static analysis (`backend/phpstan.neon`) runs at level 5 over `app`, `config`, `routes` and
`database`, with no baseline. Keep it at zero errors: fix the cause rather than adding ignore
comments. Two settings matter: `parseModelCastsMethod` (models declare casts in a `casts()`
method, so dates and JSON columns get their real types) and `treatPhpDocTypesAsCertain: false`
(model property types are guesses from migrations, so defensive null checks are kept). Relation
methods carry `@return BelongsTo<Model, $this>`-style docblocks so related models are typed.

```bash
# Frontend
cd frontend
npm run typecheck
npm run lint
npm test
npm run build
npm run check:bundle
npm audit --omit=dev
```

CI (`.github/workflows/ci.yml`) runs all of these on every pull request and every push to
`main`: the backend against a MySQL 8.4 service with the production image's PHP
extensions, the frontend on Node 22.

**Redis.** `tests/Feature/Operations/RedisTest.php` runs the cache, sessions, queue and the system
status check on a real Redis server, using databases 14 and 15 of the server at `REDIS_HOST`
(default 127.0.0.1) and emptying them afterwards. Without a server these tests are skipped; CI runs
one and sets `REDIS_TESTS=required`, so there they must pass.

## Browser tests

`frontend/e2e` drives whole journeys in Chromium against the real backend, database and
website, the way a customer and a staff member use them:

- a customer signs up, confirms their e-mail from the link in the actual e-mail, and requests
  a package, which then appears in their account;
- staff send a quotation; the customer accepts and pays by card; the payment counts only after
  the server has checked it with Paystack; Paystack's signed webhook for it arrives twice and is
  counted once; staff confirm the booking; the customer downloads the confirmation PDF;
- a declined card payment is not counted, and a webhook with a forged signature is refused.

```bash
cd frontend
npm run test:e2e
```

The run starts three servers of its own, so a development setup on the usual ports is not
touched: a stand-in for Paystack's API (`e2e/support/paystack-stub.mjs`, port 4010), the
backend on the `utp_e2e` database (port 8010) and the website (port 5174). Before the tests, it
empties `utp_e2e` and seeds one test agency (`database/seeders/EndToEndSeeder.php`); it refuses
to do this to a database whose name does not end in `_e2e` or `_testing`, and if
`bootstrap/cache/config.php` exists. The backend's logs, sessions and mail go to a temporary
folder that is removed afterwards.

**Payments are never real.** Paystack's address points at the stand-in, which answers the calls
the app makes and signs webhooks with a test key generated for the run. The browser test shows
its own "Test checkout (not Paystack)" page in place of Paystack's. Passwords and keys are
generated for each run; none is stored in the repository.

Needs: the `utp_e2e` database (created in the README's quick start, step 1); PHP and MySQL as for the backend tests; and Chromium for
Playwright (`npx playwright install chromium`). On failure, `npx playwright show-report`
opens screenshots and a step-by-step trace. CI runs the journeys after the backend and frontend
jobs pass.

## Dependency updates

Dependabot (`.github/dependabot.yml`) opens pull requests every Monday for PHP and npm
packages: one grouped pull request for minor and patch updates, and one per major update,
since a major version can need code changes. GitHub Actions and the Docker base images are
checked monthly; major MySQL versions are never proposed, because they need a backup and a
tested restore first (see backup-restore.md). Merge an update only when CI passes. Security
fixes come straight away once "Dependabot alerts" and "Dependabot security updates" are on
(repository Settings → Code security).

## What the automated tests cover

The backend has 169 feature tests against MySQL. The database is migrated once per run,
and each test runs in a transaction that is rolled back afterwards.

| Area | Tests | Highlights |
| --- | ---: | --- |
| Tenancy | 25 | Host-based resolution, the fail-closed scope, every tenant-owned model isolated, queued jobs keep their agency |
| Security | 7 | Live route-table sweeps (authentication, permission and rate-limit middleware, and the expected 401/403 for guests, owners, customers and platform administrators), cross-tenant identifier sweep, 403 before 404, security headers |
| Payments | 26 | Server-side verification, webhook signatures, idempotent and replayed webhooks, amount/currency mismatch → review, refunds, manual payments, per-agency credentials, documents |
| Agency and roles | 19 | Registration, roles and privilege escalation, plan limits, enquiries |
| Auth | 14 | Login per portal, reset tokens, invitations, e-mail verification before CRM linking |
| Bookings, catalogue, services | 51 | Status transitions, quotations, packages, flights (enquiry mode), hotels, visa (private documents), insurance |
| Platform, subscriptions, support | 25 | Installer, administration, analytics, subscription lifecycle, support requests |
| Performance | 2 | Query budget over every list endpoint; SQL time bucketing across time zones |

Gateway, flight-provider and DNS calls are replaced with Laravel's HTTP fakes in tests. No
test reaches an external service, and none of these tests shows that a real payment works
with a real account: that needs the agency's own sandbox keys (see
[roadmap.md](roadmap.md)).

The frontend has 84 Vitest tests (jsdom, against a fake API server that records every
request). They cover the public site, the booking flows, payments, the services, the
platform console, the subscription page, the analytics overview, route titles and focus,
and the shared helpers (CSV injection, colour contrast, errors).

## Scripted checks run for releases

These run against the production build served by nginx and PHP-FPM, outside CI, because
they need seeded data and a browser. The steps are in [security.md](security.md) and
[performance.md](performance.md).

- **Content-Security-Policy**: 48 pages, no violations.
- **Accessibility**: axe-core (WCAG 2.1 A and AA rules) on 68 page states: public pages,
  the customer portal (unverified and verified), every agency console page, the platform
  console, a form showing validation errors and an open dialog. Result: no violations
  after the fixes below. A keyboard script checks the skip links, per-page titles and
  focus after navigation.
- **Load**: synthetic volume (`perf:seed`) with a slow-query log and `EXPLAIN`.

## Accessibility

What the interface does:

- Semantic landmarks (header, nav with labels, main), one `h1` per page, and a skip link
  in both the public site and the consoles.
- Single-page navigation gives every page its own title ("Bookings · Agency · Admin"),
  moves focus to the new page's heading so screen readers announce it, and leaves alone
  a field the page focused itself. Pages that set an SEO title keep it.
- Form fields are labelled, errors are linked to their fields, and dialogs trap and
  restore focus. Charts have a keyboard-readable value readout and a table view.
- Text meets 4.5:1 contrast. Phase 11 darkened the muted grey (`slate-400` → `slate-500`,
  `slate-600` on grey backgrounds) after axe found 2.4–2.6:1 text in 38 pages.
- Agency colours: button text on the primary and accent colours is chosen automatically for
  contrast. The appearance page warns, with the ratio, when body text or links fall below
  4.5:1 on the chosen background. Agencies make the final choice.

Not yet done: a manual audit with screen readers (NVDA, VoiceOver) and with real users.
Automated tools find only part of WCAG issues, so treat "no axe violations" as a floor,
not as conformance.
