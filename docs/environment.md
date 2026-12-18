# Environment variables

Backend variables (`backend/.env`; Docker: `.env` next to `docker-compose.yml`). Laravel's standard
variables (`APP_*`, `DB_*`, `MAIL_*`, `QUEUE_CONNECTION`, `CACHE_STORE`, `SESSION_*`, `AWS_*`) work as
documented by Laravel; the ones with platform-specific meaning are listed here.

| Variable | Default | Meaning |
|---|---|---|
| `APP_KEY` | (none) | Encryption key. Also encrypts passport fields; never rotate without re-encrypting. |
| `APP_URL` | | Base URL of the API (central domain). |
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
| `SANCTUM_STATEFUL_DOMAINS` | | Extra first-party SPA origins (the request's own host is always included). |
| `SESSION_DOMAIN` | `null` | Keep `null`: host-only cookies isolate agencies. |
| `SESSION_SECURE_COOKIE` | | `true` in production (HTTPS). |
| `TRUSTED_PROXIES` | `127.0.0.1` | Proxies whose `X-Forwarded-*` headers Laravel trusts. With the bundled nginx (FastCGI) this does not need changing. |
| `MAIL_MAILER` | `log` | Use `smtp` (or another transport) in production; `log` only writes at debug level. |
| `LOG_LEVEL` | `debug` | `info` or higher in production. |

Docker-only (`.env.docker.example`): `DB_ROOT_PASSWORD`, `HTTP_PORT`.

Frontend (`frontend/.env`, development only): `VITE_API_PROXY_TARGET` (default `http://127.0.0.1:8000`),
the Laravel server the Vite dev server proxies `/api`, `/sanctum` and `/storage` to.

## Credentials not yet required (future modules)

Payment gateways (Paystack, Flutterwave, Stripe), flight/hotel inventory APIs, SMS/WhatsApp providers
and PDF/e-signature services will be configured **per agency** in the dashboard and stored encrypted,
not in environment variables. They are not implemented yet.
