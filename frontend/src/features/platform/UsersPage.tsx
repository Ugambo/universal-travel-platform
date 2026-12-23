import { useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Alert, Badge, Button, ConfirmDialog, DataTable, Field, Input, Modal, PageHeader, Select, useToast, type Column } from '../../components/ui'
import { api, send, toApiError } from '../../lib/api'
import { formatDateTime } from '../../lib/format'
import type { PlatformRoleInfo, PlatformUser } from '../../lib/types'

type Invite = { name: string; email: string; role: string }

export default function UsersPage() {
  const qc = useQueryClient()
  const toast = useToast()
  const q = useQuery({ queryKey: ['platform-users'], queryFn: async () => (await api.get<{ data: PlatformUser[]; meta: { roles: PlatformRoleInfo[] } }>('/admin/users')).data })
  const [invite, setInvite] = useState<Invite | null>(null)
  const [inviteErrors, setInviteErrors] = useState<Record<string, string>>({})
  const [editing, setEditing] = useState<PlatformUser | null>(null)
  const [role, setRole] = useState('')
  const refresh = () => qc.invalidateQueries({ queryKey: ['platform-users'] })
  const fail = (e: unknown) => toast.error(toApiError(e).message)

  const create = useMutation({
    mutationFn: (body: Invite) => send<PlatformUser>('post', '/admin/users', body),
    onSuccess: (u) => { toast.success(`Invitation sent to ${u.email}`); setInvite(null); setInviteErrors({}); refresh() },
    onError: (e) => {
      const err = toApiError(e)
      if (Object.keys(err.fieldErrors).length) setInviteErrors(Object.fromEntries(Object.entries(err.fieldErrors).map(([k, v]) => [k, v[0]])))
      else if (err.code === 'email_taken') setInviteErrors({ email: err.message })
      else fail(e)
    },
  })
  const update = useMutation({
    mutationFn: ({ id, body }: { id: number; body: Record<string, string> }) => send<PlatformUser>('put', `/admin/users/${id}`, body),
    onSuccess: () => { toast.success('Saved'); setEditing(null); refresh() },
    onError: fail,
  })
  const resend = useMutation({
    mutationFn: (u: PlatformUser) => send('post', `/admin/users/${u.id}/invitation`),
    onSuccess: () => toast.success('Invitation sent again'),
    onError: fail,
  })

  const [resetting, setResetting] = useState<PlatformUser | null>(null)
  const resetTwoFactor = useMutation({
    mutationFn: (u: PlatformUser) => send('delete', `/admin/users/${u.id}/two-factor`),
    onSuccess: () => { toast.success('Two-step sign-in was reset'); setResetting(null); refresh() },
    onError: (e) => { setResetting(null); fail(e) },
  })

  const roles = q.data?.meta.roles ?? []
  const columns: Column<PlatformUser>[] = [
    { key: 'name', header: 'Administrator', render: (u) => <div><p className="font-medium text-slate-900">{u.name}{u.is_you && <span className="ml-2 text-xs font-normal text-slate-500">(you)</span>}</p><p className="text-xs text-slate-500">{u.email}</p></div> },
    { key: 'role', header: 'Role', render: (u) => u.role?.name ?? '—' },
    { key: 'status', header: 'Status', render: (u) => u.status === 'suspended' ? <Badge tone="red">Suspended</Badge> : u.invitation_pending ? <Badge tone="yellow">Invitation sent</Badge> : <Badge tone="green">Active</Badge> },
    { key: 'two_factor', header: 'Two-step', render: (u) => u.two_factor_enabled ? <Badge tone="green">On</Badge> : <Badge tone="gray">Off</Badge> },
    { key: 'last_login_at', header: 'Last sign-in', render: (u) => <span className="text-sm">{u.last_login_at ? formatDateTime(u.last_login_at) : 'Never'}</span> },
    { key: 'actions', header: '', render: (u) => !u.is_you && (
      <div className="flex justify-end gap-2">
        {u.invitation_pending && u.status === 'active' && <Button size="sm" variant="ghost" loading={resend.isPending && resend.variables?.id === u.id} onClick={() => resend.mutate(u)}>Resend invitation</Button>}
        {u.two_factor_enabled && <Button size="sm" variant="ghost" onClick={() => setResetting(u)}>Reset two-step</Button>}
        <Button size="sm" variant="secondary" onClick={() => { setEditing(u); setRole(u.role?.key ?? '') }}>Change role</Button>
        <Button size="sm" variant={u.status === 'active' ? 'ghost' : 'secondary'} loading={update.isPending && update.variables?.id === u.id && 'status' in update.variables.body}
          onClick={() => update.mutate({ id: u.id, body: { status: u.status === 'active' ? 'suspended' : 'active' } })}>{u.status === 'active' ? 'Suspend' : 'Reactivate'}</Button>
      </div>
    ) },
  ]

  return (
    <>
      <PageHeader title="Administrators" description="People who run the platform. Each signs in with their own account; agency staff accounts are separate."
        actions={<Button onClick={() => setInvite({ name: '', email: '', role: roles.find((r) => r.key !== 'platform_super_admin')?.key ?? roles[0]?.key ?? '' })}>Invite administrator</Button>} />
      {q.isError ? <Alert>{toApiError(q.error).message}</Alert> : <DataTable columns={columns} rows={q.data?.data ?? []} rowKey={(u) => u.id} loading={q.isPending} />}
      <div className="mt-8 grid gap-4 md:grid-cols-2">
        {roles.map((r) => (
          <div key={r.key} className="rounded-xl border border-slate-200 bg-surface p-4 text-sm">
            <p className="font-medium text-slate-900">{r.name}</p>
            <p className="mt-1 text-slate-600">{r.description}</p>
            <p className="mt-2 text-xs text-slate-500">{r.permissions.length} permissions: {r.permissions.map((p) => p.replace('platform.', '')).join(', ')}</p>
          </div>
        ))}
      </div>

      <Modal open={invite !== null} onClose={() => setInvite(null)} title="Invite administrator"
        footer={<><Button variant="secondary" onClick={() => setInvite(null)}>Cancel</Button><Button loading={create.isPending} onClick={() => invite && create.mutate(invite)}>Send invitation</Button></>}>
        {invite && (
          <form aria-label="Invite administrator" className="space-y-4" onSubmit={(e) => { e.preventDefault(); create.mutate(invite) }}>
            <Field label="Name" required error={inviteErrors.name}>{(p) => <Input {...p} value={invite.name} onChange={(e) => setInvite({ ...invite, name: e.target.value })} />}</Field>
            <Field label="E-mail" required error={inviteErrors.email}>{(p) => <Input {...p} type="email" value={invite.email} onChange={(e) => setInvite({ ...invite, email: e.target.value })} />}</Field>
            <Field label="Role" required error={inviteErrors.role}>{(p) => <Select {...p} value={invite.role} onChange={(e) => setInvite({ ...invite, role: e.target.value })}>{roles.map((r) => <option key={r.key} value={r.key}>{r.name}</option>)}</Select>}</Field>
            <p className="text-xs text-slate-500">They receive a link to set their password. The link expires after an hour; you can send it again.</p>
          </form>
        )}
      </Modal>
      <Modal open={editing !== null} onClose={() => setEditing(null)} title={`Role of ${editing?.name ?? ''}`}
        footer={<><Button variant="secondary" onClick={() => setEditing(null)}>Cancel</Button><Button loading={update.isPending} disabled={role === editing?.role?.key} onClick={() => editing && update.mutate({ id: editing.id, body: { role } })}>Save role</Button></>}>
        <Field label="Role">{(p) => <Select {...p} value={role} onChange={(e) => setRole(e.target.value)}>{roles.map((r) => <option key={r.key} value={r.key}>{r.name}</option>)}</Select>}</Field>
        <p className="mt-2 text-sm text-slate-600">{roles.find((r) => r.key === role)?.description}</p>
      </Modal>
      <ConfirmDialog open={!!resetting} title="Reset two-step sign-in" confirmLabel="Reset" loading={resetTwoFactor.isPending}
        message={<>Turn off two-step sign-in for <strong>{resetting?.name}</strong>? Only when they lost their phone and recovery codes and you have confirmed it is really them.</>}
        onConfirm={() => resetting && resetTwoFactor.mutate(resetting)} onCancel={() => setResetting(null)} />
    </>
  )
}
