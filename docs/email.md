# E-mail: sender name and delivery

The platform sends quotations, payment requests, receipts, booking updates, sign-in links and
password resets by e-mail. If those land in spam, customers do not see them. This page covers
what the e-mails look like and how to set up the DNS records that let mailbox providers
(Gmail, Outlook, Yahoo) trust them.

## Whose name customers see

| E-mail | Sender name, header, footer | Reply-To |
|---|---|---|
| To an agency's customers (bookings, quotations, payments, visa, account confirmation, password reset, sign-in e-mail change) | The agency's name, e.g. `HJS GLOBAL BRIDGE LTD` | The agency's contact e-mail (Settings → Agency profile) |
| To an agency's staff (new requests, enquiries, payments received) | The agency's name | The customer or visitor, where there is one |
| From the platform (subscription, announcements, support replies, platform invitations) | The platform name (Platform settings) | — |

The **sending address** is always `MAIL_FROM_ADDRESS`, on a domain you control (for example
`no-reply@mail.platform.example.com`). Agencies' own domains are never used as the sending
address: the platform cannot publish SPF or DKIM records for them, so mail "from" those domains
would fail the checks below and be marked as spam or rejected. A customer who presses Reply
still reaches the agency, because of the Reply-To.

`MAIL_FROM_NAME` is only used for e-mails that have no brand of their own.

Code: `App\Support\Mail\MailBrand` and `resources/views/vendor/notifications/email.blade.php`.

## Set up the sending domain

Use a transactional e-mail service (Amazon SES, Postmark, Mailgun, Brevo, SendGrid, or your host's
SMTP) and set `MAIL_MAILER`, `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD` and
`MAIL_FROM_ADDRESS` ([environment.md](environment.md)). A sub-domain such as
`mail.platform.example.com` keeps the platform's mail reputation separate from any other mail
on the main domain.

Then add these DNS records for the sending domain. Your e-mail service shows the exact values;
the ones below are only the shape.

| Record | Type | Purpose | Example shape |
|---|---|---|---|
| SPF | `TXT` on the sending domain | Lists the servers allowed to send for the domain | `v=spf1 include:<your-provider's SPF domain> ~all` |
| DKIM | `TXT` or `CNAME`, at the selector the provider gives | Signs each message so it cannot be forged | Copy exactly from the provider's dashboard |
| DMARC | `TXT` on `_dmarc.<sending domain>` | Tells receivers what to do when SPF/DKIM fail, and where to send reports | Start with `v=DMARC1; p=none; rua=mailto:dmarc-reports@platform.example.com` |

Notes:

- A domain may have **only one** SPF record. If one already exists, add the provider's
  `include:` to it instead of creating a second.
- Start DMARC at `p=none`, read the reports for a few weeks, then move to `p=quarantine` and
  later `p=reject`.
- Gmail and Yahoo require SPF, DKIM and DMARC for anyone sending in volume; without them,
  delivery to those inboxes is unreliable.

## Check it

1. In the platform console, open **System status**: it warns when e-mail is not being delivered
   (for example `MAIL_MAILER=log`).
2. Trigger a real e-mail (for example "Forgot password" on an agency site) to a Gmail address.
   In Gmail, open the message → ⋮ → **Show original**: SPF, DKIM and DMARC should all say
   `PASS`, and the sender should read `<Agency name> <no-reply@…>`.
3. Keep the queue worker running: e-mails are queued and only leave when the worker processes
   them (`docker compose ps` shows the `queue` service; without Docker see
   [deployment.md](deployment.md#12-without-docker)).

These checks need your real domain and e-mail service, so they were not run in development.
