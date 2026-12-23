# Backup and restore

## What must be protected

| Item | Where | How it is protected |
|---|---|---|
| MySQL database | volume `mysql-data` | Daily encrypted dump (`backup:run`) |
| Public uploads (logos, images) | volume `media` (`storage/app/public`) | In the daily file archive |
| Private customer documents (visa applications, passport photos and data pages) and profile pictures | volume `private-files` (`storage/app/private`) | In the daily file archive |
| `APP_KEY` | `.env` | **Not in backups. Keep a copy in a password manager or vault.** It decrypts passport numbers and every agency's payment and provider credentials. A restored database is unusable in those fields without the same key. |
| `.env` | server | Keep it in a secrets manager; it holds credentials. |
| The backup private key (`backup-key.txt`) | **never on the server** | Two people / two safe places. Without it, backups cannot be decrypted. |
| Caddy data | volume `caddy-data` | Optional: certificates are re-issued if lost (mind the rate limits). |

## How backups work

`php artisan backup:run` (scheduled daily at `BACKUP_TIME`, default 01:30 UTC, once
`BACKUP_AGE_RECIPIENTS` is set) writes a **backup set**:

```
utp-20261221-013000.database.sql.gz.age   mysqldump --single-transaction (consistent, no locks) → gzip → age
utp-20261221-013000.files.tar.gz.age      public/ and private/ upload folders → tar.gz → age
utp-20261221-013000.manifest.json         name, time, database name, table and migration counts, SHA-256 of each file
```

- **Encryption**: each file is encrypted with [age](https://age-encryption.org) to the public keys in
  `BACKUP_AGE_RECIPIENTS`. The server can write backups but cannot read them, so a stolen backup
  or a compromised server does not expose passports, documents or credentials. Use two recipients
  (for example two administrators' keys) so one lost key does not lose the backups.
- **Integrity**: the manifest holds each file's SHA-256 and is written last; a set without a
  manifest is incomplete and ignored.
- **Credentials** are passed to `mysqldump` through a temporary 0600 option file, never on the
  command line. Backup files are 0600, the directory 0700.
- **Retention**: local sets older than `BACKUP_RETENTION_DAYS` (14) are deleted, but the newest
  `BACKUP_KEEP_MIN` (3) are always kept.
- **Off-site**: with `BACKUP_OFFSITE_DISK=backups-s3`, each set is also uploaded to S3-compatible
  storage (manifest last). The server never deletes off-site copies. Use a bucket lifecycle rule
  for retention (for example 90 days) and object lock or versioning, with credentials that can
  write but not delete, so a compromised server cannot destroy the backups.
- **Monitoring**: each run records a heartbeat. The system status (console and
  `/api/v1/health/details`) is critical when the last backup failed or is older than
  `BACKUP_MAX_AGE_HOURS` (26), and, in production, when backups are not configured.
- Uploads on an S3 media disk (`MEDIA_DISK=s3`) are not archived; enable bucket versioning there.

## Set up

On your own computer (not the server):

```bash
age-keygen -o backup-key.txt          # prints "Public key: age1…"; keep backup-key.txt safe
```

In `.env` on the server:

```dotenv
BACKUP_AGE_RECIPIENTS=age1…first,age1…second
BACKUP_OFFSITE_DISK=backups-s3
BACKUP_S3_BUCKET=utp-backups
BACKUP_S3_REGION=eu-west-1
BACKUP_S3_ACCESS_KEY_ID=…
BACKUP_S3_SECRET_ACCESS_KEY=…
# BACKUP_S3_ENDPOINT=https://<account>.r2.cloudflarestorage.com   (R2, B2, Wasabi, MinIO…)
# BACKUP_S3_PATH_STYLE=true                                          (MinIO and some others)
```

SSH public keys (`ssh-ed25519 AAAA…`) also work as recipients; decrypt with `age -d -i ~/.ssh/id_ed25519`.

Recreate the containers (`docker compose --profile tls up -d`), then run the first backup:

```bash
docker compose exec scheduler php artisan backup:run
docker compose exec scheduler php artisan backup:list
```

## Restore

`backup:restore` never overwrites the live database unless told to, and never writes into the live
upload folders. It checks the checksums first. It also refuses a non-empty target database
without `--replace`, and refuses a wrong key.

```bash
php artisan backup:restore --verify-only                     # checksums of the latest set
php artisan backup:restore utp-20261221-013000 --identity=/path/backup-key.txt --database=utp_restore
php artisan backup:restore latest --identity=/path/backup-key.txt --files-to=/tmp/restored-files
```

After a database restore it compares the number of tables and migrations with the manifest and
fails if they differ.

### Full disaster recovery (new server)

1. Set up the server as in [deployment.md](deployment.md) with the **same `APP_KEY`** and the same
   `.env`, but do not run `platform:install`.
2. Start the stack without Caddy: `docker compose up -d`. The app container creates an empty
   schema; the restore below replaces it (the dump drops and recreates every table).
3. Fetch the latest set (from the off-site bucket) into the `backups` volume:

   ```bash
   docker compose cp utp-20261221-013000.database.sql.gz.age scheduler:/var/www/html/storage/app/backups/
   docker compose cp utp-20261221-013000.files.tar.gz.age scheduler:/var/www/html/storage/app/backups/
   docker compose cp utp-20261221-013000.manifest.json scheduler:/var/www/html/storage/app/backups/
   docker compose cp backup-key.txt scheduler:/tmp/backup-key.txt
   ```

4. Stop the services that write: `docker compose stop app queue web`.
5. Restore:

   ```bash
   docker compose exec scheduler php artisan backup:restore utp-20261221-013000 --identity=/tmp/backup-key.txt --database=utp --replace
   docker compose exec scheduler php artisan backup:restore utp-20261221-013000 --identity=/tmp/backup-key.txt --files-to=/tmp/restored
   docker compose exec -u root scheduler sh -c 'cp -a /tmp/restored/public/. storage/app/public/ && cp -a /tmp/restored/private/. storage/app/private/ && chown -R www-data:www-data storage/app/public storage/app/private'
   docker compose exec -u root scheduler rm -rf /tmp/backup-key.txt /tmp/restored
   ```

6. Start everything (`docker compose --profile tls up -d`). Then run `php artisan cache:clear`
   (domain lookups are cached) and `php artisan system:status`.

### Restore drill

Test a restore at least monthly, and after any change to the backup set-up, without touching
production data. Do it on a staging machine, or on the server into a scratch database:

```bash
docker compose exec mysql sh -c 'mysql -uroot -p"$MYSQL_ROOT_PASSWORD" -e "CREATE DATABASE utp_restore; GRANT ALL ON utp_restore.* TO \"$MYSQL_USER\"@\"%\";"'
docker compose cp backup-key.txt scheduler:/tmp/backup-key.txt
docker compose exec scheduler php artisan backup:restore latest --identity=/tmp/backup-key.txt --database=utp_restore --files-to=/tmp/drill
docker compose exec -u root scheduler rm -rf /tmp/backup-key.txt /tmp/drill
docker compose exec mysql sh -c 'mysql -uroot -p"$MYSQL_ROOT_PASSWORD" -e "DROP DATABASE utp_restore;"'
```

The drill passes when the command prints "Database restored and checked." and lists the restored
folders. Record the date: an untested backup is not a backup.

### Manual decryption (without the application)

```bash
age -d -i backup-key.txt utp-…database.sql.gz.age | gunzip > dump.sql
age -d -i backup-key.txt utp-…files.tar.gz.age | tar -xzf - -C restored/
sha256sum utp-…age            # compare with the manifest
```

## Not yet available

Per-agency export and restore (one agency's data only) is not implemented; see the
[roadmap](roadmap.md). Backups cover the whole platform.
