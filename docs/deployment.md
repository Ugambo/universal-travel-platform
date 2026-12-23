# Production deployment

This guide takes a server from nothing to a running platform with HTTPS, background workers,
encrypted backups and monitoring. Related guides:

- [environment.md](environment.md): every environment variable
- [backup-restore.md](backup-restore.md): backups, restores and restore drills
- [operations.md](operations.md): monitoring, logs, queue, scheduler and incident runbook
- [security.md](security.md): security model and headers


On cPanel or other shared hosting (no Docker, no root access), follow
[cpanel-deployment.md](cpanel-deployment.md) instead.

## 1. What you need

| Item | Notes |
|---|---|
| A Linux server with Docker Engine 24+ and the Compose plugin | 2 vCPU / 4 GB RAM / 40 GB disk is enough to start; MySQL and uploads grow with use. |
| A domain for the platform | e.g. `platform.example.com`. Agencies get `<slug>.platform.example.com`. |
| DNS you control | An `A`/`AAAA` record for the platform domain and a wildcard `*.platform.example.com`, both pointing at the server. |
| Ports 80 and 443 open to the internet | Caddy needs both (80 for the ACME HTTP challenge and redirects). |
| SMTP credentials | Invitations, password resets, booking and support e-mails. |
| An e-mail address for Let's Encrypt | Certificate expiry notices. |
| An age key pair for backups, made **off** the server | `age-keygen -o backup-key.txt`; only the public key (`age1…`) goes on the server. |
| (Recommended) An S3-compatible bucket for off-site backups | Write-only credentials, versioning or object lock enabled. |

Payment gateway and flight provider credentials are **not** server configuration: each agency
enters its own in the agency console (they are stored encrypted with `APP_KEY`).

## 2. Architecture of the Docker stack

```
internet ──► caddy (:80, :443; certificates)          profile "tls"
               │  X-Forwarded-For/Proto, X-Request-Id
               ▼
             web (nginx: SPA, /api → app, /storage)    127.0.0.1:8080 when Caddy is in front
               │  FastCGI
               ▼
             app (PHP-FPM, Laravel API; runs migrations on start)
             queue (queue:work: e-mails)
             scheduler (schedule:work: payments, subscriptions, backups, heartbeat)
               │
               ▼
             mysql (MySQL 8.4)          redis (cache, sessions, queue)   optional, profile "redis"
```

Volumes: `mysql-data`, `media` (public uploads), `private-files` (customer documents such as visa
applications: never public), `backups` (encrypted backup sets), `caddy-data` (certificates and
ACME account; keep it, or certificates are requested again), and `redis-data` with Redis.

Containers restart automatically (`restart: unless-stopped`), and their logs are rotated by Docker
(20 MB × 5 files each).

## 3. DNS

| Record | Value |
|---|---|
| `platform.example.com` A/AAAA | server address |
| `*.platform.example.com` A/AAAA | server address (agency subdomains) |
| `www.platform.example.com` (optional) | server address; list it in `PLATFORM_CENTRAL_DOMAINS` and `TLS_DOMAINS` |

Agency custom domains are added by the agency later (section 8).

## 4. Configure

```bash
git clone <repository> utp && cd utp
cp .env.docker.example .env
chmod 600 .env
```

Use `.env.docker.example`. `.env.docker.local.example` is only for running the stack on your own
computer ([local-development.md](local-development.md)).

Fill in `.env` (all variables: [environment.md](environment.md)):

- `APP_URL`, `FRONTEND_URL`: `https://platform.example.com`
- `PLATFORM_CENTRAL_DOMAINS=platform.example.com,www.platform.example.com` and
  `PLATFORM_BASE_DOMAIN=platform.example.com`
- `DB_PASSWORD`, `DB_ROOT_PASSWORD`: long random values (`openssl rand -hex 24`)
- `MAIL_*`: your SMTP service, with `MAIL_FROM_ADDRESS` on a domain that has SPF, DKIM and DMARC
  records ([email.md](email.md)). Customers see the agency's name as the sender.
- `TLS_DOMAINS="platform.example.com www.platform.example.com"`, `ACME_EMAIL`, and
  `HTTP_BIND=127.0.0.1` (nginx reachable only through Caddy)
- `BACKUP_AGE_RECIPIENTS=age1…` (the public key from section 1) and, for off-site copies,
  `BACKUP_OFFSITE_DISK=backups-s3` with the `BACKUP_S3_*` values
- `MONITORING_TOKEN`: `openssl rand -hex 32`
- `APP_VERSION=$(git rev-parse --short HEAD)` (optional; shown in the system status and used as
  the image tag)

Generate the application key and put it in `APP_KEY`:

```bash
docker compose build
docker compose run --rm --no-deps --entrypoint php app artisan key:generate --show
```

**Store `APP_KEY` somewhere safe outside the server** (a password manager or secrets vault). It
encrypts passport numbers and every agency's payment and provider credentials; a database backup
cannot be read without it.

## 5. Start

```bash
docker compose --profile tls up -d
docker compose ps            # all services "running"; app and web "healthy"
```

The `app` container waits for MySQL, runs migrations, synchronises permissions and the plan
catalogue, then starts PHP-FPM. Caddy obtains certificates for `TLS_DOMAINS` on start.

Install the platform (the super administrator's password is prompted, never defaulted) and, if
this deployment serves a specific first agency, create it:

```bash
docker compose exec app php artisan platform:install
docker compose exec app php artisan platform:initial-agency --owner-name="Owner Name" --owner-email=owner@example.com
```

Leave `SETUP_TOKEN` empty: the web installer is then disabled.

## 6. Verify

```bash
curl -fsS https://platform.example.com/api/v1/health        # {"status":"ok","database":"ok",…}
curl -fsS -H "Authorization: Bearer $MONITORING_TOKEN" https://platform.example.com/api/v1/health/details
docker compose exec app php artisan system:status
docker compose exec scheduler php artisan backup:run        # first backup now, then daily
```

Sign in at `https://platform.example.com/login` and open **Platform console → System status**. The
system status flags anything left to do, for example e-mail still going to the log, an overdue
backup, or a stopped scheduler. Then do a restore drill ([backup-restore.md](backup-restore.md#restore-drill)).

Finally, set up an external uptime monitor on `/api/v1/health/details` ([operations.md](operations.md#external-monitoring)).

## 7. TLS in detail

`docker/caddy/Caddyfile`:

- **Central domains** (`TLS_DOMAINS`) get certificates when Caddy starts.
- **Every other host** gets a certificate on its first HTTPS request (on-demand TLS), but only
  after Caddy asks `GET /api/v1/tls/ask?domain=<host>` and gets 200. The platform answers 200
  only for central domains and **verified** domains of existing agencies (platform subdomains are
  verified when the agency is created; custom domains once their DNS TXT record checks out). A
  domain that merely points at the server gets no certificate, so nobody can make the server
  exhaust Let's Encrypt's rate limits.
- HTTP redirects to HTTPS; `Strict-Transport-Security: max-age=31536000` is added (without
  `includeSubDomains`, so it never affects other hosts under your domain).
- Caddy is the edge: it ignores client-supplied `X-Forwarded-For` and passes the real client address
  to nginx, which passes it to Laravel (rate limits and audit logs see real addresses).

**Many agencies?** Let's Encrypt issues at most 50 certificates per registered domain per week. With
on-demand TLS each agency subdomain gets its own certificate, which is fine for small numbers. For
hundreds of agencies, use one wildcard certificate for `*.platform.example.com`, which needs a
DNS-01 challenge and therefore a Caddy build with your DNS provider's plugin (`xcaddy build --with
github.com/caddy-dns/<provider>`) and a `tls { dns <provider> {env.TOKEN} }` block for
`*.platform.example.com`. Custom domains keep using on-demand TLS.

**Behind a load balancer or CDN instead of Caddy**: start without the `tls` profile, terminate TLS
on the load balancer, and forward to `web` on `HTTP_PORT` with the original `Host` and
`X-Forwarded-Proto: https`. nginx trusts `X-Forwarded-For` only from private networks
(10/8, 172.16/12, 192.168/16, fc00::/7). If your load balancer has a public address, edit
`set_real_ip_from` in `docker/nginx/default.conf`. Custom domains then need certificates on the load
balancer (or point them at a Caddy instance with on-demand TLS as above).

**Testing certificates**: set `ACME_CA=https://acme-staging-v02.api.letsencrypt.org/directory`
while trying things out, to avoid production rate limits; remove it and delete the `caddy-data`
volume's staging certificates afterwards.

## 8. Agency domains

**Platform subdomains** work as soon as the agency exists (`<slug>.platform.example.com`).

**Custom domains**:

1. The agency adds the domain in *Admin → Domains* (the plan must allow custom domains).
2. The agency creates a TXT record `_utp-verification.<domain>` with value `utp-verify=<token>`
   (shown in the console) and points the domain at the server (`A`/`AAAA`, or `CNAME` to the
   platform domain for subdomains such as `www.agency.com`).
3. *Check DNS* verifies the TXT record. Only verified domains resolve to the agency.
4. The first HTTPS visit obtains the certificate automatically (section 7).

Platform staff see every domain under **Platform console → Domains** and can re-check or remove
custom domains.

## 9. Standalone (single-agency) mode

```dotenv
TENANCY_MODE=single
TENANCY_STANDALONE_AGENCY=hjs-global-bridge
PLATFORM_CENTRAL_DOMAINS=
TLS_DOMAINS="agency.example.com www.agency.example.com"
```

Every request is served as that agency regardless of Host, so the platform landing page, agency
sign-up and platform console UI are not served. Install with `platform:install` and
`platform:initial-agency` as usual, then manage the agency from `/admin`. Switching between modes
needs no data migration.

## 10. Upgrades

```bash
docker compose exec scheduler php artisan backup:run       # fresh backup first
git pull
export APP_VERSION=$(git rev-parse --short HEAD)           # or set it in .env
docker compose build
docker compose --profile tls up -d                         # app runs migrations on start
docker compose exec app php artisan system:status
```

Containers are recreated with the new image; the queue worker finishes its current job first
(`stop_grace_period`). Expect a few seconds of 502s while `app` restarts: schedule upgrades in a
quiet period. Migrations are forward-only: to roll back, restore the backup taken before the
upgrade and start the previous image tag (`APP_VERSION=<previous> docker compose up -d`).

## 11. Production checklist

- [ ] `APP_ENV=production`, `APP_DEBUG=false`, `LOG_LEVEL=info`
- [ ] `APP_KEY` set **and stored outside the server**
- [ ] `TENANCY_TRUST_TENANT_HEADER=false`, `SESSION_SECURE_COOKIE=true`, `SESSION_DOMAIN=null`
- [ ] `SETUP_TOKEN` empty after installation
- [ ] SMTP configured (system status: no "E-mail is not delivered")
- [ ] SPF, DKIM and DMARC pass for `MAIL_FROM_ADDRESS` (Gmail → Show original), see [email.md](email.md)
- [ ] HTTPS works for the central domain and an agency subdomain; HTTP redirects
- [ ] `HTTP_BIND=127.0.0.1` when Caddy is in front (nginx not reachable directly)
- [ ] Only ports 22, 80 and 443 open; MySQL is not published
- [ ] `BACKUP_AGE_RECIPIENTS` set, first backup done, off-site copy configured, restore drill passed
- [ ] `MONITORING_TOKEN` set and an external monitor polling `/api/v1/health/details`
- [ ] System status shows no warnings
- [ ] Each payment gateway passed the test-mode checklist in [payments-go-live.md](payments-go-live.md)
- [ ] With Redis: `REDIS_PASSWORD` set, and the Redis check in the system status is ok

## 12. Without Docker

1. PHP 8.3-FPM with `pdo_mysql mbstring xml curl intl gd zip bcmath opcache`, MySQL 8.4, nginx,
   `mysql-client` and `age` (backups), Node 22 (build only). Copy `docker/php/www.conf` and
   `docker/php/production.ini` settings into your FPM pool and php.ini.
2. Backend: `composer install --no-dev --optimize-autoloader`; create `.env`; `php artisan
   key:generate`; `php artisan migrate --force`; `php artisan permissions:sync`; `php artisan db:seed
   --class='Database\Seeders\SubscriptionPlanSeeder' --force`; `php artisan platform:install`;
   `php artisan storage:link`; `php artisan config:cache route:cache view:cache`.
3. Frontend: `npm ci && npm run build`, then serve `frontend/dist` as the web root.
4. nginx: adapt `docker/nginx/default.conf` (point `fastcgi_pass` at your PHP-FPM socket,
   `SCRIPT_FILENAME` at `backend/public/index.php`, `/storage/` at `backend/storage/app/public/`),
   and include `docker/nginx/security-headers.conf` and `docker/nginx/laravel-fastcgi.conf`. Keep
   the `ssi on` lines and the page-meta, robots.txt and sitemap.xml locations: they give each page
   its link-preview tags ([seo.md](seo.md)). Use Caddy (`docker/caddy/Caddyfile`, with
   `reverse_proxy 127.0.0.1:<nginx port>` and the ask URL on the same port) or certbot for TLS.
5. systemd units (or Supervisor) for the worker and the scheduler, as the `www-data` user:

   ```ini
   # /etc/systemd/system/utp-queue.service
   [Service]
   User=www-data
   WorkingDirectory=/srv/utp/backend
   ExecStart=/usr/bin/php artisan queue:work --tries=3 --backoff=10 --timeout=120 --sleep=3 --max-time=3600 --memory=256
   Restart=always
   TimeoutStopSec=130

   # /etc/systemd/system/utp-scheduler.service
   [Service]
   User=www-data
   WorkingDirectory=/srv/utp/backend
   ExecStart=/usr/bin/php artisan schedule:work
   Restart=always
   ```

   (or cron: `* * * * * www-data php /srv/utp/backend/artisan schedule:run`).
6. After each deployment: `php artisan migrate --force`, `php artisan config:cache route:cache
   view:cache` and `php artisan queue:restart`.

## Redis (optional, for busier sites)

By default the cache, sessions and queue live in MySQL, which is right for most agencies and the only
choice on shared hosting. When traffic grows, Redis takes these frequent small reads and writes off
the database. Nothing else changes: the same features, permissions and data.

**With Docker**, in `.env`:

```dotenv
COMPOSE_PROFILES=tls,redis        # leave out tls if Caddy does not run
REDIS_PASSWORD=<long random value: openssl rand -hex 32>
CACHE_STORE=redis
SESSION_DRIVER=redis
QUEUE_CONNECTION=redis
# REDIS_MAXMEMORY=256mb   (default)
```

```bash
docker compose up -d                                                          # no --profile flag: see below
docker compose exec queue php artisan queue:work database --stop-when-empty   # jobs still waiting in MySQL
docker compose exec app php artisan system:status                             # Redis: ok
```

From then on, run `docker compose up -d` without `--profile`: a `--profile` flag replaces the
`COMPOSE_PROFILES` list, so `--profile tls` alone would leave Redis stopped (the system status then
reports it as unreachable). This also applies to the upgrade steps in section 10.

You can move one part at a time, for example only `CACHE_STORE=redis`. The `redis` service is only
on the internal Docker network, needs the password, writes queued jobs to disk (`appendonly`), and
when its memory is full evicts only entries with an expiry, such as cache entries and sessions,
never queued jobs (`volatile-lru`).

**Without Docker**: install Redis 7 and the PHP extension (`apt install redis-server php8.3-redis`),
set `requirepass` and `maxmemory-policy volatile-lru` in `redis.conf`, keep it bound to 127.0.0.1,
then set the variables above plus `REDIS_HOST=127.0.0.1`, and run `php artisan config:cache` and
restart the queue worker.

Good to know:

- Switching `SESSION_DRIVER` signs everyone out once. Switching `CACHE_STORE` starts with an empty
  cache. Nothing is lost: both are rebuilt as people use the site.
- The cache uses Redis database 1 (`REDIS_CACHE_DB`), and sessions and the queue use database 0
  (`REDIS_DB`). Keep them apart: `php artisan cache:clear` empties the whole cache database. The
  system status warns if they share one.
- Several installations on one Redis server need different `REDIS_PREFIX` values.
- The system status checks each Redis connection in use. It is critical when Redis is unreachable,
  and warns when an `allkeys-*` eviction policy could delete sessions or queued jobs, or when memory
  is 90 % full. The queue check measures how long the oldest job has waited, as for MySQL.
- Backups do not include Redis. It holds only rebuildable data and jobs waiting to run.
- To go back, set the three variables to `database` again and restart (`up -d`).

## What was verified

In the build environment (December 2026) the stack was started from this `docker-compose.yml` with
the `tls` profile. Caddy used its internal CA instead of Let's Encrypt, because the build
environment has no public address.

| Area | Result |
|---|---|
| Startup and installation | Images build; containers start healthy; migrations run; `platform:install` and `platform:initial-agency` work. |
| TLS (on-demand) | Certificates are issued for the central domain, an agency subdomain and a verified custom domain. The TLS handshake is refused for an unverified custom domain and for an unknown domain. |
| Headers and redirects | HTTP redirects to HTTPS. HSTS, CSP and security headers are present. Request ids are correlated between nginx and Laravel. A spoofed `X-Forwarded-For` is ignored. |
| Logs | Laravel JSON logs reach `docker compose logs`. |
| Scheduler and monitoring | The scheduler heartbeat and the monitoring endpoint work, and the system status is accurate. |
| Backups | Run in the scheduler container. A restore drill into a scratch database matches tables, migrations and rows. |
| Off-site copy | The S3 copy was tested against an S3 emulator. |

Not verified here: real Let's Encrypt issuance, real SMTP delivery, and a real S3 provider.
