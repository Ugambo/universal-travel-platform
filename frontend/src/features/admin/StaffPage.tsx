import { useState } from 'react'
import { useForm } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { z } from '../../lib/zod'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { UserPlus } from 'lucide-react'
import { Alert, Badge, Button, ConfirmDialog, DataTable, Field, Input, Modal, PageHeader, Select, statusTone, useToast, type Column } from '../../components/ui'
import { api, get, send, toApiError } from '../../lib/api'
import { applyServerErrors } from '../../lib/forms'
import type { Role, StaffMember } from '../../lib/types'
import { useSession } from '../auth/session'
import { useAdmin } from './context'

const schema = z.object({ name: z.string().trim().min(1, 'Required').max(255), email: z.email('Invalid e-mail'), role_id: z.string().min(1, 'Choose a role'), job_title: z.string().max(120).optional() })
type Values = z.infer<typeof schema>

export function useRoles() {
  return useQuery({ queryKey: ['roles'], queryFn: () => api.get<{ data: Role[]; meta: { permissions: Array<{ key: string; group: string; description: string }> } }>('/agency/roles').then((r) => r.data) })
}

export default function StaffPage() {
  const { can, subscription } = useAdmin()
  const { data: session } = useSession()
  const qc = useQueryClient()
  const toast = useToast()
  const [inviting, setInviting] = useState(false)
  const [removing, setRemoving] = useState<StaffMember | null>(null)
  const [resetting, setResetting] = useState<StaffMember | null>(null)
  const [formError, setFormError] = useState<string | null>(null)
  const staff = useQuery({ queryKey: ['staff'], queryFn: () => get<StaffMember[]>('/agency/staff') })
  const roles = useRoles()
  const canManage = can('staff.manage')
  const { register, handleSubmit, reset, setError, formState: { errors, isSubmitting } } = useForm<Values>({ resolver: zodResolver(schema) })

  const update = useMutation({
    mutationFn: ({ id, data }: { id: number; data: Record<string, unknown> }) => send('put', `/agency/staff/${id}`, data),
    onSuccess: () => { toast.success('Staff member updated'); qc.invalidateQueries({ queryKey: ['staff'] }) },
    onError: (e) => toast.error(toApiError(e).message),
  })
  const remove = useMutation({
    mutationFn: (m: StaffMember) => send('delete', `/agency/staff/${m.id}`),
    onSuccess: () => { toast.success('Staff member removed'); setRemoving(null); qc.invalidateQueries({ queryKey: ['staff'] }) },
    onError: (e) => toast.error(toApiError(e).message),
  })

  const resetTwoFactor = useMutation({
    mutationFn: (m: StaffMember) => send('delete', `/agency/staff/${m.id}/two-factor`),
    onSuccess: () => { toast.success('Two-step sign-in was reset'); setResetting(null); qc.invalidateQueries({ queryKey: ['staff'] }) },
    onError: (e) => { toast.error(toApiError(e).message); setResetting(null) },
  })

  const onInvite = handleSubmit(async (v) => {
    setFormError(null)
    try {
      await send('post', '/agency/staff', { ...v, role_id: Number(v.role_id) })
      toast.success(`Invitation sent to ${v.email}`)
      qc.invalidateQueries({ queryKey: ['staff'] })
      reset(); setInviting(false)
    } catch (e) {
      const err = applyServerErrors(e, setError)
      if (!Object.keys(err.fieldErrors).length) setFormError(err.message)
    }
  })

  const isSelf = (m: StaffMember) => m.user.id === session?.user.id
  const columns: Column<StaffMember>[] = [
    { key: 'name', header: 'Name', render: (m) => <div><p className="font-medium text-slate-900">{m.user.name}{isSelf(m) && <span className="ml-2 text-xs text-slate-500">(you)</span>}</p><p className="text-xs text-slate-500">{m.user.email}</p></div> },
    { key: 'role', header: 'Role', render: (m) => canManage && !isSelf(m) ? (
      <Select aria-label={`Role for ${m.user.name}`} className="w-52" value={m.role.id} onChange={(e) => update.mutate({ id: m.id, data: { role_id: Number(e.target.value) } })}>
        {roles.data?.data.map((r) => <option key={r.id} value={r.id}>{r.name}</option>)}
      </Select>
    ) : m.role.name },
    { key: 'job_title', header: 'Job title', render: (m) => m.job_title ?? '—' },
    { key: 'status', header: 'Status', render: (m) => <Badge tone={statusTone(m.status)}>{m.status}</Badge> },
    { key: 'two_factor', header: 'Two-step', render: (m) => m.user.two_factor_enabled ? <Badge tone="green">On</Badge> : <Badge tone="gray">Off</Badge> },
    { key: 'last', header: 'Last sign-in', render: (m) => m.user.last_login_at ? new Date(m.user.last_login_at).toLocaleString() : 'Never' },
    ...(canManage ? [{ key: 'actions', header: '', className: 'text-right', render: (m: StaffMember) => isSelf(m) ? null : (
      <div className="flex justify-end gap-1">
        <Button size="sm" variant="ghost" onClick={() => update.mutate({ id: m.id, data: { status: m.status === 'disabled' ? 'active' : 'disabled' } })}>{m.status === 'disabled' ? 'Enable' : 'Disable'}</Button>
        {m.user.two_factor_enabled && <Button size="sm" variant="ghost" onClick={() => setResetting(m)}>Reset two-step</Button>}
        <Button size="sm" variant="ghost" className="text-red-600" onClick={() => setRemoving(m)}>Remove</Button>
      </div>
    ) }] : []),
  ]

  const limit = subscription.plan?.max_staff
  return (
    <>
      <PageHeader title="Staff" description={limit ? `Your plan includes up to ${limit} staff accounts.` : 'Manage who can access your agency dashboard.'}
        actions={canManage && <Button icon={<UserPlus className="size-4" />} onClick={() => { setFormError(null); setInviting(true) }}>Invite staff</Button>} />
      {staff.isError ? <Alert>{toApiError(staff.error).message}</Alert> : <DataTable columns={columns} rows={staff.data ?? []} rowKey={(m) => m.id} loading={staff.isPending} />}
      <Modal open={inviting} onClose={() => setInviting(false)} title="Invite a staff member">
        <form onSubmit={onInvite} noValidate className="space-y-4">
          {formError && <Alert>{formError}</Alert>}
          <Field label="Full name" error={errors.name?.message} required>{(p) => <Input {...p} {...register('name')} />}</Field>
          <Field label="E-mail" error={errors.email?.message} hint="They'll receive a link to set their password." required>{(p) => <Input {...p} type="email" {...register('email')} />}</Field>
          <Field label="Role" error={errors.role_id?.message} required>{(p) => (
            <Select {...p} {...register('role_id')} defaultValue=""><option value="" disabled>Choose a role</option>{roles.data?.data.map((r) => <option key={r.id} value={r.id}>{r.name}</option>)}</Select>
          )}</Field>
          <Field label="Job title" error={errors.job_title?.message}>{(p) => <Input {...p} {...register('job_title')} />}</Field>
          <div className="flex justify-end gap-2"><Button variant="secondary" onClick={() => setInviting(false)}>Cancel</Button><Button type="submit" loading={isSubmitting}>Send invitation</Button></div>
        </form>
      </Modal>
      <ConfirmDialog open={!!resetting} title="Reset two-step sign-in" confirmLabel="Reset" loading={resetTwoFactor.isPending}
        message={<>Turn off two-step sign-in for <strong>{resetting?.user.name}</strong>? Do this only when they lost their phone and their recovery codes, and you have confirmed it is really them (in person or by phone). They can sign in with their password and should set it up again straight away.</>}
        onConfirm={() => resetting && resetTwoFactor.mutate(resetting)} onCancel={() => setResetting(null)} />
      <ConfirmDialog open={!!removing} title="Remove staff member" confirmLabel="Remove" loading={remove.isPending} message={<>Remove <strong>{removing?.user.name}</strong> from this agency? They will lose access immediately.</>}
        onCancel={() => setRemoving(null)} onConfirm={() => removing && remove.mutate(removing)} />
    </>
  )
}
