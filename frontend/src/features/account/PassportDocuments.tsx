import { useEffect, useRef, useState } from 'react'
import { useQuery } from '@tanstack/react-query'
import { Download, Eye, FileText, ImageUp, Loader2, Lock, Trash2, UserSquare2 } from 'lucide-react'
import { Badge, Button, ConfirmDialog, useToast } from '../../components/ui'
import { api, ensureCsrf, send, toApiError } from '../../lib/api'
import { formatDate } from '../../lib/format'
import { useT } from '../../i18n/core'
import type { Customer, CustomerDocumentInfo, CustomerDocumentType } from '../../lib/types'

const TYPES: CustomerDocumentType[] = ['passport_photo', 'passport_data_page']

const COPY: Record<CustomerDocumentType, { title: string; hint: string; accept: string; formats: string }> = {
  passport_photo: {
    title: 'Passport photo',
    hint: 'A recent colour photo of your face on a plain white or light background, looking straight at the camera, like the one in your passport.',
    accept: 'image/jpeg,image/png,image/webp',
    formats: 'JPG, PNG or WebP.',
  },
  passport_data_page: {
    title: 'Passport data page',
    hint: 'A clear scan or photo of the page with your photo and personal details. All four corners visible, no glare or blur.',
    accept: 'image/jpeg,image/png,image/webp,application/pdf',
    formats: 'JPG, PNG, WebP or PDF.',
  },
}

/** Fetches a private file with the session (and agency header) and gives a browser address for it. */
function useFileUrl(path: string, info: CustomerDocumentInfo | null, enabled: boolean) {
  const query = useQuery({
    queryKey: ['customer-document', path, info?.version],
    queryFn: async () => (await api.get<Blob>(path, { responseType: 'blob' })).data,
    enabled: enabled && !!info,
    staleTime: Infinity,
    gcTime: 60_000,
  })
  const [url, setUrl] = useState<string | null>(null)
  useEffect(() => {
    if (!query.data) { setUrl(null); return }
    const u = URL.createObjectURL(query.data)
    setUrl(u)
    return () => URL.revokeObjectURL(u)
  }, [query.data])
  return { url, loading: query.isFetching, error: query.isError }
}

function DocumentTile({ type, info, base, canView, canChange, subject, onChanged }: {
  type: CustomerDocumentType; info: CustomerDocumentInfo | null; base: string; canView: boolean; canChange: boolean; subject: 'self' | 'customer'; onChanged: (c: Customer) => void
}) {
  const t = useT()
  const toast = useToast()
  const input = useRef<HTMLInputElement>(null)
  const [busy, setBusy] = useState(false)
  const [confirm, setConfirm] = useState(false)
  const copy = COPY[type]
  const path = `${base}/${type}`
  const pdf = info?.mime_type === 'application/pdf'
  const { url, loading, error } = useFileUrl(path, info, canView)

  const upload = async (file: File) => {
    setBusy(true)
    try {
      await ensureCsrf()
      const form = new FormData()
      form.append('file', file)
      const res = await api.post<{ data: Customer }>(path, form)
      onChanged(res.data.data)
      toast.success(info ? t('{name} replaced', { name: t(copy.title) }) : t('{name} uploaded', { name: t(copy.title) }))
    } catch (e) {
      toast.error(toApiError(e).message)
    } finally {
      setBusy(false)
      if (input.current) input.current.value = ''
    }
  }
  const remove = async () => {
    setBusy(true)
    try {
      onChanged(await send<Customer>('delete', path))
      toast.success(t('{name} removed', { name: t(copy.title) }))
      setConfirm(false)
    } catch (e) {
      toast.error(toApiError(e).message)
    } finally {
      setBusy(false)
    }
  }
  const save = () => {
    if (!url) return
    const a = Object.assign(document.createElement('a'), { href: url, download: `${type.replace(/_/g, '-')}.${pdf ? 'pdf' : 'jpg'}` })
    a.click()
  }

  const inputId = `${type}-file`
  return (
    <div className="flex flex-col rounded-xl border border-slate-200 p-4">
      <div className="flex items-start justify-between gap-2">
        <h3 className="text-sm font-semibold text-slate-900">{t(copy.title)}</h3>
        {info ? <Badge tone="green">{t('On file')}</Badge> : <Badge>{t('Not provided')}</Badge>}
      </div>
      {subject === 'self' && <p className="mt-1 text-xs text-slate-500">{t(copy.hint)}</p>}

      <div className={`mt-3 flex items-center justify-center overflow-hidden rounded-lg bg-slate-100 ${type === 'passport_photo' ? 'aspect-[35/45] w-32' : 'aspect-[3/2] w-full'}`}>
        {!info ? (type === 'passport_photo' ? <UserSquare2 className="size-10 text-slate-400" aria-hidden /> : <FileText className="size-10 text-slate-400" aria-hidden />)
          : !canView ? <Lock className="size-6 text-slate-400" aria-label={t('Hidden: needs permission to view sensitive details')} />
          : pdf ? <span className="flex flex-col items-center gap-1 text-xs font-medium text-slate-500"><FileText className="size-10 text-slate-400" aria-hidden />PDF</span>
          : loading && !url ? <Loader2 className="size-6 animate-spin text-slate-400" aria-label={t('Loading')} />
          : error ? <span className="px-2 text-center text-xs text-red-600">{t('Could not load the file.')}</span>
          : url && <img src={url} alt={t(copy.title)} className="size-full object-cover" />}
      </div>
      {info?.uploaded_at && <p className="mt-2 text-xs text-slate-500">{info.uploaded_by === 'staff' ? t('Added by the agency on {date}', { date: formatDate(info.uploaded_at) }) : t('Uploaded on {date}', { date: formatDate(info.uploaded_at) })}</p>}

      <div className="mt-3 flex flex-wrap gap-2">
        {info && canView && url && <>
          <Button size="sm" variant="secondary" icon={<Eye className="size-4" />} onClick={() => window.open(url, '_blank', 'noopener')}>{t('View')}</Button>
          <Button size="sm" variant="ghost" icon={<Download className="size-4" />} onClick={save}>{t('Download')}</Button>
        </>}
        {canChange && <>
          <input ref={input} id={inputId} type="file" accept={copy.accept} className="sr-only" aria-label={t('Choose a file for {name}', { name: t(copy.title) })}
            onChange={(e) => { const f = e.target.files?.[0]; if (f) void upload(f) }} />
          <Button size="sm" variant={info ? 'ghost' : 'primary'} loading={busy} icon={<ImageUp className="size-4" />} onClick={() => input.current?.click()}>{info ? t('Replace') : t('Upload')}</Button>
          {info && <Button size="sm" variant="ghost" className="text-red-600" icon={<Trash2 className="size-4" />} disabled={busy} onClick={() => setConfirm(true)}>{t('Remove')}</Button>}
        </>}
      </div>
      {canChange && <p className="mt-2 text-xs text-slate-500">{t(copy.formats)}</p>}

      <ConfirmDialog open={confirm} title={t('Remove {name}?', { name: t(copy.title) })} loading={busy} confirmLabel={t('Remove')}
        message={t('The file is deleted. You can upload a new one at any time.')} onConfirm={remove} onCancel={() => setConfirm(false)} />
    </div>
  )
}

/**
 * Passport photo and passport data page. Used by the customer on their profile ("self") and by
 * agency staff on the customer record ("customer"), where opening needs customers.view_sensitive
 * and changing needs customers.manage as well. The server enforces both.
 */
export function PassportDocuments({ customer, base, canView = true, canChange = true, subject = 'self', onChanged }: {
  customer: Customer; base: string; canView?: boolean; canChange?: boolean; subject?: 'self' | 'customer'; onChanged?: (c: Customer) => void
}) {
  const t = useT()
  const [docs, setDocs] = useState(customer.documents)
  useEffect(() => setDocs(customer.documents), [customer.documents])
  const changed = (c: Customer) => { setDocs(c.documents); onChanged?.(c) }
  return (
    <div>
      <div className="grid gap-4 sm:grid-cols-2">
        {TYPES.map((type) => (
          <DocumentTile key={type} type={type} info={docs?.[type] ?? null} base={base} canView={canView} canChange={canChange} subject={subject} onChanged={changed} />
        ))}
      </div>
      <p className="mt-3 flex items-start gap-2 text-xs text-slate-500"><Lock className="mt-0.5 size-3.5 shrink-0" aria-hidden />
        {subject === 'self'
          ? t('Kept privately. Only you and authorised staff of the agency can open these files. Location details are removed from photos.')
          : 'Only staff allowed to see sensitive customer details can open these files. Every upload and removal is recorded in the audit log.'}
      </p>
    </div>
  )
}
