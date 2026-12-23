import { useRef, useState } from 'react'
import { useQueryClient } from '@tanstack/react-query'
import { Camera, Trash2 } from 'lucide-react'
import { Button, useToast } from '../../components/ui'
import { api, ensureCsrf, send, toApiError } from '../../lib/api'
import type { Session } from '../../lib/types'
import { useT } from '../../i18n/core'
import { sessionKey, useSession } from './session'

const sizes = { sm: 'size-9 text-sm', md: 'size-12 text-base', lg: 'size-24 text-3xl' } as const

/** A round profile picture, or the first letter of the name when there is none. */
export function Avatar({ name, url, size = 'sm' }: { name: string; url?: string | null; size?: keyof typeof sizes }) {
  const [broken, setBroken] = useState(false)
  if (url && !broken) {
    return <img src={url} alt="" className={`${sizes[size]} shrink-0 rounded-full object-cover`} onError={() => setBroken(true)} />
  }
  return (
    <span className={`${sizes[size]} flex shrink-0 items-center justify-center rounded-full bg-brand font-semibold text-on-brand`} aria-hidden>
      {name.trim().slice(0, 1).toUpperCase()}
    </span>
  )
}

/** Change or remove the signed-in user's own picture. The server crops it square and removes photo metadata. */
export function ProfilePhoto() {
  const t = useT()
  const toast = useToast()
  const qc = useQueryClient()
  const { data: session } = useSession()
  const input = useRef<HTMLInputElement>(null)
  const [busy, setBusy] = useState(false)
  if (!session) return null
  const user = session.user

  const done = (next: Session, message: string) => {
    qc.setQueryData(sessionKey, next)
    toast.success(message)
  }
  const upload = async (file: File) => {
    setBusy(true)
    try {
      await ensureCsrf()
      const form = new FormData()
      form.append('photo', file)
      const res = await api.post<{ data: Session }>('/auth/avatar', form)
      done(res.data.data, t('Profile picture updated'))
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
      done(await send<Session>('delete', '/auth/avatar'), t('Profile picture removed'))
    } catch (e) {
      toast.error(toApiError(e).message)
    } finally {
      setBusy(false)
    }
  }

  return (
    <div className="flex flex-wrap items-center gap-4">
      <Avatar name={user.name} url={user.avatar_url} size="lg" />
      <div className="space-y-2">
        <div className="flex flex-wrap gap-2">
          <input ref={input} type="file" accept="image/jpeg,image/png,image/webp" className="sr-only" aria-label={t('Choose a profile picture')}
            onChange={(e) => { const file = e.target.files?.[0]; if (file) void upload(file) }} />
          <Button size="sm" variant="secondary" loading={busy} icon={<Camera className="size-4" />} onClick={() => input.current?.click()}>
            {user.avatar_url ? t('Change picture') : t('Add a picture')}
          </Button>
          {user.avatar_url && <Button size="sm" variant="ghost" disabled={busy} icon={<Trash2 className="size-4" />} onClick={() => void remove()}>{t('Remove')}</Button>}
        </div>
        <p className="text-xs text-slate-500">{t('JPG, PNG or WebP. It is cropped to a square.')}</p>
      </div>
    </div>
  )
}
