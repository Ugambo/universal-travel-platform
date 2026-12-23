import { useState } from 'react'
import { keepPreviousData, useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Alert, Badge, Button, Checkbox, ConfirmDialog, EmptyState, Field, Input, Modal, PageHeader, Pagination, Select, Spinner, Textarea, useToast } from '../../components/ui'
import { getPage, send, toApiError } from '../../lib/api'
import { formatDateTime } from '../../lib/format'
import type { Announcement, NoticeLevel } from '../../lib/types'

type Draft = { id?: number; title: string; body: string; level: NoticeLevel; plan_keys: string[]; starts_at: string; ends_at: string }
const blank: Draft = { title: '', body: '', level: 'info', plan_keys: [], starts_at: '', ends_at: '' }
const stateTone = { draft: 'gray', scheduled: 'blue', showing: 'green', ended: 'gray' } as const
const stateLabel = { draft: 'Draft', scheduled: 'Scheduled', showing: 'Showing', ended: 'Ended' }
const levelLabel: Record<NoticeLevel, string> = { info: 'Information', warning: 'Warning', critical: 'Critical' }

/** datetime-local value from an ISO string, in the browser's time zone. */
const toLocal = (iso: string | null | undefined) => {
  if (!iso) return ''
  const d = new Date(iso)
  return new Date(d.getTime() - d.getTimezoneOffset() * 60_000).toISOString().slice(0, 16)
}
const fromLocal = (v: string) => (v ? new Date(v).toISOString() : null)

export default function NoticesPage() {
  const qc = useQueryClient()
  const toast = useToast()
  const [page, setPage] = useState(1)
  const [draft, setDraft] = useState<Draft | null>(null)
  const [errors, setErrors] = useState<Record<string, string>>({})
  const [publishing, setPublishing] = useState<Announcement | null>(null)
  const [sendEmail, setSendEmail] = useState(false)
  const q = useQuery({
    queryKey: ['announcements', page],
    queryFn: () => getPage<Announcement, { plans: Array<{ key: string; name: string }> }>('/admin/announcements', { page }),
    placeholderData: keepPreviousData,
  })
  const refresh = () => qc.invalidateQueries({ queryKey: ['announcements'] })
  const fail = (e: unknown) => toast.error(toApiError(e).message)

  const save = useMutation({
    mutationFn: (d: Draft) => {
      const body = { title: d.title, body: d.body, level: d.level, plan_keys: d.plan_keys.length ? d.plan_keys : null, starts_at: fromLocal(d.starts_at), ends_at: fromLocal(d.ends_at) }
      return d.id ? send<Announcement>('put', `/admin/announcements/${d.id}`, body) : send<Announcement>('post', '/admin/announcements', body)
    },
    onSuccess: () => { toast.success('Notice saved'); setDraft(null); setErrors({}); refresh() },
    onError: (e) => {
      const err = toApiError(e)
      if (Object.keys(err.fieldErrors).length) setErrors(Object.fromEntries(Object.entries(err.fieldErrors).map(([k, v]) => [k.replace(/\.\d+$/, ''), v[0]])))
      else fail(e)
    },
  })
  const publish = useMutation({
    mutationFn: () => send<Announcement>('post', `/admin/announcements/${publishing!.id}/publish`, { send_email: sendEmail }),
    onSuccess: () => { toast.success(sendEmail ? 'Published; e-mails are on their way' : 'Published'); setPublishing(null); setSendEmail(false); refresh() },
    onError: fail,
  })
  const act = useMutation({
    mutationFn: ({ a, op }: { a: Announcement; op: 'end' | 'delete' }) => op === 'end' ? send('post', `/admin/announcements/${a.id}/end`) : send('delete', `/admin/announcements/${a.id}`),
    onSuccess: (_, v) => { toast.success(v.op === 'end' ? 'Notice ended' : 'Draft deleted'); refresh() },
    onError: fail,
  })

  const plans = q.data?.meta.plans ?? []
  const planName = (k: string) => plans.find((p) => p.key === k)?.name ?? k
  const edit = (a: Announcement) => setDraft({ id: a.id, title: a.title, body: a.body, level: a.level, plan_keys: a.plan_keys ?? [], starts_at: toLocal(a.starts_at), ends_at: toLocal(a.ends_at) })

  return (
    <>
      <PageHeader title="Notices" description="System notifications shown to agency staff at the top of their dashboard, optionally e-mailed to each agency."
        actions={<Button onClick={() => { setDraft(blank); setErrors({}) }}>New notice</Button>} />
      {q.isPending ? <Spinner /> : q.isError ? <Alert>{toApiError(q.error).message}</Alert> : q.data.data.length === 0 ? (
        <EmptyState title="No notices yet" description="Use notices for maintenance windows, policy changes or new features." />
      ) : (
        <ul className="space-y-3" aria-label="Notices">
          {q.data.data.map((a) => (
            <li key={a.id} aria-label={a.title} className="rounded-xl border border-slate-200 bg-surface p-4">
              <div className="flex flex-wrap items-start justify-between gap-3">
                <div className="min-w-0">
                  <div className="flex flex-wrap items-center gap-2">
                    <h2 className="font-semibold text-slate-900">{a.title}</h2>
                    <Badge tone={stateTone[a.state ?? 'draft']}>{stateLabel[a.state ?? 'draft']}</Badge>
                    <Badge tone={a.level === 'critical' ? 'red' : a.level === 'warning' ? 'yellow' : 'blue'}>{levelLabel[a.level]}</Badge>
                  </div>
                  <p className="mt-1 line-clamp-2 whitespace-pre-line text-sm text-slate-600">{a.body}</p>
                  <p className="mt-2 text-xs text-slate-500">
                    {a.plan_keys?.length ? `Agencies on ${a.plan_keys.map(planName).join(', ')}` : 'All agencies'}
                    {a.starts_at && ` · from ${formatDateTime(a.starts_at)}`}{a.ends_at && ` · until ${formatDateTime(a.ends_at)}`}
                    {a.published_at && ` · published ${formatDateTime(a.published_at)}`}
                    {a.emailed_at && ` · e-mailed to ${a.emailed_count} agencies`}
                    {a.author && ` · by ${a.author}`}
                  </p>
                </div>
                <div className="flex shrink-0 gap-2">
                  {a.state !== 'ended' && <Button size="sm" variant="secondary" onClick={() => edit(a)}>Edit</Button>}
                  {a.state === 'draft' && <Button size="sm" onClick={() => setPublishing(a)}>Publish</Button>}
                  {a.state === 'draft' && <Button size="sm" variant="ghost" onClick={() => act.mutate({ a, op: 'delete' })}>Delete</Button>}
                  {(a.state === 'showing' || a.state === 'scheduled') && <Button size="sm" variant="ghost" onClick={() => act.mutate({ a, op: 'end' })}>End now</Button>}
                </div>
              </div>
            </li>
          ))}
        </ul>
      )}
      {q.data && q.data.meta.last_page > 1 && <Pagination page={q.data.meta.current_page} lastPage={q.data.meta.last_page} total={q.data.meta.total} onPage={setPage} />}

      <Modal open={draft !== null} onClose={() => setDraft(null)} title={draft?.id ? 'Edit notice' : 'New notice'} size="lg"
        footer={<><Button variant="secondary" onClick={() => setDraft(null)}>Cancel</Button><Button loading={save.isPending} onClick={() => draft && save.mutate(draft)}>Save</Button></>}>
        {draft && (
          <form aria-label="Notice" className="space-y-4" onSubmit={(e) => { e.preventDefault(); save.mutate(draft) }}>
            <Field label="Title" required error={errors.title}>{(p) => <Input {...p} maxLength={160} value={draft.title} onChange={(e) => setDraft({ ...draft, title: e.target.value })} />}</Field>
            <Field label="Message" required error={errors.body}>{(p) => <Textarea {...p} rows={5} maxLength={5000} value={draft.body} onChange={(e) => setDraft({ ...draft, body: e.target.value })} />}</Field>
            <Field label="Importance" error={errors.level}>{(p) => <Select {...p} value={draft.level} onChange={(e) => setDraft({ ...draft, level: e.target.value as NoticeLevel })}>{Object.entries(levelLabel).map(([k, l]) => <option key={k} value={k}>{l}</option>)}</Select>}</Field>
            <fieldset>
              <legend className="mb-2 text-sm font-medium text-slate-700">Show to</legend>
              <p className="mb-2 text-xs text-slate-500">Leave all unticked for every agency.</p>
              <div className="grid grid-cols-2 gap-2">
                {plans.map((p) => <Checkbox key={p.key} label={`${p.name} agencies`} checked={draft.plan_keys.includes(p.key)}
                  onChange={(e) => setDraft({ ...draft, plan_keys: e.target.checked ? [...draft.plan_keys, p.key] : draft.plan_keys.filter((k) => k !== p.key) })} />)}
              </div>
              {errors.plan_keys && <p className="mt-1 text-sm text-red-600">{errors.plan_keys}</p>}
            </fieldset>
            <div className="grid grid-cols-2 gap-3">
              <Field label="Show from" hint="Empty: as soon as it is published" error={errors.starts_at}>{(p) => <Input {...p} type="datetime-local" value={draft.starts_at} onChange={(e) => setDraft({ ...draft, starts_at: e.target.value })} />}</Field>
              <Field label="Show until" hint="Empty: until you end it" error={errors.ends_at}>{(p) => <Input {...p} type="datetime-local" value={draft.ends_at} onChange={(e) => setDraft({ ...draft, ends_at: e.target.value })} />}</Field>
            </div>
          </form>
        )}
      </Modal>
      <ConfirmDialog open={publishing !== null} title="Publish notice" confirmLabel="Publish" tone="primary" loading={publish.isPending}
        message={<div className="space-y-3"><p>“{publishing?.title}” will be shown to {publishing?.plan_keys?.length ? `agencies on ${publishing.plan_keys.map(planName).join(', ')}` : 'every agency'}{publishing?.starts_at ? ` from ${formatDateTime(publishing.starts_at)}` : ''}.</p>
          <Checkbox label="Also e-mail each agency’s contact address" description="Sent once. Later edits are not e-mailed again." checked={sendEmail} onChange={(e) => setSendEmail(e.target.checked)} /></div>}
        onCancel={() => setPublishing(null)} onConfirm={() => publish.mutate()} />
    </>
  )
}
