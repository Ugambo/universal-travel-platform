import { useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Link } from 'react-router'
import { ArrowLeft, Pencil, Plus, Trash2 } from 'lucide-react'
import { Alert, Button, ConfirmDialog, DataTable, EmptyState, Field, Input, Modal, PageHeader, Textarea, useToast, type Column } from '../../components/ui'
import { get, send, toApiError } from '../../lib/api'
import type { PackageCategory } from '../../lib/types'

export default function PackageCategoriesPage() {
  const qc = useQueryClient()
  const toast = useToast()
  const [editing, setEditing] = useState<PackageCategory | 'new' | null>(null)
  const [deleting, setDeleting] = useState<PackageCategory | null>(null)
  const [form, setForm] = useState({ name: '', description: '' })
  const query = useQuery({ queryKey: ['package-categories'], queryFn: () => get<PackageCategory[]>('/agency/package-categories') })
  const save = useMutation({
    mutationFn: () => editing && editing !== 'new' ? send('put', `/agency/package-categories/${editing.id}`, form) : send('post', '/agency/package-categories', form),
    onSuccess: () => { toast.success('Category saved'); setEditing(null); qc.invalidateQueries({ queryKey: ['package-categories'] }) },
  })
  const remove = useMutation({
    mutationFn: (c: PackageCategory) => send('delete', `/agency/package-categories/${c.id}`),
    onSuccess: () => { toast.success('Category deleted'); setDeleting(null); qc.invalidateQueries({ queryKey: ['package-categories'] }) },
    onError: (e) => toast.error(toApiError(e).message),
  })
  const open = (c: PackageCategory | 'new') => { setForm(c === 'new' ? { name: '', description: '' } : { name: c.name, description: c.description ?? '' }); save.reset(); setEditing(c) }

  const columns: Column<PackageCategory>[] = [
    { key: 'name', header: 'Name', render: (c) => <div><p className="font-medium text-slate-900">{c.name}</p><p className="text-xs text-slate-500">{c.description}</p></div> },
    { key: 'packages', header: 'Packages', render: (c) => c.packages_count ?? 0 },
    { key: 'actions', header: '', className: 'text-right', render: (c) => (
      <div className="flex justify-end gap-1">
        <Button size="sm" variant="ghost" aria-label={`Edit ${c.name}`} onClick={() => open(c)} icon={<Pencil className="size-4" />} />
        <Button size="sm" variant="ghost" aria-label={`Delete ${c.name}`} onClick={() => setDeleting(c)} icon={<Trash2 className="size-4 text-red-600" />} />
      </div>
    ) },
  ]
  const err = save.error ? toApiError(save.error) : null

  return (
    <>
      <PageHeader title="Package categories" breadcrumbs={<Link to="/admin/packages" className="inline-flex items-center gap-1 hover:underline"><ArrowLeft className="size-4" />Packages</Link>}
        actions={<Button icon={<Plus className="size-4" />} onClick={() => open('new')}>Add category</Button>} />
      {query.isError ? <Alert>{toApiError(query.error).message}</Alert> : (
        <DataTable columns={columns} rows={query.data ?? []} rowKey={(c) => c.id} loading={query.isPending} empty={<EmptyState title="No categories yet" description="Group packages, e.g. City breaks, Safaris, Pilgrimage." />} />
      )}
      <Modal open={editing !== null} onClose={() => setEditing(null)} title={editing === 'new' ? 'Add category' : 'Edit category'}
        footer={<><Button variant="secondary" onClick={() => setEditing(null)}>Cancel</Button><Button loading={save.isPending} onClick={() => save.mutate()}>Save</Button></>}>
        <div className="space-y-4">
          {err && !Object.keys(err.fieldErrors).length && <Alert>{err.message}</Alert>}
          <Field label="Name" required error={err?.fieldErrors.name?.[0]}>{(p) => <Input {...p} value={form.name} maxLength={100} onChange={(e) => setForm({ ...form, name: e.target.value })} />}</Field>
          <Field label="Description" error={err?.fieldErrors.description?.[0]}>{(p) => <Textarea {...p} value={form.description} maxLength={500} onChange={(e) => setForm({ ...form, description: e.target.value })} />}</Field>
        </div>
      </Modal>
      <ConfirmDialog open={!!deleting} title="Delete category" confirmLabel="Delete" loading={remove.isPending}
        message={<>Delete <strong>{deleting?.name}</strong>? Its packages stay, uncategorised.</>} onCancel={() => setDeleting(null)} onConfirm={() => deleting && remove.mutate(deleting)} />
    </>
  )
}
