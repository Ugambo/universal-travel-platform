# API

- Base path: `/api/v1`, same origin as the website (agency domain or central domain).
- Machine-readable spec: [openapi.json](openapi.json) (OpenAPI 3.1, 58 operations; validated with Redocly CLI).
- Format: JSON. Success `{ "data": …, "meta": … }`. Errors `{ "message", "code", "details" }`;
  validation errors are HTTP 422 with `errors: { field: [messages] }`.

## Authentication (Sanctum SPA)

```http
GET  /sanctum/csrf-cookie            → sets XSRF-TOKEN cookie
POST /api/v1/auth/login              X-XSRF-TOKEN: <cookie value>
     { "email": "...", "password": "...", "portal": "staff" | "customer" }
GET  /api/v1/auth/me
```

Requests must come from the same host (Origin/Referer matching Host) to be treated as first-party.

## Tenancy

The agency is determined by the Host. On the central host, staff choose the agency to administer
with `X-Agency-Id: <uuid>`; membership is verified on every request.

## Error codes (selection)

| Code | Status | Meaning |
|---|---|---|
| `tenant_not_found` | 404 | No verified agency for this host |
| `tenant_required` | 404 | Endpoint only exists on an agency website |
| `tenant_unavailable` | 503 | Agency pending verification or suspended (public endpoints) |
| `unauthenticated` | 401 | Not signed in |
| `not_a_member` | 403 | Not an active member of the selected agency |
| `permission_denied` | 403 | Missing permission for this action |
| `privilege_escalation` | 403 | Granting/assigning permissions the actor does not hold |
| `self_modification` / `last_owner` | 403 / 409 | Changing your own membership / removing the last owner |
| `agency_suspended` | 403 | Agency suspended |
| `subscription_inactive` | 403 | No usable subscription |
| `plan_limit_staff` / `plan_limit_service` / `plan_limit_custom_domain` | 403 | Subscription limits |
| `instant_not_supported` / `instant_requires_integration` | 422 | Instant booking unavailable for the service / needs a connected provider |
| `domain_taken` / `domain_reserved` / `domain_unverified` | 409 / 422 / 422 | Domain management |
| `email_taken` / `slug_taken` | 409 | Duplicate account or agency address |
| `registration_closed` | 403 | Agency self-registration disabled |
| `installer_disabled` / `invalid_setup_token` / `already_installed` | 403/403/410 | Web installer |

## Endpoint groups

| Group | Prefix |
|---|---|
| System | `/health`, `/site`, `/plans`, `/setup/status`, `/setup` |
| Registration | `/agencies/register` |
| Auth | `/auth/*` |
| Public forms | `/contact` |
| Customer portal | `/customer/*` |
| Agency admin | `/agency/*` |
| Platform admin | `/admin/*` |
