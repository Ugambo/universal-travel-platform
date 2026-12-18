# Multi-tenancy and data isolation

## Resolving the tenant

`ResolveTenant` runs first on every API request:

1. **Single mode** (`TENANCY_MODE=single`): always the agency named by `TENANCY_STANDALONE_AGENCY`.
2. **Central host** (`PLATFORM_CENTRAL_DOMAINS`): no tenant. Serves the platform site and console.
3. **Agency host**: looked up among **verified** `agency_domains` (platform subdomains are verified on
   creation; custom domains only after the DNS check). Unknown hosts get `404 tenant_not_found`.
4. `X-Tenant-Domain` is honoured **only** when `TENANCY_TRUST_TENANT_HEADER=true`, for local preview.
   It must be false in production.

The tenant is never taken from a request body, query string or unauthenticated header.

## Agency administration from the central host

A staff member who belongs to several agencies can manage them from the central console. The SPA sends
`X-Agency-Id: <agency uuid>`; `AuthorizeAgencyStaff` loads that agency and **requires an active
membership** for the signed-in user. Unknown agencies and non-membership get the same `403
not_a_member` (no enumeration). On an agency's own domain the domain decides, and a header naming a
different agency is refused.

## Enforcement layers

| Layer | Mechanism |
|---|---|
| Query | `AgencyScope` global scope on every tenant model. **Fails closed**: with no tenant context, queries return nothing (`1 = 0`). |
| Write | `BelongsToAgency` fills `agency_id` from context, refuses writes without context (`TenantContextMissing`) or for another agency (`CrossTenantWriteAttempt`), and makes `agency_id` immutable. |
| Routing | Route-model binding runs after tenant middleware, so `/customers/{id}` of another agency is a 404. |
| Database | Composite foreign keys `(agency_id, parent_id)` reject child rows pointing at another agency's parent. |
| Jobs | The tenant id is stored in each queued job's payload and restored around execution. |
| Files | Uploads stored under `agencies/<uuid>/…` with random names. |
| Sessions | Host-only cookies; no shared `SESSION_DOMAIN`. |
| Cache | Domain lookups are cached per host and invalidated on domain changes. |

Cross-tenant reads are explicit and limited to platform code:
`TenantContext::withoutTenancy(fn () => …)` and `TenantContext::runAs($agency, fn () => …)`.

## Tests proving isolation

`backend/tests/Feature/Tenancy/TenantIsolationTest.php` and `TenantResolutionTest.php` cover:

- listing, direct ids, update and delete across agencies (404, unchanged data);
- selecting another agency by header, or using another agency's domain (403);
- search filters; domain operations; settings and audit logs; customer accounts and credentials;
- sensitive passport fields masked without permission;
- fail-closed scope, refused writes, immutable ownership, DB-level composite FK rejection;
- queued jobs running in the dispatching agency's context;
- unknown/unverified hosts, suspended/pending agencies, untrusted `X-Tenant-Domain`.

## Pitfall for contributors

`Job::dispatch()` returns a `PendingDispatch` that dispatches when it is destroyed. Inside
`runAs($agency, fn () => Job::dispatch())` an arrow function returns it, so it is destroyed *after*
the context is restored. Use a block body (`function () { Job::dispatch(); }`) or `dispatch(new Job)`.
