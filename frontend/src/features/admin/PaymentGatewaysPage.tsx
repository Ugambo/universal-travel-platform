import { useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Copy, PlugZap, Trash2 } from 'lucide-react'
import { Alert, Badge, Button, Card, Checkbox, ConfirmDialog, Field, Input, PageHeader, Select, Spinner, Textarea, useToast } from '../../components/ui'
import { get, send, toApiError } from '../../lib/api'
import { formatDateTime } from '../../lib/format'
import type { GatewaySetting } from '../../lib/types'
import { useAdmin } from './context'
import { useSettingsActions } from './settingsApi'

const KEY_FORMATS: Record<string, { test: string; live: string; dashboard: string }> = {
  paystack: { test: 'sk_test_…', live: 'sk_live_…', dashboard: 'Paystack Dashboard → Settings → API Keys & Webhooks' },
  flutterwave: { test: 'FLWSECK_TEST-…', live: 'FLWSECK-…', dashboard: 'Flutterwave Dashboard → Settings → API keys' },
  stripe: { test: 'sk_test_… or rk_test_…', live: 'sk_live_… or rk_live_…', dashboard: 'Stripe Dashboard → Developers → API keys' },
}

function GatewayCard({ g }: { g: GatewaySetting }) {
  const { agency } = useAdmin()
  const qc = useQueryClient()
  const toast = useToast()
  const [v, setV] = useState({ mode: g.mode, is_enabled: g.is_enabled, public_key: g.public_key ?? '', secret_key: '', webhook_secret: '', currencies: g.currencies.join(', ') })
  const [removing, setRemoving] = useState(false)
  const done = (next: GatewaySetting) => qc.setQueryData<GatewaySetting[]>(['payment-gateways'], (list) => list?.map((x) => (x.gateway === next.gateway ? next : x)))
  const save = useMutation({
    mutationFn: () => send<GatewaySetting>('put', `/agency/payment-gateways/${g.gateway}`, {
      mode: v.mode, is_enabled: v.is_enabled, public_key: v.public_key || null,
      currencies: v.currencies.split(/[\s,]+/).filter(Boolean).map((c) => c.toUpperCase()),
      // Secrets are write-only: only send them when a new value was typed.
      ...(v.secret_key ? { secret_key: v.secret_key } : {}), ...(v.webhook_secret ? { webhook_secret: v.webhook_secret } : {}),
    }),
    onSuccess: (next) => { done(next); setV((s) => ({ ...s, secret_key: '', webhook_secret: '' })); toast.success(`${g.label} settings saved`) },
  })
  const check = useMutation({ mutationFn: () => send<GatewaySetting>('post', `/agency/payment-gateways/${g.gateway}/check`), onSuccess: done, onError: (e) => toast.error(toApiError(e).message) })
  const remove = useMutation({
    mutationFn: () => send('delete', `/agency/payment-gateways/${g.gateway}`),
    onSuccess: () => { setRemoving(false); qc.invalidateQueries({ queryKey: ['payment-gateways'] }); toast.success(`${g.label} credentials removed`) },
    onError: (e) => { setRemoving(false); toast.error(toApiError(e).message) },
  })
  const error = save.isError ? toApiError(save.error) : null
  const fe = (k: string) => error?.fieldErrors[k]?.[0]
  const fmt = KEY_FORMATS[g.gateway]

  return (
    <Card title={<span className="flex flex-wrap items-center gap-2">{g.label}
      {!g.configured ? <Badge>Not set up</Badge> : g.is_enabled ? <Badge tone="green">Enabled</Badge> : <Badge>Disabled</Badge>}
      {g.configured && <Badge tone={g.mode === 'live' ? 'blue' : 'yellow'}>{g.mode === 'live' ? 'Live' : 'Test mode'}</Badge>}
      {g.offered === false && <Badge tone="red">Not offered by the platform</Badge>}</span>}
      actions={g.configured && <div className="flex gap-2">
        <Button size="sm" variant="secondary" icon={<PlugZap className="size-4" />} loading={check.isPending} onClick={() => check.mutate()}>Test connection</Button>
        <Button size="sm" variant="ghost" icon={<Trash2 className="size-4 text-red-600" />} onClick={() => setRemoving(true)}>Remove</Button>
      </div>}>
      <form className="space-y-4" noValidate onSubmit={(e) => { e.preventDefault(); save.mutate() }}>
        {error && <Alert>{error.message}</Alert>}
        {g.last_checked_at && <Alert tone={g.last_check_ok ? 'success' : 'warning'} title={g.last_check_ok ? 'Connection works' : 'Connection failed'}>{g.last_check_message} · checked {formatDateTime(g.last_checked_at)}</Alert>}
        <div className="grid gap-4 sm:grid-cols-2">
          <Field label="Mode" hint={v.mode === 'live' ? 'Real money is taken from customers.' : 'Use the provider’s test keys and test cards. No real money moves.'}>{(p) => (
            <Select {...p} value={v.mode} onChange={(e) => setV({ ...v, mode: e.target.value as 'test' | 'live' })}>
              <option value="test">Test</option><option value="live" disabled={agency.status !== 'active'}>Live{agency.status !== 'active' ? ' (after agency verification)' : ''}</option>
            </Select>
          )}</Field>
          <Field label="Public key" hint="Optional; not secret">{(p) => <Input {...p} autoComplete="off" value={v.public_key} onChange={(e) => setV({ ...v, public_key: e.target.value })} />}</Field>
          <Field label="Secret key" error={fe('secret_key')} hint={g.secret_key_hint ? `Saved key ends ${g.secret_key_hint}. Leave empty to keep it.` : `Starts ${v.mode === 'live' ? fmt.live : fmt.test}. Found in ${fmt.dashboard}.`}>{(p) => (
            <Input {...p} type="password" autoComplete="new-password" spellCheck={false} value={v.secret_key} placeholder={g.secret_key_hint ? '••••••••' : ''} onChange={(e) => setV({ ...v, secret_key: e.target.value })} />
          )}</Field>
          {g.webhook_secret_label && <Field label={g.webhook_secret_label} error={fe('webhook_secret')} hint={g.webhook_secret_hint ? `Saved value ends ${g.webhook_secret_hint}. Leave empty to keep it.` : 'Needed to check that webhook calls really come from the gateway.'}>{(p) => (
            <Input {...p} type="password" autoComplete="new-password" spellCheck={false} value={v.webhook_secret} placeholder={g.webhook_secret_hint ? '••••••••' : ''} onChange={(e) => setV({ ...v, webhook_secret: e.target.value })} />
          )}</Field>}
          <Field label="Currencies" error={fe('currencies')} hint={`Leave empty for every supported currency${g.supported_currencies ? ` (${g.supported_currencies.join(', ')})` : ''}.`}>{(p) => (
            <Input {...p} value={v.currencies} placeholder={`e.g. ${agency.default_currency}`} onChange={(e) => setV({ ...v, currencies: e.target.value })} />
          )}</Field>
        </div>
        <div>
          <p className="text-sm font-medium text-slate-700">Webhook URL</p>
          <p className="mb-1 text-xs text-slate-500">Add this in {fmt.dashboard.split(' → ')[0]} so payments are confirmed even if the customer closes the browser.</p>
          <div className="flex gap-2"><Input readOnly value={g.webhook_url} aria-label={`${g.label} webhook URL`} className="font-mono text-xs" onFocus={(e) => e.target.select()} />
            <Button variant="secondary" icon={<Copy className="size-4" />} onClick={() => navigator.clipboard?.writeText(g.webhook_url).then(() => toast.success('Copied'), () => toast.error('Copy failed'))}>Copy</Button></div>
        </div>
        {g.offered === false && <Alert tone="warning" title="Not available at the moment">The platform has stopped offering {g.label}. Customers cannot pay with it, and it cannot be switched on. You can still keep your keys here; payments already started are still verified.</Alert>}
        <Checkbox label="Offer this gateway to customers" description="Customers see it on bookings awaiting payment in a supported currency." checked={v.is_enabled} disabled={g.offered === false && !g.is_enabled} onChange={(e) => setV({ ...v, is_enabled: e.target.checked })} />
        <div className="flex justify-end"><Button type="submit" loading={save.isPending}>Save {g.label}</Button></div>
      </form>
      <ConfirmDialog open={removing} title={`Remove ${g.label}`} confirmLabel="Remove" loading={remove.isPending} onCancel={() => setRemoving(false)} onConfirm={() => remove.mutate()}
        message={<>Delete the stored {g.label} keys? Customers can no longer pay with {g.label}. Past payments stay recorded.</>} />
    </Card>
  )
}

function PaymentTextsCard() {
  const { settings } = useAdmin()
  const { save } = useSettingsActions()
  const toast = useToast()
  const [v, setV] = useState({ bank_transfer_instructions: settings.payments?.bank_transfer_instructions ?? '', invoice_terms: settings.payments?.invoice_terms ?? '' })
  const m = useMutation({
    mutationFn: () => save({ payments: { bank_transfer_instructions: v.bank_transfer_instructions || null, invoice_terms: v.invoice_terms || null } }),
    onSuccess: () => toast.success('Saved'), onError: (e) => toast.error(toApiError(e).message),
  })
  return (
    <Card title="Bank transfer & invoice wording">
      <div className="space-y-4">
        <Field label="Bank transfer instructions" hint="Shown to customers with an amount due, and printed on invoices. Include bank, account name and number.">{(p) => <Textarea {...p} rows={4} maxLength={2000} value={v.bank_transfer_instructions} onChange={(e) => setV({ ...v, bank_transfer_instructions: e.target.value })} />}</Field>
        <Field label="Invoice terms" hint="Printed at the bottom of invoices, e.g. payment due dates and cancellation charges.">{(p) => <Textarea {...p} rows={4} maxLength={3000} value={v.invoice_terms} onChange={(e) => setV({ ...v, invoice_terms: e.target.value })} />}</Field>
        <div className="flex justify-end"><Button loading={m.isPending} onClick={() => m.mutate()}>Save</Button></div>
      </div>
    </Card>
  )
}

export default function PaymentGatewaysPage() {
  const query = useQuery({ queryKey: ['payment-gateways'], queryFn: () => get<GatewaySetting[]>('/agency/payment-gateways') })
  return (
    <>
      <PageHeader title="Payment settings" description="Connect your own payment gateway accounts. Customers pay your agency directly; keys are stored encrypted and never shown again after saving." />
      <div className="space-y-6">
        <Alert tone="info">A payment counts only after the platform has checked it with the gateway. Use test mode and the gateway’s test cards until you have tried a full payment and refund.</Alert>
        {query.isPending ? <Spinner /> : query.isError ? <Alert>{toApiError(query.error).message}</Alert> : query.data.map((g) => <GatewayCard key={g.gateway} g={g} />)}
        <PaymentTextsCard />
      </div>
    </>
  )
}
