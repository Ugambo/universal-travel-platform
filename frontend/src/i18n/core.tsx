import { createContext, Fragment, useContext, useMemo, type ReactNode } from 'react'

/**
 * Translation core, shared by the website, the customer account and the UI kit.
 * English text is the key; a missing translation shows the English text.
 * Staff and platform consoles are wrapped in <EnglishOnly>, so shared components
 * stay English there whatever the visitor chose on the website.
 */
export type Lang = 'en' | 'ha'
export const LANGUAGE_NAMES: Record<Lang, string> = { en: 'English', ha: 'Hausa' }

type Vars = Record<string, string | number>
export type Translate = (text: string, vars?: Vars) => string

export function translate(dictionary: Record<string, string> | null, text: string, vars?: Vars): string {
  const template = dictionary?.[text] ?? text
  return vars ? template.replace(/\{(\w+)\}/g, (m, k: string) => (k in vars ? String(vars[k]) : m)) : template
}

export interface LanguageState { lang: Lang; offered: Lang[]; setLang: (lang: Lang) => void; t: Translate }

const english: LanguageState = { lang: 'en', offered: ['en'], setLang: () => {}, t: (text, vars) => translate(null, text, vars) }

export const LanguageContext = createContext<LanguageState>(english)

export function useLanguage(): LanguageState {
  return useContext(LanguageContext)
}

/** The translate function for the current website language. */
export function useT(): Translate {
  return useContext(LanguageContext).t
}

/** Keeps a subtree (the staff and platform consoles) in English. */
export function EnglishOnly({ children }: { children: ReactNode }) {
  const value = useMemo(() => english, [])
  return <LanguageContext.Provider value={value}>{children}</LanguageContext.Provider>
}

/** A translated sentence with React nodes (links, bold values) in its {placeholders}. */
export function Trans({ text, values }: { text: string; values: Record<string, ReactNode> }) {
  const t = useT()
  return <>{t(text).split(/(\{\w+\})/).map((part, i) => {
    const key = /^\{(\w+)\}$/.exec(part)?.[1]
    return <Fragment key={i}>{key && key in values ? values[key] : part}</Fragment>
  })}</>
}
