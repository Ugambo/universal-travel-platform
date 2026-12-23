import { createContext, useCallback, useContext, useEffect, useMemo, useState, type ReactNode } from 'react'
import { useQueryClient } from '@tanstack/react-query'
import { send } from '../lib/api'
import { useSite } from '../features/site/SiteProvider'
import { ha } from './ha'

/**
 * Website languages. English text is the key; a missing translation shows the
 * English text, so untranslated pages still work. Hausa: ./ha.ts (to be
 * reviewed by a native speaker). Staff and platform screens stay in English.
 */
export type Lang = 'en' | 'ha'
export const LANGUAGE_NAMES: Record<Lang, string> = { en: 'English', ha: 'Hausa' }
const DICTIONARIES: Record<Exclude<Lang, 'en'>, Record<string, string>> = { ha }
const STORAGE_KEY = 'utp.lang'

type Vars = Record<string, string | number>
export type Translate = (text: string, vars?: Vars) => string

function translate(lang: Lang, text: string, vars?: Vars): string {
  const template = lang === 'en' ? text : DICTIONARIES[lang][text] ?? text
  return vars ? template.replace(/\{(\w+)\}/g, (m, k: string) => (k in vars ? String(vars[k]) : m)) : template
}

interface LanguageState { lang: Lang; offered: Lang[]; setLang: (lang: Lang) => void; t: Translate }

const LanguageContext = createContext<LanguageState>({ lang: 'en', offered: ['en'], setLang: () => {}, t: (text, vars) => translate('en', text, vars) })

function initial(offered: Lang[]): Lang {
  const fromUrl = new URLSearchParams(window.location.search).get('lang')
  let stored: string | null = null
  try { stored = localStorage.getItem(STORAGE_KEY) } catch { /* storage unavailable */ }
  const wanted = (fromUrl ?? stored) as Lang | null
  return wanted && offered.includes(wanted) ? wanted : 'en'
}

export function LanguageProvider({ children }: { children: ReactNode }) {
  const site = useSite()
  const qc = useQueryClient()
  const offered = useMemo<Lang[]>(() => {
    const chosen = site.kind === 'agency' ? site.settings.localization?.supported_languages ?? [] : []
    return ['en', ...(['ha'] as const).filter((l) => chosen.includes(l))]
  }, [site])
  const [chosen, setChosen] = useState<Lang>(() => initial(offered))
  const lang: Lang = offered.includes(chosen) ? chosen : 'en'

  useEffect(() => { document.documentElement.lang = lang }, [lang])

  const setLang = useCallback((next: Lang) => {
    setChosen(next)
    try { localStorage.setItem(STORAGE_KEY, next) } catch { /* storage unavailable */ }
    // A signed-in customer's e-mails follow the language they browse in.
    const session = qc.getQueryData<{ user?: { type?: string } }>(['session'])
    if (session?.user?.type === 'customer') void send('put', '/customer/profile', { locale: next }).catch(() => {})
  }, [qc])

  const t = useCallback<Translate>((text, vars) => translate(lang, text, vars), [lang])
  const value = useMemo(() => ({ lang, offered, setLang, t }), [lang, offered, setLang, t])
  return <LanguageContext.Provider value={value}>{children}</LanguageContext.Provider>
}

export function useLanguage(): LanguageState {
  return useContext(LanguageContext)
}

/** The translate function for the current website language. */
export function useT(): Translate {
  return useContext(LanguageContext).t
}

/** A switcher shown only when the agency offers more than one language. */
export function LanguageSwitcher({ className }: { className?: string }) {
  const { lang, offered, setLang } = useLanguage()
  if (offered.length < 2) return null
  return (
    <div role="group" aria-label="Language / Harshe" className={className}>
      {offered.map((l) => (
        <button key={l} type="button" lang={l} aria-pressed={lang === l} onClick={() => setLang(l)}
          className={lang === l ? 'rounded-md bg-brand/10 px-2 py-1 text-xs font-semibold text-brand' : 'rounded-md px-2 py-1 text-xs font-medium text-slate-500 hover:text-slate-900'}>
          {LANGUAGE_NAMES[l]}
        </button>
      ))}
    </div>
  )
}
