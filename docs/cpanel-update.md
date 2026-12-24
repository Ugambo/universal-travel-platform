# Update the live cPanel site to the latest version

This updates a site installed with [step-by-step-guide.md](step-by-step-guide.md) (Part 2) to the
latest code. It keeps your settings (`.env`), your database and every uploaded file, and you can
go back to the old version in two minutes if something goes wrong.

Where you see these, use your own values:

| In this guide | Your value |
|---|---|
| `hjsglobalbridge.com` | your domain |
| `<db name>` | the full database name, e.g. `cpuser_utp` (from `grep ^DB_DATABASE ~/utp/backend/.env`) |
| `<db user>` | the full database user, e.g. `cpuser_utpuser` (from `grep ^DB_USERNAME ~/utp/backend/.env`) |

If your Terminal's `php -v` is not 8.3, use `/opt/cpanel/ea-php83/root/usr/bin/php` in place of `php`
below, as during the install.

Allow about 30 minutes. The site is offline for one or two minutes during step 5.

## What this version adds

- Profile pictures, date of birth and NIN for staff, platform administrators and customers.
- Dark mode and a sidebar that folds down to icons in the consoles.
- Naira as the platform currency for subscription plans.
- Customers keep their passport photo and passport data page on their profile.
- Fuller visa applications: more applicant details, a passport validity rule per visa service, a
  document checklist, and profile passport files added to an application in one click.

It adds **three database changes** if you installed from the step-by-step guide, more if you
installed earlier (step 5 applies them). Nothing in `.env` has to change.

---

## 1. Build the package (your computer)

In VS Code, open a **Git Bash** terminal:

```bash
cd ~/universal-travel-platform
git pull
bash deploy/shared-hosting/build-package.sh
```

**Check:** `git pull` lists the new changes (or says `Already up to date.` if you pulled earlier),
and the build ends with `Done: …/build/utp-shared-hosting.tar.gz` and a checksum line.

## 2. Upload (cPanel → File Manager)

Open your **home folder** (the folder above `public_html`), click **Upload**, and upload both files
from the project's `build` folder:

- `utp-shared-hosting.tar.gz`
- `utp-shared-hosting.tar.gz.sha256`

Replace the old files when File Manager asks.

**Server (cPanel → Terminal):**

```bash
cd ~ && ls -la utp-shared-hosting.tar.gz* && sha256sum -c utp-shared-hosting.tar.gz.sha256
```

**Check:** both files are listed with today's date, then `utp-shared-hosting.tar.gz: OK`.
If it says `FAILED`, upload the `.tar.gz` again. Do not continue until it says `OK`.

## 3. Check the server before you change anything

**Server:**

```bash
cd ~/utp/backend && pwd && grep -E "^(APP_URL|DB_DATABASE)=" .env
```

**Check:** the folder is `/home/<your cPanel user>/utp/backend`, and `APP_URL` is your domain.
If not, stop: you are in the wrong account or folder.

```bash
php -v | head -1 && php -m | grep -iE "^(gd|exif|intl|fileinfo)$"
```

**Check:** PHP 8.3, and `gd`, `exif`, `intl` and `fileinfo` are listed. `gd` and `fileinfo` are
needed for the picture and passport uploads; `exif` keeps phone photos the right way up; `intl`
writes country names on visa fee bookings. Turn on any that is missing in cPanel →
**Select PHP Version** → **Extensions** (or ask your host), then run the command again.

```bash
df -h ~ | tail -1 && du -sh ~/utp
```

**Check:** the free space is at least **twice** the size of `~/utp` (the old version is kept until
you are happy with the new one). cPanel's home page also shows your disk usage.

### Upload size limit

Profile pictures can be up to 4 MB and passport and visa documents up to 5 MB. PHP must accept
uploads at least that large.

cPanel → **MultiPHP INI Editor** → **Basic Mode** → choose your domain:

- `upload_max_filesize`: **8M** or more
- `post_max_size`: **10M** or more

Click **Apply** if you changed anything.

**Check:** both values are at least 8M and 10M.

## 4. Back up the database

**Server:**

```bash
mkdir -p ~/utp-backups && mysqldump --no-tablespaces -u <db user> -p <db name> > ~/utp-backups/db-$(date +%F-%H%M).sql && ls -lh ~/utp-backups | tail -2
```

It asks for the database password (from `grep ^DB_PASSWORD ~/utp/backend/.env`; nothing shows while
you type).

**Check:** a new `db-<date>.sql` file is listed, and its size is not `0`. If you see
`Access denied`, the user, database name or password is wrong: check them in `.env`.

## 5. Install the new version

Run these one at a time on the **server**. Each is explained in **Check**.

```bash
cd ~/utp/backend && php artisan down
```

**Check:** `INFO  Application is now in maintenance mode.` Visitors see a "back soon" page.

```bash
rm -rf ~/utp/backend-previous && mv ~/utp/backend ~/utp/backend-previous && tar -xzf ~/utp-shared-hosting.tar.gz -C ~/utp
```

**Check:** no output. The old version is now in `~/utp/backend-previous`.

```bash
cp ~/utp/backend-previous/.env ~/utp/backend/.env && chmod 600 ~/utp/backend/.env
```

```bash
rm -rf ~/utp/backend/storage && cp -a ~/utp/backend-previous/storage ~/utp/backend/storage
```

**Check:** no output. Your settings and all uploaded files (pictures, documents, logs) are in the
new version.

```bash
cd ~/utp/backend && php artisan migrate --force
```

**Check:** lines ending in `DONE`, usually three:
`2026_12_23_000600_add_profile_fields`, `2026_12_24_000100_create_customer_documents_table` and
`2026_12_24_000200_add_applicant_details_to_visa_tables`. More lines (an older install) or
`Nothing to migrate.` (already up to date) is fine too. **If you see `ERROR`, stop and go to
"Go back to the old version" below.**

```bash
php artisan permissions:sync && php artisan storage:link
```

**Check:** the permissions are synced. `storage:link` may say the link already exists: that is fine.
If it fails, run `ln -s ../storage/app/public public/storage`.

```bash
php artisan config:cache && php artisan route:cache && php artisan view:cache && php artisan queue:restart
```

```bash
find ~/utp/backend -type d -exec chmod 755 {} \; && find ~/utp/backend -type f -exec chmod 644 {} \; && chmod 600 ~/utp/backend/.env
```

```bash
php artisan up
```

**Check:** `INFO  Application is now live.`

## 6. Check the site

**Server:**

```bash
cd ~/utp/backend && php artisan system:status
```

**Check:** the same results as before the update (`ok`, with the expected `Backups: critical` if
you use cPanel's backups).

In the browser (press **Ctrl+F5** once so it loads the new website files):

1. `https://hjsglobalbridge.com` loads, with the padlock.
2. Sign in on the **Agency staff** tab. The console has the new look: a theme button (sun) at the
   top, and **Collapse sidebar** at the bottom of the menu.
3. Person icon (top right) → **Profile** → **Add a picture**: choose a photo of 2–4 MB. It
   appears at the top right. This proves uploads, the size limit and image processing work.
   (You can remove it again.)
4. **Catalogue → Visa services** → open a service: each document requirement has a **Type**, and
   there is **Add common documents**.
5. **Operations → Visa applications** → open an application: there is a **Document checklist**.

**Server:**

```bash
tail -n 30 ~/utp/backend/storage/logs/laravel.log | grep -c ERROR
```

**Check:** `0` (or `No such file`, which means nothing was logged).

All good? Remove the uploaded package (keep `~/utp/backend-previous` and the database backup for a
week):

```bash
rm ~/utp-shared-hosting.tar.gz ~/utp-shared-hosting.tar.gz.sha256
```

## 7. Set up the new features (in the consoles)

**As the HJS owner** (agency console):

1. **Visa services:** open each service. For the passport data page and passport photo
   requirements, choose their **Type**. Enter **Passport validity needed (months after return)**
   as the embassy requires (often 6). Save. If you use **Add common documents**, edit the list to
   match the embassy's current requirements before you publish.
2. **Open visa applications** made before this update show the new applicant details as blank.
   Fill them in with **Applicant → Edit** when you next speak to the customer.
3. Tell regular visa customers they can now keep their passport photo and data page in
   **My account → Profile**.

**As the platform administrator** (`/platform`), only if prices show in dollars:

1. **Settings** → **Default currency**: **NGN** → Save.
2. **Plans**: open each plan, set **Currency** to **NGN** and enter the Naira prices you want → Save.
   Plans created by an earlier install keep their old currency and prices until you change them.

## Go back to the old version

If something is wrong after step 5, run on the **server**:

```bash
cd ~/utp && mv backend backend-failed && mv backend-previous backend && cd backend && php artisan config:cache && php artisan route:cache && php artisan up
```

If `migrate` printed `DONE` lines, also put the database back as it was (the newest backup from
step 4):

```bash
ls -t ~/utp-backups/*.sql | head -1
```

```bash
mysql -u <db user> -p <db name> < ~/utp-backups/<the file listed above>
```

Files uploaded **after** the update (for example a new profile picture) are only in
`~/utp/backend-failed/storage`. Then send the last 30 lines of
`~/utp/backend-failed/storage/logs/laravel.log` (remove any passwords or keys first) to find out
what went wrong.

## Never do these on the live server

- Set `APP_DEBUG=true`, run `migrate:fresh`, `--seed` or `db:seed` without `--class`.
- Copy your computer's `.env` to the server.
- Use `777` permissions.
- Share the APP_KEY, the database password or payment keys by e-mail or WhatsApp.
