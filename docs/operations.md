# Operations: monitoring, logs and runbook

How to tell whether the platform is healthy, where to look when it is not, and what to do.
Deployment is in [deployment.md](deployment.md); backups in [backup-restore.md](backup-restore.md).

## System status

One report covers everything that can silently stop working. Every figure is measured when the
report is requested:

| Check | Critical when | Warning when |
|---|---|---|
| Database | unreachable | slower than 500 ms |
| Database migrations | migrations have not run | |
| Cache | values are not kept | |
| Redis (only when used) | a connection the cache, sessions or queue use is unreachable | an `allkeys-*` eviction policy with sessions or jobs on it; memory 90 % full; cache sharing a database with sessions or jobs |
| Media / private document storage | not writable | free space below `MONITOR_MIN_FREE_DISK_PERCENT` (10 %) |
| Queue | oldest waiting job older than `MONITOR_QUEUE_MAX_WAIT_MINUTES` (10): the worker is down or overloaded | `sync` queue in production |
| Failed jobs | | any job failed in the last 24 hours |
| Scheduler | no heartbeat for `MONITOR_SCHEDULER_MAX_SILENCE_MINUTES` (5), or never ran | |
| Scheduled tasks | | a task's last run failed, or a due run was missed |
| Backups | last backup failed or is older than `BACKUP_MAX_AGE_HOURS` (26); not configured (production) | configured but none completed yet; not configured (other environments) |
| Configuration | `APP_KEY` missing; in production: `APP_DEBUG` on, tenant header trusted | in production: e-mail not delivered, insecure session cookie, `APP_URL` not https, `LOG_LEVEL=debug`; `SETUP_TOKEN` still set after installation |

Three ways to read it:

- **Platform console → System status** (permission `platform.system.view`; super administrators and
  support administrators). It refreshes every minute.
- **CLI**: `docker compose exec app php artisan system:status` (`--json` for machines). It exits 1
  when any check is critical, so it can drive cron alerts or health checks.
- **HTTP for external monitors**: `GET /api/v1/health/details` with
  `Authorization: Bearer $MONITORING_TOKEN`. The status is **503 when any check is critical**,
  200 otherwise; the JSON `status` field is `ok`, `warning` or `critical`.

The report holds no secrets, host names or personal data.

## External monitoring

Use any uptime service that can send a request header (Better Stack, UptimeRobot, Pingdom,
Healthchecks.io, Uptime Kuma, Grafana synthetic checks…):

| Monitor | URL | Alert on |
|---|---|---|
| Site up | `https://platform.example.com/api/v1/health` | non-200 (database down, app down, TLS broken) |
| Platform healthy | `https://platform.example.com/api/v1/health/details` with header `Authorization: Bearer <MONITORING_TOKEN>` | non-200 (any critical check: queue stuck, scheduler stopped, backup failed or overdue…); optionally keyword `"status":"warning"` for a second, lower-priority alert |
| Certificate | `https://platform.example.com` | expiry within 14 days (Caddy renews 30 days ahead; an alert means renewal is failing) |

Check every 1–5 minutes and alert after two consecutive failures. The platform sends no alerts
itself and simulates none; alerts come from your monitor.

**Error alerts from logs**: to be told about application errors as they happen, forward container
logs to a log service (below) and alert on `"level_name":"ERROR"` or `"CRITICAL"`. Laravel's
built-in Slack channel also works: set `LOG_CHANNEL=stack`, `LOG_STACK=stderr,slack`,
`LOG_SLACK_WEBHOOK_URL=<incoming webhook>` and `LOG_SLACK_LEVEL=error` (keep `stderr` in the stack
so the container logs stay complete).

## Logs

| Source | Format | Where |
|---|---|---|
| Laravel (API, queue, scheduler) | JSON lines (`message`, `context`, `level_name`, `datetime`, `extra.request_id`) | `docker compose logs app queue scheduler` |
| nginx access log | JSON lines (`time`, `request_id`, `remote_addr`, `host`, `method`, `uri`, `status`, `request_time`, …) | `docker compose logs web` |
| Caddy | JSON lines (certificates, TLS, on-demand decisions) | `docker compose logs caddy` |
| MySQL | text | `docker compose logs mysql` |
| Scheduled task output (latest run of each) | text | `storage/logs/schedule-<task>.log` in the scheduler container |

- **Correlation**: every request gets an id (`X-Request-Id`, set by Caddy or nginx). It is in the
  nginx log line, in every Laravel log line of that request (`extra.request_id`), in jobs that
  request queued, and in the response header. Ask users who report an error for the id, or find it
  by time and path: `docker compose logs app | grep <request id>`.
- **What is not logged**: query strings (nginx logs the path only, so tokens in password-reset and
  invitation links never reach the logs), request bodies, passwords, card data (never received),
  gateway or provider secrets. Keep `LOG_LEVEL=info`: `debug` adds detail you do not need in
  production.
- **Retention**: Docker rotates each container's log at 20 MB, keeping 5 files. For longer
  retention or search, ship logs to a log service with a Docker logging driver or an agent
  (Vector, Fluent Bit, Promtail/Loki, Datadog, Better Stack). Logs contain IP addresses and e-mail
  addresses in some messages: set a retention period that matches your privacy notice (for
  example 30–90 days).
- **Audit trail**: administrative actions (settings, roles, payments, refunds, restores…) are in
  the database audit log (Platform console → Audit log, Agency console → Audit log), not only in
  the container logs.

## Error tracking

Errors are always written to the logs (above). Optionally they can also go to
[Sentry](https://sentry.io) (hosted, with a free tier, or self-hosted), which groups them, shows
how often each happens and can e-mail you about new ones.

**What is reported**

- **Server errors**: every exception Laravel reports (the ones that produce a 500, failed queued
  jobs, failed scheduled commands). Expected outcomes (validation errors, 401/403/404, rate
  limits) are not reported.
- **Website errors**: when a page crashes in a visitor's browser (a JavaScript error, a failed
  promise or a page that cannot render), the website sends a short report to its own server at
  `POST /api/v1/client-errors` (at most 5 per page view; 10 per minute per visitor). The server
  scrubs it and logs it as a `Browser error: …` warning line with `browser_error: true`. Search
  for it with `docker compose logs app | grep "Browser error"` (cPanel: in
  `storage/logs/laravel.log`). No third-party script runs on the website. Visitors see a
  "Something went wrong on this page" screen with a Reload button instead of a blank page. After
  a deployment, old tabs that ask for script files that no longer exist reload once by
  themselves; those are not reported.

**What is never sent**: request bodies (form values, passwords), cookies, query strings (tokens
in reset and invitation links), all request headers except `Accept`, `Content-Type`,
`Content-Length`, `User-Agent`, `Host` and `X-Request-Id`, function arguments in stack traces,
IP addresses, users' names and e-mail addresses (only the numeric user id), SQL text (it holds the
values), e-mail addresses and long numbers (card-like or phone numbers) anywhere in a message,
and values whose key looks like a password, token, key, card or passport. This is done on the
server (`ErrorScrubber`) before anything leaves it, and it cannot be switched off by
configuration. Each event carries the `request_id` (to find the full log lines) and the agency's
public uuid.

**Turning it on**

1. Create a project in Sentry (platform: *Laravel*) and copy its DSN.
2. In `.env`: `SENTRY_LARAVEL_DSN=<the DSN>`. Optional: `SENTRY_ENVIRONMENT=production`
   (default: `APP_ENV`). The release is `APP_VERSION`, so you can see which deployment an error
   started in; the website sends the same id when it was built with it (Docker passes
   `APP_VERSION` to the build; the shared-hosting package uses the commit id).
3. Apply it: `docker compose up -d app queue scheduler` (cPanel: `php artisan config:cache`).
4. Check it: `php artisan sentry:test` sends a test event; it should appear in Sentry within a
   minute. On a restricted network, allow outgoing HTTPS to the DSN's host.

Leave `SENTRY_TRACES_SAMPLE_RATE` empty unless you want performance tracing (it sends far more
data, and counts against Sentry's quota). Without a DSN nothing is sent anywhere.

## Queue worker

`queue` runs `php artisan queue:work --tries=3 --backoff=10 --timeout=120 --max-time=3600 --memory=256`.
It sends e-mails (invitations, password resets, booking, support and subscription notices).

- It restarts itself hourly or above 256 MB, and Docker starts it again, so a deployment or a slow
  memory leak never leaves stale workers.
- Failed jobs (after 3 attempts) are stored: `php artisan queue:failed`, retry with `php artisan
  queue:retry all` once the cause (usually SMTP) is fixed. Failed jobs older than 30 days are
  pruned daily.
- More throughput: `docker compose up -d --scale queue=3`.
- A job that runs longer than `retry_after` (150 s by default, `DB_QUEUE_RETRY_AFTER` or
  `REDIS_QUEUE_RETRY_AFTER`) is handed to another worker. Keep it above the worker's `--timeout`
  (120 s), or a slow job can run twice.
- On Redis (see deployment.md, "Redis") jobs wait in Redis instead of the `jobs` table. Failed jobs
  are still stored in MySQL.

## Scheduler

`scheduler` runs `php artisan schedule:work`. Tasks are defined in
`app/Modules/Operations/Support/ScheduledTasks.php`; times are UTC.

| Task | When | Purpose |
|---|---|---|
| heartbeat | every minute | proves the scheduler is running |
| `payments:reconcile` | every 15 minutes | re-verifies open payments and refunds with the gateways (missed webhooks) |
| `subscriptions:process` | hourly at :07 | plan changes, renewals, grace and expiry, reminders |
| `quotations:expire` | daily 00:20 | expires quotations past their validity |
| `support:close-resolved` | daily 02:40 | closes support requests resolved 14+ days ago |
| `queue:prune-failed --hours=720` | daily 03:50 | deletes failed jobs older than 30 days |
| `media:prune` | daily 04:10 | deletes uploaded images that nothing uses any more (replaced logos, removed gallery pictures, uploads into a form that was never saved), so storage use matches what agencies show. Only images older than a day; every text and JSON column is searched for the image's unique file name, and old audit entries do not count as use. `php artisan media:prune --dry-run` lists what would go. |
| `backup:run` | daily `BACKUP_TIME` (01:30) | encrypted backup (only when `BACKUP_AGE_RECIPIENTS` is set) |

`php artisan schedule:list` shows the next run of each. Each run records its start, success or
failure (with the exit code and the end of its output); the system status shows them.

## Runbook

| Symptom | Look at | Usual fix |
|---|---|---|
| Health 503 / site down | `docker compose ps`, `docker compose logs app web mysql` | Restart the failed service: `docker compose up -d`. Database volume full? Check `df -h`. |
| "Queue … the queue worker is not running" | `docker compose ps queue`, `docker compose logs queue` | `docker compose up -d queue`; if jobs fail, fix SMTP credentials and `queue:retry all`. |
| "Scheduler … has stopped" | `docker compose logs scheduler` | `docker compose up -d scheduler`. Payments are still verified by webhooks meanwhile; `payments:reconcile` catches up on the next run. |
| Scheduled task failed | System status → Scheduled tasks (last error), `storage/logs/schedule-<task>.log` | Fix the cause; run the command by hand to confirm (`docker compose exec scheduler php artisan <task>`). |
| "The last backup failed" | System status message, `docker compose logs scheduler` | Common causes: recipient key mistyped; disk full; off-site credentials or bucket wrong (the local set is still written). Run `backup:run` by hand to confirm. |
| "Backups … overdue" | System status → Scheduler | The scheduler is stopped, or backups keep failing (above). |
| An agency's custom domain shows a TLS error | `docker compose logs caddy | grep <domain>` | The domain must be verified first (Agency console → Domains → Check DNS) and must point at the server. `curl https://platform.example.com/api/v1/tls/ask?domain=<domain>` must return 200. |
| Someone lost their phone and recovery codes (two-step sign-in) | Confirm who they are first (in person or by a phone call to a known number), never by e-mail alone | Agency staff: an agency manager uses **Staff → Reset two-step**. Another administrator: **Administrators → Reset two-step**. Nobody left who can (for example the only owner): `docker compose exec app php artisan users:reset-two-factor <email>` (cPanel: `php artisan users:reset-two-factor <email>` in the app folder). It is recorded in the audit log; ask them to set it up again straight away. |
| Users report an error | Ask for the time and the page. Sentry (if set up) or `grep "Browser error"` for website crashes; the `X-Request-Id` (browser dev tools → Network → response headers) for a failed request | `docker compose logs app | grep <id>` |
| Disk filling up | System status storage checks, `docker system df` | Old images: `docker image prune`; local backups: lower `BACKUP_RETENTION_DAYS` (off-site copies keep history). |
| Suspected compromise | | Rotate `DB_PASSWORD`, `MONITORING_TOKEN`, SMTP and S3 credentials. Ask agencies to rotate gateway keys. `APP_KEY` rotation needs re-encryption of stored secrets (not automated). Review the audit logs. |
