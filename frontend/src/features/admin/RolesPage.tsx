import { useState } from 'react'
import { useMutation, useQueryClient } from '@tanstack/react-query'
import { Plus } from 'lucide-react'
import { Alert, Badge, Button, Card, ConfirmDialog, Field, Input, Modal, PageHeader, Spinner, useToast } from '../../components/ui'
import { send, toApiError } from '../../lib/api'
import type { Role } from '../../lib/types'
import { useAdmin } from './context'
import { useRoles } from './StaffPage'

function RoleEditor({ role, catalogue, mine, onDone }: { role: Role | null; catalogue: Array<{ key: string; group: string; description: string }>; mine: string[]; onDone: () => void }) {
  const qc = useQueryClient()
  const toast = useToast()
  const [name, setName] = useState(role?.name ?? '')
  const [selected, setSelected] = useState<string[]>(role?.permissions ?? [])
  const [error, setError] = useState<string | null>(null)
  const save = useMutation({
    mutationFn: () => send(role ? 'put' : 'post', role ? `/agency/roles/${role.id}` : '/agency/roles', { name, permissions: selected }),
    onSuccess: () => { toast.success('Role saved'); qc.invalidateQueries({ queryKey: ['roles'] }); onDone() },
    onError: (e) => setError(toApiError(e).message),
  })
  const groups = [...new Set(catalogue.map((p) => p.group))]
  return (
    <div className="space-y-4">
      {error && <Alert>{error}</Alert>}
      <Field label="Role name" required>{(p) => <Input {...p} value={name} onChange={(e) => setName(e.target.value)} />}</Field>
      <div className="grid gap-4 sm:grid-cols-2">
        {groups.map((g) => (
          <fieldset key={g} className="rounded-lg border border-slate-200 p-3">
            <legend className="px-1 text-xs font-semibold uppercase tracking-wider text-slate-500">{g}</legend>
            {catalogue.filter((p) => p.group === g).map((p) => (
              <label key={p.key} className="flex items-start gap-2 py-1 text-sm">
                <input type="checkbox" className="mt-0.5" disabled={!mine.includes(p.key)} checked={selected.includes(p.key)}
                  onChange={(e) => setSelected(e.target.checked ? [...selected, p.key] : selected.filter((k) => k !== p.key))} />
                <span className={mine.includes(p.key) ? '' : 'text-slate-400'}>{p.description}</span>
              </label>
            ))}
          </fieldset>
        ))}
      </div>
      <p className="text-xs text-slate-500">You can only grant permissions you hold yourself.</p>
      <div className="flex justify-end gap-2"><Button variant="secondary" onClick={onDone}>Cancel</Button><Button loading={save.isPending} disabled={!name || !selected.length} onClick={() => save.mutate()}>Save role</Button></div>
    </div>
  )
}

export default function RolesPage() {
  const { can, permissions } = useAdmin()
  const roles = useRoles()
  const qc = useQueryClient()
  const toast = useToast()
  const [editing, setEditing] = useState<Role | null | 'new'>(null)
  const [deleting, setDeleting] = useState<Role | null>(null)
  const remove = useMutation({
    mutationFn: (r: Role) => send('delete', `/agency/roles/${r.id}`),
    onSuccess: () => { toast.success('Role deleted'); setDeleting(null); qc.invalidateQueries({ queryKey: ['roles'] }) },
    onError: (e) => { toast.error(toApiError(e).message); setDeleting(null) },
  })
  const catalogue = roles.data?.meta.permissions ?? []
  const describe = (key: string) => catalogue.find((p) => p.key === key)?.description ?? key

  return (
    <>
      <PageHeader title="Roles & permissions" description="System roles cover common agency jobs. Create custom roles for anything else."
        actions={can('roles.manage') && <Button icon={<Plus className="size-4" />} onClick={() => setEditing('new')}>New custom role</Button>} />
      {roles.isPending ? <Spinner /> : roles.isError ? <Alert>{toApiError(roles.error).message}</Alert> : (
        <div className="grid gap-4 md:grid-cols-2">
          {roles.data.data.map((r) => (
            <Card key={r.id} title={<span className="flex items-center gap-2">{r.name}{r.is_system ? <Badge>System</Badge> : <Badge tone="blue">Custom</Badge>}</span>}
              actions={!r.is_system && can('roles.manage') && <div className="flex gap-1"><Button size="sm" variant="ghost" onClick={() => setEditing(r)}>Edit</Button><Button size="sm" variant="ghost" className="text-red-600" onClick={() => setDeleting(r)}>Delete</Button></div>}>
              {r.description && <p className="mb-3 text-sm text-slate-500">{r.description}</p>}
              <ul className="flex flex-wrap gap-1.5">{r.permissions.map((p) => <li key={p}><Badge tone="gray">{describe(p)}</Badge></li>)}</ul>
            </Card>
          ))}
        </div>
      )}
      <Modal open={editing !== null} onClose={() => setEditing(null)} title={editing === 'new' ? 'New custom role' : 'Edit role'} size="lg">
        {editing !== null && <RoleEditor role={editing === 'new' ? null : editing} catalogue={catalogue} mine={permissions} onDone={() => setEditing(null)} />}
      </Modal>
      <ConfirmDialog open={!!deleting} title="Delete role" confirmLabel="Delete" loading={remove.isPending} message={<>Delete the <strong>{deleting?.name}</strong> role?</>}
        onCancel={() => setDeleting(null)} onConfirm={() => deleting && remove.mutate(deleting)} />
    </>
  )
}
