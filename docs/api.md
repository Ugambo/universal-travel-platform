# API

- Base path: `/api/v1`, same origin as the website (agency domain or central domain).
- Machine-readable spec: [openapi.json](openapi.json) (OpenAPI 3.1, 239 operations, with the request
  body, parameters and success response of each; validated with Redocly CLI). See "Keeping the spec
  current" below.
- Format: JSON. Success `{ "data": …, "meta": … }`. Errors `{ "message", "code", "details" }`;
  validation errors are HTTP 422 with `errors: { field: [messages] }`.

## Keeping the spec current

`docs/openapi.json` is rebuilt by `php artisan api:docs` (in `backend`, with development
dependencies installed). Each operation has two sources:

| Written by hand, kept from the file | Generated from the code ([Scramble](https://scramble.dedoc.co)) |
|---|---|
| `summary`, `description`, `tags`, `operationId`, `security` | request body, from the validation rules (form request or `$request->validate`) |
| descriptions of parameters and body fields | path and query parameters |
| error responses (`401`, `403`, `404`, `409`, `422`, `429`, …) | success responses, from the API resource or controller return value |
| `info`, tags, shared parameters and responses, `Error`, `ValidationError` | the request and resource schemas under `components.schemas` |

A field description can also be written in the code, as a `/** … */` comment above the field in a
resource's `toArray()` or above the rule in a form request; see the passport fields for an example.

After changing an endpoint, run `php artisan api:docs` and commit `docs/openapi.json`. The backend
tests fail while the file is out of date (`ApiDocumentationTest`). A new endpoint gets the summary
"Not yet described." and the command names it: write its summary and description in the file (a
later run keeps them), and say whether it needs sign-in with `security` (`[]` for public). If it needs
sign-in, this is filled in for you. To check the file with Redocly:

```bash
REDOCLY_TELEMETRY=off npx @redocly/cli lint docs/openapi.json
```

Scramble only runs on development machines and in CI. It is not installed on servers
(`composer install --no-dev`), and its own `/docs/api` pages are turned off.

## Authentication (Sanctum SPA)

```http
GET  /sanctum/csrf-cookie            → sets XSRF-TOKEN cookie
POST /api/v1/auth/login              X-XSRF-TOKEN: <cookie value>
     { "email": "...", "password": "...", "portal": "staff" | "customer" }
GET  /api/v1/auth/me
```

Requests must come from the same host (Origin/Referer matching Host) to be treated as first-party.

**Two-step sign-in.** When a staff or administrator account has it on, `POST /auth/login` answers
`200 {"data": {"two_factor_required": true}}` and the session is *not* signed in yet. Send the code
next, in the same session (10 minutes, 5 tries):

```http
POST /api/v1/auth/two-factor-challenge   { "code": "123456" }  or  { "recovery_code": "abcde-12345" }
     → 200 { "data": <session> }   422 wrong code   409 two_factor_expired (sign in again)
```

Own settings (signed in, staff and administrators only): `GET /auth/two-factor` (status),
`POST /auth/two-factor {current_password}` (start: returns `secret`, `otpauth_url`, `qr_svg`),
`POST /auth/two-factor/confirm {code}` (turns it on, returns the 8 recovery codes once),
`POST /auth/two-factor/recovery-codes {current_password}`, `DELETE /auth/two-factor {current_password}`.
Requirements and resets: `PUT /agency/security {require_two_factor}` (`settings.manage`),
`DELETE /agency/staff/{membership}/two-factor` (`staff.manage`, only for staff of no other agency),
`DELETE /admin/users/{user}/two-factor` (`platform.users.manage`), and the platform setting
`general.require_admin_two_factor`. While a requirement is not met, agency or platform routes answer
`403 two_factor_setup_required`; `/auth/me` carries `two_factor.enabled`,
`two_factor.required_by_platform` and `memberships[].agency.require_two_factor`.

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
| `plan_limit_feature` / `plan_limit_storage` | 403 | The plan does not include the feature (`details.feature`) / the plan's storage is used up |
| `plan_change_blocked` | 422 | The agency uses more than the target plan allows; `details.conflicts` lists each item |
| `plan_unavailable` / `plan_unchanged` | 422 / 409 | Plan not offered to agencies / same plan and billing cycle as now |
| `change_pending` / `change_not_pending` | 409 | A plan change is already open / approving or declining a request that was already handled |
| `renewal_not_applicable` | 409 | Renewal requests are not used (automatic renewal, trial, no end date or a change is open) |
| `cancel_not_allowed` / `already_cancelled` / `not_cancelled` | 403 / 409 / 409 | Cancelling when the rules forbid it / twice / resuming without a scheduled cancellation |
| `instant_not_supported` / `instant_requires_integration` | 422 | Instant booking unavailable for the service / needs a connected provider |
| `domain_taken` / `domain_reserved` / `domain_unverified` | 409 / 422 / 422 | Domain management |
| `flight_search_unavailable` | 409 | No flight provider connected (or only a sandbox one, on the public site): send an enquiry instead |
| `offer_unavailable` | 422 | The chosen fare no longer exists at the provider |
| `provider_unreachable` / `provider_auth_failed` / `provider_error` | 502 | The external provider could not be reached, refused the agency's credentials, or returned an error |
| `integration_not_configured` / `credential_mode_mismatch` / `unknown_credential_field` | 422 | Integration settings: required credential missing, test credential in production (or the reverse), unknown field |
| `integration_conflict` | 409 | Another provider is already enabled for the category |
| `agency_not_verified` | 403 | Production integrations and live payments need a platform-verified agency |
| `email_taken` / `slug_taken` | 409 | Duplicate account or agency address |
| `registration_closed` | 403 | Agency self-registration disabled |
| `installer_disabled` / `invalid_setup_token` / `already_installed` | 403/403/410 | Web installer |
| `invalid_verification_token` | 422 | E-mail confirmation link is invalid or expired |
| `email_verification_required` | 403 | Customer must confirm their e-mail before their bookings/records are shown |
| `service_not_enabled` | 422 | Publishing a package for a service the agency has not enabled |
| `package_unavailable` / `service_unavailable` / `service_required` | 404 / 422 / 422 | Booking request for an unpublished package or disabled service |
| `contact_email_required` | 422 | Staff booking for a customer without an e-mail and none given |
| `plan_limit_bookings` | 403 | Monthly booking limit of the plan reached |
| `invalid_status_transition` | 409 | Status change not allowed from the current status (payment states are system-only) |
| `booking_locked` | 409 | Trip details can no longer be edited in this status |
| `booking_not_deletable` | 409 | Only draft or cancelled bookings can be deleted |
| `too_many_travellers` | 422 | More travellers than the booking's party size |
| `booking_not_quotable` | 409 | Quotations can only be created while the booking is open |
| `quotation_not_draft` / `quotation_empty` / `invalid_total` | 409 / 422 / 422 | Editing a sent quotation / sending without items / negative total |
| `quotation_not_open` / `quotation_expired` | 409 / 422 | Answering a quotation that is not awaiting an answer / is past its validity date |
| `deposit_not_received` | 409 | Confirming (or moving to supplier confirmation) before the requested deposit or full payment has been received |
| `booking_has_payments` | 409 | Deleting a booking that has payment records |
| `booking_not_payable` | 409 | Paying or requesting payment when nothing is due or the status does not accept payments |
| `payment_in_progress` | 409 | An earlier online payment for the booking is still processing at the gateway |
| `payment_option_unavailable` | 422 | Deposit/full/balance option not available for the booking's current balance |
| `gateway_unavailable` | 422 | The gateway is not enabled, not configured or does not accept the booking's currency |
| `gateway_not_configured` | 422 | No secret key stored (enabling, or verifying a payment after the keys were removed) |
| `gateway_unreachable` / `gateway_auth_failed` / `gateway_error` | 502 | The gateway could not be reached / rejected the agency's key / returned an error. Nothing is marked paid. |
| `secret_mode_mismatch` | 422 | Secret key does not match the selected test/live mode |
| `agency_not_verified` | 403 | Live mode is available only for agencies the platform has verified |
| `currency_not_supported` | 422 | Currency not supported by the chosen gateway |
| `gateway_in_use` | 409 | Removing gateway keys while a payment through it is still open |
| `amount_exceeds_outstanding` | 422 | Manual payment larger than the outstanding balance |
| `invalid_deposit` | 422 | Deposit not less than the booking total |
| `payment_not_voidable` | 409 | Only manual payments that were not refunded can be voided |
| `payment_not_refundable` / `refund_exceeds_payment` | 409 / 422 | Refund from a payment that did not succeed / more than its refundable amount |
| `nothing_to_refund` / `refund_request_open` / `refund_exceeds_paid` | 409 / 409 / 422 | Customer refund requests |
| `refund_not_open` | 409 | Approving or declining a refund request that was already handled |
| `invalid_signature` | 401 | Webhook signature check failed (the event is logged and ignored) |
| `webhook_processing_failed` | 503 | Webhook accepted but could not be processed; the gateway retries it |
| `invalid_transition` | 422 | Visa application status change not allowed from its current status |
| `note_required` | 422 | Visa status change to Documents required / Rejected / Cancelled, or a rejected document, without a note for the applicant |
| `visa_application_closed` | 422 | Adding, removing or editing while the visa application is no longer open |
| `document_limit` / `document_locked` | 422 / 403 | 30 documents per application / removing a reviewed or agency document |
| `visa_service_archived` | 422 | Applying with an archived visa service |
| `email_verification_required` | 403 | Customer portal data (bookings, visa applications) before the e-mail address is confirmed |
| `invoice_not_available` / `receipt_not_available` | 409 | Invoice before a quotation is accepted / receipt for a payment that has not succeeded |
| `gateway_not_offered` | 403 | Enabling a payment gateway the platform does not offer at the moment |
| `last_super_admin` | 409 | Demoting or suspending the last active platform super administrator |
| `invitation_accepted` / `user_inactive` | 409 | Resending an invitation to an administrator who already set a password / who is suspended |
| `already_published` / `not_published` | 409 | Publishing, editing or deleting a published notice / ending a draft |
| `ticket_closed` | 409 | Replying to or changing a closed support request |
| `invalid_assignee` | 422 | Assigning a support request to someone who is not an active platform user handling support |
| `domain_protected` | 422 | Removing an agency's platform subdomain |

## Infrastructure endpoints

`POST /api/v1/client-errors` (public, 10/min per IP; used by the website itself):
`{ "kind": "error" | "unhandledrejection" | "render", "message": "...", "url"?, "stack"?, "component_stack"?, "release"? }`
→ `202 {"data": {"received": true}}`. The report is scrubbed, logged and, if configured, forwarded
to Sentry (see operations.md → Error tracking).

These answer for any `Host` (no tenant resolution), so load balancers, container health checks and
the TLS terminator can call them on internal addresses:

- `GET /health`: readiness (database). 200 or 503.
- `GET /health/details`: full system status for monitoring, bearer `MONITORING_TOKEN` (see above).
- `GET /tls/ask?domain=`: 200 if the deployment serves the host (central domain or verified agency
  domain), else 404. Used by Caddy's on-demand TLS; see [deployment.md](deployment.md).
- `GET /up` (outside `/api`): Laravel's liveness check, no database.

Every API response has an `X-Request-Id` header (the proxy's id, or a new UUID). The same id is in
the nginx access log and every Laravel log line for the request.

## Link previews and search

- `GET /public/page-meta/{path}`: the page's `<head>` tags as HTML. nginx inserts it into
  `index.html` with SSI; the nginx location is internal-only.
- `GET /robots.txt` and `GET /sitemap.xml` (site root, outside `/api`): per agency. See [seo.md](seo.md).

## Endpoint groups

| Group | Prefix |
|---|---|
| System | `/health`, `/health/details`, `/tls/ask`, `/site`, `/plans`, `/setup/status`, `/setup` |
| Registration | `/agencies/register` |
| Auth | `/auth/*` |
| Public forms | `/contact`, `/bookings` |
| Public catalogue | `/destinations`, `/package-categories`, `/packages` |
| Flights | `/airports`, `/flights/availability`, `/flights/search` (public); `/agency/airports`, `/agency/flights/*` (staff) |
| Hotels | `/hotels`, `/hotels/{slug}` (public); `/agency/hotels`, `/agency/hotel-options` (staff) |
| Integrations | `/agency/integrations`, `/agency/integrations/{provider}` (+ `/check`) |
| Customer portal | `/customer/*` (payments: `/customer/bookings/{ref}/payment-options`, `…/payments`, `…/payments/{pay}/verify`, `…/refund-requests`; PDFs: `…/quotations/{id}/pdf`, `…/invoice`, `…/payments/{pay}/receipt`) |
| Agency admin | `/agency/*` (payments: `/agency/payment-gateways`, `/agency/payments`, `/agency/refunds`, `/agency/bookings/{ref}/payments`, `/agency/bookings/{ref}/payment-request`; PDFs: `/agency/quotations/{id}/pdf`, `/agency/bookings/{ref}/invoice`, `/agency/payments/{pay}/receipt`) |
| Payment webhooks | `POST /webhooks/payments/{gateway}/{agency uuid}` (no session; signature-verified) |
| Subscriptions | `/agency/subscription` (+ `/change`, `/renewal`, `/cancel`, `/resume`); `/admin/subscription-changes`, `/admin/subscription-rules`, `/admin/agencies/{uuid}/subscription` (+ `/renew`, `/cancel`) |
| Notices and support (agency) | `GET /agency/announcements`; `/agency/support-requests` (+ `/{reference}`, `/{reference}/messages`, `/{reference}/close`) |
| Platform console | `/admin/settings` (+ `/branding`), `/admin/payment-gateways`, `/admin/domains` (+ `/{id}/check`), `/admin/users` (+ `/{id}/invitation`), `/admin/announcements` (+ `/publish`, `/end`), `/admin/support-requests` (+ `/messages`) |
| Platform admin | `/admin/*` |

## Customer records and sign-in e-mail

- `PUT /agency/customers/{id}` (`customers.manage`): when the customer has an online account
  (`has_portal_account`), a changed `email` also becomes their sign-in address. The new address must
  be confirmed from the link e-mailed to it (until then `/customer/*` bookings and visa data return
  `email_verification_required`), outstanding password-reset links are invalidated, the old address
  gets a notice, and the change is audited as `customer.sign_in_email_changed`.
- 422 on `email` when it is removed from such a customer, or another customer login of the agency
  already uses it (deleted accounts included). Staff and other agencies' logins do not conflict.
- Customers cannot change their own sign-in e-mail from the portal.

## Languages (English, Hausa)

An agency chooses the languages its website offers in `settings.localization.supported_languages`
(`en`, `ha`; English is always offered). A customer's language (`locale` on their record) is taken
from `locale` on `POST /auth/register` and on a guest `POST /bookings` that creates a new customer
record (never changing an existing one), and from `PUT /customer/profile { "locale": "ha" }`; values
the agency does not offer are ignored or rejected. Customer e-mails (bookings, quotations, payments,
refunds, visa applications, confirming an address, resetting a password) and their SMS copies are
written in that language, falling back to English when the agency stops offering it. Messages to
the agency stay in English. Hausa text: `backend/lang/ha.json` (to be reviewed by a native speaker).

## SMS and WhatsApp updates

Optional. An agency connects its own Termii account under Integrations (category `messaging`:
credentials `api_key` (secret), `sender_id`, `channel` `sms`|`whatsapp`, `base_url` (an
`https://…termii.com` address)). Customers who turn on `text_updates` in their profile
(`PUT /api/v1/customer/profile { "text_updates": true }`, audit-logged) then get a short copy of each
booking, payment and visa e-mail: "Agency: subject. link", at most 306 characters, to the booking's
(or application's) phone number, or else their profile phone, normalised to international form
(a leading 0 is read as local to the agency's country).

- **Sandbox mode never sends.** Messages are written to the log with status `sandbox`. Termii has no
  sandbox API, so the platform does not call it in this mode (the connection check reads the balance
  and sends nothing).
- In production, messages are queued and sent once by the worker (claimed, never retried, so nobody is
  texted twice); failures are recorded and never affect the change or e-mail that caused them.
- `GET /api/v1/agency/text-messages` (`integrations.manage`): the latest 100, numbers partly hidden.

## Visa fee payment

Visa fees are paid through a booking linked to the application (`fee_booking` on the application), so
they use the same gateway checkout, server-side verification, webhooks, receipts, refunds and exports
as any booking. Nothing is marked paid except by a verified gateway payment or money staff record.

- `POST /api/v1/agency/visa-applications/{reference}/fee-request` (`visa.manage` and
  `quotations.manage`): `{ "service_fee": "150", "government_fee"?: "127", "valid_until"?: "2027-01-10",
  "notes"?: "..." }`. Creates a `visa_assistance` booking for the application's customer, in the visa
  service's currency, with a quotation (one line per non-zero fee) and sends it: the customer is
  e-mailed, accepts it on their booking page and pays there. `409 visa_fees_already_requested` while a
  fee booking that is not cancelled exists; `409 visa_application_closed` once the application is
  completed, rejected or cancelled. Audit-logged as `visa.fees_requested`.
- Application responses (staff and customer) include `fee_booking`: `reference`, `status`,
  `status_label`, `payment_status`, `currency`, `total`, `amount_paid`, `outstanding`, or `null`.

## Saved travellers

People a customer often books for, kept on their profile (at most 20). Passport numbers are encrypted
at rest and returned masked (`•••••543`, plus `has_passport`); the full number never goes back to the
customer's browser.

- `GET|POST /api/v1/customer/travellers`, `PUT|DELETE /api/v1/customer/travellers/{id}` (the signed-in
  customer's own only; another customer's id is a 404). On `PUT`, an empty `passport_number` keeps the
  stored one; `clear_passport: true` removes the number and expiry. `409 too_many_saved_travellers`.
- Booking travellers (`PUT .../bookings/{reference}/travellers`) accept `saved_traveller_id` per row:
  fields the row leaves out or empty, passport number included, are copied on the server from that
  saved traveller (only the booking customer's own). `save_to_profile: true` (customer endpoint) saves
  the booking's travellers to the profile, updating one with the same name and date of birth.
- `GET /api/v1/agency/customers/{customer}/travellers` (`customers.view` or `bookings.update`): read
  only; passports in full only with `customers.view_sensitive`.

## Booking confirmation and supplier references

- `PUT /api/v1/agency/bookings/{reference}/supplier-references` (`bookings.update`):
  `{ "references": [{ "label": "Emirates EK 784", "reference": "XK7Q2B", "note"?: "..." }] }`, at most 10;
  an empty list clears them. Audit-logged. Customers see them (`supplier_references`) only once the
  booking is confirmed or completed (`has_confirmation`).
- `GET /api/v1/agency/bookings/{reference}/confirmation` (`bookings.view`) and
  `GET /api/v1/customer/bookings/{reference}/confirmation` (the booking's customer): PDF with the trip,
  traveller names (never passport numbers or dates of birth), the package itinerary, the supplier
  references and the payment summary. `409 confirmation_not_available` until the booking is
  confirmed. Without supplier references the document says that none have been added.

## Finance exports

`GET /api/v1/agency/exports/{bookings|payments|refunds}?from=YYYY-MM-DD&to=YYYY-MM-DD` → `text/csv`
(UTF-8 with a byte-order mark so Excel shows names correctly). Needs `reports.view` plus
`bookings.view` (bookings) or `payments.view` (payments, refunds); 10 per minute per user; at most
one year per file. Dates are the agency's time zone. A booking is in the period if it was created
in it; a payment if it was paid in it (or, never paid, created in it); a refund if it was completed
in it (or, not completed, requested in it). Payments carry a `Mode` column (`test` or `live`) for
gateway payments. Text cells starting with `= + - @` are prefixed with `'` so spreadsheets do not
run them as formulas. Passport details are never exported. Each export is audit-logged
(`report.exported` with type, period and row count).

## Payments

- Amounts are always computed by the server from the booking. A payment becomes `succeeded` only
  when the server has asked the gateway's API (`verify`), or when staff record money received
  outside the platform (shown as *recorded by the agency*). The redirect back from a gateway and the
  webhook body are never trusted on their own: both only trigger a server-side verification.
- A gateway payment that verifies with a different amount, currency or an already-used transaction
  id is stored as `needs_review` and never counted as paid.
- Webhooks: `POST /api/v1/webhooks/payments/{paystack|flutterwave|stripe}/{agency uuid}`, signed
  with that agency's own secret (Paystack HMAC-SHA512 of the body with the secret key; Flutterwave
  `verif-hash` = the agency's secret hash; Stripe `Stripe-Signature` with the webhook signing secret
  and a 5-minute tolerance). Each event is processed once (`payment_events` unique key); a failed
  event answers 503 so the gateway retries.
- `php artisan payments:reconcile` (scheduled every 15 minutes) re-checks open payments and
  processing refunds with the gateway and abandons unpaid checkouts after 48 hours.
- PDF endpoints return `application/pdf` as an attachment with `Cache-Control: private, no-store`.

## Flights and integrations

- A flight request is a booking request with `service_key: "flights"` and a `details` object:
  `trip_type` (`one_way`, `round_trip`, `multi_city`), `cabin_class`, `segments` (1 leg, or 2–6 for
  multi-city: `origin`, `destination` as IATA codes, `date`), `return_date` (round trip only),
  `flexible_dates`, `preferred_airline`, and optionally `offer_id`. Passenger counts are the
  booking's `adults`, `children`, `infants` (at most 9 in total, no more infants than adults).
  Validation errors are keyed `details.*`. The server stores the normalised itinerary in
  `service_details` and derives `travel_date`, `return_date` and `destination_text` from it.
- Without a connected provider, `GET /flights/availability` returns `mode: "enquiry"` and
  `POST /flights/search` returns 409. A sandbox connection is only used for staff search
  (`/agency/flights/search`, results flagged `sandbox: true`).
- With `offer_id`, the server fetches the offer again from the provider and stores that snapshot
  (`service_details.offer`); prices sent by the browser are ignored. The booking remains an enquiry:
  nothing is held, ticketed or charged, and the agency quotes the final price.
- Integration credentials are write-only: responses show `configured`, a 4-character `saved_hint`
  for secret fields and the last connection check, never the values.
- A hotel request is a booking request with `service_key: "hotels"` and `details`: `check_in`,
  `check_out` (at most 60 nights), `rooms` (1–9, each with at least one adult), and either
  `hotel_slug` (a published hotel of the agency) with an optional `room_id`, or `destination` with
  optional `star_rating` and `board_basis` preferences. A chosen room must be active, not sold out
  and able to sleep the party (infants are not counted). The stored details include the hotel and
  room names and, when the room has a listed rate, an `indicative` total (rate × nights × rooms)
  computed by the server; the booking total stays 0 until the agency sends a quotation.

## Visa assistance

- Public: `GET /visa` (published services; filters `country`, `category`, `search`; `meta` holds the
  categories, the destination countries and the disclaimer) and `GET /visa/{slug}`. Both return 404
  when the agency does not offer visa assistance.
- Customer (signed in, verified e-mail): `GET|POST /customer/visa-applications`,
  `GET /customer/visa-applications/{reference}`, `POST …/documents` (multipart `file`, optional
  `requirement`), `DELETE|GET …/documents/{id}`, `POST …/resubmit` (Documents required → Under review),
  `POST …/withdraw` (until the application is lodged). Applying takes `visa_service` (a published
  service's slug) and the applicant. Required: `first_name`, `last_name`, `gender` (`female` | `male` |
  `unspecified`, as on the passport), `email`, `phone`, `home_address`, `date_of_birth`, `place_of_birth`,
  `nationality` and `passport_issuing_country` (ISO alpha-2), `occupation`, `passport_number`,
  `passport_issue_date`, `passport_expiry` (future, after the issue date), `travel_date`, `purpose`,
  `funding_source` (`self` | `sponsor` | `employer` | `other`), `previous_refusal` (boolean). Conditional:
  `sponsor_details` when sponsored, `refusal_details` when previously refused. Optional: `marital_status`,
  `employer`, `return_date`, `accommodation`, `emergency_contact_name`, `emergency_contact_phone`.
  If the service sets `passport_validity_months`, the passport must stay valid that many months after
  the return (else travel) date; the 422 names the date needed. `home_address` and `refusal_details`
  are encrypted at rest.
- Each application carries a `checklist` (one entry per requirement of the service as applied for:
  `label`, `required`, `kind`, `status` `missing` | `pending_review` | `accepted` | `rejected`) and, for
  the customer and staff with `customers.view_sensitive`, `profile_documents` (whether the customer's
  profile holds a passport photo / data page). `POST …/documents/from-profile` (`type`:
  `passport_photo` | `passport_data_page`) copies that profile file into the application for the
  requirement of that kind; staff also need `customers.view_sensitive`.
- Visa service requirements carry a `kind` (`passport_data_page` | `passport_photo` | `other`);
  requirements saved without one are given the kind their wording suggests. `visa-options` returns
  `requirement_kinds` and `common_requirements` (an editable starting list, not any country's rules).
- Staff: `visa-options`, `visa-services` CRUD (`services.manage`; read also with `visa.manage`), and
  with `visa.manage`: `GET|POST /agency/visa-applications` (staff create for an existing customer,
  draft services allowed), `GET|PUT /agency/visa-applications/{reference}` (applicant details while
  open, `assigned_to`, `internal_notes`), `POST …/status` (`status`, `note`),
  `POST …/documents`, `PUT …/documents/{id}` (`status`: `accepted` | `rejected` | `pending_review`,
  `note`), `GET …/documents/{id}` (also needs `customers.view_sensitive`). List filters: `status`,
  `open=1`, `assigned_to` (id, `me`, `none`), `destination_country`, `visa_category`, `customer_id`.
- Workflow: submitted → under_review | documents_required | cancelled; under_review →
  documents_required | processing | rejected | cancelled; documents_required → under_review |
  cancelled; processing → documents_required | approved | rejected | cancelled; approved and
  rejected → completed. `approved` / `rejected` record the authority's decision. Every change is kept
  in `history` and e-mailed to the applicant; notes on status changes are visible to the applicant,
  internal notes and staff names are not.
- Each application keeps a `service` snapshot (name, fees, requirements) from the time it was made.

## Travel insurance

- Public: `GET /insurance-plans` returns the agency's published plans (featured first) with `meta`:
  plan types, regions, `max_travellers` (9), the disclaimer and `mode: "plans"` (no insurer API is
  connected). 404 when the agency does not offer travel insurance. Staff-only fields (`status`,
  `sort_order`, timestamps) are not included.
- A quote request is a booking request with `service_key: "travel_insurance"` and `details`:
  `destination`, optional `region` and `plan_slug` (a published plan of the agency; omit it to ask
  for a recommendation), `start_date` (today or later, within a year), `end_date` (at most 366 days of
  cover, counted inclusively), `traveller_ages` (one per adult, child and infant) and
  `pre_existing_conditions`. With a plan, the trip length (except annual plans) and each age are
  checked against the plan. When the plan has a price, the server stores an `indicative` total
  (price × travellers × days, × travellers, or per policy); the booking total stays 0 until the agency
  sends a quotation with the insurer's premium.
- Staff: `GET /agency/insurance-options`, `GET /agency/insurance-plans` (filters `status`,
  `plan_type`), `GET /agency/insurance-plans/{id}` (`services.manage` or `bookings.view`);
  `POST`, `PUT`, `DELETE` with `services.manage`. Publishing a plan needs the travel_insurance
  service enabled (`service_not_enabled`); slugs are unique per agency (`slug_taken`);
  `max_age` must not be below `min_age`; `policy_wording_url` must be an `https://` link or an
  uploaded `/storage/` file. Changes are audit-logged.

## Subscriptions

- The platform takes no subscription payments. Every period records the plan's price for its billing
  cycle (`price`, `currency` on the subscription); the operator collects it offline.
- Agency (`subscription.manage`, agency owners only): `GET /agency/subscription` returns
  `subscription`, `usage` (staff, bookings this month, storage MB, custom domains, features in use),
  `options` (each selectable plan with, per cycle, the `kind` upgrade/downgrade/change, the `mode`
  request/immediate/period_end and the `price`, plus `conflicts`), `open_change`, `rules`,
  `features` and `history`. Every action answers `{message, data}` with the same state.
- `POST /agency/subscription/change` `{plan_key, billing_cycle: monthly|annual, note?}`. Upgrades
  (by price, or from a trial) follow `upgrade_mode`, downgrades `downgrade_mode`; a plan change with
  the same price counts as an upgrade. `period_end` applies immediately when the current plan has no
  end date or is a trial. Only one change can be open; `DELETE /agency/subscription/change`
  withdraws it.
- `POST /agency/subscription/renewal` (when `renewal_mode` is `request`), `POST …/cancel` (at the
  period end, if `allow_cancel`), `POST …/resume`.
- Platform (`platform.subscriptions.manage`): `GET /admin/subscription-changes?status=pending|open|…`;
  `POST /admin/subscription-changes/{id}/approve {billing_cycle?, note?, force?}` starts a new
  period on the new plan (a renewal extends the current one from its end date);
  `POST …/reject {note}`; `POST /admin/agencies/{uuid}/subscription/renew {billing_cycle}`;
  `POST …/cancel {reason, immediately?}`; `PUT /admin/agencies/{uuid}/subscription
  {plan_key, billing_cycle, force?}`; `GET`/`PUT /admin/subscription-rules`.
- Status: `trialing`, `active`, `past_due` (period ended, still usable until `grace_ends_at`),
  `cancelled`, `expired`. `php artisan subscriptions:process` (hourly) applies scheduled changes,
  renews, moves to grace, expires and sends reminders.
- Enforcement is in the services: `plan_limit_feature` when enabling a payment gateway or
  integration without the feature (existing ones stop being offered at checkout / search),
  `plan_limit_storage` on uploads.

## Platform console

- Analytics (`platform.dashboard.view`): `GET /admin/overview?range=7d|30d|90d|12m` (default `30d`,
  in the platform's time zone). Returns `range` (with `bucket`: day, week or month), `agencies`,
  `subscriptions` (`by_plan`, `renewals_due`, `trials_ending`, `ending_within_days`, `past_due`,
  `cancelling`, `recorded_monthly_value` per currency), `customers`, `staff_total`, `bookings`
  (`total`, `new`, `confirmed`, `cancelled`, `by_service`, `trend` with every bucket including
  zeros), `payments` (`collected`, `refunded`, `by_gateway`, `test_mode`, each per currency),
  `top_agencies`, `attention` and `recent_agencies`. Collected money is succeeded payments from
  live-mode gateways plus payments recorded by agency staff; test-mode payments are only in
  `test_mode`. Amounts are decimal strings and are never converted between currencies.

- Settings (`platform.settings.manage`): `GET /admin/settings` returns `general` (`name`,
  `support_email`, `support_phone`, `default_timezone`, `default_currency`,
  `allow_agency_self_registration`), `branding` (`logo_url`, `favicon_url`, `primary_color`,
  `accent_color`) and `payment_gateways` (gateway key → offered), with `meta.currencies`,
  `meta.gateways`, `meta.base_domain`. `PUT /admin/settings` takes any of these groups.
  `POST /admin/settings/branding` (multipart `slot=logo|favicon`, `file`) uploads an image.
  `GET /admin/payment-gateways` lists each gateway with `offered`, agencies configured and enabled
  (test/live) and payments in the last 30 days. The public `/site` payload for the central domain
  carries `branding`, `support` and `defaults`.
- Domains (`platform.agencies.view`; changes need `platform.agencies.manage`):
  `GET /admin/domains?search=&type=subdomain|custom&status=verified|unverified`,
  `POST /admin/domains/{id}/check`, `DELETE /admin/domains/{id} {reason}` (custom domains only;
  the agency is e-mailed).
- System status (`platform.system.view`): `GET /admin/system-status` returns `status`
  (`ok`, `warning` or `critical`), `checked_at`, `environment`, `application` (`version`, `php`,
  `laravel`, `tenancy_mode`) and `checks` (each `key`, `label`, `status`, `message`, `details`).
  External monitors get the same report from `GET /health/details` with
  `Authorization: Bearer <MONITORING_TOKEN>` (503 when a check is critical). See
  [operations.md](operations.md).
- Administrators (`platform.users.manage`): `GET /admin/users` (`meta.roles`), `POST /admin/users
  {name, email, role}` (e-mails a link to set a password), `PUT /admin/users/{id} {role?, status?:
  active|suspended}`, `POST /admin/users/{id}/invitation`.
- Notices (`platform.notifications.manage`): `GET`/`POST /admin/announcements`, `PUT`/`DELETE
  /admin/announcements/{id}` (drafts), `POST …/publish {send_email?}`, `POST …/end`. Fields: `title`,
  `body`, `level` (`info|warning|critical`), `plan_keys` (empty = all agencies), `starts_at`, `ends_at`.
  E-mails are sent once, by a queued job, to the contact address of each targeted active agency.
  Agencies read the notices showing for their plan with `GET /agency/announcements`.
- Support requests: agencies (`support.request`) `GET`/`POST /agency/support-requests
  {subject, category, priority, message}`, `GET …/{reference}`, `POST …/{reference}/messages {body}`,
  `POST …/{reference}/close`. Platform (`platform.support.manage`) `GET /admin/support-requests?
  status=&priority=&category=&assigned=me|none|{id}&search=`, `GET …/{reference}`,
  `POST …/{reference}/messages {body, internal?, status?}`, `PATCH …/{reference}
  {status?, priority?, assigned_to?}`. Statuses: `open`, `in_progress`, `waiting_on_agency`,
  `resolved`, `closed`. Internal notes and platform staff names are never returned to agencies.
