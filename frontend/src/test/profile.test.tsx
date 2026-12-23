import { screen, waitFor, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { beforeEach, describe, expect, it } from 'vitest'
import type { Session } from '../lib/types'
import { fakeServer, platformSite } from './server'
import { renderApp } from './renderApp'

beforeEach(() => {
  localStorage.clear()
  sessionStorage.clear()
})

const admin = (o: Partial<Session['user']> = {}): Session => ({
  user: { id: 1, type: 'platform', name: 'Pat Platform', email: 'pat@platform.test', phone: null, status: 'active', email_verified: true, last_login_at: null, created_at: '', avatar_url: null, date_of_birth: null, nin: null, ...o },
  platform_permissions: ['platform.dashboard.view'], memberships: [], customer_agency: null,
  two_factor: { enabled: true, required_by_platform: false },
})

const server = (session: Session) => fakeServer().on('GET /site', [200, { data: platformSite }]).on('GET /auth/me', [200, { data: session }])
  .on('GET /auth/two-factor', [200, { data: { enabled: true, pending_setup: false, recovery_codes_left: 8, confirmed_at: '2026-12-01T00:00:00Z' } }])

describe('my account profile', () => {
  it('saves name, phone, date of birth and NIN, and refuses a NIN that is not 11 digits', async () => {
    const saved = admin({ name: 'Pat Admin', phone: '+234 803 000 0000', date_of_birth: '1990-05-04', nin: '12345678901' })
    const s = server(admin()).on('PUT /auth/profile', [200, { data: saved }])
    renderApp('/platform/account')

    const card = within((await screen.findByRole('heading', { name: 'Profile' })).closest('section, div[class*="rounded"]') as HTMLElement)
    expect(card.getByLabelText(/E-mail/)).toBeDisabled()
    await userEvent.clear(card.getByLabelText(/Full name/))
    await userEvent.type(card.getByLabelText(/Full name/), 'Pat Admin')
    await userEvent.type(card.getByLabelText(/Phone/), '+234 803 000 0000')
    await userEvent.type(card.getByLabelText(/Date of birth/), '1990-05-04')
    await userEvent.type(card.getByLabelText(/NIN/), '1234')
    await userEvent.click(card.getByRole('button', { name: 'Save profile' }))
    expect(await card.findByText('A NIN is 11 digits.')).toBeInTheDocument()
    expect(s.calls.some((c) => c.url === '/auth/profile')).toBe(false)

    await userEvent.type(card.getByLabelText(/NIN/), '5678901')
    await userEvent.click(card.getByRole('button', { name: 'Save profile' }))
    await waitFor(() => expect(s.calls.find((c) => c.url === '/auth/profile')?.body).toEqual({ name: 'Pat Admin', phone: '+234 803 000 0000', date_of_birth: '1990-05-04', nin: '12345678901' }))
    expect(await screen.findByText('Profile saved')).toBeInTheDocument()
  })

  it('sends an empty NIN as null so it is removed', async () => {
    const s = server(admin({ nin: '12345678901' })).on('PUT /auth/profile', [200, { data: admin() }])
    renderApp('/platform/account')
    const nin = await screen.findByLabelText(/NIN/)
    expect(nin).toHaveValue('12345678901')
    await userEvent.clear(nin)
    await userEvent.click(screen.getByRole('button', { name: 'Save profile' }))
    await waitFor(() => expect(s.calls.find((c) => c.url === '/auth/profile')?.body).toMatchObject({ nin: null }))
  })

  it('uploads a picture and shows it in the header, then removes it', async () => {
    const withPhoto = admin({ avatar_url: '/api/v1/auth/avatar?v=abc123' })
    const s = server(admin()).on('POST /auth/avatar', [200, { data: withPhoto }]).on('DELETE /auth/avatar', [200, { data: admin() }])
    renderApp('/platform/account')

    const file = new File(['fake'], 'me.png', { type: 'image/png' })
    await userEvent.upload(await screen.findByLabelText('Choose a profile picture'), file)
    expect(await screen.findByText('Profile picture updated')).toBeInTheDocument()
    const upload = s.calls.find((c) => c.url === '/auth/avatar' && c.method === 'POST')!
    expect(upload.body).toBeInstanceOf(FormData)
    expect((upload.body as FormData).get('photo')).toBe(file)
    await waitFor(() => expect(document.querySelectorAll('img[src="/api/v1/auth/avatar?v=abc123"]').length).toBe(2))

    await userEvent.click(screen.getByRole('button', { name: 'Remove' }))
    expect(await screen.findByText('Profile picture removed')).toBeInTheDocument()
    await waitFor(() => expect(document.querySelectorAll('img[src^="/api/v1/auth/avatar"]').length).toBe(0))
  })
})
