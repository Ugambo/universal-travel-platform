# Security

## Implemented controls

- **Tenant isolation**: see [tenancy.md](tenancy.md). Fail-closed by default and tested.
- **Authentication**: Sanctum SPA sessions (httpOnly, host-only, SameSite=Lax; set
  `SESSION_SECURE_COOKIE=true` in production), CSRF via `XSRF-TOKEN`, session regeneration on login,
  constant-time login (dummy hash for unknown users), identical errors for wrong e-mail or password.
- **Rate limiting**: login/registration/reset 10/min per IP and 5/min per e-mail+IP; public forms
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
- **Headers** (nginx): `X-Content-Type-Options`, `X-Frame-Options`, `Referrer-Policy`,
  `Permissions-Policy`; `server_tokens off`.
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

## Rules for future modules

- Integration credentials (inventory APIs, SMS) must be stored encrypted and never returned to the
  browser, like payment gateway keys.
- No simulated bookings, confirmations or payments: if a provider is not connected, the feature must
  say so. Instant booking is refused today for exactly this reason.

## Production checklist

- `APP_ENV=production`, `APP_DEBUG=false`, strong unique `APP_KEY` (back it up: it decrypts passport data).
- HTTPS everywhere; `SESSION_SECURE_COOKIE=true`; HSTS at the TLS terminator.
- `TENANCY_TRUST_TENANT_HEADER=false`; `SETUP_TOKEN` empty after installation.
- Real SMTP configured (`MAIL_MAILER=smtp`), or invitations and resets will not be delivered.
- Trusted proxies: set only your load balancer's addresses if you restrict `trustProxies`.
- Database user limited to the application schema; backups encrypted (see backup-restore.md).
