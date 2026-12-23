import { screen, waitFor, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import type { Customer, CustomerDocumentInfo } from '../lib/types'
import { agencySite, customerSession, fakeServer } from './server'
import { renderApp } from './renderApp'

beforeEach(() => {
  localStorage.clear()
  sessionStorage.clear()
  // jsdom has no object URLs; the page only needs an address to put in the preview.
  URL.createObjectURL = vi.fn(() => 'blob:preview-1')
  URL.revokeObjectURL = vi.fn()
})
afterEach(() => vi.restoreAllMocks())

const onFile: CustomerDocumentInfo = { mime_type: 'image/jpeg', size: 48210, uploaded_by: 'customer', uploaded_at: '2026-12-24T09:00:00Z', version: 'abc123' }
const profile = (documents: Customer['documents']): Customer => ({
  id: 4, reference: 'CUS-1', first_name: 'Amina', last_name: 'Bello', full_name: 'Amina Bello', email: 'amina@example.test', phone: null, country_code: 'NG', city: 'Katsina',
  date_of_birth: null, nationality: 'NG', passport_number: null, passport_expiry: null, nin: null, marketing_opt_in: false, text_updates: false, locale: 'en',
  status: 'active', source: 'website', notes: null, has_portal_account: true, created_at: '', updated_at: '', documents,
} as Customer)

describe('passport documents', () => {
  it('lets a customer upload, preview and remove their passport photo, keeping unsaved details', async () => {
    const empty = { passport_photo: null, passport_data_page: null }
    const s = fakeServer().on('GET /site', [200, { data: agencySite }]).on('GET /auth/me', [200, { data: customerSession() }])
      .on('GET /customer/profile', [200, { data: profile(empty) }])
      .on('POST /customer/documents/passport_photo', [200, { data: profile({ passport_photo: onFile, passport_data_page: null }) }])
      .on('GET /customer/documents/passport_photo', [200, new Blob(['jpeg'], { type: 'image/jpeg' })])
      .on('DELETE /customer/documents/passport_photo', [200, { data: profile(empty) }])
    renderApp('/account/profile')

    const card = within((await screen.findByRole('heading', { name: 'Passport documents' })).closest('section') as HTMLElement)
    expect(card.getAllByText('Not provided')).toHaveLength(2)
    expect(card.getByText(/Only you and authorised staff/)).toBeInTheDocument()

    // Something typed but not saved yet must survive the upload.
    const city = screen.getByLabelText('City')
    await userEvent.clear(city)
    await userEvent.type(city, 'Kano')

    const photo = new File(['photo'], 'me.jpg', { type: 'image/jpeg' })
    await userEvent.upload(card.getByLabelText('Choose a file for Passport photo'), photo)
    expect(await screen.findByText('Passport photo uploaded')).toBeInTheDocument()
    const upload = s.calls.find((c) => c.method === 'POST' && c.url === '/customer/documents/passport_photo')!
    expect((upload.body as FormData).get('file')).toBe(photo)
    expect(await card.findByRole('img', { name: 'Passport photo' })).toHaveAttribute('src', 'blob:preview-1')
    expect(card.getByText('On file')).toBeInTheDocument()
    expect(card.getByRole('button', { name: 'Replace' })).toBeInTheDocument()
    expect(screen.getByLabelText('City')).toHaveValue('Kano')

    await userEvent.click(card.getByRole('button', { name: 'Remove' }))
    await userEvent.click(within(await screen.findByRole('dialog')).getByRole('button', { name: 'Remove' }))
    expect(await screen.findByText('Passport photo removed')).toBeInTheDocument()
    await waitFor(() => expect(card.getAllByText('Not provided')).toHaveLength(2))
    expect(s.calls.some((c) => c.method === 'DELETE' && c.url === '/customer/documents/passport_photo')).toBe(true)
  })

  it('accepts a PDF for the data page and shows the server\'s reason when a file is refused', async () => {
    fakeServer().on('GET /site', [200, { data: agencySite }]).on('GET /auth/me', [200, { data: customerSession() }])
      .on('GET /customer/profile', [200, { data: profile({ passport_photo: null, passport_data_page: null }) }])
      .on('POST /customer/documents/passport_data_page', [422, { message: 'This scan is too small to read. Scan or photograph the page at a higher resolution.', code: 'image_too_small' }])
    renderApp('/account/profile')

    const input = await screen.findByLabelText('Choose a file for Passport data page')
    expect(input).toHaveAttribute('accept', expect.stringContaining('application/pdf'))
    expect(screen.getByLabelText('Choose a file for Passport photo')).not.toHaveAttribute('accept', expect.stringContaining('pdf'))
    await userEvent.upload(input, new File(['x'], 'scan.jpg', { type: 'image/jpeg' }))
    expect(await screen.findByText(/too small to read/)).toBeInTheDocument()
  })
})
