import { AxiosError } from 'axios'
import { describe, expect, it } from 'vitest'
import { toApiError } from '../lib/api'
import { readableOn } from '../lib/branding'
import { nullifyEmpty, passwordRule } from '../lib/forms'
import { csvCell } from '../lib/useListParams'
import { slugify } from '../features/platform/shared'

const axiosError = (status: number, data: unknown) =>
  new AxiosError('fail', 'ERR', undefined, {}, { status, data, statusText: '', headers: {}, config: {} as never })

describe('toApiError', () => {
  it('maps Laravel validation errors to field errors', () => {
    const err = toApiError(axiosError(422, { message: 'The email field is required.', errors: { email: ['The email field is required.'] } }))
    expect(err).toMatchObject({ status: 422, message: 'The email field is required.', fieldErrors: { email: ['The email field is required.'] } })
  })
  it('keeps the machine-readable error code', () => {
    expect(toApiError(axiosError(403, { message: 'Nope', code: 'forbidden' })).code).toBe('forbidden')
  })
  it('gives a friendly message for rate limits and network failures', () => {
    expect(toApiError(axiosError(429, {})).message).toMatch(/too many attempts/i)
    expect(toApiError(new AxiosError('Network Error')).message).toMatch(/network error/i)
    expect(toApiError(new Error('x')).status).toBe(0)
  })
})

describe('branding contrast', () => {
  it('chooses readable text colour for the brand colour', () => {
    expect(readableOn('#0f172a')).toBe('#ffffff')
    expect(readableOn('#fde047')).toBe('#0f172a')
    expect(readableOn('not-a-colour')).toBe('#ffffff')
  })
})

describe('form helpers', () => {
  it('turns empty strings into null', () => {
    expect(nullifyEmpty({ a: '', b: 'x', c: 0 })).toEqual({ a: null, b: 'x', c: 0 })
  })
  it('enforces the password rule', () => {
    expect(passwordRule.safeParse('short1').success).toBe(false)
    expect(passwordRule.safeParse('onlyletters').success).toBe(false)
    expect(passwordRule.safeParse('letters12345').success).toBe(true)
  })
  it('suggests URL-safe slugs', () => {
    expect(slugify('  HJS Global Bridge Ltd. ')).toBe('hjs-global-bridge-ltd')
    expect(slugify('Café & Tours')).toBe('cafe-tours')
  })
})

describe('CSV export', () => {
  it('neutralises spreadsheet formulas and quotes special characters', () => {
    expect(csvCell('=HYPERLINK("x")')).toBe(`"'=HYPERLINK(""x"")"`)
    expect(csvCell('+2348000000')).toBe("'+2348000000")
    expect(csvCell('a,b')).toBe('"a,b"')
    expect(csvCell(null)).toBe('')
  })
})
