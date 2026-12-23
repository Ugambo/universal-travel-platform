import { useState } from 'react'
import { useForm } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { z } from '../../lib/zod'
import { Alert, Button, Card, Checkbox, Field, Input, PageHeader, Textarea, useToast } from '../../components/ui'
import { applyServerErrors, nullifyEmpty } from '../../lib/forms'
import { toApiError } from '../../lib/api'
import { useAdmin } from './context'
import { useSettingsActions } from './settingsApi'

const url = z.union([z.literal(''), z.url('Enter a full URL starting with https://')]).optional()
const schema = z.object({
  website: z.object({
    title: z.string().max(120).optional(), description: z.string().max(300).optional(), tagline: z.string().max(160).optional(),
    hero_headline: z.string().max(120).optional(), hero_subheadline: z.string().max(300).optional(), about_summary: z.string().max(2000).optional(),
    footer_text: z.string().max(500).optional(), office_hours: z.string().max(200).optional(),
    google_maps_embed_url: z.union([z.literal(''), z.string().startsWith('https://www.google.com/maps/embed', 'Paste the "Embed a map" link from Google Maps')]).optional(),
  }),
  social: z.object({ facebook: url, instagram: url, x: url, linkedin: url, youtube: url, tiktok: url }),
  seo: z.object({ meta_title: z.string().max(70).optional(), meta_description: z.string().max(170).optional(), allow_indexing: z.boolean() }),
})
type Values = z.infer<typeof schema>

export default function ContentPage() {
  const { settings, can } = useAdmin()
  const { save } = useSettingsActions()
  const toast = useToast()
  const [error, setFormError] = useState<string | null>(null)
  const s = settings
  const str = (x: string | null) => x ?? ''
  const { register, handleSubmit, setError, reset, formState: { errors, isSubmitting, isDirty } } = useForm<Values>({
    resolver: zodResolver(schema),
    defaultValues: {
      website: { title: str(s.website.title), description: str(s.website.description), tagline: str(s.website.tagline), hero_headline: str(s.website.hero_headline), hero_subheadline: str(s.website.hero_subheadline), about_summary: str(s.website.about_summary), footer_text: str(s.website.footer_text), office_hours: str(s.website.office_hours), google_maps_embed_url: str(s.website.google_maps_embed_url) },
      social: Object.fromEntries(Object.entries(s.social).map(([k, v]) => [k, str(v)])) as Values['social'],
      seo: { meta_title: str(s.seo.meta_title), meta_description: str(s.seo.meta_description), allow_indexing: s.seo.allow_indexing },
    },
  })

  const onSubmit = handleSubmit(async (v) => {
    setFormError(null)
    try {
      await save({ website: nullifyEmpty(v.website), social: nullifyEmpty(v.social), seo: { ...nullifyEmpty(v.seo), allow_indexing: v.seo.allow_indexing } })
      reset(v)
      toast.success('Website content saved')
    } catch (e) { setFormError(applyServerErrors(e, setError).message) }
  })

  const disabled = !can('content.manage') && !can('settings.manage')
  return (
    <>
    <form onSubmit={onSubmit} noValidate>
      <PageHeader title="Content & SEO" description="Text shown on your public website. Only publish claims you can support (licences, partnerships, years of experience)."
        actions={<Button type="submit" loading={isSubmitting} disabled={!isDirty || disabled}>Save changes</Button>} />
      {error && <div className="mb-4"><Alert>{error}</Alert></div>}
      <fieldset disabled={disabled} className="space-y-6">
        <Card title="Homepage">
          <div className="grid gap-4 sm:grid-cols-2">
            <Field label="Hero headline" error={errors.website?.hero_headline?.message} className="sm:col-span-2">{(p) => <Input {...p} {...register('website.hero_headline')} />}</Field>
            <Field label="Hero supporting text" error={errors.website?.hero_subheadline?.message} className="sm:col-span-2">{(p) => <Textarea {...p} rows={2} {...register('website.hero_subheadline')} />}</Field>
            <Field label="Tagline" error={errors.website?.tagline?.message}>{(p) => <Input {...p} {...register('website.tagline')} />}</Field>
            <Field label="Office hours" error={errors.website?.office_hours?.message} hint="e.g. Mon–Fri 9:00–17:00">{(p) => <Input {...p} {...register('website.office_hours')} />}</Field>
          </div>
        </Card>
        <Card title="About & footer">
          <div className="grid gap-4">
            <Field label="Company profile" error={errors.website?.about_summary?.message} hint="Shown on the homepage and About page. Leave empty to hide the About page.">{(p) => <Textarea {...p} rows={6} {...register('website.about_summary')} />}</Field>
            <Field label="Footer text" error={errors.website?.footer_text?.message}>{(p) => <Textarea {...p} rows={2} {...register('website.footer_text')} />}</Field>
            <Field label="Google Maps embed link" error={errors.website?.google_maps_embed_url?.message} hint="Google Maps → Share → Embed a map → copy the src URL.">{(p) => <Input {...p} {...register('website.google_maps_embed_url')} />}</Field>
          </div>
        </Card>
        <Card title="Social media">
          <div className="grid gap-4 sm:grid-cols-2">
            {(['facebook', 'instagram', 'x', 'linkedin', 'youtube', 'tiktok'] as const).map((k) => (
              <Field key={k} label={k === 'x' ? 'X (Twitter)' : k[0].toUpperCase() + k.slice(1)} error={errors.social?.[k]?.message}>{(p) => <Input {...p} type="url" placeholder="https://" {...register(`social.${k}`)} />}</Field>
            ))}
          </div>
        </Card>
        <Card title="Search engines (SEO)">
          <div className="grid gap-4">
            <Field label="Site title" error={errors.website?.title?.message}>{(p) => <Input {...p} {...register('website.title')} />}</Field>
            <Field label="Meta title" error={errors.seo?.meta_title?.message} hint="Up to 70 characters.">{(p) => <Input {...p} maxLength={70} {...register('seo.meta_title')} />}</Field>
            <Field label="Meta description" error={errors.seo?.meta_description?.message} hint="Up to 170 characters.">{(p) => <Textarea {...p} rows={2} maxLength={170} {...register('seo.meta_description')} />}</Field>
            <Field label="Short site description" error={errors.website?.description?.message}>{(p) => <Textarea {...p} rows={2} {...register('website.description')} />}</Field>
            <Checkbox label="Allow search engines to index my website" {...register('seo.allow_indexing')} />
          </div>
        </Card>
      </fieldset>
    </form>
    <div className="mt-6"><LanguagesCard /></div>
    </>
  )
}

/** Website languages. English is always offered; Hausa adds a switcher to the public site. */
function LanguagesCard() {
  const { settings, can } = useAdmin()
  const { save } = useSettingsActions()
  const toast = useToast()
  const current = settings.localization?.supported_languages ?? ['en']
  const [hausa, setHausa] = useState(current.includes('ha'))
  const [busy, setBusy] = useState(false)
  const allowed = can('settings.manage')
  const changed = hausa !== current.includes('ha')

  const submit = async () => {
    setBusy(true)
    try {
      await save({ localization: { supported_languages: hausa ? ['en', 'ha'] : ['en'] } })
      toast.success(hausa ? 'The website now offers Hausa' : 'The website is English only')
    } catch (e) { toast.error(toApiError(e).message) } finally { setBusy(false) }
  }

  return (
    <Card title="Languages" actions={<Button size="sm" onClick={submit} loading={busy} disabled={!changed || !allowed}>Save languages</Button>}>
      <Checkbox label="Offer the public website in Hausa" checked={hausa} disabled={!allowed} onChange={(e) => setHausa(e.target.checked)}
        description="Visitors get an English / Hausa switcher. Customers who choose Hausa receive their booking, payment and visa e-mails in Hausa. Your own texts above (headline, company profile) are shown as you wrote them. The Hausa translation should be checked by a native speaker before you switch it on." />
      {!allowed && <p className="mt-2 text-sm text-slate-500">Only staff who can manage settings can change this.</p>}
    </Card>
  )
}
