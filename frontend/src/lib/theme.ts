import { useCallback, useEffect, useSyncExternalStore } from 'react'

/** Colour theme: the visitor's choice, remembered in this browser. 'system' follows the device setting. */
export type ThemePreference = 'light' | 'dark' | 'system'
export const THEME_KEY = 'utp-theme'

const listeners = new Set<() => void>()
const media = () => (typeof window !== 'undefined' && window.matchMedia ? window.matchMedia('(prefers-color-scheme: dark)') : null)

export function themePreference(): ThemePreference {
  try {
    const v = localStorage.getItem(THEME_KEY)
    return v === 'light' || v === 'dark' ? v : 'system'
  } catch { return 'system' }
}

export function isDark(pref: ThemePreference = themePreference()): boolean {
  return pref === 'dark' || (pref === 'system' && !!media()?.matches)
}

/** Puts the theme on <html>. A brief class lets colours fade instead of flashing. */
export function applyTheme(pref: ThemePreference = themePreference(), animate = false) {
  const root = document.documentElement
  if (animate) {
    root.classList.add('theme-fade')
    window.setTimeout(() => root.classList.remove('theme-fade'), 250)
  }
  root.classList.toggle('dark', isDark(pref))
}

export function setThemePreference(pref: ThemePreference) {
  try {
    if (pref === 'system') localStorage.removeItem(THEME_KEY)
    else localStorage.setItem(THEME_KEY, pref)
  } catch { /* storage blocked: still applies for this page */ }
  applyTheme(pref, true)
  listeners.forEach((l) => l())
}

function subscribe(listener: () => void) {
  listeners.add(listener)
  const mq = media()
  const onChange = () => { if (themePreference() === 'system') applyTheme('system', true); listener() }
  mq?.addEventListener?.('change', onChange)
  return () => { listeners.delete(listener); mq?.removeEventListener?.('change', onChange) }
}

export function useTheme() {
  const pref = useSyncExternalStore(subscribe, themePreference, () => 'system' as ThemePreference)
  const dark = useSyncExternalStore(subscribe, () => isDark(), () => false)
  useEffect(() => { applyTheme(pref) }, [pref])
  const cycle = useCallback(() => setThemePreference(pref === 'light' ? 'dark' : pref === 'dark' ? 'system' : 'light'), [pref])
  return { preference: pref, dark, setPreference: setThemePreference, cycle }
}
