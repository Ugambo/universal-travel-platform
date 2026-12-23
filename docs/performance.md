# Performance

How the platform is kept fast, what was measured, and how to measure again.

## Automated guards (run on every test or build)

- **N+1 queries throw outside production.** `Model::preventLazyLoading()` is on in
  development and tests: loading a relation per row from a list raises an exception instead
  of silently running one query per row. Production never breaks a page over it.
- **Query budget test** (`backend/tests/Feature/Performance/QueryBudgetTest.php`). Every
  GET route without a path parameter (58 lists across public, customer, agency and platform
  areas, taken from the live route table) is called with one record of every kind and then
  with four. The number of SQL queries must not change, and no endpoint may exceed 40
  queries. A new list that runs a query per row fails this test even if nobody wrote a test
  for it. `QUERY_BUDGET_REPORT=1` prints the count per route;
  `QUERY_BUDGET_DUMP=api/v1/agency/payments` prints that route's SQL.
- **Bundle budget** (`npm run build && npm run check:bundle`): JavaScript loaded before the
  first render ≤ 160 kB gzip (currently 145 kB), CSS ≤ 15 kB (9 kB), every lazily loaded
  chunk ≤ 45 kB (largest: the form libraries, 39 kB). Every page is a lazy route chunk.

## Fixes from the Phase 11 review

| Problem | Found by | Fix |
| --- | --- | --- |
| Payments list ran one refunds query per payment | query budget test | in-flight refund totals preloaded with `withSum` |
| Subscription page recounted usage for every plan (47 queries) | query budget test | usage measured once per request (26) |
| Platform settings read up to 7 times per request | query budget test | per-request memo (scoped binding, reset for every request and queued job) |
| Platform overview for 12 months loaded every booking as a model and ran out of memory at ~50k bookings | load test | per-period counts done in SQL (`LocalTimeCounts`, 15-minute UTC slots mapped to the local zone; exact for every real offset) |
| Agency dashboard trend did the same for its range | code review after the above | same fix |
| Lists sorted and counted without a matching index | slow-query log + `EXPLAIN` | indexes in `2026_12_21_000300_add_list_performance_indexes` |
| Zod was in the first page load | bundle budget | schemas import Zod through `lib/zod`, and the booking form left the module the public layout imports |

Indexes added: bookings `(agency_id, deleted_at, created_at)` (default sort and the page
count read from the index alone), `(agency_id, travel_date)`, `(agency_id, total)` and
`(created_at, deleted_at, agency_id, service_key)` (covering, for platform reports);
payments `(agency_id, created_at)` and `(paid_at)`; quotations `(agency_id, sent_at)` and
`(agency_id, responded_at)`; customers `(agency_id, deleted_at, created_at)`;
visa applications `(agency_id, created_at)`; audit logs `(created_at)`. A covering index
for the dashboard's open-booking totals was tried and dropped: MySQL did not use it on
realistic plans.

## Load test results

Environment: one 4-core container running nginx, PHP-FPM 8.3 (OPcache, 8 workers,
`APP_DEBUG=false`), MySQL 8 and the load generator together, so the numbers are
conservative. Data (`php artisan perf:seed`): 10 agencies, the largest with 50,000
bookings, 20,000 customers, 30,000 payments, 20,000 quotations and 50,000 audit entries;
95,000 bookings in total. Each scenario ran 15 s with autocannon.

| Scenario | Concurrent | Throughput | p50 | p99 | Errors |
| --- | ---: | ---: | ---: | ---: | ---: |
| Public site settings | 16 | 235 req/s | 65 ms | 107 ms | 0 |
| Public package list | 32 | 170 req/s | 184 ms | 255 ms | 0 |
| Staff bookings list (50k bookings) | 16 | 104 req/s | 147 ms | 253 ms | 0 |
| Staff booking search (free text) | 16 | 26 req/s | 574 ms | 932 ms | 0 |
| Agency dashboard | 8 | 15 req/s | 515 ms | 918 ms | 0 |

These are with `config:cache` and `route:cache`, as in the production image; without the
caches throughput is 5–15% lower. Measured without the caches, the bookings list went from
29 req/s (p50 538 ms) before the index changes to 93 req/s (p50 161 ms) after.

Single-request times on the same data: public pages 20–30 ms, agency lists 30–80 ms,
dashboard about 190 ms, platform overview 170 ms (30 days) and about 470 ms (12 months,
33 aggregate queries over all agencies).

### Known limits

- **Free-text booking search** matches anywhere in six columns (`LIKE '%…%'`), which
  scans the agency's bookings: about 90 ms at 50,000 bookings. That is fine for occasional
  searches. If an agency grows well beyond that, add a full-text index or a search service.
- **Platform overview** aggregates across all agencies on every view. Around a million
  bookings, move it to pre-computed daily summaries.
- **Database-backed cache and sessions** (the default) add a few queries to every
  request. Redis takes them, and the queue, off MySQL when traffic grows: see
  [deployment.md](deployment.md), "Redis".

## Measuring again

```bash
# 1. A separate database; perf:seed refuses any database not named *_perf, and production.
mysql -e "CREATE DATABASE utp_perf"   # and grant the application user access
DB_DATABASE=utp_perf php artisan migrate --force
DB_DATABASE=utp_perf php artisan perf:seed --bookings=50000 --agencies=10
```

`perf:seed` prints random sign-in passwords for the synthetic owners and platform
administrator. Serve the API with `DB_DATABASE=utp_perf`, `APP_DEBUG=false` and, for load
tests only, `API_RATE_LIMIT_PER_MINUTE` raised above its default of 180, which would
otherwise throttle a load generator running from a single address. Then use any HTTP load
tool (autocannon, k6, wrk) against the list endpoints. Enable MySQL's slow-query log
(`long_query_time=0.05`) and run `EXPLAIN` on what it records. Run `ANALYZE TABLE` after
bulk-loading data, so the optimiser sees current statistics.
