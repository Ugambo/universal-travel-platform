import { useState } from 'react'
import { Controller, useForm } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { z } from '../../lib/zod'
import { keepPreviousData, useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Pencil, Plus, Search, Star, Trash2 } from 'lucide-react'
import { Alert, Badge, Button, Checkbox, ConfirmDialog, DataTable, EmptyState, Field, Input, Modal, PageHeader, Pagination, Select, Textarea, useToast, type Column } from '../../components/ui'
import { getPage, send, toApiError } from '../../lib/api'
import { applyServerErrors, nullifyEmpty } from '../../lib/forms'
import { useListParams } from '../../lib/useListParams'
import type { Destination } from '../../lib/types'
import { fromLines, GalleryField, ImageField, toLines } from './ImageField'

const schema = z.object({
  name: z.string().trim().min(1, 'Required').max(150),
  slug: z.string().regex(/^([a-z0-9]+(-[a-z0-9]+)*)?$/, 'Lowercase letters, numbers and hyphens').max(150).optional(),
  country_code: z.string().regex(/^[A-Za-z]{2}$/, '2-letter country code'),
  city: z.string().max(120).optional(),
  scope: z.enum(['', 'domestic', 'international']).optional(),
  summary: z.string().max(500).optional(),
  description: z.string().max(20000).optional(),
  featured_image_url: z.string().nullable().optional(),
  gallery: z.array(z.string()),
  attractions: z.string().optional(),
  best_season: z.string().max(150).optional(),
  travel_info: z.string().max(10000).optional(),
  seo_title: z.string().max(70).optional(),
  seo_description: z.string().max(170).optional(),
  is_featured: z.boolean(),
  status: z.enum(['draft', 'published']),
})
type Values = z.infer<typeof schema>

function DestinationForm({ destination, onDone }: { destination: Destination | null; onDone: () => void }) {
  const qc = useQueryClient()
  const toast = useToast()
  const [formError, setFormError] = useState<string | null>(null)
  const d = destination
  const { register, control, handleSubmit, setError, formState: { errors, isSubmitting } } = useForm<Values>({
    resolver: zodResolver(schema),
    defaultValues: {
      name: d?.name ?? '', slug: d?.slug ?? '', country_code: d?.country_code ?? '', city: d?.city ?? '', scope: d?.scope ?? '',
      summary: d?.summary ?? '', description: d?.description ?? '', featured_image_url: d?.featured_image_url ?? null, gallery: d?.gallery ?? [],
      attractions: toLines(d?.attractions), best_season: d?.best_season ?? '', travel_info: d?.travel_info ?? '',
      seo_title: d?.seo_title ?? '', seo_description: d?.seo_description ?? '', is_featured: d?.is_featured ?? false, status: d?.status ?? 'draft',
    },
  })

  const onSubmit = handleSubmit(async (v) => {
    setFormError(null)
    const body: Record<string, unknown> = { ...nullifyEmpty(v), attractions: fromLines(v.attractions), country_code: v.country_code.toUpperCase() }
    if (!v.scope) delete body.scope
    if (!v.slug) delete body.slug
    try {
      await send(d ? 'put' : 'post', d ? `/agency/destinations/${d.id}` : '/agency/destinations', body)
      await qc.invalidateQueries({ queryKey: ['destinations'] })
      toast.success(d ? 'Destination updated' : 'Destination created')
      onDone()
    } catch (e) {
      const err = applyServerErrors(e, setError)
      if (!Object.keys(err.fieldErrors).length) setFormError(err.message)
    }
  })

  return (
    <form onSubmit={onSubmit} noValidate className="grid gap-4 sm:grid-cols-2">
      {formError && <div className="sm:col-span-2"><Alert>{formError}</Alert></div>}
      <Field label="Name" error={errors.name?.message} required>{(p) => <Input {...p} {...register('name')} />}</Field>
      <Field label="URL slug" error={errors.slug?.message} hint="Leave empty to generate from the name">{(p) => <Input {...p} {...register('slug')} />}</Field>
      <Field label="Country (ISO code)" error={errors.country_code?.message} required>{(p) => <Input {...p} maxLength={2} {...register('country_code')} />}</Field>
      <Field label="City" error={errors.city?.message}>{(p) => <Input {...p} {...register('city')} />}</Field>
      <Field label="Type" hint="Automatic: compared with your agency's country">{(p) => <Select {...p} {...register('scope')}><option value="">Automatic</option><option value="domestic">Domestic</option><option value="international">International</option></Select>}</Field>
      <Field label="Best time to visit" error={errors.best_season?.message}>{(p) => <Input {...p} {...register('best_season')} />}</Field>
      <Field label="Summary" error={errors.summary?.message} className="sm:col-span-2">{(p) => <Textarea {...p} rows={2} {...register('summary')} />}</Field>
      <Field label="Description" error={errors.description?.message} className="sm:col-span-2">{(p) => <Textarea {...p} rows={5} {...register('description')} />}</Field>
      <Field label="Attractions" hint="One per line" className="sm:col-span-2">{(p) => <Textarea {...p} rows={3} {...register('attractions')} />}</Field>
      <Field label="Travel information" hint="Visa, health, currency, climate…" className="sm:col-span-2">{(p) => <Textarea {...p} rows={3} {...register('travel_info')} />}</Field>
      <div className="sm:col-span-2"><Controller control={control} name="featured_image_url" render={({ field }) => <ImageField label="Featured image" value={field.value} onChange={field.onChange} />} /></div>
      <div className="sm:col-span-2"><Controller control={control} name="gallery" render={({ field }) => <GalleryField label="Gallery" value={field.value} onChange={field.onChange} />} /></div>
      <Field label="SEO title" error={errors.seo_title?.message} hint="Up to 70 characters">{(p) => <Input {...p} maxLength={70} {...register('seo_title')} />}</Field>
      <Field label="SEO description" error={errors.seo_description?.message} hint="Up to 170 characters">{(p) => <Input {...p} maxLength={170} {...register('seo_description')} />}</Field>
      <Field label="Status">{(p) => <Select {...p} {...register('status')}><option value="draft">Draft (hidden)</option><option value="published">Published</option></Select>}</Field>
      <div className="self-end pb-2"><Checkbox label="Feature on the home page" {...register('is_featured')} /></div>
      <div className="flex justify-end gap-2 sm:col-span-2"><Button variant="secondary" onClick={onDone}>Cancel</Button><Button type="submit" loading={isSubmitting}>{d ? 'Save changes' : 'Create destination'}</Button></div>
    </form>
  )
}

export default function DestinationsPage() {
  const qc = useQueryClient()
  const toast = useToast()
  const list = useListParams({ sort: 'sort_order', filters: ['status'] })
  const [editing, setEditing] = useState<Destination | 'new' | null>(null)
  const [deleting, setDeleting] = useState<Destination | null>(null)
  const query = useQuery({ queryKey: ['destinations', list.query], queryFn: () => getPage<Destination>('/agency/destinations', list.query), placeholderData: keepPreviousData })
  const remove = useMutation({
    mutationFn: (d: Destination) => send('delete', `/agency/destinations/${d.id}`),
    onSuccess: () => { toast.success('Destination deleted'); setDeleting(null); qc.invalidateQueries({ queryKey: ['destinations'] }) },
    onError: (e) => toast.error(toApiError(e).message),
  })

  const columns: Column<Destination>[] = [
    { key: 'name', header: 'Destination', sortable: true, render: (d) => (
      <div className="flex items-center gap-3">
        {d.featured_image_url ? <img src={d.featured_image_url} alt="" className="size-10 rounded-lg object-cover" /> : <div className="size-10 rounded-lg bg-slate-100" />}
        <div><p className="font-medium text-slate-900">{d.name} {d.is_featured && <Star className="inline size-3.5 fill-amber-400 text-amber-400" aria-label="Featured" />}</p><p className="text-xs text-slate-500">/{d.slug}</p></div>
      </div>
    ) },
    { key: 'country', header: 'Location', render: (d) => <span>{[d.city, d.country_code].filter(Boolean).join(', ')} <span className="text-xs text-slate-500">· {d.scope}</span></span> },
    { key: 'packages', header: 'Packages', render: (d) => d.packages_count ?? 0 },
    { key: 'status', header: 'Status', render: (d) => <Badge tone={d.status === 'published' ? 'green' : 'gray'}>{d.status}</Badge> },
    { key: 'actions', header: '', className: 'text-right', render: (d) => (
      <div className="flex justify-end gap-1">
        <Button size="sm" variant="ghost" aria-label={`Edit ${d.name}`} onClick={() => setEditing(d)} icon={<Pencil className="size-4" />} />
        <Button size="sm" variant="ghost" aria-label={`Delete ${d.name}`} onClick={() => setDeleting(d)} icon={<Trash2 className="size-4 text-red-600" />} />
      </div>
    ) },
  ]

  return (
    <>
      <PageHeader title="Destinations" description="Places shown on your website. Packages can be linked to a destination." actions={<Button icon={<Plus className="size-4" />} onClick={() => setEditing('new')}>Add destination</Button>} />
      <div className="mb-4 flex flex-wrap gap-3">
        <div className="relative w-full max-w-sm"><Search className="pointer-events-none absolute left-3 top-2.5 size-4 text-slate-500" /><Input aria-label="Search destinations" className="pl-9" placeholder="Search" value={list.search} onChange={(e) => list.setSearch(e.target.value)} /></div>
        <Select aria-label="Filter by status" className="w-40" value={list.query.status ?? ''} onChange={(e) => list.setFilter('status', e.target.value || null)}><option value="">All</option><option value="published">Published</option><option value="draft">Draft</option></Select>
      </div>
      {query.isError ? <Alert>{toApiError(query.error).message}</Alert> : (
        <>
          <DataTable columns={columns} rows={query.data?.data ?? []} rowKey={(d) => d.id} sort={list.query.sort} onSort={list.setSort} loading={query.isPending}
            empty={<EmptyState title="No destinations yet" description="Add the places you arrange travel to." />} />
          {query.data && <Pagination page={query.data.meta.current_page} lastPage={query.data.meta.last_page} total={query.data.meta.total} onPage={list.setPage} />}
        </>
      )}
      <Modal open={editing !== null} onClose={() => setEditing(null)} title={editing === 'new' ? 'Add destination' : 'Edit destination'} size="lg">
        {editing !== null && <DestinationForm destination={editing === 'new' ? null : editing} onDone={() => setEditing(null)} />}
      </Modal>
      <ConfirmDialog open={!!deleting} title="Delete destination" confirmLabel="Delete" loading={remove.isPending}
        message={<>Delete <strong>{deleting?.name}</strong>? Packages linked to it stay, without a destination.</>}
        onCancel={() => setDeleting(null)} onConfirm={() => deleting && remove.mutate(deleting)} />
    </>
  )
}
