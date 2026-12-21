import { useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Copy, Globe2, Plus } from 'lucide-react'
import { Alert, Badge, Button, Card, ConfirmDialog, Field, Input, Modal, PageHeader, Spinner, useToast } from '../../components/ui'
import { get, send, toApiError } from '../../lib/api'
import type { Domain } from '../../lib/types'
import { useAdmin } from './context'

export default function DomainsPage() {
  const { subscription } = useAdmin()
  const qc = useQueryClient()
  const toast = useToast()
  const [adding, setAdding] = useState(false)
  const [value, setValue] = useState('')
  const [addError, setAddError] = useState<string | null>(null)
  const [removing, setRemoving] = useState<Domain | null>(null)
  const query = useQuery({ queryKey: ['domains'], queryFn: () => get<Domain[]>('/agency/domains') })
  const invalidate = () => qc.invalidateQueries({ queryKey: ['domains'] })
  const action = useMutation({
    mutationFn: ({ d, op }: { d: Domain; op: 'verify' | 'primary' | 'remove' }) => op === 'remove' ? send('delete', `/agency/domains/${d.id}`) : send<Domain>('post', `/agency/domains/${d.id}/${op}`),
    onSuccess: (res, { op }) => {
      invalidate()
      if (op === 'verify') {
        const d = res as Domain
        if (d.verified) toast.success('Domain verified')
        else toast.error(d.last_check_error ?? 'DNS record not found yet')
      }
      if (op === 'primary') toast.success('Primary domain updated')
      if (op === 'remove') { toast.success('Domain removed'); setRemoving(null) }
    },
    onError: (e) => toast.error(toApiError(e).message),
  })
  const add = useMutation({
    mutationFn: () => send<Domain>('post', '/agency/domains', { domain: value }),
    onSuccess: () => { invalidate(); setAdding(false); setValue(''); toast.success('Domain added. Create the DNS record shown to verify it.') },
    onError: (e) => setAddError(toApiError(e).fieldErrors.domain?.[0] ?? toApiError(e).message),
  })
  const copy = (text: string) => navigator.clipboard?.writeText(text).then(() => toast.success('Copied'))

  return (
    <>
      <PageHeader title="Domains" description="Where your website is available. Your platform subdomain always works; add your own domain to use your brand's address."
        actions={<Button icon={<Plus className="size-4" />} disabled={!subscription.plan?.custom_domain_allowed} onClick={() => { setAddError(null); setAdding(true) }}>Add custom domain</Button>} />
      {!subscription.plan?.custom_domain_allowed && <div className="mb-4"><Alert tone="info">Custom domains are not included in your current plan ({subscription.plan?.name ?? 'none'}).</Alert></div>}
      {query.isPending ? <Spinner /> : query.isError ? <Alert>{toApiError(query.error).message}</Alert> : (
        <div className="space-y-4">
          {query.data.map((d) => (
            <Card key={d.id}>
              <div className="flex flex-wrap items-center gap-3">
                <Globe2 className="size-5 text-slate-500" aria-hidden />
                <p className="font-medium text-slate-900">{d.domain}</p>
                {d.is_primary && <Badge tone="blue">Primary</Badge>}
                <Badge tone={d.verified ? 'green' : 'yellow'}>{d.verified ? 'Verified' : 'Pending verification'}</Badge>
                <Badge>{d.type === 'subdomain' ? 'Platform subdomain' : 'Custom'}</Badge>
                <div className="ml-auto flex gap-2">
                  {!d.verified && <Button size="sm" variant="secondary" loading={action.isPending} onClick={() => action.mutate({ d, op: 'verify' })}>Check DNS</Button>}
                  {d.verified && !d.is_primary && <Button size="sm" variant="secondary" onClick={() => action.mutate({ d, op: 'primary' })}>Make primary</Button>}
                  {d.type === 'custom' && <Button size="sm" variant="ghost" className="text-red-600" onClick={() => setRemoving(d)}>Remove</Button>}
                </div>
              </div>
              {d.verification && (
                <div className="mt-4 rounded-lg bg-slate-50 p-4 text-sm">
                  <p className="font-medium text-slate-800">Create this DNS record at your domain provider, then click “Check DNS”:</p>
                  <dl className="mt-3 grid gap-2 sm:grid-cols-[100px_1fr]">
                    <dt className="text-slate-500">Type</dt><dd className="font-mono">{d.verification.type}</dd>
                    <dt className="text-slate-500">Host</dt><dd className="flex items-center gap-2 font-mono break-all">{d.verification.host}<button type="button" aria-label="Copy host" onClick={() => copy(d.verification!.host)}><Copy className="size-4 text-slate-500" /></button></dd>
                    <dt className="text-slate-500">Value</dt><dd className="flex items-center gap-2 font-mono break-all">{d.verification.value}<button type="button" aria-label="Copy value" onClick={() => copy(d.verification!.value)}><Copy className="size-4 text-slate-500" /></button></dd>
                  </dl>
                  <p className="mt-3 text-slate-500">Also point the domain itself (CNAME or A record) at the platform as described in the deployment guide. {d.last_check_error && <span className="text-amber-700">Last check: {d.last_check_error}</span>}</p>
                </div>
              )}
            </Card>
          ))}
        </div>
      )}
      <Modal open={adding} onClose={() => setAdding(false)} title="Add custom domain" footer={<><Button variant="secondary" onClick={() => setAdding(false)}>Cancel</Button><Button loading={add.isPending} onClick={() => add.mutate()}>Add domain</Button></>}>
        <form onSubmit={(e) => { e.preventDefault(); add.mutate() }}>
          <Field label="Domain" error={addError ?? undefined} hint="For example www.youragency.com">{(p) => <Input {...p} value={value} onChange={(e) => setValue(e.target.value)} placeholder="www.youragency.com" />}</Field>
        </form>
      </Modal>
      <ConfirmDialog open={!!removing} title="Remove domain" confirmLabel="Remove" loading={action.isPending} message={<>Your website will stop responding at <strong>{removing?.domain}</strong>.</>}
        onCancel={() => setRemoving(null)} onConfirm={() => removing && action.mutate({ d: removing, op: 'remove' })} />
    </>
  )
}
