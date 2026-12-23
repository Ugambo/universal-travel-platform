import { useRef, useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { ImagePlus } from 'lucide-react'
import { Alert, Button, Card, Checkbox, Field, Input, PageHeader, Select, Spinner, useToast } from '../../components/ui'
import { api, ensureCsrf, get, send, toApiError } from '../../lib/api'
import type { PlatformSettingsState } from '../../lib/types'

const timezones = Intl.supportedValuesOf?.('timeZone') ?? ['UTC']
type Draft = Pick<PlatformSettingsState, 'general' | 'branding'>

function LogoUpload({ slot, label, onDone }: { slot: 'logo' | 'favicon'; label: string; onDone: (s: PlatformSettingsState) => void }) {
  const input = useRef<HTMLInputElement>(null)
  const toast = useToast()
  const [busy, setBusy] = useState(false)
  return (
    <>
      <input ref={input} type="file" accept="image/png,image/jpeg,image/webp,image/svg+xml,image/x-icon" className="sr-only" aria-label={`Upload ${label.toLowerCase()}`}
        onChange={async (e) => {
          const file = e.target.files?.[0]
          if (!file) return
          setBusy(true)
          try {
            await ensureCsrf()
            const form = new FormData()
            form.append('slot', slot)
            form.append('file', file)
            const res = await api.post<{ data: { settings: PlatformSettingsState } }>('/admin/settings/branding', form)
            onDone(res.data.data.settings)
            toast.success(`${label} uploaded`)
          } catch (err) {
            toast.error(toApiError(err).message)
          } finally {
            setBusy(false)
            if (input.current) input.current.value = ''
          }
        }} />
      <Button size="sm" variant="secondary" loading={busy} icon={<ImagePlus className="size-4" />} onClick={() => input.current?.click()}>Upload {label.toLowerCase()}</Button>
    </>
  )
}

export default function SettingsPage() {
  const qc = useQueryClient()
  const toast = useToast()
  const q = useQuery({ queryKey: ['platform-settings'], queryFn: () => get<PlatformSettingsState>('/admin/settings') })
  const [draft, setDraft] = useState<Draft | null>(null)
  const [errors, setErrors] = useState<Record<string, string>>({})
  const saved = (s: PlatformSettingsState) => {
    qc.setQueryData(['platform-settings'], s)
    qc.invalidateQueries({ queryKey: ['site'] })
  }
  const save = useMutation({
    mutationFn: (d: Draft) => send<PlatformSettingsState>('put', '/admin/settings', d),
    onSuccess: (s) => { saved(s); setDraft(null); setErrors({}); toast.success('Settings saved') },
    onError: (e) => {
      const err = toApiError(e)
      if (Object.keys(err.fieldErrors).length) setErrors(Object.fromEntries(Object.entries(err.fieldErrors).map(([k, v]) => [k, v[0]])))
      else toast.error(err.message)
    },
  })

  if (q.isPending) return <Spinner />
  if (q.isError) return <Alert>{toApiError(q.error).message}</Alert>
  const d: Draft = draft ?? { general: q.data.general, branding: q.data.branding }
  const setGeneral = (patch: Partial<Draft['general']>) => setDraft({ ...d, general: { ...d.general, ...patch } })
  const setBranding = (patch: Partial<Draft['branding']>) => setDraft({ ...d, branding: { ...d.branding, ...patch } })
  const err = (k: string) => errors[k]

  return (
    <>
      <PageHeader title="Platform settings" description="How the platform presents itself and the defaults it gives new agencies." />
      <form aria-label="Platform settings" className="grid max-w-5xl gap-6 lg:grid-cols-2" onSubmit={(e) => { e.preventDefault(); save.mutate(d) }}>
        <Card title="General">
          <div className="space-y-4">
            <Field label="Platform name" required error={err('general.name')}>{(p) => <Input {...p} maxLength={120} value={d.general.name} onChange={(e) => setGeneral({ name: e.target.value })} />}</Field>
            <Field label="Support e-mail" hint="New support requests are e-mailed here and shown to agencies." error={err('general.support_email')}>{(p) => <Input {...p} type="email" value={d.general.support_email ?? ''} onChange={(e) => setGeneral({ support_email: e.target.value || null })} />}</Field>
            <Field label="Support phone" error={err('general.support_phone')}>{(p) => <Input {...p} value={d.general.support_phone ?? ''} onChange={(e) => setGeneral({ support_phone: e.target.value || null })} />}</Field>
            <div className="grid grid-cols-2 gap-3">
              <Field label="Default time zone" hint="Suggested to new agencies" error={err('general.default_timezone')}>{(p) => <><Input {...p} list="platform-tz" value={d.general.default_timezone} onChange={(e) => setGeneral({ default_timezone: e.target.value })} /><datalist id="platform-tz">{timezones.map((t) => <option key={t} value={t} />)}</datalist></>}</Field>
              <Field label="Default currency" error={err('general.default_currency')}>{(p) => <Select {...p} value={d.general.default_currency} onChange={(e) => setGeneral({ default_currency: e.target.value })}>{q.data.meta.currencies.map((c) => <option key={c}>{c}</option>)}</Select>}</Field>
            </div>
            <Checkbox label="Agencies can register themselves" description="New agencies wait for platform verification before their website goes live." checked={d.general.allow_agency_self_registration} onChange={(e) => setGeneral({ allow_agency_self_registration: e.target.checked })} />
            <Checkbox label="Require two-step sign-in for platform administrators" description="Administrators without it are asked to set it up before they can use the console. Turn it on for your own account first (My account)."
              checked={!!d.general.require_admin_two_factor} onChange={(e) => setGeneral({ require_admin_two_factor: e.target.checked })} />
            {err('general.require_admin_two_factor') && <Alert>{err('general.require_admin_two_factor')}</Alert>}
          </div>
        </Card>
        <Card title="Branding">
          <div className="space-y-4">
            <div className="flex items-center gap-4">
              <div className="flex h-14 w-40 items-center justify-center rounded-lg border border-dashed border-slate-300 bg-slate-50">
                {d.branding.logo_url ? <img src={d.branding.logo_url} alt="Platform logo" className="max-h-12 max-w-36" /> : <span className="text-xs text-slate-500">No logo</span>}
              </div>
              <div className="flex flex-col gap-2">
                <LogoUpload slot="logo" label="Logo" onDone={(s) => { saved(s); setDraft(draft && { ...draft, branding: { ...draft.branding, logo_url: s.branding.logo_url } }) }} />
                {d.branding.logo_url && <Button size="sm" variant="ghost" onClick={() => setBranding({ logo_url: null })}>Remove logo</Button>}
              </div>
            </div>
            <div className="flex items-center gap-4">
              <div className="flex size-14 items-center justify-center rounded-lg border border-dashed border-slate-300 bg-slate-50">
                {d.branding.favicon_url ? <img src={d.branding.favicon_url} alt="Favicon" className="size-8" /> : <span className="text-xs text-slate-500">None</span>}
              </div>
              <LogoUpload slot="favicon" label="Favicon" onDone={(s) => { saved(s); setDraft(draft && { ...draft, branding: { ...draft.branding, favicon_url: s.branding.favicon_url } }) }} />
            </div>
            <div className="grid grid-cols-2 gap-3">
              {(['primary_color', 'accent_color'] as const).map((k) => (
                <Field key={k} label={k === 'primary_color' ? 'Primary colour' : 'Accent colour'} hint="#RRGGBB, or empty for the default" error={err(`branding.${k}`)}>{(p) => (
                  <div className="flex gap-2">
                    <input type="color" aria-label={`${k === 'primary_color' ? 'Primary' : 'Accent'} colour picker`} className="h-10 w-12 cursor-pointer rounded border border-slate-300" value={d.branding[k] ?? '#0f4c81'} onChange={(e) => setBranding({ [k]: e.target.value })} />
                    <Input {...p} value={d.branding[k] ?? ''} placeholder="Default" onChange={(e) => setBranding({ [k]: e.target.value || null })} />
                  </div>
                )}</Field>
              ))}
            </div>
            <p className="text-xs text-slate-500">Used on the platform home page, sign-up, sign-in and this console. Agencies keep their own branding on their websites.</p>
          </div>
        </Card>
        <Card title="Domains" className="lg:col-span-2">
          <dl className="grid gap-3 text-sm sm:grid-cols-2">
            <div><dt className="text-slate-500">Agency subdomains</dt><dd className="font-medium">{'{agency}'}.{q.data.meta.base_domain}</dd></div>
            <div><dt className="text-slate-500">Platform addresses</dt><dd className="font-medium">{q.data.meta.central_domains.join(', ')}</dd></div>
          </dl>
          <p className="mt-2 text-xs text-slate-500">Set by the server configuration (PLATFORM_BASE_DOMAIN, PLATFORM_CENTRAL_DOMAINS); DNS and certificates are managed outside the platform.</p>
        </Card>
        <div className="flex justify-end gap-2 lg:col-span-2">
          {draft && <Button variant="secondary" onClick={() => { setDraft(null); setErrors({}) }}>Discard changes</Button>}
          <Button type="submit" disabled={!draft} loading={save.isPending}>Save settings</Button>
        </div>
      </form>
    </>
  )
}
