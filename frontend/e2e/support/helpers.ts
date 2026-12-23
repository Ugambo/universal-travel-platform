import { existsSync, readFileSync } from 'node:fs'
import { join } from 'node:path'
import { expect, type Page } from '@playwright/test'
import { E2E } from '../../playwright.config.ts'

export const owner = { email: process.env.E2E_OWNER_EMAIL!, password: process.env.E2E_OWNER_PASSWORD! }

/** A fresh customer for each journey, so journeys do not depend on each other. */
export function newCustomer(label: string) {
  const id = `${label}-${Date.now().toString(36)}`
  return { firstName: 'Amina', lastName: `Test ${id}`, email: `${id}@customer.e2e.test`, password: `Cust-${process.env.E2E_RUN_ID}-pass1` }
}

/**
 * The newest link in an e-mail sent to `to`, read from the backend's mail log
 * (MAIL_MAILER=log in this run). Mail bodies are quoted-printable: undo that first.
 */
export async function linkFromEmail(to: string, path: string): Promise<string> {
  const log = join(process.env.E2E_STORAGE!, 'logs/laravel.log')
  let found: string | undefined
  await expect.poll(() => {
    if (!existsSync(log)) return undefined
    const text = readFileSync(log, 'utf8').replace(/=\r?\n/g, '').replace(/=3D/g, '=')
    const messages = text.split(/\[\d{4}-\d\d-\d\d \d\d:\d\d:\d\d\]/).filter((m) => m.includes(`To: ${to}`) || m.includes(`<${to}>`))
    const last = messages.at(-1) ?? ''
    found = [...last.matchAll(new RegExp(`https?://[^\\s"<>]*${path.replace(/[/?]/g, '\\$&')}[^\\s"<>]*`, 'g'))].at(-1)?.[0]
    return found
  }, { message: `an e-mail to ${to} with a ${path} link`, timeout: 15_000 }).toBeTruthy()
  return found!.replace(/&amp;/g, '&')
}

export async function signInAsStaff(page: Page) {
  await page.goto('/login')
  await page.getByRole('tab', { name: 'Agency staff' }).click()
  await page.getByLabel('E-mail').fill(owner.email)
  await page.getByLabel('Password').fill(owner.password)
  await page.getByRole('button', { name: 'Sign in' }).click()
  await expect(page).toHaveURL(/\/admin/)
}

/**
 * Stands in for Paystack's hosted checkout page. The app sends the customer to
 * https://checkout.paystack.e2e.test/<code> (from the Paystack stand-in); this
 * page lets the test pay or decline, records that at the stand-in, then returns
 * the customer to the app's callback address exactly as Paystack does.
 */
export async function useTestCheckout(page: Page) {
  await page.route('https://checkout.paystack.e2e.test/**', async (route) => {
    const url = new URL(route.request().url())
    const [code, outcome] = url.pathname.split('/').filter(Boolean)
    if (!outcome) {
      return route.fulfill({
        contentType: 'text/html',
        body: `<!doctype html><title>Test checkout</title><h1>Test checkout (not Paystack)</h1>
          <a href="/${code}/success">Pay (test)</a> <a href="/${code}/failed">Decline (test)</a>`,
      })
    }
    const tx = await (await fetch(`${E2E.stub}/__e2e/checkout/${code}/${outcome}`, { method: 'POST' })).json() as { callback_url: string; reference: string }
    const back = new URL(tx.callback_url)
    back.searchParams.set('trxref', tx.reference)
    back.searchParams.set('reference', tx.reference)
    return route.fulfill({ status: 302, headers: { location: back.toString() } })
  })
}

/** Has the Paystack stand-in send a signed charge webhook for `reference` to the app. */
export async function sendPaystackWebhook(page: Page, reference: string) {
  const site = await page.evaluate(async () => ((await (await fetch('/api/v1/site')).json()) as { data: { agency: { uuid: string } } }).data)
  const target = `${E2E.backend}/api/v1/webhooks/payments/paystack/${site.agency.uuid}`
  const reply = await (await fetch(`${E2E.stub}/__e2e/webhook`, {
    method: 'POST', headers: { 'content-type': 'application/json' }, body: JSON.stringify({ reference, target }),
  })).json() as { status: number; body: string }
  return reply
}
