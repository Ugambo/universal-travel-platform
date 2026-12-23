import { useRef, useState } from 'react'
import { ImagePlus, X } from 'lucide-react'
import { Button, useToast } from '../../components/ui'
import { api, ensureCsrf, toApiError } from '../../lib/api'

async function uploadImage(file: File): Promise<string> {
  await ensureCsrf()
  const form = new FormData()
  form.append('file', file)
  const res = await api.post<{ data: { url: string } }>('/agency/media', form)
  return res.data.data.url
}

function Picker({ label, onFiles, multiple }: { label: string; onFiles: (files: File[]) => Promise<void>; multiple?: boolean }) {
  const input = useRef<HTMLInputElement>(null)
  const [busy, setBusy] = useState(false)
  return (
    <>
      <input ref={input} type="file" accept="image/png,image/jpeg,image/webp" multiple={multiple} className="sr-only" aria-label={label}
        onChange={async (e) => {
          const files = Array.from(e.target.files ?? [])
          if (!files.length) return
          setBusy(true)
          try { await onFiles(files) } finally { setBusy(false); if (input.current) input.current.value = '' }
        }} />
      <Button size="sm" variant="secondary" loading={busy} icon={<ImagePlus className="size-4" />} onClick={() => input.current?.click()}>{label}</Button>
    </>
  )
}

/** Single image (e.g. featured image). Value is the uploaded file's URL. */
export function ImageField({ label, value, onChange }: { label: string; value: string | null | undefined; onChange: (url: string | null) => void }) {
  const toast = useToast()
  return (
    <div>
      <p className="mb-1 text-sm font-medium text-slate-700">{label}</p>
      <div className="flex items-center gap-3">
        {value ? <img src={value} alt="" className="h-20 w-28 rounded-lg object-cover ring-1 ring-slate-200" /> : <div className="flex h-20 w-28 items-center justify-center rounded-lg bg-slate-100 text-xs text-slate-600">No image</div>}
        <div className="flex flex-col gap-2">
          <Picker label={value ? 'Replace image' : 'Upload image'} onFiles={async ([f]) => {
            try { onChange(await uploadImage(f)) } catch (e) { toast.error(toApiError(e).fieldErrors.file?.[0] ?? toApiError(e).message) }
          }} />
          {value && <Button size="sm" variant="ghost" onClick={() => onChange(null)}>Remove</Button>}
        </div>
      </div>
    </div>
  )
}

export function GalleryField({ label, value, onChange, max = 20 }: { label: string; value: string[]; onChange: (urls: string[]) => void; max?: number }) {
  const toast = useToast()
  return (
    <div>
      <p className="mb-1 text-sm font-medium text-slate-700">{label}</p>
      <ul className="flex flex-wrap gap-3">
        {value.map((url, i) => (
          <li key={url} className="relative">
            <img src={url} alt={`Gallery image ${i + 1}`} className="h-20 w-28 rounded-lg object-cover ring-1 ring-slate-200" />
            <button type="button" aria-label={`Remove gallery image ${i + 1}`} onClick={() => onChange(value.filter((u) => u !== url))} className="absolute -right-2 -top-2 rounded-full bg-surface p-1 shadow ring-1 ring-slate-200 hover:bg-red-50"><X className="size-3 text-red-600" /></button>
          </li>
        ))}
      </ul>
      {value.length < max && (
        <div className="mt-2">
          <Picker label="Add images" multiple onFiles={async (files) => {
            const urls: string[] = []
            for (const f of files.slice(0, max - value.length)) {
              try { urls.push(await uploadImage(f)) } catch (e) { toast.error(`${f.name}: ${toApiError(e).fieldErrors.file?.[0] ?? toApiError(e).message}`) }
            }
            onChange([...value, ...urls])
          }} />
        </div>
      )}
    </div>
  )
}

/** Newline-separated text <-> string list helpers for list fields. */
export const toLines = (list: string[] | null | undefined) => (list ?? []).join('\n')
export const fromLines = (text: string | undefined) => (text ?? '').split('\n').map((l) => l.trim()).filter(Boolean)
