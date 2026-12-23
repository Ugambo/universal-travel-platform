import { useCallback, useEffect, useMemo, useState, type ReactNode } from 'react'
import { useQueryClient } from '@tanstack/react-query'
import { send } from '../lib/api'
import { useSite } from '../features/site/SiteProvider'
import { useSession } from '../features/auth/session'
import { LANGUAGE_NAMES, LanguageContext, translate, useLanguage, type Lang, type Translate } from './core'

export { EnglishOnly, LANGUAGE_NAMES, useLanguage, useT, type Lang, type Translate } from './core'

/**
 * Website languages. Hausa text lives in ./ha.ts (to be reviewed by a native
 * speaker) and is only downloaded by visitors who choose Hausa.
 */
const STORAGE_KEY = 'utp.lang'
const loaders: Record<Exclude<Lang, 'en'>, () => Promise<Record<string, string>>> = {
  ha: () => import('./ha').then((m) => m.ha),
}

function stored(): string | null {
  try { return localStorage.getItem(STORAGE_KEY) } catch { return null }
}

function remember(lang: Lang) {
  try { localStorage.setItem(STORAGE_KEY, lang) } catch { /* storage unavailable */ }
}

function initial(offered: Lang[]): Lang {
  const fromUrl = new URLSearchParams(window.location.search).get('lang') as Lang | null
  // A shared ?lang= link keeps the language for the rest of the visit.
  if (fromUrl && offered.includes(fromUrl)) { remember(fromUrl); return fromUrl }
  const saved = stored() as Lang | null
  return saved && offered.includes(saved) ? saved : 'en'
}

export function LanguageProvider({ children }: { children: ReactNode }) {
  const site = useSite()
  const qc = useQueryClient()
  const offered = useMemo<Lang[]>(() => {
    const chosen = site.kind === 'agency' ? site.settings.localization?.supported_languages ?? [] : []
    return ['en', ...(['ha'] as const).filter((l) => chosen.includes(l))]
  }, [site])
  const [chosen, setChosen] = useState<Lang>(() => initial(offered))
  // A signed-in customer who chose a language on another device starts in it here,
  // unless this browser already has a choice of its own.
  const session = useSession().data
  const profileLang = session?.user.type === 'customer' ? session.locale as Lang | null | undefined : null
  useEffect(() => {
    if (profileLang && offered.includes(profileLang) && stored() === null) { setChosen(profileLang); remember(profileLang) }
  }, [profileLang, offered])
  const [dictionaries, setDictionaries] = useState<Partial<Record<Lang, Record<string, string>>>>({})
  const lang: Lang = offered.includes(chosen) ? chosen : 'en'

  useEffect(() => {
    if (lang === 'en' || dictionaries[lang]) return
    let live = true
    void loaders[lang]().then((d) => { if (live) setDictionaries((all) => ({ ...all, [lang]: d })) })
    return () => { live = false }
  }, [lang, dictionaries])

  const setLang = useCallback((next: Lang) => {
    setChosen(next)
    remember(next)
    // A signed-in customer's e-mails follow the language they browse in.
    const session = qc.getQueryData<{ user?: { type?: string } }>(['session'])
    if (session?.user?.type === 'customer') void send('put', '/customer/profile', { locale: next }).catch(() => {})
  }, [qc])

  const dictionary = lang === 'en' ? null : dictionaries[lang] ?? null
  const t = useCallback<Translate>((text, vars) => translate(dictionary, text, vars), [dictionary])
  const value = useMemo(() => ({ lang, offered, setLang, t }), [lang, offered, setLang, t])
  return <LanguageContext.Provider value={value}>{children}</LanguageContext.Provider>
}

/** A switcher shown only when the agency offers more than one language. */
export function LanguageSwitcher({ className }: { className?: string }) {
  const { lang, offered, setLang } = useLanguage()
  if (offered.length < 2) return null
  return (
    <div role="group" aria-label="Language / Harshe" className={className}>
      {offered.map((l) => (
        <button key={l} type="button" lang={l} aria-pressed={lang === l} onClick={() => setLang(l)}
          className={lang === l ? 'rounded-md bg-brand-soft px-2 py-1 text-xs font-semibold text-brand-ink' : 'rounded-md px-2 py-1 text-xs font-medium text-slate-500 hover:text-slate-900'}>
          {LANGUAGE_NAMES[l]}
        </button>
      ))}
    </div>
  )
}
