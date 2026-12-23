# Security

## Implemented controls

- **Tenant isolation**: see [tenancy.md](tenancy.md). Fail-closed by default and tested.
- **Authentication**: Sanctum SPA sessions (httpOnly, host-only, SameSite=Lax; set
  `SESSION_SECURE_COOKIE=true` in production), CSRF via `XSRF-TOKEN`, session regeneration on login,
  constant-time login (dummy hash for unknown users), identical errors for wrong e-mail or password.
- **Two-step sign-in** (staff and platform administrators): authenticator-app codes (TOTP,
  RFC 6238: 6 digits, 30 seconds, one step of clock drift allowed). The secret is encrypted with
  `APP_KEY` and only becomes active after the person enters a working code. After the password, the
  session holds a *pending* sign-in for 10 minutes; it is not signed in until a code is accepted,
  and 5 wrong codes cancel it. Each accepted code's time step is stored so the same code cannot be
  used twice. Eight one-time recovery codes are shown once and stored as SHA-256 hashes. Turning it
  on, off or creating new recovery codes asks for the password again; every change, failed code and
  reset is in the audit log. An agency can require it for all its staff (**Agency settings → Sign-in
  security**) and the platform for its administrators (**Settings**); people without it then only
  see the setup screen, and the API answers `403 two_factor_setup_required`. The person switching a
  requirement on must use it themselves. Resetting it for someone who lost their phone: an agency
  manager can reset staff who work only for that agency; platform administrators can reset other
  administrators; as a last resort `php artisan users:reset-two-factor <email>` on the server.
  Customers do not use two-step sign-in.
- **Error reports**: optional Sentry reporting (off without a DSN). Personal data is removed on the
  server before sending (bodies, cookies, query strings, most headers, stack-frame arguments,
  user details except the id, SQL text, e-mail addresses, long numbers); `send_default_pii` is
  fixed to false. Website crashes are reported to the site's own API, not to a third-party script.
  See [operations.md](operations.md#error-tracking).
- **Rate limiting**: login/registration/reset 10/min per IP and 5/min per e-mail+IP; two-step codes
  10/min per IP (and 5 per pending sign-in); two-step settings 10/min per user; public forms
  10/min; uploads; global API 180/min.
- **Passwords**: bcrypt; minimum 10 characters with letters and numbers (12 with mixed case, number
  and symbol for platform administrators). No default administrator passwords: the installer prompts
  for one, and the dev seeder generates random ones.
- **Password reset / invitations**: random tokens stored as SHA-256 hashes, single use, 60-minute
  expiry; links are built from the agency's stored primary domain, never from the request Host
  (prevents host-header poisoning).
- **Authorisation**: permission middleware on every agency/platform route; privilege escalation
  blocked (a role can only grant or be assigned with permissions the actor holds); you cannot change
  your own membership; the last owner cannot be removed or demoted.
- **Plan limits**: staff count, services, custom domains and monthly bookings enforced server-side.
- **Customer e-mail confirmation**: registering with an e-mail that already has a CRM record (for
  example from a guest booking) does not link the account to that record. The record and its
  bookings are only shown after the customer opens a signed, 48-hour confirmation link
  (HMAC-SHA256 with `APP_KEY`, bound to the user, agency and e-mail). This stops someone from
  claiming another person's bookings by registering with their address.
- **Bookings**: status changes go through a server-side transition table. Payment states can only be
  set by the system; `confirmed` needs `bookings.confirm` and is reachable from `paid`, or from
  *awaiting payment* once the requested deposit has been received.
  Quotation acceptance runs in a locked transaction and copies the server-computed totals; client
  amounts are never trusted. Public booking requests never overwrite an existing customer record.
- **Personal data**: passport number/expiry encrypted at rest (`encrypted` cast, `APP_KEY`) and
  masked unless `customers.view_sensitive`; never present in public payloads. Visa applications store
  their own encrypted passport number, masked for staff without `customers.view_sensitive`; such
  staff cannot change it or open applicant documents. Audit entries redact it. Internal settings
  (`compliance`) never leave the admin API.
- **NIN** (National Identification Number, optional): encrypted at rest; a customer's is masked to
  the last three digits unless `customers.view_sensitive`, a staff member's or administrator's is
  shown only to them. It is never checked with NIMC, and audit entries redact it. **BVN is not
  collected**: a travel agency has no use for it, and the CBN reserves it for banks and licensed
  financial institutions.
- **Passport photo and data page** (customer documents): uploaded by the customer on their profile,
  or by staff with `customers.manage` and `customers.view_sensitive` for a customer at the office.
  Pictures are decoded, turned upright and redrawn as JPEGs (no camera or location metadata, nothing
  disguised as an image); a data page sent as PDF must really be one. Files sit on the private disk
  under `agencies/{id}/customers/{id}/`, count towards the plan's storage, and are served with
  `Cache-Control: private, no-store` and a sandboxing Content-Security-Policy, only to the customer
  and to staff with `customers.view_sensitive` (others see only whether a document is on file).
  Uploads, replacements and removals are audited; deleting the customer deletes the files.
  A visa application can take a copy of either file ("use the one from my profile"): the copy is a
  separate private file under the application, reviewed like any upload, so later profile changes do
  not alter what was submitted. Staff need `customers.view_sensitive` to make the copy.
- **Visa applicant details**: the home address and any previous-refusal details are encrypted at
  rest like the passport number; the passport number stays masked for staff without
  `customers.view_sensitive`.
- **Profile pictures**: decoded and redrawn as a 256 × 256 JPEG (no camera or location metadata
  survives, nor anything disguised as an image), kept on the private disk under `avatars/`, and
  served only to their owner and, for a customer's, to staff of that agency with `customers.view`.
- **Uploads**: MIME and extension allow-list, size limit, random filenames, per-agency directories,
  SVG sanitised (scripts, event handlers, external references removed). nginx serves `/storage` with
  `nosniff` and a sandboxing CSP.
- **Visa documents**: stored on the private disk (`UPLOAD_DOCUMENT_DISK`, default `local` =
  `storage/app/private`), never under the public `/storage` path, as
  `agencies/{agency}/visa/{application}/{uuid}.{ext}`. PDF/JPG/PNG only (content-checked), size limit
  `UPLOAD_DOCUMENT_MAX_KB`, 30 per application. Served only through the API to the applicant
  (own application, verified e-mail) or to staff with `visa.manage` and `customers.view_sensitive`,
  as attachments with `nosniff` and `no-store`. Uploads are rate-limited; the file is removed if the
  database write fails.
- **Audit**: append-only log of administrative actions; secrets and sensitive fields redacted.
- **Installer**: CLI by default; web installer only with a ≥ 32-character `SETUP_TOKEN`, compared in
  constant time, and permanently disabled (410) once installed.
- **Error handling**: JSON errors without stack traces or model names in production
  (`APP_DEBUG=false`).
- **Permission before lookup**: permission middleware runs before route-model binding, so a user
  without the permission gets 403 whether or not the id exists; ids cannot be probed through
  404-versus-403 answers. Ids of another agency's records answer exactly like unknown ids.
- **Headers, API** (`SecurityHeaders` middleware, every `/api` and `/sanctum` response, including
  errors and unknown URLs): `nosniff`, `X-Frame-Options: DENY`, `Referrer-Policy`, a deny-all CSP
  (JSON is never rendered as a page), `Cache-Control: no-store, private` on signed-in responses,
  and HSTS on HTTPS requests.
- **Headers, SPA** (nginx, `docker/nginx/security-headers.conf`, included in each location because
  nginx drops server-level `add_header` in a location that sets its own): `nosniff`,
  `X-Frame-Options: DENY`, `Referrer-Policy`, `Permissions-Policy`, `server_tokens off`, and a
  Content-Security-Policy: scripts only from the site itself (no inline script, no `eval`; Zod runs
  in jitless mode for this), styles from the site plus Google Fonts, images from the site or https,
  `connect-src 'self'`, frames only from `www.google.com` (the optional map embed, whose URL is
  also checked server-side), `frame-ancestors 'none'`, `object-src 'none'`. If you add a script, font
  or frame host (an embedded payment widget, analytics), add it here; checkout today is a full-page
  redirect, which the CSP does not restrict.
- **CSV export**: cells starting with `= + - @` are neutralised against formula injection.

- **Payments**: card data never touches the platform (hosted checkout only; no card or CVV fields
  exist). Amounts come from the booking, never from the client. A payment is `succeeded` only after
  the server verifies it through the gateway API with the agency's own key; return URLs and webhook
  bodies only trigger that check. Webhook signatures are verified with the agency's own secret
  (constant-time comparison; Stripe timestamps older than 5 minutes are refused); events are
  de-duplicated by a unique key and processed in a transaction that locks the booking, then the
  payment. Mismatched amount, currency or a reused transaction id → `needs_review`, never counted.
  Payment state changes, voids, refunds, gateway key changes (without values) and invoice numbers
  are audited.
- **Gateway credentials**: encrypted at rest (`encrypted` cast, `APP_KEY`), write-only in the API
  (only a 4-character hint is returned), isolated per agency (unique per agency and gateway,
  tenant-scoped), never logged; gateway error messages are returned without request data or keys.
  Live mode requires a platform-verified agency and a live-format key.
- **Documents**: PDFs are rendered with remote resources, JavaScript and PHP disabled; only local
  logo files are embedded; responses are private and not cached. Documents state that they are not
  booking confirmations.

- **Integration credentials** (inventory providers): encrypted at rest, write-only in the API (only a
  4-character hint), unique per agency and provider, never written to the audit log (only the names
  of changed fields). Production mode needs a platform-verified agency and a production-format key.
  Sandbox connections are never used on the public website, and sandbox results are labelled.
  Provider offers are fetched again server-side by id (format-checked) before they are stored;
  client-supplied prices are ignored. Provider error messages are passed on without request data.

## Security testing

Automated (run in every `php artisan test`):

- `tests/Feature/Security/RouteSecurityTest.php` walks the **live route table**, so a new route
  is covered without anyone remembering to add it. Structurally, every agency route must carry staff
  authentication and a permission check (or be on a short reviewed list of staff-wide reads), every
  platform route a platform permission, every customer route the customer guard, and every public
  write route a rate limit; the public route list is an explicit allow-list. Behaviourally, every
  route is called as a guest (401), an agency owner (403 on platform and customer routes), a customer
  (403 on staff and platform routes) and a platform administrator (403 on agency and customer routes).
  It also checks that a missing permission gives the same answer for real and unknown ids.
- `tests/Feature/Security/CrossTenantSweepTest.php` creates one record of every kind for agency A,
  then calls every agency route that takes an id as agency B's owner, once with A's real ids and once
  with unknown ids: the answers must be identical (404 or 422) and A's rows unchanged. A nested case
  (B's own visa application with A's document id) is included.
- `tests/Feature/Security/SecurityHeadersTest.php`: API headers on success, error and unknown URLs.
- Tenant isolation, payment (signatures, idempotency, amount mismatch, replay), upload and
  privilege-escalation tests live with their modules.

Manual checks for this release (repeat after changing the stack):

- `composer audit` and `npm audit`: no known advisories (Phase 11).
- CSP: the production build was served by nginx with this configuration and 48 public, agency and
  platform pages were opened in Chromium with a `securitypolicyviolation` listener: no violations.
- Code scan: raw SQL fragments only interpolate constants (values are bound); no unescaped Blade
  output; no `dangerouslySetInnerHTML`; no model with `$guarded = []`.

## Rules for future modules

- Integration credentials (inventory APIs, SMS) must be stored encrypted and never returned to the
  browser, like payment gateway keys.
- No simulated bookings, confirmations or payments: if a provider is not connected, the feature must
  say so. Instant booking is refused today for exactly this reason.
- New routes: use the `tenant.staff` + `agency.can:` (or `platform.can:`, `tenant.customer`)
  middleware; the route security test fails otherwise. A new public route must be added to its
  allow-list on purpose, and public writes need a throttle. New tenant-owned models that are
  reachable by id should get a fixture in the cross-tenant sweep.

## Production checklist

- `APP_ENV=production`, `APP_DEBUG=false`, strong unique `APP_KEY` (back it up: it decrypts passport data).
- HTTPS everywhere; `SESSION_SECURE_COOKIE=true`; HSTS at the TLS terminator (the API also sends it
  when the request arrived over HTTPS, which needs `X-Forwarded-Proto` from a trusted proxy).
- `TENANCY_TRUST_TENANT_HEADER=false`; `SETUP_TOKEN` empty after installation.
- Real SMTP configured (`MAIL_MAILER=smtp`), or invitations and resets will not be delivered.
- Trusted proxies: set only your load balancer's addresses if you restrict `trustProxies`.
- Database user limited to the application schema; backups encrypted (see backup-restore.md).
- The system status (Platform console → System status, or `php artisan system:status`) checks most
  of this list automatically: debug mode, the tenant header, e-mail, secure cookies, `APP_URL`,
  the setup token and backups.

## Deployment controls (Phase 12)

- **Certificates only for served domains**: Caddy's on-demand TLS asks `/api/v1/tls/ask`. The
  endpoint allows central domains and verified agency domains only, so a domain pointed at the
  server cannot trigger certificate requests.
- **Real client addresses**: Caddy ignores client-supplied `X-Forwarded-For`. nginx accepts it only
  from private networks. Rate limits and audit logs therefore see the real client.
- **Backups readable only off the server**: backups are encrypted with age to public keys, with
  SHA-256 checksums. The private key is never on the server. Database credentials go to
  `mysqldump` in a 0600 option file, never on the command line.
- **Monitoring without exposure**: `/api/v1/health/details` needs a bearer token compared in
  constant time and returns 404 when no token is set. The report contains no secrets or personal
  data. `/api/v1/health` reveals only up or down.
- **Logs without secrets**: query strings are not logged, so reset and invitation tokens stay out.
  Each request carries an `X-Request-Id` for correlation. Private customer documents live on their
  own volume, never served by nginx.
