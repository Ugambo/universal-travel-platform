# Environment variables

Backend variables (`backend/.env`; Docker: `.env` next to `docker-compose.yml`). Laravel's standard
variables (`APP_*`, `DB_*`, `MAIL_*`, `QUEUE_CONNECTION`, `CACHE_STORE`, `SESSION_*`, `AWS_*`) work as
documented by Laravel; the ones with platform-specific meaning are listed here.

| Variable | Default | Meaning |
|---|---|---|
| `APP_KEY` | (none) | Encryption key. Also encrypts passport fields; never rotate without re-encrypting. |
| `APP_URL` | | Base URL of the API (central domain). |
| `API_URL` | `APP_URL` | Public base URL of the API, used to build the webhook URLs agencies paste into their gateway dashboards. Must be reachable from the internet over HTTPS in production. |
| `PAYSTACK_BASE_URL` / `FLUTTERWAVE_BASE_URL` / `STRIPE_BASE_URL` | provider API hosts | Override only for a provider sandbox or proxy. |
| `DUFFEL_BASE_URL` | `https://api.duffel.com` | Flight provider API host; override only for a proxy. |
| `FRONTEND_URL` | `http://localhost:5173` | Central platform URL used in platform e-mails. Its scheme and port also apply to agency links. |
| `TENANCY_MODE` | `multi` | `multi` (SaaS) or `single` (standalone). |
| `TENANCY_STANDALONE_AGENCY` | | Slug of the agency in single mode. |
| `PLATFORM_CENTRAL_DOMAINS` | `localhost` | Comma-separated hosts serving the platform itself. |
| `PLATFORM_BASE_DOMAIN` | `localhost` | Agencies get `<slug>.<base>` subdomains. |
| `TENANCY_TRUST_TENANT_HEADER` | `false` | Development only: honour `X-Tenant-Domain`. **Must be false in production.** |
| `TENANCY_DOMAIN_CACHE_TTL` | `300` | Seconds to cache host → agency lookups. |
| `TENANCY_VERIFICATION_PREFIX` | `_utp-verification` | DNS TXT record label for custom domains. |
| `SETUP_TOKEN` | | Enables the web installer when ≥ 32 characters. Clear it after installation. |
| `SEED_PASSWORD` | | Dev seeder only: fixed demo password (random when empty). |
| `MEDIA_DISK` | `public` | Filesystem disk for uploads (`public` or `s3`). |
| `UPLOAD_IMAGE_MAX_KB` | `4096` | Maximum image upload size. |
| `UPLOAD_DOCUMENT_DISK` | `local` | Disk for private customer documents (visa applications). Must not be a public disk. |
| `UPLOAD_DOCUMENT_MAX_KB` | `5120` | Maximum size of one customer document. |
| `API_RATE_LIMIT_PER_MINUTE` | `180` | API requests per minute per signed-in user (per IP for guests). Sign-in, forms, uploads and payments keep their stricter limits. Raise only for load tests. |
| `SANCTUM_STATEFUL_DOMAINS` | | Extra first-party SPA origins (the request's own host is always included). |
| `SESSION_DOMAIN` | `null` | Keep `null`: host-only cookies isolate agencies. |
| `SESSION_SECURE_COOKIE` | | `true` in production (HTTPS). |
| `TRUSTED_PROXIES` | `127.0.0.1` | Proxies whose `X-Forwarded-*` headers Laravel trusts. With the bundled nginx (FastCGI) this does not need changing. |
| `MAIL_MAILER` | `log` | Use `smtp` (or another transport) in production; `log` only writes at debug level. |
| `LOG_LEVEL` | `debug` | `info` or higher in production. |

Docker-only (`.env.docker.example`): `DB_ROOT_PASSWORD`, `HTTP_PORT`.

Frontend (`frontend/.env`, development only): `VITE_API_PROXY_TARGET` (default `http://127.0.0.1:8000`),
the Laravel server the Vite dev server proxies `/api`, `/sanctum` and `/storage` to.

## Per-agency credentials

Payment gateway keys (Paystack, Flutterwave, Stripe) are entered by each agency under
**Admin → Payment settings**, stored encrypted with `APP_KEY`, and never returned to the browser.
They are not environment variables. The server needs outbound HTTPS to `api.paystack.co`,
`api.flutterwave.com` and `api.stripe.com`, and the scheduler must run for `payments:reconcile` (and for `subscriptions:process`, which ends trials and periods).

Inventory provider credentials (currently Duffel for flights) are entered per agency under
**Admin → Integrations**, encrypted the same way, and need outbound HTTPS to `api.duffel.com`.
Hotel and insurance providers and SMS/WhatsApp providers are not implemented yet.

## Platform settings (stored in the database)

The platform name, support e-mail and phone, the defaults suggested to new agencies (time zone,
currency), whether agencies may register themselves, the platform branding and the payment gateways
offered to agencies are set by a platform administrator under **Platform → Settings** and
**Platform → Payment gateways**. They are not environment variables. `APP_NAME` is only the
fallback name until a platform name is saved. New support requests are e-mailed to the support
e-mail address when one is set; without it, platform staff see them only in the console.
