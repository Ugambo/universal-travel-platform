# Deploying on cPanel (shared hosting)

This guide puts the platform on an ordinary cPanel hosting account, without Docker. It suits
**one agency on its own domain** (for example HJS GLOBAL BRIDGE LTD on `hjsglobalbridge.com`),
using the standalone mode. Hosting several agencies on one cPanel account is possible but needs
wildcard subdomains and certificates; see [Several agencies](#several-agencies-optional) at the end.

For a VPS or dedicated server, prefer the Docker setup in [deployment.md](deployment.md).

Each step says **where** to run it: **your computer** (in Git Bash, WSL or a terminal, in the
repository folder) or the **server Terminal** (cPanel → Advanced → Terminal, or SSH).

## What you need

On the hosting account:

| Item | Notes |
|---|---|
| PHP 8.3 | With `pdo_mysql`, `mbstring`, `xml`, `curl`, `intl`, `gd`, `zip`, `bcmath`, `fileinfo`, `openssl`, `sodium`. Choose it in **MultiPHP Manager**. |
| MySQL 8 | Built and tested on MySQL 8. MariaDB 10.6+ will probably work but has not been tested. |
| Terminal or SSH | To run the install commands. Ask the host to enable it if missing. |
| Cron Jobs | For e-mails (queue) and scheduled tasks. |
| Document root choice | You must be able to point the domain at `utp/backend/public` (step 6). |
| About 1 GB of disk | Plus room for uploads and backups. |

On your computer: Git, Node 22 with npm, PHP 8.3 and Composer (see
[local-development.md](local-development.md)). The website is built there, because shared
hosting rarely has Node.

## 1. Check the server

**Server Terminal:**

```bash
php -v
php -m | grep -iE "pdo_mysql|mbstring|intl|gd|zip|bcmath|fileinfo|curl|xml|openssl|sodium"
mysql --version
```

Correct result: PHP **8.3.x**, all eleven extensions listed, MySQL 8.x.

The Terminal's `php` can be a different version from the website's. If `php -v` is not 8.3,
use the full path everywhere in this guide, including the cron jobs:

```bash
/opt/cpanel/ea-php83/root/usr/bin/php -v
```

## 2. Create the database

In cPanel → **MySQL Databases**:

1. Create a database, for example `utp` (cPanel shows it as `cpuser_utp`).
2. Create a user with a long random password (use the password generator).
3. Add the user to the database with **ALL PRIVILEGES**.

Write down the full database name, user name and password for step 5.

## 3. Build the upload package

**Your computer**, in the repository folder (commit your changes first; the script packs the
last commit and never includes `.env`):

```bash
bash deploy/shared-hosting/build-package.sh
```

Correct result: it ends with `Done: …/build/utp-shared-hosting.tar.gz` and a checksum line.
The archive holds `backend/` with production packages in `vendor/`, the built website in
`public/` and `resources/spa/index.html`, and `deploy/shared-hosting/.htaccess` as
`public/.htaccess`.

## 4. Upload and unpack

1. cPanel → **File Manager** → your **home folder** (not `public_html`). Upload
   `build/utp-shared-hosting.tar.gz` and `build/utp-shared-hosting.tar.gz.sha256`.
2. **Server Terminal:**

   ```bash
   cd ~
   ls -la utp-shared-hosting.tar.gz
   sha256sum -c utp-shared-hosting.tar.gz.sha256
   ```

   Correct result: `utp-shared-hosting.tar.gz: OK`. If it says `FAILED`, the upload is
   incomplete: upload it again. Do not continue with a file that fails.

3. Unpack:

   ```bash
   mkdir -p ~/utp && tar -xzf ~/utp-shared-hosting.tar.gz -C ~/utp
   ls ~/utp/backend
   ```

   Correct result: `app  artisan  bootstrap  config  database  public  resources  routes  storage  vendor …`

## 5. Configure `.env`

**Server Terminal:**

```bash
cd ~/utp/backend
cp .env.example .env
chmod 600 .env
nano .env
```

Set these values (replace the domain and the database details; leave the rest as they are):

```dotenv
APP_NAME="HJS GLOBAL BRIDGE LTD"
APP_ENV=production
APP_DEBUG=false
APP_URL=https://hjsglobalbridge.com
FRONTEND_URL=https://hjsglobalbridge.com
LOG_LEVEL=info

DB_CONNECTION=mysql
DB_HOST=localhost
DB_PORT=3306
DB_DATABASE=cpuser_utp
DB_USERNAME=cpuser_utpuser
DB_PASSWORD="the database password"

SESSION_DRIVER=database
SESSION_SECURE_COOKIE=true
SESSION_DOMAIN=null
QUEUE_CONNECTION=database
CACHE_STORE=database

# One agency on this domain
TENANCY_MODE=single
TENANCY_STANDALONE_AGENCY=hjs-global-bridge
PLATFORM_CENTRAL_DOMAINS=
TENANCY_TRUST_TENANT_HEADER=false
PLATFORM_DEFAULT_CURRENCY=NGN

# Your host's SMTP (cPanel → Email Accounts → Connect Devices) or an e-mail service
MAIL_MAILER=smtp
MAIL_HOST=mail.hjsglobalbridge.com
MAIL_PORT=465
MAIL_USERNAME=no-reply@hjsglobalbridge.com
MAIL_PASSWORD="the mailbox password"
MAIL_FROM_ADDRESS=no-reply@hjsglobalbridge.com

# Optional: error tracking in Sentry (docs/operations.md → Error tracking). Empty = off.
SENTRY_LARAVEL_DSN=
```

Keep the cache, sessions and queue on `database`: it needs nothing extra. Redis is optional, for busier
sites on a VPS (see [deployment.md](deployment.md), "Redis").

Put values with spaces in quotes and write nothing after a value on the same line. For mail
deliverability (SPF, DKIM, DMARC) see [email.md](email.md); cPanel → **Email Deliverability**
shows and repairs these records for your domain. All variables: [environment.md](environment.md).

Save with Ctrl+O, Enter, Ctrl+X. Then generate the encryption key:

```bash
php artisan key:generate --force
grep -c "^APP_KEY=base64:" .env
```

Correct result: `1`. **Copy `APP_KEY` into a password manager now.** It encrypts passport
numbers and payment credentials; without it a database backup cannot be read.

## 6. Point the domain at `backend/public`

Only `backend/public` may be reachable from the web: `.env`, the code and the uploads'
private folders stay outside it.

- cPanel → **Domains** → your domain → **Manage** → set **Document Root** to
  `utp/backend/public` → Save.
- If cPanel does not let you change it (some hosts fix the main domain to `public_html`),
  back up `public_html` and replace it with a link, in the **server Terminal**:

  ```bash
  mv ~/public_html ~/public_html.before-utp
  ln -s ~/utp/backend/public ~/public_html
  ```

  If the host does not allow this, ask support to set the document root to
  `/home/<cpanel user>/utp/backend/public`.

Then cPanel → **SSL/TLS Status** → select the domain and `www.` → **Run AutoSSL**, and wait
until both show a valid certificate.

## 7. Install

**Server Terminal:**

```bash
cd ~/utp/backend
php artisan migrate --force
php artisan permissions:sync
php artisan db:seed --class='Database\Seeders\SubscriptionPlanSeeder' --force
php artisan platform:install --app-name="HJS GLOBAL BRIDGE LTD" --timezone="Africa/Lagos" --admin-name="Your Name" --admin-email="you@example.com" --no-self-registration
php artisan platform:initial-agency --owner-name="Agency Owner" --owner-email="owner@hjsglobalbridge.com"
php artisan storage:link
php artisan config:cache
php artisan route:cache
php artisan view:cache
```

- `platform:install` asks for the administrator password (there is no default password).
- `platform:initial-agency` creates HJS GLOBAL BRIDGE LTD from
  `database/seeders/data/initial_agency.json` and e-mails the owner a link to set their
  password. The e-mail leaves only once the cron jobs in step 8 run.
- If `storage:link` fails (some hosts disable PHP's `symlink`), make the link by hand:
  `ln -s ../storage/app/public public/storage`.

Set safe permissions (folders 755, files 644, never 777):

```bash
find ~/utp/backend -type d -exec chmod 755 {} \;
find ~/utp/backend -type f -exec chmod 644 {} \;
chmod 600 ~/utp/backend/.env
```

## 8. Cron jobs (e-mails and scheduled tasks)

There are no background services on shared hosting, so two cron jobs do their work.
cPanel → **Cron Jobs** → add both with the **Once Per Minute** setting
(use the full PHP path from step 1 if `php` was not 8.3):

```bash
cd ~/utp/backend && /usr/local/bin/php artisan schedule:run >> /dev/null 2>&1
```

```bash
cd ~/utp/backend && /usr/local/bin/php artisan queue:work --stop-when-empty --max-time=50 --tries=3 --backoff=10 >> /dev/null 2>&1
```

The first runs the scheduled tasks (payment reconciliation, quotation expiry, subscription
processing…). The second sends queued e-mails: every minute it works until the queue is empty,
for at most 50 seconds. If the host's cron does not accept `cd …&&`, ask them for the
equivalent with `/usr/local/bin/php /home/<cpanel user>/utp/backend/artisan …`.

## 9. Check

1. **Server Terminal:** `cd ~/utp/backend && php artisan system:status`. After a few minutes
   the scheduler and queue checks should pass; read any warning it prints.
2. Open `https://hjsglobalbridge.com`: the HJS website loads. Open a package and view the page
   source: the `<title>` is the package name, not "Loading…" ([seo.md](seo.md)).
3. Open `https://hjsglobalbridge.com/robots.txt` and `/sitemap.xml`.
4. The owner receives the invitation e-mail, sets a password and signs in at `/login`; the
   console is at `/admin`.
5. `http://` (without s) redirects to `https://`.
6. **Server Terminal:** `tail -n 30 ~/utp/backend/storage/logs/laravel.log` shows no errors.

Then go through the payment test checklist in [payments-go-live.md](payments-go-live.md) before
taking real payments.

## 10. Backups

- Use the host's backups (cPanel → **Backup**, or JetBackup if offered) for the database and
  `~/utp`, and keep a copy off the server.
- The platform's own encrypted backup (`backup:run`, [backup-restore.md](backup-restore.md))
  needs the `age` program, which shared hosts rarely have. To use it, put the Linux `age`
  binary from its official releases page in `~/bin`, set `BACKUP_AGE_RECIPIENTS` in `.env`,
  and make sure the cron line can find it (`PATH=$HOME/bin:$PATH` before `cd`).
- Whatever you use, keep `APP_KEY` outside the server.

## Updating to a new version

1. **Your computer:** build a new package (step 3) and upload both files (step 4.1).
2. **Server Terminal:** check it, back up, swap the code and keep `.env` and `storage/`:

   ```bash
   cd ~ && sha256sum -c utp-shared-hosting.tar.gz.sha256
   mkdir -p ~/utp-backups
   mysqldump --no-tablespaces -u cpuser_utpuser -p cpuser_utp > ~/utp-backups/db-$(date +%F-%H%M).sql
   cd ~/utp/backend && php artisan down
   rm -rf ~/utp/backend-previous && mv ~/utp/backend ~/utp/backend-previous
   tar -xzf ~/utp-shared-hosting.tar.gz -C ~/utp
   cp ~/utp/backend-previous/.env ~/utp/backend/.env
   rm -rf ~/utp/backend/storage && cp -a ~/utp/backend-previous/storage ~/utp/backend/storage
   cd ~/utp/backend
   php artisan migrate --force
   php artisan permissions:sync
   php artisan storage:link
   php artisan config:cache && php artisan route:cache && php artisan view:cache
   php artisan queue:restart
   php artisan up
   ```

   `mysqldump` asks for the database password. Correct result: the site is back, and
   `php artisan system:status` passes.

3. Test the sign-in, a changed page and the log (`storage/logs/laravel.log`).
4. Remove the uploaded archive from the home folder once the update works.

**Rollback** (if the new version misbehaves):

```bash
cd ~/utp && mv backend backend-failed && mv backend-previous backend
cd ~/utp/backend && php artisan config:cache && php artisan route:cache && php artisan up
```

If the update ran migrations, also restore the database from the dump taken in step 2:
`mysql -u cpuser_utpuser -p cpuser_utp < ~/utp-backups/db-<date>.sql`.

## Troubleshooting

**HTTP 500 or a blank page:** check in this order.

1. `tail -n 50 ~/utp/backend/storage/logs/laravel.log`, and cPanel → **Errors** (the web
   server's log). Make sure the log is this site's.
2. MultiPHP Manager shows PHP 8.3 for the domain, and the extensions in step 1 are enabled
   (cPanel → **Select PHP Version** → Extensions on some hosts).
3. `.env`: `APP_KEY` is set, the database values are right, `APP_URL` starts with `https://`,
   values with spaces are quoted.
4. Old cached settings: `php artisan config:clear && php artisan config:cache`.
5. Permissions: `storage/` and `bootstrap/cache/` must be writable by your account (they are,
   with 755 and 644, on cPanel's usual PHP-FPM or suPHP setups).
6. The document root really is `utp/backend/public` (step 6).

Never set `APP_DEBUG=true` on the live site to debug; read the log instead.

**Pages load but sign-in fails (419 or "CSRF token mismatch"):** `APP_URL` and `FRONTEND_URL`
must be the exact https address you open, and `SESSION_SECURE_COOKIE=true` needs HTTPS. Clear
the browser's cookies for the site after changing them, then `php artisan config:cache`.

**E-mails never arrive:** the queue cron (step 8) is missing or uses the wrong PHP. Run the
`queue:work` line by hand in the Terminal and read its output; check `MAIL_*` in `.env`.

**Website pages show "Loading…" as the title in shared links:** `resources/spa/index.html` is
missing (rebuild the package), or `public/.htaccess` is not the one from
`deploy/shared-hosting/`.

**Slow pages:** check `storage/logs/laravel.log` for slow requests; payment and flight
providers are called from the server, so test them from the Terminal with
`curl -s -o /dev/null -w "%{time_total}\n" https://api.paystack.co` before blaming the code.

## Several agencies (optional)

Multi-agency mode on cPanel needs, in addition to the steps above:

- `TENANCY_MODE=multi`, `PLATFORM_CENTRAL_DOMAINS=platform.example.com`,
  `PLATFORM_BASE_DOMAIN=platform.example.com` (see [deployment.md](deployment.md#3-dns)).
- A **wildcard subdomain**: cPanel → Domains → create `*.platform.example.com` with document
  root `utp/backend/public`, and a wildcard DNS record pointing at the server.
- A **wildcard certificate** for `*.platform.example.com`. AutoSSL issues one only on some
  hosts (usually when the DNS is managed in the same cPanel); otherwise buy one and install it
  in **SSL/TLS**.
- For each agency's own domain: add it in cPanel as an alias of the main domain (same document
  root), run AutoSSL for it, then verify it in the agency console.

The agency sign-up, platform console and on-demand certificates of the Docker setup assume
you control the web server; on shared hosting each new domain is a manual cPanel step.

## What was tested

Apache 2.4 with `deploy/shared-hosting/.htaccess` and PHP-FPM 8.3 was tested locally with this
layout: website pages with their link-preview tags, cached assets, the API, `robots.txt` and
`sitemap.xml`, sign-up with the CSRF cookie, scripts refused under `/storage/`, uploads served
with a sandboxing header, and the HTTP to HTTPS redirect. The package script was run.
A real cPanel account, AutoSSL, cPanel cron and MariaDB were not available here and were not
tested: follow the "Correct result" checks as you go.
