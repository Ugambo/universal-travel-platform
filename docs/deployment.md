# Deployment

## Option A: Docker Compose

```bash
cp .env.docker.example .env
# Fill in: APP_KEY, DB_PASSWORD, DB_ROOT_PASSWORD, APP_URL, FRONTEND_URL,
# PLATFORM_CENTRAL_DOMAINS, PLATFORM_BASE_DOMAIN, MAIL_* (SMTP)
docker compose build
docker compose run --rm --no-deps --entrypoint php app artisan key:generate --show   # paste into APP_KEY
docker compose up -d
docker compose exec app php artisan platform:install
docker compose exec app php artisan platform:initial-agency --owner-name="Owner Name" --owner-email=owner@example.com
```

Services:

| Service | Role |
|---|---|
| `mysql` | MySQL 8 (volume `mysql-data`) |
| `app` | PHP-FPM API. Runs migrations, `permissions:sync` and the plan seeder on start (`RUN_MIGRATIONS=true`) |
| `queue` | `queue:work`: e-mails (invitations, resets, enquiry alerts) |
| `scheduler` | `schedule:work`: `payments:reconcile`, quotation expiry, `subscriptions:process` (hourly: scheduled plan changes, renewals, grace and expiry, reminders), `support:close-resolved` (daily: closes support requests resolved 14+ days ago) |
| `web` | nginx: SPA, `/api` and `/sanctum` to PHP-FPM, `/storage` media (volume `media`) |

The stack listens on `HTTP_PORT` (default 8080). Put a TLS-terminating proxy in front (Caddy,
Traefik, a cloud load balancer, or nginx with certbot) that forwards the original `Host` header and
`X-Forwarded-Proto`. The bundled nginx passes the Host through unchanged; tenancy depends on it.

Verified in development: images build, migrations run, the CLI installer and initial-agency command
work, the queue worker delivers notifications, and staff and platform admins can sign in through
nginx on both central and agency hosts.

## Option B: Traditional server

1. PHP 8.3-FPM with `pdo_mysql mbstring xml curl intl gd zip bcmath opcache`, MySQL 8, nginx, Node 22 (build only).
2. Backend: `composer install --no-dev --optimize-autoloader`; create `.env`; `php artisan key:generate`;
   `php artisan migrate --force`; `php artisan platform:install`; `php artisan storage:link`;
   `php artisan config:cache route:cache view:cache`.
3. Frontend: `npm ci && npm run build`, then serve `frontend/dist` as the web root.
4. nginx: adapt `docker/nginx/default.conf` (point `fastcgi_pass` at your PHP-FPM socket,
   `SCRIPT_FILENAME` at `backend/public/index.php`, `/storage/` at `backend/storage/app/public/`).
5. Supervisor/systemd for `php artisan queue:work --tries=3`, and cron
   `* * * * * php /path/backend/artisan schedule:run`.

## DNS and domains

**Platform subdomains**: create a wildcard record `*.platform.example.com → your server`
and set `PLATFORM_BASE_DOMAIN=platform.example.com`. A wildcard TLS certificate (DNS-01 challenge)
covers every agency subdomain.

**Central domain(s)**: list them in `PLATFORM_CENTRAL_DOMAINS` (comma-separated), e.g.
`platform.example.com,www.platform.example.com`.

**Agency custom domains**:

1. The agency adds the domain in *Admin → Domains* (plan must allow custom domains).
2. The agency creates a TXT record `_utp-verification.<domain>` with value `utp-verify=<token>`
   (shown in the dashboard) and points the domain itself (A/CNAME) at the platform.
3. *Check DNS* verifies the TXT record. Only verified domains resolve to the agency.
4. Issue a certificate for the domain. Caddy's on-demand TLS works well here; restrict it with an
   `ask` endpoint that checks the domain is verified (not yet provided, see roadmap).

## Standalone (single-agency) mode

```dotenv
TENANCY_MODE=single
TENANCY_STANDALONE_AGENCY=hjs-global-bridge
PLATFORM_CENTRAL_DOMAINS=
```

Every request is served as that agency regardless of Host, so the platform landing page, agency
signup and platform console UI are not served. Install with `platform:install` and
`platform:initial-agency` as usual, then manage the agency from `/admin`. Switching between modes
needs no data migration.

## Upgrades

```bash
git pull
docker compose build && docker compose up -d     # app container runs migrations on start
```

Back up the database first (see [backup-restore.md](backup-restore.md)). Migrations are forward-only;
roll back by restoring the backup.
