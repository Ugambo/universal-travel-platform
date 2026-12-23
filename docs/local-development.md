# Running the platform locally (VS Code)

Use this guide to run the platform on your own computer before you deploy it to a server
([deployment.md](deployment.md)). There are two ways to do it:

| | A. Docker Desktop | B. Native PHP + Node |
|---|---|---|
| Best for | Windows, or trying the app as it will run in production | Day-to-day coding with instant reload |
| You install | Git, VS Code, Docker Desktop | Git, VS Code, PHP 8.3, Composer, MySQL 8, Node 22 |
| Open in browser | http://localhost:8080 | http://localhost:5173 |
| Demo data | No (you create the admin and agency) | Yes (`migrate --seed`: two agencies, customers) |

Both run **without HTTPS**. Local settings turn secure cookies off. Never copy these `.env` files
to a server.

## Get the code into VS Code

```bash
git clone https://github.com/Ugambo/universal-travel-platform.git
cd universal-travel-platform
code .
```

When VS Code asks, install the **recommended extensions** (PHP Intelephense, Laravel, Tailwind
CSS, Docker, EditorConfig, Oxc). The list is in `.vscode/extensions.json`. Open a terminal with
**Terminal → New Terminal**. On Windows, use Git Bash or PowerShell.

`.gitattributes` keeps every file in LF line endings, Windows included. Don't let an editor change
`docker/php/entrypoint.sh` to CRLF: the containers will not start, and the log shows
`/bin/sh^M: not found`.

## A. Docker Desktop

1. Install [Docker Desktop](https://www.docker.com/products/docker-desktop/) and start it. On
   Windows, let it use the WSL 2 backend.
2. Create `.env` next to `docker-compose.yml` from the **local** template:

   ```bash
   cp .env.docker.local.example .env
   ```

   (PowerShell: `Copy-Item .env.docker.local.example .env`.)
3. Generate the application key and paste it after `APP_KEY=` in `.env`:

   ```bash
   docker compose run --rm --no-deps --entrypoint php app artisan key:generate --show
   ```

   The first run builds the images, so it takes a few minutes.
4. Start the stack (or run the VS Code task **Docker: start local stack (:8080)**):

   ```bash
   docker compose up -d --build
   docker compose ps
   ```

   Wait until `app` and `web` show `healthy`. The `app` container runs the migrations on its own.
5. Create the platform super administrator. You choose the password; there is no default:

   ```bash
   docker compose exec app php artisan platform:install
   ```

6. Create the initial agency (HJS GLOBAL BRIDGE LTD). Use any e-mail address: the invitation is
   written to the log, not sent.

   ```bash
   docker compose exec app php artisan platform:initial-agency --owner-name="Your Name" --owner-email=owner@example.com
   ```

   Find the set-password link in the queue worker's log, and open it in the browser:

   ```bash
   docker compose logs queue | grep -oE 'https?://[A-Za-z0-9.:-]+/(set|reset)-password\?uid=[0-9]+&token=[A-Za-z0-9]+' | tail -n 1
   ```

   In PowerShell:

   ```powershell
   docker compose logs queue | Select-String -AllMatches 'https?://[A-Za-z0-9.:-]+/(set|reset)-password\?uid=\d+&token=\w+' | ForEach-Object { $_.Matches.Value } | Select-Object -Last 1
   ```

   The link works once. To get a new one, use **Forgot password?** on the agency's sign-in page
   (Staff tab), then run the same command again.

7. Open:
   - http://localhost:8080: platform site; sign in at `/login` as the super administrator
     (platform console at `/platform`)
   - http://hjs-global-bridge.localhost:8080: the agency's site. To reach the agency console
     (`/admin`), sign in on the **Staff** tab. The sign-in page on an agency's site opens on the
     customer tab.

   Chrome, Edge and Firefox resolve `*.localhost` to your computer with no extra setup. If your
   browser doesn't, add `127.0.0.1 hjs-global-bridge.localhost` to your hosts file
   (`C:\Windows\System32\drivers\etc\hosts` on Windows, `/etc/hosts` on macOS and Linux).

Useful commands:

```bash
docker compose logs -f app queue     # application logs (JSON lines)
docker compose exec app php artisan system:status
docker compose down                  # stop; data is kept in Docker volumes
docker compose down -v               # stop AND delete the local database and uploads
```

After changing code, run `docker compose up -d --build` again. The images contain the code;
nothing is mounted from your folder. For instant reload, use route B.

The local template doesn't start Caddy (the `tls` profile), so there's no HTTPS. Payment gateways
can't reach `localhost` for webhooks. Use the gateways' sandbox keys and their test tools; see
[architecture.md](architecture.md#payments-flow) and [api.md](api.md#payments).

## B. Native PHP + Node

Install PHP 8.3 with the extensions `pdo_mysql`, `mbstring`, `intl`, `gd`, `zip`, `bcmath`,
`curl`, `xml` and `fileinfo`, plus Composer 2, MySQL 8 and Node 22. On Windows,
[Laravel Herd](https://herd.laravel.com/windows) installs PHP and Composer. Get MySQL from the
MySQL installer, or run only MySQL in Docker:

```bash
docker run -d --name utp-mysql -p 127.0.0.1:3306:3306 -e MYSQL_ROOT_PASSWORD=root -e MYSQL_DATABASE=utp -e MYSQL_USER=utp -e MYSQL_PASSWORD=secret mysql:8.4
```

1. Backend:

   ```bash
   cd backend
   cp .env.example .env          # set DB_PASSWORD to your MySQL user's password
   composer install
   php artisan key:generate
   php artisan storage:link      # makes uploaded images (logos, package photos) visible
   php artisan migrate --seed
   ```

   `migrate --seed` loads **demo data**: the HJS agency, a second agency ("Demo Voyages") to show
   tenant isolation, and sample customers. It prints a random one-time password for each account,
   so copy them when they appear. To get a known password instead, set `SEED_PASSWORD` in
   `backend/.env` before seeding. The demo seeder refuses to run when `APP_ENV=production`.

2. Frontend:

   ```bash
   cd ../frontend
   cp .env.example .env
   npm ci
   ```

3. Run everything: **Terminal → Run Task… → Dev: start everything**. This starts the API on
   port 8000, the queue worker, the scheduler and the Vite dev server on port 5173, each in its own
   terminal panel. To start them one at a time, run the separate tasks (`Backend: API server`,
   `Frontend: Vite dev server`, …).

4. Open:
   - http://localhost:5173: platform (`admin@platform.test`), console at `/platform`
   - http://hjs-global-bridge.localhost:5173: HJS site (`owner@hjs.test` on the **Staff** sign-in
     tab), console at `/admin`
   - http://demo-voyages.localhost:5173: second demo agency

E-mails go to `backend/storage/logs/laravel.log` (`MAIL_MAILER=log`).

Tests: **Terminal → Run Task… → Test: backend** or **Test: frontend**. Backend tests use the
`utp_testing` MySQL database (see `backend/phpunit.xml`). Create it once, and give the `utp`
user access to it. The SQL is in the README's quick start, step 1.
Browser tests (`npm run test:e2e` in `frontend`) use their own `utp_e2e` database the same way; see
docs/testing.md, "Browser tests".

To start over: `php artisan migrate:fresh --seed`.

## Before you deploy

Local settings and production settings are different on purpose. On the server:

- start from `.env.docker.example`, not the local template;
- use `APP_ENV=production`, `APP_DEBUG=false` and `SESSION_SECURE_COOKIE=true`;
- use your real domains and HTTPS (the `tls` profile);
- use real SMTP settings and a fresh `APP_KEY`;
- run no demo seed.

Follow [deployment.md](deployment.md) step by step, and its checklist.
