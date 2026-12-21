import { useRef, useState } from 'react'
import { useForm, useWatch } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { z } from '../../lib/zod'
import { ImageUp } from 'lucide-react'
import { Alert, Button, Card, Field, Input, PageHeader, Select, useToast } from '../../components/ui'
import { contrastRatio, readableOn } from '../../lib/branding'
import { applyServerErrors, } from '../../lib/forms'
import { toApiError } from '../../lib/api'
import { useAdmin } from './context'
import { useSettingsActions } from './settingsApi'

const hex = z.string().regex(/^#[0-9a-fA-F]{6}$/, 'Use a hex colour like #0F4C81')
const schema = z.object({ primary_color: hex, secondary_color: hex, accent_color: hex, background_color: hex, text_color: hex, font_family: z.string() })
type Values = z.infer<typeof schema>
const fonts = ['Inter', 'Poppins', 'Manrope', 'DM Sans', 'Nunito', 'Playfair Display', 'Lora', 'system-ui']
const colorFields: Array<[keyof Values, string]> = [['primary_color', 'Primary'], ['secondary_color', 'Secondary'], ['accent_color', 'Accent'], ['background_color', 'Background'], ['text_color', 'Text']]

function UploadSlot({ label, slot, url, hint }: { label: string; slot: 'logo' | 'logo_dark' | 'favicon' | 'hero'; url: string | null; hint: string }) {
  const { can } = useAdmin()
  const { upload } = useSettingsActions()
  const toast = useToast()
  const input = useRef<HTMLInputElement>(null)
  const [busy, setBusy] = useState(false)
  const onFile = async (file?: File) => {
    if (!file) return
    if (file.size > 4 * 1024 * 1024) return toast.error('Images must be 4 MB or smaller.')
    setBusy(true)
    try { await upload(slot, file); toast.success(`${label} updated`) } catch (e) { toast.error(toApiError(e).fieldErrors.file?.[0] ?? toApiError(e).message) } finally { setBusy(false); if (input.current) input.current.value = '' }
  }
  return (
    <div className="flex items-center gap-4 rounded-xl border border-slate-200 p-4">
      <div className="flex size-16 shrink-0 items-center justify-center overflow-hidden rounded-lg bg-slate-100">
        {url ? <img src={url} alt={`${label} preview`} className="max-h-full max-w-full object-contain" /> : <ImageUp className="size-6 text-slate-500" aria-hidden />}
      </div>
      <div className="flex-1"><p className="font-medium text-slate-900">{label}</p><p className="text-xs text-slate-500">{hint}</p></div>
      <input ref={input} type="file" accept="image/png,image/jpeg,image/webp,image/svg+xml,image/x-icon" className="hidden" onChange={(e) => onFile(e.target.files?.[0])} aria-label={`Upload ${label}`} />
      <Button variant="secondary" size="sm" loading={busy} disabled={!can('appearance.manage')} onClick={() => input.current?.click()}>Upload</Button>
    </div>
  )
}

export default function BrandingPage() {
  const { settings, agency } = useAdmin()
  const { save } = useSettingsActions()
  const toast = useToast()
  const [error, setFormError] = useState<string | null>(null)
  const b = settings.branding
  const { register, handleSubmit, control, setValue, setError, formState: { errors, isSubmitting, isDirty }, reset } = useForm<Values>({
    resolver: zodResolver(schema),
    defaultValues: { primary_color: b.primary_color, secondary_color: b.secondary_color, accent_color: b.accent_color, background_color: b.background_color, text_color: b.text_color, font_family: b.font_family },
  })
  const v = useWatch({ control })

  const onSubmit = handleSubmit(async (values) => {
    setFormError(null)
    try { await save({ branding: values }); reset(values); toast.success('Appearance saved') } catch (e) { setFormError(applyServerErrors(e, setError).message) }
  })

  return (
    <>
      <PageHeader title="Appearance" description="Your brand identity, applied across your website, customer portal and documents." />
      <div className="grid gap-6 lg:grid-cols-2">
        <div className="space-y-6">
          <Card title="Logos & images">
            <div className="space-y-3">
              <UploadSlot label="Logo" slot="logo" url={b.logo_url} hint="PNG, SVG or WebP. Shown in the header." />
              <UploadSlot label="Logo for dark backgrounds" slot="logo_dark" url={b.logo_dark_url} hint="Optional light version." />
              <UploadSlot label="Favicon" slot="favicon" url={b.favicon_url} hint="Square image, 64×64 or larger." />
              <UploadSlot label="Homepage hero image" slot="hero" url={settings.website.hero_image_url} hint="Wide photo (at least 1920×1080). Use images you have the rights to." />
            </div>
          </Card>
          <form onSubmit={onSubmit} noValidate>
            <Card title="Colours & typography">
              {error && <div className="mb-4"><Alert>{error}</Alert></div>}
              <div className="grid gap-4 sm:grid-cols-2">
                {colorFields.map(([key, label]) => (
                  <Field key={key} label={label} error={errors[key]?.message}>{(p) => (
                    <div className="flex gap-2">
                      <input type="color" aria-label={`${label} colour picker`} className="h-9 w-12 cursor-pointer rounded border border-slate-300" value={(v[key] as string) || '#000000'} onChange={(e) => setValue(key, e.target.value, { shouldDirty: true, shouldValidate: true })} />
                      <Input {...p} {...register(key)} />
                    </div>
                  )}</Field>
                ))}
                <Field label="Font">{(p) => <Select {...p} {...register('font_family')}>{fonts.map((f) => <option key={f}>{f}</option>)}</Select>}</Field>
              </div>
              <div className="mt-5 flex justify-end"><Button type="submit" loading={isSubmitting} disabled={!isDirty}>Save appearance</Button></div>
            </Card>
          </form>
        </div>
        <Card title="Preview">
          <div className="overflow-hidden rounded-xl border border-slate-200" style={{ background: v.background_color, color: v.text_color, fontFamily: v.font_family === 'system-ui' ? 'system-ui' : `"${v.font_family}", system-ui` }}>
            <div className="flex items-center justify-between px-4 py-3" style={{ borderBottom: '1px solid #e2e8f0' }}>
              {b.logo_url ? <img src={b.logo_url} alt="" className="h-6" /> : <strong>{agency.name}</strong>}
              <span className="rounded-md px-3 py-1 text-xs font-medium" style={{ background: v.primary_color, color: readableOn(v.primary_color ?? '#000000') }}>Sign in</span>
            </div>
            <div className="px-5 py-10" style={{ background: `linear-gradient(135deg, ${v.secondary_color}, ${v.primary_color})`, color: '#fff' }}>
              <p className="text-2xl font-bold">{settings.website.hero_headline || agency.name}</p>
              <p className="mt-2 text-sm opacity-85">{settings.website.hero_subheadline}</p>
              <span className="mt-4 inline-block rounded-md px-4 py-2 text-sm font-medium" style={{ background: v.accent_color, color: readableOn(v.accent_color ?? '#ffffff') }}>Request options</span>
            </div>
            <div className="p-5 text-sm">Body text in your chosen colours and font. <span style={{ color: v.primary_color }} className="font-medium">Links use the primary colour.</span></div>
          </div>
          {v.primary_color && readableOn(v.primary_color) === '#0f172a' && <p className="mt-3 text-xs text-amber-700">Your primary colour is light, so dark text is used on buttons for readability.</p>}
          <ContrastWarnings text={v.text_color} background={v.background_color} primary={v.primary_color} />
        </Card>
      </div>
    </>
  )
}

/**
 * WCAG 2.1 AA asks for 4.5:1 between normal text and its background. Agencies choose
 * their own colours, so this only warns; it does not refuse a choice.
 */
function ContrastWarnings({ text, background, primary }: { text?: string | null; background?: string | null; primary?: string | null }) {
  const bg = background || '#ffffff'
  const checks = [
    { label: 'Body text on the background', ratio: text ? contrastRatio(text, bg) : null },
    { label: 'Links (primary colour) on the background', ratio: primary ? contrastRatio(primary, bg) : null },
  ].filter((c): c is { label: string; ratio: number } => c.ratio !== null && c.ratio < 4.5)
  if (checks.length === 0) return null
  return (
    <div role="status" className="mt-3 rounded-lg bg-amber-50 p-3 text-xs text-amber-800">
      <p className="font-medium">Some text may be hard to read</p>
      <ul className="mt-1 list-disc pl-4">
        {checks.map((c) => <li key={c.label}>{c.label}: contrast {c.ratio.toFixed(1)}:1, below the recommended 4.5:1 (WCAG 2.1 AA).</li>)}
      </ul>
    </div>
  )
}
