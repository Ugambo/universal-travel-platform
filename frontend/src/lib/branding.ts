import type { Branding } from './types'

const FONT_URLS: Record<string, string> = {
  Inter: 'Inter:wght@400;500;600;700',
  Poppins: 'Poppins:wght@400;500;600;700',
  Manrope: 'Manrope:wght@400;500;600;700',
  'Playfair Display': 'Playfair+Display:wght@500;600;700',
  Lora: 'Lora:wght@400;500;600;700',
  'DM Sans': 'DM+Sans:wght@400;500;600;700',
  Nunito: 'Nunito:wght@400;600;700',
}

/** WCAG relative luminance of a #rrggbb colour, or null when it is not one. */
function luminance(hex: string): number | null {
  const m = /^#?([0-9a-f]{6})$/i.exec(hex)
  if (!m) return null
  const n = parseInt(m[1], 16)
  const lin = (c: number) => {
    const v = c / 255
    return v <= 0.03928 ? v / 12.92 : ((v + 0.055) / 1.055) ** 2.4
  }
  return 0.2126 * lin((n >> 16) & 255) + 0.7152 * lin((n >> 8) & 255) + 0.0722 * lin(n & 255)
}

/** WCAG contrast ratio of two #rrggbb colours (1 to 21), or null if either is invalid. */
export function contrastRatio(a: string, b: string): number | null {
  const la = luminance(a)
  const lb = luminance(b)
  if (la === null || lb === null) return null
  return (Math.max(la, lb) + 0.05) / (Math.min(la, lb) + 0.05)
}

/** White or near-black, whichever reads better on the given colour (WCAG). */
export function readableOn(hex: string): '#ffffff' | '#0f172a' {
  const L = luminance(hex)
  if (L === null) return '#ffffff'
  return (1.05 / (L + 0.05)) >= ((L + 0.05) / 0.05) ? '#ffffff' : '#0f172a'
}

export function applyBranding(branding: Partial<Branding> | null | undefined, root: HTMLElement = document.documentElement) {
  if (!branding) return
  const set = (name: string, value?: string | null) => value && root.style.setProperty(name, value)
  set('--brand-primary', branding.primary_color)
  set('--brand-secondary', branding.secondary_color)
  set('--brand-accent', branding.accent_color)
  set('--brand-background', branding.background_color)
  set('--brand-text', branding.text_color)
  if (branding.primary_color) set('--brand-on-primary', readableOn(branding.primary_color))
  if (branding.accent_color) set('--brand-on-accent', readableOn(branding.accent_color))

  const font = branding.font_family
  if (font && font !== 'system-ui') {
    set('--brand-font', `"${font}", ui-sans-serif, system-ui, sans-serif`)
    const id = 'brand-font'
    const href = `https://fonts.googleapis.com/css2?family=${FONT_URLS[font] ?? encodeURIComponent(font)}&display=swap`
    let link = document.getElementById(id) as HTMLLinkElement | null
    if (!link) {
      link = Object.assign(document.createElement('link'), { id, rel: 'stylesheet' })
      document.head.appendChild(link)
    }
    if (link.href !== href) link.href = href
  } else if (font === 'system-ui') {
    set('--brand-font', 'ui-sans-serif, system-ui, sans-serif')
  }

  if (branding.favicon_url) {
    const icon = document.querySelector<HTMLLinkElement>('link[rel="icon"]')
    if (icon) icon.href = branding.favicon_url
  }
}

let baseTitle = ''

/** The site's own title (agency, console or platform name), without a page name. */
export function siteTitle(): string {
  return baseTitle
}

/**
 * `site` names the whole site or console (true: the same as `title`); page titles are
 * built from it ("About us · <site>").
 */
export function setDocumentMeta({ title, description, noindex, site }: { title?: string; description?: string | null; noindex?: boolean; site?: string | true }) {
  if (site) baseTitle = site === true ? (title ?? baseTitle) : site
  if (title) document.title = title
  let desc = document.querySelector<HTMLMetaElement>('meta[name="description"]')
  if (description !== undefined) {
    // The server-rendered head omits the tag when a page has no description.
    if (!desc) {
      desc = Object.assign(document.createElement('meta'), { name: 'description' })
      document.head.appendChild(desc)
    }
    desc.content = description ?? ''
  }
  let robots = document.querySelector<HTMLMetaElement>('meta[name="robots"]')
  if (noindex) {
    if (!robots) {
      robots = Object.assign(document.createElement('meta'), { name: 'robots' })
      document.head.appendChild(robots)
    }
    robots.content = 'noindex, nofollow'
  } else robots?.remove()
}
