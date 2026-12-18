# Backup and restore

What to back up:

| Item | Why |
|---|---|
| MySQL database | All platform and agency data |
| Media (`storage/app/public`, Docker volume `media`) | Logos, images and other uploads |
| `APP_KEY` | **Required to decrypt passport data and integration secrets.** Store it separately and securely. A restored database is unreadable in those fields without the same key. |
| `.env` | Configuration (contains secrets, so keep it in a secrets manager, not in the backup set in plain text) |

## Database

```bash
# Backup (consistent, without locking InnoDB tables)
docker compose exec -T mysql sh -c 'mysqldump -uroot -p"$MYSQL_ROOT_PASSWORD" --single-transaction --routines --triggers "$MYSQL_DATABASE"' | gzip > utp-$(date +%F).sql.gz

# Restore
gunzip -c utp-2026-01-01.sql.gz | docker compose exec -T mysql sh -c 'mysql -uroot -p"$MYSQL_ROOT_PASSWORD" "$MYSQL_DATABASE"'
```

## Media

```bash
docker run --rm -v utp_media:/data -v "$PWD":/backup alpine tar czf /backup/media-$(date +%F).tgz -C /data .
docker run --rm -v utp_media:/data -v "$PWD":/backup alpine sh -c 'cd /data && tar xzf /backup/media-2026-01-01.tgz'
```

## Recommendations

- Daily database backups with at least 30 days retention; encrypt them at rest (e.g. `age` or `gpg`)
  and copy them off-site.
- Test a restore regularly into a staging environment with the same `APP_KEY`.
- After restoring, run `php artisan config:clear` and `php artisan cache:clear` (domain lookups are cached).

Per-agency export/restore is not implemented yet (see roadmap).
