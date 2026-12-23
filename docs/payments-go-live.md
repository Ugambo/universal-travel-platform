# Payments: test before going live

The Paystack, Flutterwave and Stripe connections follow each provider's documented API and are
covered by automated tests that imitate the providers' responses. They have **not yet been run
against real provider accounts**, because the build environment could not reach the providers
and had no keys. Before HJS takes real money, run this checklist once for each gateway it will
offer, in **test mode**, on the deployed site.

Nothing here charges real money: test keys only move test funds. Paystack is the natural first
choice for naira payments.

## Before you start

- The site is deployed on its real HTTPS domain ([deployment.md](deployment.md) or
  [cpanel-deployment.md](cpanel-deployment.md)). Webhooks need a public HTTPS address, so this
  cannot be done on a computer at home without a tunnel.
- The queue and scheduler are running (cron or services), and e-mail works.
- You have an account with the provider and can see its **test** keys.
- You are signed in to `/admin` as the agency owner (Payment settings needs the
  *payment gateways* permission).
- In a second browser (or a private window) you have a customer account on the website with a
  confirmed e-mail address.

## 1. Connect the gateway in test mode

In **Agency → Payment settings** (`/admin/payment-settings`), open the gateway:

| | Paystack | Flutterwave | Stripe |
|---|---|---|---|
| Where the keys are | Dashboard → Settings → API Keys & Webhooks | Dashboard → Settings → API keys | Dashboard → Developers → API keys |
| Mode | Test | Test | Test |
| Public key | `pk_test_…` | `FLWPUBK_TEST-…` | `pk_test_…` |
| Secret key | `sk_test_…` | `FLWSECK_TEST-…` | `sk_test_…` (or a restricted `rk_test_…`) |
| Extra secret | none (the secret key signs webhooks) | **Secret hash**: any long random text you choose, also entered in the dashboard (step 2) | **Webhook signing secret** `whsec_…`, shown after creating the endpoint (step 2) |
| Currencies | `NGN` (add others you will charge in) | as needed | as needed |

Tick **Offer this gateway to customers**, save, then press **Test connection**.
Correct result: a success message. Keys are stored encrypted, and only their last four
characters are shown again.

## 2. Register the webhook

Copy the **Webhook URL** shown on the same card (it looks like
`https://<your domain>/api/v1/webhooks/payments/<gateway>/<agency id>`) into the provider's
dashboard **for test mode**:

- **Paystack:** Settings → API Keys & Webhooks → *Test Webhook URL*.
- **Flutterwave:** Settings → Webhooks → URL, and the same **Secret hash** you saved in step 1.
  Enable webhooks for successful and failed charges and for refunds if the dashboard asks.
- **Stripe:** Developers → Webhooks → Add endpoint (in test mode). Select the events
  `checkout.session.completed`, `checkout.session.async_payment_succeeded`,
  `checkout.session.async_payment_failed`, `checkout.session.expired`, `charge.refunded` and
  `refund.updated`. Then reveal the signing secret, paste it into **Webhook signing secret** in
  step 1, and save again.

## 3. A full payment

1. As the **customer**, request a package booking on the website.
2. As **staff**, open the booking (Operations → Bookings), send a quotation, and as the customer
   accept it.
3. As staff, in the booking's **Payments** panel, use **Request payment** (deposit or full).
4. As the customer, open the booking in the account area, choose the gateway and pay with one
   of the provider's **test cards** (listed in each provider's documentation under "test
   cards"; for Stripe, `4242 4242 4242 4242` with any future date and any CVC).
5. After the provider sends you back to the site:

   - [ ] The payment shows **Succeeded** with a receipt number, on the customer's side and in the
         staff Payments panel.
   - [ ] The booking's paid amount and status changed (for example to *Paid* or *Deposit paid*).
   - [ ] The customer and the agency each received the payment e-mail, and the receipt PDF opens.
   - [ ] The PDF and screens say **TEST MODE – no real money**.
   - [ ] In the provider's dashboard, the webhook delivery to your URL shows a **200** response.

If the payment stays *Pending*, press **Check with gateway** on it, and look at
`storage/logs/laravel.log`. A webhook answered with **401** means the secret (Flutterwave secret
hash or Stripe signing secret) does not match; **503** means processing failed and the provider
will retry.

## 4. A failed and an abandoned payment

- [ ] Pay with the provider's *declined* test card: the payment is marked failed, the booking is
      not marked paid, and the customer can try again.
- [ ] Start a checkout and close the provider's page without paying: the payment stays pending
      and nothing is counted. (The scheduled reconcile job abandons it after 48 hours.)

## 5. A refund

1. As the customer, use **Request a refund** on the paid booking (optional, it records the
   request).
2. As staff, in the Payments panel, use **Refund…** on the succeeded payment, for part of the
   amount, with a reason.

- [ ] The refund appears as processing and then **Refunded** once the provider confirms
      (by webhook, or within 15 minutes by the reconcile job).
- [ ] The booking's refunded amount and outstanding balance are correct.
- [ ] The customer received the refund e-mail.
- [ ] The provider's dashboard shows the refund on that transaction.

## 6. Checks that protect you

- [ ] Paying twice is impossible: starting payment again on the same request reuses the open
      checkout instead of creating a second charge.
- [ ] **Operations → Payments** lists every attempt, and **Agency → Audit log** shows the gateway
      settings change and the refund.

## 7. Switch to live

Only after every box above is ticked for that gateway:

1. In the provider's dashboard, complete its business verification (KYC) for live payments.
2. In Payment settings, set **Mode** to **Live**, enter the **live** keys (`sk_live_…`,
   `FLWSECK-…`, `sk_live_…`) and, for Flutterwave and Stripe, the live secret hash or signing
   secret.
3. Register the same Webhook URL in the provider's **live** settings (Stripe: a new live-mode
   endpoint with the same events, and its new signing secret).
4. Make one small real payment with your own card, check that it succeeds and arrives in the
   provider's dashboard, then refund it.

Live mode is accepted only for an active (verified) agency; the initial agency created at
installation is active.

## Record the result

Note the date, the gateway and who ran the test, for example in the agency's internal notes.
Once all the gateways HJS uses pass, the "not yet exercised" note in [roadmap.md](roadmap.md)
can be updated.
