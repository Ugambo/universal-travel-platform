// A stand-in for Paystack's API, for the browser tests only. It never runs in
// development or production: the backend is pointed at it with PAYSTACK_BASE_URL
// by playwright.config.ts. It answers the calls PaystackGateway makes
// (initialize, verify, credential check), and the test decides each payment's
// outcome through /__e2e/* routes, like a customer at Paystack's checkout would.
// Webhooks are signed with the agency's test secret exactly as Paystack signs
// them (HMAC-SHA512 of the raw body), so the app's own signature check runs.
import { createHmac, randomBytes } from 'node:crypto'
import { createServer } from 'node:http'

const PORT = Number(process.env.E2E_PAYSTACK_PORT ?? 4010)
const SECRET = process.env.E2E_PAYSTACK_SECRET
if (!SECRET) throw new Error('E2E_PAYSTACK_SECRET is not set')

/** reference → { reference, access_code, amount, currency, email, callback_url, status, id, paid_at } */
const transactions = new Map()
const byAccessCode = new Map()

function send(res, status, body) {
  res.writeHead(status, { 'content-type': 'application/json' })
  res.end(JSON.stringify(body))
}

async function readJson(req) {
  let raw = ''
  for await (const chunk of req) raw += chunk
  return raw ? JSON.parse(raw) : {}
}

function authorised(req) {
  return req.headers.authorization === `Bearer ${SECRET}`
}

const server = createServer(async (req, res) => {
  const url = new URL(req.url, `http://127.0.0.1:${PORT}`)
  try {
    // --- Paystack API, as PaystackGateway calls it ---------------------------
    if (url.pathname.startsWith('/transaction') || url.pathname.startsWith('/refund')) {
      if (!authorised(req)) return send(res, 401, { status: false, message: 'Invalid key' })
    }
    if (req.method === 'GET' && url.pathname === '/transaction') {
      return send(res, 200, { status: true, message: 'Transactions retrieved', data: [] })
    }
    if (req.method === 'POST' && url.pathname === '/transaction/initialize') {
      const body = await readJson(req)
      const accessCode = randomBytes(8).toString('hex')
      const tx = { ...body, access_code: accessCode, status: 'abandoned', id: Math.floor(Math.random() * 1e9) }
      transactions.set(body.reference, tx)
      byAccessCode.set(accessCode, tx)
      return send(res, 200, {
        status: true,
        message: 'Authorization URL created',
        // The browser test intercepts this address and shows its own test checkout page.
        data: { authorization_url: `https://checkout.paystack.e2e.test/${accessCode}`, access_code: accessCode, reference: body.reference },
      })
    }
    const verify = /^\/transaction\/verify\/(.+)$/.exec(url.pathname)
    if (req.method === 'GET' && verify) {
      const tx = transactions.get(decodeURIComponent(verify[1]))
      if (!tx) return send(res, 404, { status: false, message: 'Transaction reference not found' })
      return send(res, 200, {
        status: true,
        message: 'Verification successful',
        data: {
          id: tx.id, status: tx.status, reference: tx.reference, amount: tx.amount, currency: tx.currency,
          channel: 'card', gateway_response: tx.status === 'success' ? 'Approved (test)' : 'Declined (test)', paid_at: tx.paid_at ?? null,
        },
      })
    }

    // --- Test controls --------------------------------------------------------
    const checkout = /^\/__e2e\/checkout\/([0-9a-f]+)$/.exec(url.pathname)
    if (req.method === 'GET' && checkout) {
      const tx = byAccessCode.get(checkout[1])
      return tx ? send(res, 200, tx) : send(res, 404, { message: 'unknown checkout' })
    }
    const decide = /^\/__e2e\/checkout\/([0-9a-f]+)\/(success|failed)$/.exec(url.pathname)
    if (req.method === 'POST' && decide) {
      const tx = byAccessCode.get(decide[1])
      if (!tx) return send(res, 404, { message: 'unknown checkout' })
      tx.status = decide[2]
      if (tx.status === 'success') tx.paid_at = new Date().toISOString()
      return send(res, 200, tx)
    }
    if (req.method === 'POST' && url.pathname === '/__e2e/webhook') {
      // Sends a Paystack-style charge event for a transaction to the app, signed with the secret.
      const { reference, target } = await readJson(req)
      const tx = transactions.get(reference)
      if (!tx) return send(res, 404, { message: 'unknown reference' })
      const event = tx.status === 'success' ? 'charge.success' : 'charge.failed'
      const raw = JSON.stringify({ event, data: { id: tx.id, status: tx.status, reference: tx.reference, amount: tx.amount, currency: tx.currency } })
      const signature = createHmac('sha512', SECRET).update(raw).digest('hex')
      const reply = await fetch(target, { method: 'POST', headers: { 'content-type': 'application/json', 'x-paystack-signature': signature }, body: raw })
      return send(res, 200, { status: reply.status, body: await reply.text() })
    }
    if (url.pathname === '/__e2e/health') return send(res, 200, { ok: true })
    return send(res, 404, { status: false, message: `No stub for ${req.method} ${url.pathname}` })
  } catch (error) {
    return send(res, 500, { status: false, message: String(error) })
  }
})

server.listen(PORT, '127.0.0.1', () => console.log(`Paystack stand-in listening on ${PORT}`))
