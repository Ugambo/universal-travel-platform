import { useEffect, useRef } from 'react'
import { useLocation } from 'react-router'
import { siteTitle } from '../../lib/branding'

/**
 * Single-page navigation does not reload the page, so browsers keep the old title and
 * screen readers announce nothing. On every route change this gives the page a title of
 * its own ("<h1> · <site>", unless the page set one itself) and moves focus to the new
 * page's heading, which screen readers then read out. The first load is left alone.
 *
 * Render it before <main>: its effect then resets the title before the page's own
 * effects can set one.
 */
export function RouteAnnouncer() {
  const { pathname } = useLocation()
  const settled = useRef<{ h1: Element | null; text: string | null } | null>(null)

  useEffect(() => {
    const isFirst = settled.current === null
    const main = document.getElementById('main')
    if (!main) return
    const base = siteTitle()
    if (!isFirst && base) document.title = base

    const settle = (force: boolean) => {
      const h1 = main.querySelector('h1')
      const text = h1?.textContent?.trim() || null
      if (!h1 || !text) return false
      // Still the previous page's heading (a lazy page is loading): wait for the new one.
      if (!force && !isFirst && settled.current?.h1 === h1 && settled.current.text === text) return false
      settled.current = { h1, text }
      const name = siteTitle()
      // Only when the page has not named itself (public pages set SEO titles).
      if (name && document.title === name && text !== name) document.title = `${text} · ${name}`
      const active = document.activeElement
      const pageMovedFocus = active !== null && active !== document.body && main.contains(active)
      if (!isFirst && !pageMovedFocus) {
        h1.setAttribute('tabindex', '-1')
        h1.focus({ preventScroll: true })
      }
      return true
    }

    if (settle(false)) return
    if (isFirst) settled.current = { h1: null, text: null }
    const observer = new MutationObserver(() => { if (settle(false)) stop() })
    const timer = window.setTimeout(() => { settle(true); stop() }, 3000)
    const stop = () => { observer.disconnect(); window.clearTimeout(timer) }
    observer.observe(main, { childList: true, subtree: true, characterData: true })
    return stop
  }, [pathname])

  return null
}
