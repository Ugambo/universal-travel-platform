import { describe, expect, it } from 'vitest'
import { ha } from '../i18n/ha'

/**
 * Every string a customer can see on the website or in their account must have
 * a Hausa entry. Staff-only text inside shared components is listed below: the
 * staff and platform consoles are always shown in English.
 */
const sources = import.meta.glob(
  ['../features/{public,account,auth,bookings,payments,visa,flights,hotels,insurance}/**/*.tsx', '../components/**/*.tsx'],
  { query: '?raw', import: 'default', eager: true },
) as Record<string, string>

const STAFF_ONLY = new Set([
  '. The government fee on the service is indicative: check the current amount before sending. The customer receives a quotation by e-mail and can pay online once they accept it.',
  'None yet. Add the airline booking reference, hotel confirmation number or other supplier references once you have them. They are printed on the booking confirmation',
  'Send quotation',
  'Send the customer a quotation for the fees. They accept it and pay online (or you record a bank transfer) on the linked booking.',
  'The customer has conditions to declare. The insurer must screen them before quoting; undeclared conditions can void cover.',
  "Your listed price at the time of the request; get the insurer's quote before quoting the customer.",
  'Your own listed rate at the time of the request; confirm with the hotel before quoting.',
])
// Files that are staff screens even though they sit next to customer pages.
const STAFF_FILES = /TwoFactorSettings|MyAccountPage/

function keysIn(source: string): string[] {
  const unquote = (s: string) => s.replace(/\\'/g, "'")
  const found: string[] = []
  for (const m of source.matchAll(/\bt\(\s*'((?:[^'\\]|\\.)*)'/g)) found.push(unquote(m[1]))
  for (const m of source.matchAll(/\bt\(\s*"((?:[^"\\]|\\.)*)"/g)) found.push(m[1])
  for (const m of source.matchAll(/\bt\([^()]*?\?\s*'((?:[^'\\]|\\.)*)'\s*:\s*'((?:[^'\\]|\\.)*)'/g)) found.push(unquote(m[1]), unquote(m[2]))
  for (const m of source.matchAll(/\bt\([^()]*?\?\s*"((?:[^"\\]|\\.)*)"\s*:\s*"((?:[^"\\]|\\.)*)"/g)) found.push(m[1], m[2])
  for (const m of source.matchAll(/<Trans text="([^"]+)"/g)) found.push(m[1])
  for (const m of source.matchAll(/<Trans text=\{[^?]*\?\s*'((?:[^'\\]|\\.)*)'\s*:\s*'((?:[^'\\]|\\.)*)'/g)) found.push(unquote(m[1]), unquote(m[2]))
  return found.filter((k) => /[A-Za-z]/.test(k))
}

describe('Hausa coverage', () => {
  it('has a Hausa entry for every customer-facing string', () => {
    const missing = new Set<string>()
    let checked = 0
    for (const [file, source] of Object.entries(sources)) {
      if (STAFF_FILES.test(file)) continue
      for (const key of keysIn(source)) {
        checked += 1
        if (!(key in ha) && !STAFF_ONLY.has(key)) missing.add(`${file.replace('../', '')}: ${key}`)
      }
    }
    expect(checked).toBeGreaterThan(700) // the scan really found the website's text
    expect([...missing]).toEqual([])
  })

  it('keeps every {placeholder} in the Hausa text', () => {
    const names = (s: string) => [...s.matchAll(/\{(\w+)\}/g)].map((m) => m[1]).sort()
    for (const [english, hausa] of Object.entries(ha)) expect(names(hausa), english).toEqual(names(english))
  })
})
