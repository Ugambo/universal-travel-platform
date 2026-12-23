import { useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { PlugZap, Trash2 } from 'lucide-react'
import { Alert, Badge, Button, Card, Checkbox, ConfirmDialog, EmptyState, Field, Input, PageHeader, Select, Spinner, useToast } from '../../components/ui'
import { get, send, toApiError } from '../../lib/api'
import { formatDateTime } from '../../lib/format'
import type { Integration, TextMessage } from '../../lib/types'
import { useAdmin } from './context'

function modeHint(category: string, mode: Integration['mode']): string {
  if (category === 'messaging') {
    return mode === 'production'
      ? 'Real messages to customers who opted in. Each message uses credit on your provider account.'
      : 'Nothing is sent. Messages are only written to the message log below, so you can see what customers would receive.'
  }
  return mode === 'production' ? 'Real fares and inventory. Shown to customers on your website.' : 'Test data from the provider. Only staff see sandbox results, always labelled as test data.'
}

const STATUS_TONE: Record<TextMessage['status'], 'yellow' | 'blue' | 'green' | 'red' | 'gray'> = { sandbox: 'yellow', queued: 'gray', sending: 'blue', sent: 'green', failed: 'red' }

function MessageLog() {
  const query = useQuery({ queryKey: ['text-messages'], queryFn: () => get<TextMessage[]>('/agency/text-messages') })
  return (
    <Card title="Message log" actions={<Button size="sm" variant="ghost" onClick={() => void query.refetch()}>Refresh</Button>}>
      <p className="mb-3 text-sm text-slate-600">The latest 100 SMS / WhatsApp updates. Customers only receive them if they turned on text updates in their account. Phone numbers are partly hidden.</p>
      {query.isPending ? <Spinner /> : query.isError ? <Alert>{toApiError(query.error).message}</Alert> : !query.data.length ? <p className="text-sm text-slate-500">No messages yet.</p> : (
        <ul className="divide-y divide-slate-100 text-sm">
          {query.data.map((m) => (
            <li key={m.id} className="py-2">
              <div className="flex flex-wrap items-center gap-2">
                <Badge tone={STATUS_TONE[m.status]}>{m.status === 'sandbox' ? 'Sandbox: not sent' : m.status}</Badge>
                <span className="text-slate-500">{m.channel === 'whatsapp' ? 'WhatsApp' : 'SMS'} to {m.to} · {formatDateTime(m.created_at)}</span>
              </div>
              <p className="mt-1 text-slate-800">{m.body}</p>
              {m.error && <p className="mt-1 text-xs text-red-700">{m.error}</p>}
            </li>
          ))}
        </ul>
      )}
    </Card>
  )
}

function IntegrationCard({ item }: { item: Integration }) {
  const { agency } = useAdmin()
  const qc = useQueryClient()
  const toast = useToast()
  const initialValues = () => Object.fromEntries(item.fields.map((f) => [f.name, f.secret ? '' : f.value ?? '']))
  const [v, setV] = useState({ mode: item.mode, is_enabled: item.is_enabled, credentials: initialValues() })
  const [removing, setRemoving] = useState(false)
  const done = (next: Integration) => qc.setQueryData<Integration[]>(['integrations'], (list) => list?.map((x) => (x.provider === next.provider ? next : x)))
  const save = useMutation({
    mutationFn: () => send<Integration>('put', `/agency/integrations/${item.provider}`, {
      mode: v.mode, is_enabled: v.is_enabled,
      // Secrets are write-only: an empty box keeps what is stored.
      credentials: Object.fromEntries(Object.entries(v.credentials).filter(([k, val]) => val !== '' || !item.fields.find((f) => f.name === k)?.secret)),
    }),
    onSuccess: (next) => { done(next); setV((s) => ({ ...s, credentials: Object.fromEntries(next.fields.map((f) => [f.name, f.secret ? '' : f.value ?? ''])) })); toast.success(`${item.label} settings saved`) },
  })
  const check = useMutation({ mutationFn: () => send<Integration>('post', `/agency/integrations/${item.provider}/check`), onSuccess: done, onError: (e) => toast.error(toApiError(e).message) })
  const remove = useMutation({
    mutationFn: () => send('delete', `/agency/integrations/${item.provider}`),
    onSuccess: () => { setRemoving(false); qc.invalidateQueries({ queryKey: ['integrations'] }); qc.invalidateQueries({ queryKey: ['flights'] }); toast.success(`${item.label} credentials removed`) },
    onError: (e) => { setRemoving(false); toast.error(toApiError(e).message) },
  })
  const error = save.isError ? toApiError(save.error) : null
  const fe = (k: string) => error?.fieldErrors[`credentials.${k}`]?.[0] ?? error?.fieldErrors[k]?.[0]

  return (
    <Card title={<span className="flex flex-wrap items-center gap-2">{item.label}
      {!item.configured ? <Badge>Not set up</Badge> : item.is_enabled ? <Badge tone="green">Enabled</Badge> : <Badge>Disabled</Badge>}
      {item.configured && <Badge tone={item.mode === 'production' ? 'blue' : 'yellow'}>{item.mode === 'production' ? 'Production' : 'Sandbox'}</Badge>}</span>}
      actions={item.configured && <div className="flex gap-2">
        <Button size="sm" variant="secondary" icon={<PlugZap className="size-4" />} loading={check.isPending} onClick={() => check.mutate()}>Test connection</Button>
        <Button size="sm" variant="ghost" icon={<Trash2 className="size-4 text-red-600" />} onClick={() => setRemoving(true)}>Remove</Button>
      </div>}>
      <form className="space-y-4" noValidate onSubmit={(e) => { e.preventDefault(); save.mutate() }} aria-label={`${item.label} settings`}>
        <p className="text-sm text-slate-600">{item.description}</p>
        {error && <Alert>{error.message}</Alert>}
        {item.last_checked_at && <Alert tone={item.last_check_ok ? 'success' : 'warning'} title={item.last_check_ok ? 'Connection works' : 'Connection failed'}>{item.last_check_message} · checked {formatDateTime(item.last_checked_at)}</Alert>}
        <div className="grid gap-4 sm:grid-cols-2">
          <Field label="Mode" hint={modeHint(item.category, v.mode)}>{(p) => (
            <Select {...p} value={v.mode} onChange={(e) => setV({ ...v, mode: e.target.value as Integration['mode'] })}>
              <option value="sandbox">Sandbox</option>
              <option value="production" disabled={agency.status !== 'active'}>Production{agency.status !== 'active' ? ' (after agency verification)' : ''}</option>
            </Select>
          )}</Field>
          {item.fields.map((f) => (
            <Field key={f.name} label={f.label} required={f.required} error={fe(f.name)}
              hint={f.secret && f.saved_hint ? `Saved (${f.saved_hint}). Leave empty to keep it.` : f.hint ?? undefined}>{(p) => (
              f.options ? (
                <Select {...p} value={v.credentials[f.name] || f.options[0].value} onChange={(e) => setV({ ...v, credentials: { ...v.credentials, [f.name]: e.target.value } })}>
                  {f.options.map((o) => <option key={o.value} value={o.value}>{o.label}</option>)}
                </Select>
              ) : (
                <Input {...p} type={f.secret ? 'password' : 'text'} autoComplete="off" value={v.credentials[f.name] ?? ''}
                  onChange={(e) => setV({ ...v, credentials: { ...v.credentials, [f.name]: e.target.value } })} />
              )
            )}</Field>
          ))}
        </div>
        <Checkbox label={`Use ${item.label} for ${item.category_label.toLowerCase()}`} description="Only one provider per category can be enabled." checked={v.is_enabled} onChange={(e) => setV({ ...v, is_enabled: e.target.checked })} />
        <div className="flex justify-end"><Button type="submit" loading={save.isPending}>Save</Button></div>
      </form>
      <ConfirmDialog open={removing} title={`Remove ${item.label}?`} message="The stored credentials are deleted and the integration is switched off. Requests fall back to enquiry mode." confirmLabel="Remove" loading={remove.isPending} onConfirm={() => remove.mutate()} onCancel={() => setRemoving(false)} />
    </Card>
  )
}

export default function IntegrationsPage() {
  const { can } = useAdmin()
  const query = useQuery({ queryKey: ['integrations'], queryFn: () => get<Integration[]>('/agency/integrations'), enabled: can('integrations.manage') })
  if (!can('integrations.manage')) return <Alert>You do not have permission to manage integrations.</Alert>
  const groups = [...new Set((query.data ?? []).map((i) => i.category_label))].map((label) => [label, query.data!.filter((i) => i.category_label === label)] as const)

  return (
    <div>
      <PageHeader title="Integrations" description="Connect your own accounts with inventory providers. Credentials are encrypted and only used for your agency." />
      <Alert tone="info" title="Without an integration, requests are enquiries">
        Customers can always send flight, hotel and insurance requests. Your team then checks availability and sends a quotation. A connected provider adds search results; it never confirms a booking by itself. SMS & WhatsApp updates are optional: without a provider, customers get e-mails only.
      </Alert>
      {query.isPending ? <Spinner /> : query.isError ? <Alert>{toApiError(query.error).message}</Alert> : !groups.length ? <EmptyState title="No integrations available" /> : (
        <div className="mt-6 space-y-8">
          {groups.map(([label, items]) => (
            <section key={label} aria-label={label} className="space-y-4">
              <h2 className="text-lg font-semibold text-slate-900">{label}</h2>
              {items.map((i) => <IntegrationCard key={i.provider} item={i} />)}
              {items.some((i) => i.category === 'messaging' && i.configured) && <MessageLog />}
            </section>
          ))}
        </div>
      )}
    </div>
  )
}
