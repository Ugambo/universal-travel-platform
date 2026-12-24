# Step by step: run it in VS Code, then put it on cPanel

This is one path from nothing to a live HJS GLOBAL BRIDGE LTD website, written for a Windows
computer and an ordinary cPanel hosting account. Do the steps in order. Each step ends with a
**Check**: don't go on until the check passes.

- **Part 1** runs the platform on your computer, with demo data, so you can try everything
  safely. Nothing you do there reaches the internet.
- **Part 2** builds an upload package on your computer and installs it on cPanel, for real
  customers.

You need Part 1 even if you only want the live site: the upload package for cPanel is built on
your computer with the same tools.

Where a command is shown, copy it into the **VS Code terminal** (Part 1, and Part 2 steps marked
"your computer") or the **cPanel Terminal** (Part 2 steps marked "server"). Type your own values
where you see `<...>`.

The two reference guides behind this one have more detail and troubleshooting:
[local-development.md](local-development.md) and [cpanel-deployment.md](cpanel-deployment.md).

---

## Part 1: on your computer, in VS Code

### 1. Install the programs

Install these, accepting the default options unless a line below says otherwise:

| Program | Where to get it | Notes |
|---|---|---|
| Git for Windows | git-scm.com | Includes **Git Bash**, the terminal used in this guide. |
| VS Code | code.visualstudio.com | |
| Laravel Herd | herd.laravel.com/windows | Gives you PHP and Composer. After installing, open Herd → **PHP** and make sure **8.3** is installed and selected. |
| Node.js 24 LTS | nodejs.org | Choose the installer marked **LTS** (24.x, or 22.x). Not an odd-numbered "Current" version such as 25: some of the test tools refuse it. |
| MySQL 8.4 | dev.mysql.com/downloads/installer | Choose **Server only**. Set a **root password** and write it down. Keep "Start the MySQL Server at System Startup" ticked. |

Restart the computer after installing everything, so the new programs are found.

**Check:** open VS Code, then **Terminal → New Terminal**. In the terminal's **+ ▾** menu, choose
**Git Bash** (and **Select Default Profile → Git Bash**, so it is always used). Then run:

```bash
php -v
composer -V
node -v
npm -v
git --version
```

You should see PHP **8.3.x**, Composer **2.x**, Node **v24.x** (or v22.x), npm 10 or later, and a git version.

- `composer: command not found`: install Composer from getcomposer.org (**Composer-Setup.exe**).
  When it asks for PHP, choose the `php.exe` that Herd installed. Close and reopen VS Code.
- PHP is not 8.3: select 8.3 in Herd, then close and reopen VS Code.

Also run `php -m` and check that the list includes `pdo_mysql`, `intl`, `gd`, `zip`, `mbstring`,
`bcmath` and `fileinfo`.

### 2. Get the code

In the VS Code terminal (Git Bash):

```bash
cd ~
git clone https://github.com/Ugambo/universal-travel-platform.git
code universal-travel-platform
```

A new VS Code window opens on the project. When VS Code offers to install the **recommended
extensions**, accept. Open a new terminal in this window (**Terminal → New Terminal**, Git Bash).

**Check:** the Explorer on the left shows `backend`, `frontend` and `docs`.

### 3. Create the databases

These lines are typed **inside MySQL**, not in the VS Code terminal: PowerShell and Git Bash
answer `CREATE: The term 'CREATE' is not recognized` or a `ParserError`.

From the Start menu, open **MySQL 8.4 Command Line Client** and enter your MySQL root password.
The prompt changes to `mysql>`. Paste the lines below there. Replace `<db-password>` with a
password you choose for the app, keeping the quotes and removing `<` and `>` (letters and digits
only keeps it simple). Write it down:

```sql
CREATE DATABASE utp;
CREATE DATABASE utp_testing;
CREATE DATABASE utp_e2e;
CREATE USER 'utp'@'localhost' IDENTIFIED BY '<db-password>';
GRANT ALL ON utp.* TO 'utp'@'localhost';
GRANT ALL ON utp_testing.* TO 'utp'@'localhost';
GRANT ALL ON utp_e2e.* TO 'utp'@'localhost';
```

**Check:** each line answers `Query OK`. Type `exit` to close the window.

Prefer PowerShell? This does the same in one command (it asks for the root password). Put your
password in place of `<db-password>`:

```powershell
& "C:\Program Files\MySQL\MySQL Server 8.4\bin\mysql.exe" -u root -p -e "CREATE DATABASE utp; CREATE DATABASE utp_testing; CREATE DATABASE utp_e2e; CREATE USER 'utp'@'localhost' IDENTIFIED BY '<db-password>'; GRANT ALL ON utp.* TO 'utp'@'localhost'; GRANT ALL ON utp_testing.* TO 'utp'@'localhost'; GRANT ALL ON utp_e2e.* TO 'utp'@'localhost';"
```

If PowerShell says the path doesn't exist, run `Get-Service *mysql*`. Nothing listed means MySQL
isn't installed yet (step 1). A service such as `MySQL80` means version 8.0: change `8.4` to `8.0`
in the path.

**Already have XAMPP?** Its database (MariaDB 10.4) works too: the migrations, the demo data and the
full backend test suite pass on it. Start **MySQL** in the XAMPP Control Panel, open
http://localhost/phpmyadmin → **SQL** tab, paste the seven lines above and click **Go**. XAMPP's
`root` has no password by default, so this one PowerShell command also works:

```powershell
C:\xampp\mysql\bin\mysql.exe -u root -e "CREATE DATABASE utp; CREATE DATABASE utp_testing; CREATE DATABASE utp_e2e; CREATE USER 'utp'@'localhost' IDENTIFIED BY '<db-password>'; GRANT ALL ON utp.* TO 'utp'@'localhost'; GRANT ALL ON utp_testing.* TO 'utp'@'localhost'; GRANT ALL ON utp_e2e.* TO 'utp'@'localhost';"
```

Test the new account (it asks for `<db-password>`; `exit` to leave):
`C:\xampp\mysql\bin\mysql.exe -u utp -p utp`. Use XAMPP's database **or** MySQL 8.4, not both:
both use port 3306.

### 4. Set up the backend

In the VS Code terminal:

```bash
cd ~/universal-travel-platform/backend
cp .env.example .env
```

Open `backend/.env` in VS Code and change two lines:

```dotenv
DB_PASSWORD=<db-password>
SEED_PASSWORD=<a password for the demo accounts>
```

`SEED_PASSWORD` gives every demo account the same password, so you can sign in easily. It is
only for your computer. Amounts are in Naira (₦) throughout: subscription plans use
`PLATFORM_DEFAULT_CURRENCY`, which is `NGN` unless you change it, and HJS's own prices use the
agency currency, also NGN. Save the file (Ctrl+S), then run:

```bash
composer install
php artisan key:generate
php artisan storage:link
php artisan migrate --seed
```

`composer install` takes a few minutes the first time.

**Check:** the last command ends with a table of demo accounts:

| Account | E-mail | Where to sign in |
|---|---|---|
| Platform super admin | `admin@platform.test` | http://localhost:5173/platform |
| HJS agency owner | `owner@hjs.test` | http://hjs-global-bridge.localhost:5173/admin |
| Demo Voyages owner | `owner@demo-voyages.test` | http://demo-voyages.localhost:5173/admin |

The password for all of them is your `SEED_PASSWORD`. Demo Voyages is a second, made-up agency
that shows that agencies can't see each other's data.

### 5. Set up the website (frontend)

```bash
cd ~/universal-travel-platform/frontend
cp .env.example .env
npm ci
```

**Check:** `npm ci` ends with `added … packages` and no `ERR!` lines.

### 6. Start everything

In VS Code: **Terminal → Run Task… → Dev: start everything**.

Four terminal panels open: the API server, the queue worker (sends e-mails), the scheduler and the
website (Vite).

**Check:** the Vite panel shows `Local: http://localhost:5173/`, and the API panel shows
`Server running on [http://127.0.0.1:8000]`.

### 7. Try it

Use Chrome or Edge.

1. Open **http://hjs-global-bridge.localhost:5173**: the HJS website.
2. Click **Sign in**, choose the **Agency staff** tab and sign in as `owner@hjs.test`. You arrive
   in the agency console (`/admin`).
3. In a private window (Ctrl+Shift+N), open the same website and **create a customer account**
   with any e-mail address. E-mails are not sent on your computer: they are written to
   `backend/storage/logs/laravel.log`. Open that file in VS Code, search for `verify-email` (Ctrl+F)
   and open the link to confirm the address.
4. Walk through one booking from both sides:
   - customer: open a package, send a booking request;
   - staff: open it in **Bookings**, create and send a quotation;
   - customer: accept it in **My account**;
   - staff: **Record payment** (bank transfer), add a **supplier reference**, then
     **Confirm booking**;
   - customer: download the confirmation.

The HJS user guide (`docs/guides/HJS-Global-Bridge-Agency-User-Guide.pptx`) explains every screen.

**Check:** the booking reaches **Confirmed**, and the customer can download the confirmation PDF.

If `*.localhost` doesn't open, see the troubleshooting table at the end of Part 1.

### 8. Stop and start again

- **Stop:** in each of the four terminal panels, press Ctrl+C, or click the bin icon.
- **Start again** (another day): open the project in VS Code, then **Run Task… → Dev: start
  everything**. MySQL starts with Windows, so there's nothing else to do.
- **Start over with fresh demo data:** in `backend`, run `php artisan migrate:fresh --seed`. This
  deletes everything you created.

### 9. Get the latest version of the code

When new work is pushed to GitHub:

```bash
cd ~/universal-travel-platform
git pull
cd backend && composer install && php artisan migrate
cd ../frontend && npm ci
```

Then start everything again (step 6).

### Part 1 troubleshooting

| What you see | What to do |
|---|---|
| `SQLSTATE[HY000] [1045] Access denied … (using password: NO)` | `DB_PASSWORD` in `backend/.env` is empty: the line has no value, or the file wasn't saved (a dot on the tab means unsaved). |
| `SQLSTATE[HY000] [1045] Access denied … (using password: YES)` | `DB_PASSWORD` in `backend/.env` is not the password from step 3, or the `utp` user was never created. Fix it, save, try again. |
| `SQLSTATE[HY000] [2002]` (connection refused) | MySQL isn't running: Start menu → **Services** → **MySQL84** (or similar) → Start. |
| `hjs-global-bridge.localhost` doesn't open | Use Chrome or Edge. Or add `127.0.0.1 hjs-global-bridge.localhost` to `C:\Windows\System32\drivers\etc\hosts` (open Notepad as administrator). |
| `Port 5173 is in use` or `8000` | An earlier run is still open. Close all VS Code terminals and run the task again. |
| The page loads but sign-in fails | The API panel stopped. Look at its last lines, then run the task again. |
| No e-mail link in `laravel.log` | The **queue worker** panel must be running: it writes the e-mails. |
| `composer install` stops with `curl error 28 … Operation timed out` | The connection is slow. Run it again with fewer downloads at once (PowerShell: `$env:COMPOSER_MAX_PARALLEL_HTTP=2`, then `composer install`; Git Bash: `COMPOSER_MAX_PARALLEL_HTTP=2 composer install`). Finished downloads are kept, so it carries on where it stopped. Don't run `php artisan` until it ends with `Generating optimized autoload files`. |
| `npm ci` stops with `EPERM: operation not permitted, unlink … oxlint…node` | VS Code's Oxc extension has that file open. Close VS Code completely, open a separate PowerShell window, go to the `frontend` folder and run `npm ci` there. Then reopen VS Code. |
| `npm warn EBADENGINE Unsupported engine` with `current: { node: 'v25…` | Node 25 isn't an LTS version. Install Node 24 LTS from nodejs.org (it replaces 25), reopen VS Code, run `npm ci` again. |
| `npm.ps1 cannot be loaded because running scripts is disabled` | Run `Set-ExecutionPolicy -Scope CurrentUser RemoteSigned` once in PowerShell, answer `Y`. |
| `vendor/autoload.php: Failed to open stream` | `composer install` didn't finish. Run it again (see the row above). |
| `include_path='C:\xampp\php\PEAR'` in an error, or `php -v` below 8.3 | Windows is using XAMPP's PHP, not Herd's. Laravel 13 needs PHP 8.3. Remove `C:\xampp\php` from the Windows **Path** setting (Start → "Edit the system environment variables" → Environment Variables), then reopen VS Code. |
| Images uploaded in the console don't show | Run `php artisan storage:link` in `backend`. |

---

## Part 2: on cPanel, for real customers

This installs **one agency on its own domain**. It assumes a domain such as `hjsglobalbridge.com`
already points at your hosting account. Where you see `hjsglobalbridge.com`, use your real domain.

Never copy your computer's `.env` to the server, and never run `--seed` there: the server gets its
own settings and no demo data.

### 1. Check the hosting account

You need, in cPanel:

- **MultiPHP Manager** set to **PHP 8.3** for the domain;
- **Terminal** (under Advanced). If it's missing, ask the host to enable SSH or Terminal;
- **Cron Jobs**, **MySQL Databases**, **Email Accounts** and **SSL/TLS Status**;
- the right to change the domain's **Document Root** (step 7).

**Server (cPanel → Terminal):**

```bash
php -v
php -m | grep -iE "pdo_mysql|mbstring|intl|gd|zip|bcmath|fileinfo|curl|xml|openssl|sodium"
mysql --version
```

**Check:** PHP **8.3.x**, eleven extension names listed, MySQL 8.x.

If `php -v` shows another version, the Terminal's PHP differs from the website's. Use
`/opt/cpanel/ea-php83/root/usr/bin/php` instead of `php` everywhere below, including the cron jobs
(check it with `/opt/cpanel/ea-php83/root/usr/bin/php -v`). If an extension is missing, enable it in
cPanel → **Select PHP Version** → Extensions, or ask the host.

### 2. Create the database

cPanel → **MySQL Databases**:

1. **Create New Database:** `utp`. cPanel shows it with your account name in front, for
   example `cpuser_utp`.
2. **Add New User:** for example `utpuser`, with **Password Generator**. Copy the password.
3. **Add User To Database:** the user and the database, then tick **ALL PRIVILEGES**.

**Check:** write down the full database name, full user name and password. You need them in step 6.

### 3. Create the sending mailbox

cPanel → **Email Accounts** → **Create**: `no-reply@hjsglobalbridge.com` with a strong password.
Then **Connect Devices** for that mailbox shows the **outgoing server** and **SMTP port** (usually
`mail.hjsglobalbridge.com` and **465**).

Also open cPanel → **Email Deliverability** and click **Repair** for any record it marks
(SPF, DKIM). This keeps HJS's e-mails out of spam folders.

**Check:** you have the mailbox address, its password, the outgoing server and the port.

### 4. Build the upload package (your computer)

In the VS Code terminal (Git Bash), first get the latest code, then build:

```bash
cd ~/universal-travel-platform
git pull
bash deploy/shared-hosting/build-package.sh
```

**Check:** it ends with `Done: …/build/utp-shared-hosting.tar.gz` and a line of letters and
digits (the checksum). The folder `build` now holds `utp-shared-hosting.tar.gz` and
`utp-shared-hosting.tar.gz.sha256`.

The package contains the built website and only the production PHP packages. It never contains
your `.env`.

### 5. Upload and unpack

1. cPanel → **File Manager** → your **home folder** (the folder *above* `public_html`) →
   **Upload**. Upload both files from the `build` folder.
2. **Server:**

   ```bash
   cd ~
   sha256sum -c utp-shared-hosting.tar.gz.sha256
   ```

   **Check:** `utp-shared-hosting.tar.gz: OK`. If it says `FAILED`, upload the file again.

3. **Server:**

   ```bash
   mkdir -p ~/utp && tar -xzf ~/utp-shared-hosting.tar.gz -C ~/utp
   ls ~/utp/backend
   ```

   **Check:** you see `app  artisan  bootstrap  config  database  public  resources  routes  storage  vendor …`.

### 6. Write the server settings (`.env`)

**Server:**

```bash
cd ~/utp/backend
cp .env.example .env
chmod 600 .env
nano .env
```

`nano` is a simple text editor. Use the arrow keys to move. For each line below, find the line with
the same name and change its value (or add the line at the end if it isn't there):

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
DB_DATABASE=<full database name, e.g. cpuser_utp>
DB_USERNAME=<full user name, e.g. cpuser_utpuser>
DB_PASSWORD="<database password>"

SESSION_DRIVER=database
SESSION_SECURE_COOKIE=true
SESSION_DOMAIN=null
QUEUE_CONNECTION=database
CACHE_STORE=database

TENANCY_MODE=single
TENANCY_STANDALONE_AGENCY=hjs-global-bridge
PLATFORM_CENTRAL_DOMAINS=
TENANCY_TRUST_TENANT_HEADER=false
PLATFORM_DEFAULT_CURRENCY=NGN

MAIL_MAILER=smtp
MAIL_HOST=mail.hjsglobalbridge.com
MAIL_PORT=465
MAIL_USERNAME=no-reply@hjsglobalbridge.com
MAIL_PASSWORD="<mailbox password>"
MAIL_FROM_ADDRESS=no-reply@hjsglobalbridge.com

SEED_PASSWORD=
```

Rules: put values with spaces or symbols in double quotes, and write nothing after a value on the
same line. Save with **Ctrl+O**, **Enter**, then close with **Ctrl+X**.

Then create the encryption key:

```bash
php artisan key:generate --force
grep -c "^APP_KEY=base64:" .env
```

**Check:** the second command prints `1`.

Now **copy the APP_KEY into a password manager** (`grep ^APP_KEY= .env` shows it). It encrypts
passport numbers and payment keys. Without it, a backup of the database can't be read.

### 7. Point the domain at the right folder, and turn on HTTPS

Only the folder `utp/backend/public` may be visible on the web.

1. cPanel → **Domains** → your domain → **Manage** → **Document Root**: `utp/backend/public` →
   **Update**.

   If cPanel doesn't let you change it, run this on the **server** instead:

   ```bash
   mv ~/public_html ~/public_html.before-utp
   ln -s ~/utp/backend/public ~/public_html
   ```

   If that is not allowed either, ask the host's support to set the document root to
   `/home/<cpanel user>/utp/backend/public`.

2. cPanel → **SSL/TLS Status** → tick the domain and `www.` → **Run AutoSSL**.

**Check:** both lines show a valid certificate (this can take a few minutes).

### 8. Install

**Server:**

```bash
cd ~/utp/backend
php artisan migrate --force
php artisan permissions:sync
php artisan db:seed --class='Database\Seeders\SubscriptionPlanSeeder' --force
php artisan platform:install --app-name="HJS GLOBAL BRIDGE LTD" --timezone="Africa/Lagos" --admin-name="<your name>" --admin-email="<your e-mail>" --no-self-registration
```

`platform:install` creates **your** platform administrator account and asks for its password
twice. The password must have **at least 12 characters, with upper- and lower-case letters, a
number and a symbol**. Nothing appears on screen while you type it: that is normal.

Then create the HJS agency and its owner. The owner gets an e-mail with a link to choose a
password, so use an address that person can open:

```bash
php artisan platform:initial-agency --owner-name="<owner's name>" --owner-email="<owner's e-mail>"
php artisan storage:link
php artisan config:cache
php artisan route:cache
php artisan view:cache
```

If `storage:link` fails, run `ln -s ../storage/app/public public/storage` instead.

Then set safe file permissions:

```bash
find ~/utp/backend -type d -exec chmod 755 {} \;
find ~/utp/backend -type f -exec chmod 644 {} \;
chmod 600 ~/utp/backend/.env
```

**Check:** `platform:install` says `Installed. Super admin: …`, and `platform:initial-agency` says
`Created agency HJS GLOBAL BRIDGE LTD (hjs-global-bridge)`.

### 9. Add the two cron jobs

The cron jobs send the e-mails and run the daily tasks. cPanel → **Cron Jobs** → **Common
Settings: Once Per Minute** → paste the first command → **Add New Cron Job**. Then do the same for
the second.

```bash
cd ~/utp/backend && /usr/local/bin/php artisan schedule:run >> /dev/null 2>&1
```

```bash
cd ~/utp/backend && /usr/local/bin/php artisan queue:work --stop-when-empty --max-time=50 --tries=3 --backoff=10 >> /dev/null 2>&1
```

If in step 1 you had to use `/opt/cpanel/ea-php83/root/usr/bin/php`, put that in place of
`/usr/local/bin/php` in both lines.

**Check:** within two minutes, the agency owner receives the invitation e-mail. If not, look in
their spam folder.

### 10. Check that everything works

1. **Server:** wait two minutes after adding the cron jobs, then run:

   ```bash
   cd ~/utp/backend && php artisan system:status
   ```

   Every line should say `ok`, with two expected exceptions:
   - **Backups: critical** means the platform's own encrypted backups are not set up. On cPanel you
     use cPanel's backups instead (step 12), so this line is expected.
   - **Configuration: warning** lines: read each one. A warning about e-mail means `MAIL_*` in
     `.env` needs fixing.

2. Open **https://hjsglobalbridge.com**: the HJS website loads, with a padlock in the address bar.
3. Open **http://hjsglobalbridge.com** (without the s): it moves to **https**.
4. Open `https://hjsglobalbridge.com/robots.txt` and `/sitemap.xml`: both show text.
5. The owner opens the invitation link, chooses a password, signs in on the **Agency staff** tab
   and reaches the console at `/admin`.
6. Sign in yourself as the platform administrator at `https://hjsglobalbridge.com/login`, also on
   the **Agency staff** tab. You arrive in the platform console (`/platform`).
7. **Server:** `tail -n 30 ~/utp/backend/storage/logs/laravel.log` shows no `ERROR` lines. (If the
   file doesn't exist yet, nothing has been logged, which is good.)

**Check:** all seven pass. For anything that fails, see "Troubleshooting" in
[cpanel-deployment.md](cpanel-deployment.md#troubleshooting).

### 11. Prepare HJS before you share the website

Follow Part 1 of the HJS user guide (`docs/guides/HJS-Global-Bridge-Agency-User-Guide.pptx`),
signed in as the agency owner:

1. Everyone turns on **two-step sign-in** (My account), and the owner ticks **Require two-step
   sign-in for all staff** in Agency settings.
2. Work through the **launch checklist**: Agency settings, Compliance & claims, Appearance,
   Content & SEO, Services, Catalogue, Staff & roles.
3. **Payments:** enter the gateway's **test** keys in Payment settings and go through
   [payments-go-live.md](payments-go-live.md). Switch to live keys only after every test passes.
4. **Optional:** SMS and WhatsApp updates through Termii (Agency → Integrations), starting in
   Sandbox mode.
5. **Optional:** the Hausa website (Content & SEO → Languages), only after a native Hausa speaker
   has checked the wording.

### 12. Backups

- Turn on cPanel's backups (cPanel → **Backup**, or **JetBackup** if your host offers it) for the
  database and the `utp` folder, and download a copy to your computer now and then.
- Keep the **APP_KEY** (step 6) in your password manager, not only on the server.

---

## Later: install a new version on cPanel

For the full walk-through, with the checks to make before and after, see
[cpanel-update.md](cpanel-update.md). In short:

1. **Your computer:** `git pull`, then build the package again (Part 2, step 4).
2. Upload both new files to the home folder (step 5.1), replacing the old ones.
3. **Server:** check the upload, back up the database, swap the code and keep your settings and
   uploads:

   ```bash
   cd ~ && sha256sum -c utp-shared-hosting.tar.gz.sha256
   mkdir -p ~/utp-backups
   mysqldump --no-tablespaces -u <full user name> -p <full database name> > ~/utp-backups/db-$(date +%F-%H%M).sql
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

   `mysqldump` asks for the database password.

4. **Check:** the website loads, you can sign in, and `php artisan system:status` passes as in
   step 10.

If the new version misbehaves, go back to the previous one:

```bash
cd ~/utp && mv backend backend-failed && mv backend-previous backend
cd ~/utp/backend && php artisan config:cache && php artisan route:cache && php artisan up
```

If the update changed the database (`migrate` printed `DONE` lines), also restore the backup:
`mysql -u <full user name> -p <full database name> < ~/utp-backups/db-<date>.sql`.

## Never do these on the live server

- Set `APP_DEBUG=true` (it shows secrets to visitors when an error happens). Read
  `storage/logs/laravel.log` instead.
- Run `php artisan migrate --seed`, `migrate:fresh` or `db:seed` without `--class` (demo data, or
  deleting everything).
- Copy your computer's `.env` to the server.
- Set folders or files to `777`.
- Share the APP_KEY, the database password or payment keys by e-mail or WhatsApp.
