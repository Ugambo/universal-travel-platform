# Environment variables

Backend variables (`backend/.env`; Docker: `.env` next to `docker-compose.yml`). Laravel's standard
variables (`APP_*`, `DB_*`, `MAIL_*`, `QUEUE_CONNECTION`, `CACHE_STORE`, `SESSION_*`, `AWS_*`) work as
documented by Laravel; the ones with platform-specific meaning are listed here.

| Variable | Default | Meaning |
|---|---|---|
| `APP_KEY` | (none) | Encryption key. Also encrypts passport fields, gateway keys and two-step sign-in secrets; never rotate without re-encrypting. |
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
| `APP_VERSION` | | Release identifier shown in the system status (Docker: also the image tag; set it before `docker compose build`). |
| `MAIL_MAILER` | `log` | Use `smtp` (or another transport) in production; `log` only writes at debug level. |
| `MAIL_FROM_ADDRESS` | `no-reply@example.com` | Sending address for every e-mail. Use a domain with SPF, DKIM and DMARC records ([email.md](email.md)). Agency e-mails show the agency's name with this address and reply to the agency. |
| `MAIL_FROM_NAME` | `APP_NAME` | Sender name only for e-mails that carry no agency or platform brand. |
| `LOG_LEVEL` | `debug` | `info` or higher in production. |
| `LOG_CHANNEL` | `stack` | Docker: `stderr` (set by docker-compose.yml), so logs go to `docker compose logs`. |
| `LOG_STDERR_FORMATTER` | | Docker: `Monolog\Formatter\JsonFormatter` (one JSON object per line, with `extra.request_id`). |
| `LOG_SLACK_WEBHOOK_URL` / `LOG_SLACK_LEVEL` | / `error` | Optional error alerts to Slack: `LOG_CHANNEL=stack`, `LOG_STACK=stderr,slack` (see [operations.md](operations.md#external-monitoring)). |
| `MONITORING_TOKEN` | | Bearer token for `GET /api/v1/health/details` (32+ characters). Empty: endpoint disabled (404). |
| `SENTRY_LARAVEL_DSN` | | Optional Sentry project DSN for error tracking (server and website errors, with personal data removed). Empty: nothing is sent; errors are only logged. See [operations.md](operations.md#error-tracking). |
| `SENTRY_ENVIRONMENT` | `APP_ENV` | Environment name shown in Sentry. |
| `SENTRY_TRACES_SAMPLE_RATE` | (off) | Performance tracing share, `0`–`1`. Leave empty unless needed. |
| `VITE_APP_VERSION` | | Website build only: release id sent with browser error reports. Docker sets it from `APP_VERSION`; the shared-hosting package from the commit id. |
| `MONITOR_QUEUE_MAX_WAIT_MINUTES` | `10` | Oldest waiting job older than this: queue reported critical (worker down or overloaded). |
| `MONITOR_SCHEDULER_MAX_SILENCE_MINUTES` | `5` | No scheduler heartbeat for this long: scheduler reported critical. |
| `MONITOR_MIN_FREE_DISK_PERCENT` | `10` | Local upload disks with less free space are reported. |

### Backups

See [backup-restore.md](backup-restore.md).

| Variable | Default | Meaning |
|---|---|---|
| `BACKUP_AGE_RECIPIENTS` | | Comma-separated age (`age1…`) or SSH (`ssh-ed25519 …`) **public** keys the backups are encrypted to. Backups are refused, and not scheduled, until set. The private key must not be on the server. |
| `BACKUP_PATH` | `storage/app/backups` | Local directory for backup sets (Docker: the `backups` volume). |
| `BACKUP_TIME` | `01:30` | Daily run time (UTC, the application time zone). |
| `BACKUP_RETENTION_DAYS` | `14` | Local sets older than this are deleted… |
| `BACKUP_KEEP_MIN` | `3` | …but the newest this many are always kept. |
| `BACKUP_INCLUDE_FILES` | `true` | Also archive uploads on local disks (media and private customer documents). |
| `BACKUP_MAX_AGE_HOURS` | `26` | Monitoring reports backups overdue after this. |
| `BACKUP_TIMEOUT` | `3600` | Seconds one dump, archive or restore step may take. |
| `BACKUP_OFFSITE_DISK` | | Filesystem disk that receives a copy of each set, e.g. `backups-s3`. Never pruned by the server. |
| `BACKUP_S3_BUCKET`, `BACKUP_S3_REGION`, `BACKUP_S3_ENDPOINT`, `BACKUP_S3_PATH_STYLE`, `BACKUP_S3_PREFIX` (`utp-backups`), `BACKUP_S3_ACCESS_KEY_ID`, `BACKUP_S3_SECRET_ACCESS_KEY` | | The `backups-s3` disk: any S3-compatible storage (AWS S3, Cloudflare R2, Backblaze B2, Wasabi, MinIO). Use write-only credentials for this bucket. |

Docker-only (`.env.docker.example`): `DB_ROOT_PASSWORD`; `HTTP_BIND` (default `0.0.0.0`; `127.0.0.1`
when Caddy is in front) and `HTTP_PORT` (default `8080`) for nginx; `TLS_DOMAINS` (central domains,
separated by spaces), `ACME_EMAIL` and `ACME_CA` (default Let's Encrypt) for the `tls` profile.
`.env.docker.local.example` holds the same keys with values for running the stack on your own
computer over plain HTTP ([local-development.md](local-development.md)). Don't use it on a server.

`MEDIA_DISK=s3` uses Laravel's `s3` disk (`AWS_ACCESS_KEY_ID`, `AWS_SECRET_ACCESS_KEY`,
`AWS_DEFAULT_REGION`, `AWS_BUCKET`, `AWS_URL`, `AWS_ENDPOINT`); the bucket must serve the files
publicly (logos and images are public). Uploads on S3 are not in the file archive of backups:
enable versioning on that bucket instead.

Frontend (`frontend/.env`, development only): `VITE_API_PROXY_TARGET` (default `http://127.0.0.1:8000`),
the Laravel server the Vite dev server proxies `/api`, `/sanctum` and `/storage` to.

## Per-agency credentials

Payment gateway keys (Paystack, Flutterwave, Stripe) are entered by each agency under
**Admin → Payment settings**, stored encrypted with `APP_KEY`, and never returned to the browser.
They are not environment variables. The server needs outbound HTTPS to `api.paystack.co`,
`api.flutterwave.com` and `api.stripe.com`, and the scheduler must run for `payments:reconcile` (and for `subscriptions:process`, which ends trials and periods).

Inventory provider credentials (currently Duffel for flights) and the SMS / WhatsApp provider
(currently Termii) are entered per agency under **Admin → Integrations**, encrypted the same way.
They need outbound HTTPS to `api.duffel.com` and to the agency's Termii API host (default
`api.ng.termii.com`; only `*.termii.com` addresses are accepted). Text messages are sent by the queue
worker. Hotel and insurance providers are not implemented yet.

## Platform settings (stored in the database)

The platform name, support e-mail and phone, the defaults suggested to new agencies (time zone,
currency), whether agencies may register themselves, the platform branding and the payment gateways
offered to agencies are set by a platform administrator under **Platform → Settings** and
**Platform → Payment gateways**. They are not environment variables. `APP_NAME` is only the
fallback name until a platform name is saved. New support requests are e-mailed to the support
e-mail address when one is set; without it, platform staff see them only in the console.
