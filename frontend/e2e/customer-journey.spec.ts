import { expect, test, type Page } from '@playwright/test'
import { E2E } from '../playwright.config.ts'
import { linkFromEmail, newCustomer, sendPaystackWebhook, signInAsStaff, useTestCheckout } from './support/helpers.ts'

async function registerAndConfirm(page: Page, customer: ReturnType<typeof newCustomer>) {
  await page.goto('/register')
  await page.getByLabel(/^First name/).fill(customer.firstName)
  await page.getByLabel(/^Last name/).fill(customer.lastName)
  await page.getByLabel(/^E-mail/).fill(customer.email)
  await page.getByLabel(/^Password/).fill(customer.password)
  await page.getByLabel(/^Confirm password/).fill(customer.password)
  await page.getByRole('button', { name: 'Create account' }).click()
  await expect(page).toHaveURL(/\/account/)

  // The confirmation link arrives by e-mail; follow it as the customer would.
  await page.goto(await linkFromEmail(customer.email, '/verify-email?token='))
  await expect(page.getByText(customer.email)).toBeVisible()
  await expect(page.getByText(/is confirmed/)).toBeVisible()
}

async function requestPackage(page: Page) {
  await page.goto('/packages')
  await page.getByRole('link', { name: /Dubai City Break/ }).first().click()
  await expect(page.getByRole('heading', { name: 'Dubai City Break', level: 1 })).toBeVisible()
  // Signed in, the request form on the package page is already filled in with the customer's details.
  const form = page.getByRole('form', { name: 'Booking request' })
  await expect(form.getByLabel('E-mail')).not.toBeEmpty()
  await form.getByLabel('Special requests').fill('Ground-floor room, please.')
  await form.getByRole('button', { name: 'Send booking request' }).click()
  const reference = (await page.locator('strong.font-mono').textContent())!.trim()
  expect(reference).toMatch(/^BK-[A-Z0-9-]+$/)
  await expect(page.getByText('not yet a confirmed booking', { exact: false })).toBeVisible()
  return reference
}

test('a customer signs up, confirms their e-mail and requests a package', async ({ page }) => {
  const customer = newCustomer('request')
  await registerAndConfirm(page, customer)
  const reference = await requestPackage(page)

  await page.goto('/account/bookings')
  await expect(page.getByRole('link', { name: new RegExp(reference) })).toBeVisible()
})

test('staff quote, the customer accepts and pays by card, and the booking is confirmed', async ({ page, browser }) => {
  const customer = newCustomer('paid')
  await registerAndConfirm(page, customer)
  const reference = await requestPackage(page)

  // Staff: price the request and send the quotation.
  const staffContext = await browser.newContext()
  const staff = await staffContext.newPage()
  await signInAsStaff(staff)
  await staff.goto(`/admin/bookings/${reference}`)
  await staff.getByRole('button', { name: 'New quotation' }).click()
  const editor = staff.getByRole('dialog')
  await editor.getByLabel('Item', { exact: true }).fill('Dubai City Break, 2 adults, 4 nights')
  await editor.getByLabel('Qty').fill('2')
  await editor.getByLabel('Unit price').fill('425000')
  await editor.getByLabel('Taxes').fill('15000')
  await editor.getByRole('button', { name: 'Create draft' }).click()
  await staff.getByRole('button', { name: 'Send to customer' }).click()
  await expect(staff.getByText(`${reference}-Q1 sent`, { exact: true })).toBeVisible()

  // Customer: accept, then pay with Paystack's (test) checkout.
  await useTestCheckout(page)
  await page.goto(`/account/bookings/${reference}`)
  await expect(page.getByText('awaiting your answer')).toBeVisible()
  await expect(page.getByText('865,000.00').first()).toBeVisible()
  await page.getByRole('button', { name: 'Accept quotation' }).click()
  await expect(page.getByText('Quotation accepted', { exact: true }).first()).toBeVisible()
  await expect(page.getByText('Amount due: NGN 865,000.00.', { exact: false })).toBeVisible()

  await page.getByRole('button', { name: /^Pay .*865,000/ }).click()
  await expect(page.getByRole('heading', { name: 'Test checkout (not Paystack)' })).toBeVisible()
  await page.getByRole('link', { name: 'Pay (test)' }).click()

  // Back on the agency's site, the payment shows as confirmed only after the server checked it with Paystack.
  await expect(page).toHaveURL(new RegExp(`/account/bookings/${reference}/payment`))
  await expect(page.getByText(/Paystack confirmed your payment of/)).toBeVisible()
  const paymentReference = new URL(page.url()).searchParams.get('payment')!

  // Paystack's webhook for the same payment arrives (twice): it is accepted but counted once.
  for (let i = 0; i < 2; i++) {
    const reply = await sendPaystackWebhook(page, paymentReference)
    expect(reply.status).toBe(200)
  }

  // Staff: one payment received; confirm the booking.
  await staff.goto(`/admin/bookings/${reference}`)
  await expect(staff.getByText(paymentReference).first()).toBeVisible()
  const recorded = await staff.evaluate(async (ref) => ((await (await fetch(`/api/v1/agency/bookings/${ref}`, { headers: { accept: 'application/json' } })).json()) as { data: { amount_paid: string; outstanding: string; status: string } }).data, reference)
  expect(recorded.amount_paid).toBe('865000.00') // the duplicate webhook did not count the payment twice
  expect(recorded.outstanding).toBe('0.00')
  await staff.getByRole('button', { name: 'Confirm booking' }).click()
  const confirm = staff.getByRole('dialog')
  if (await confirm.isVisible().catch(() => false)) await confirm.getByRole('button', { name: /confirm/i }).last().click()
  await expect(staff.getByText('Confirmed', { exact: true }).first()).toBeVisible()

  // Customer: the booking is confirmed and the confirmation can be downloaded.
  await page.goto(`/account/bookings/${reference}`)
  await expect(page.getByText('Confirmed', { exact: true }).first()).toBeVisible()
  const download = page.waitForEvent('download')
  await page.getByRole('button', { name: 'Download confirmation' }).click()
  expect((await download).suggestedFilename()).toMatch(/\.pdf$/)
  await staffContext.close()
})

test('a declined card payment is not counted and a forged webhook is refused', async ({ page, browser }) => {
  const customer = newCustomer('declined')
  await registerAndConfirm(page, customer)
  const reference = await requestPackage(page)

  const staffContext = await browser.newContext()
  const staff = await staffContext.newPage()
  await signInAsStaff(staff)
  await staff.goto(`/admin/bookings/${reference}`)
  await staff.getByRole('button', { name: 'New quotation' }).click()
  const editor = staff.getByRole('dialog')
  await editor.getByLabel('Item', { exact: true }).fill('Dubai City Break, 2 adults')
  await editor.getByLabel('Unit price').fill('425000')
  await editor.getByRole('button', { name: 'Create draft' }).click()
  await staff.getByRole('button', { name: 'Send to customer' }).click()
  await expect(staff.getByText(`${reference}-Q1 sent`, { exact: true })).toBeVisible()

  await useTestCheckout(page)
  await page.goto(`/account/bookings/${reference}`)
  await page.getByRole('button', { name: 'Accept quotation' }).click()
  await page.getByRole('button', { name: /^Pay .*850,000/ }).click()
  await page.getByRole('link', { name: 'Decline (test)' }).click()

  await expect(page.getByText(/reported that this payment did not go through/)).toBeVisible()
  const paymentReference = new URL(page.url()).searchParams.get('payment')!

  // A webhook claiming success, but not signed with the agency's secret, changes nothing.
  const site = await page.evaluate(async () => ((await (await fetch('/api/v1/site')).json()) as { data: { agency: { uuid: string } } }).data)
  const forged = await fetch(`${E2E.backend}/api/v1/webhooks/payments/paystack/${site.agency.uuid}`, {
    method: 'POST',
    headers: { 'content-type': 'application/json', 'x-paystack-signature': 'not-a-real-signature' },
    body: JSON.stringify({ event: 'charge.success', data: { id: 1, status: 'success', reference: paymentReference } }),
  })
  expect(forged.status).toBeGreaterThanOrEqual(400)

  const booking = await staff.evaluate(async (ref) => ((await (await fetch(`/api/v1/agency/bookings/${ref}`, { headers: { accept: 'application/json' } })).json()) as { data: { amount_paid: string; outstanding: string; status: string } }).data, reference)
  expect(booking.amount_paid).toBe('0.00')
  expect(booking.status).not.toBe('confirmed')
  await page.goto(`/account/bookings/${reference}`)
  await expect(page.getByRole('button', { name: /^Pay .*850,000/ })).toBeVisible() // still owed
  await staffContext.close()
})
