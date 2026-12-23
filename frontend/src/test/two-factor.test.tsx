import { screen, waitFor } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { beforeEach, describe, expect, it } from 'vitest'
import type { Session } from '../lib/types'
import { agencySite, fakeServer } from './server'
import { renderApp } from './renderApp'

beforeEach(() => {
  localStorage.clear()
  sessionStorage.clear()
})

const staffSession = (overrides: Partial<Session> = {}, requireTwoFactor = false): Session => ({
  user: { id: 3, type: 'staff', name: 'Sam Staff', email: 'sam@alpha.test', phone: null, status: 'active', email_verified: true, last_login_at: null, created_at: '' },
  platform_permissions: [], customer_agency: null,
  memberships: [{ agency: { uuid: 'agency-a', name: 'Alpha Travel', slug: 'alpha', status: 'active', require_two_factor: requireTwoFactor }, role: { key: 'agency_owner', name: 'Owner' }, permissions: [] }],
  two_factor: { enabled: false, required_by_platform: false },
  ...overrides,
})

async function enterPassword() {
  await userEvent.click(await screen.findByRole('tab', { name: 'Agency staff' }))
  await userEvent.type(screen.getByLabelText(/E-mail/), 'sam@alpha.test')
  await userEvent.type(screen.getByLabelText(/Password/), 'correct-horse1')
  await userEvent.click(screen.getByRole('button', { name: 'Sign in' }))
}

describe('two-step sign-in', () => {
  it('asks for a code after the password and signs in once the code is right', async () => {
    let attempt = 0
    const server = fakeServer().on('GET /site', [200, { data: agencySite }]).on('GET /auth/me', [401, {}])
      .on('POST /auth/login', [200, { data: { two_factor_required: true } }])
      .on('POST /auth/two-factor-challenge', () => (++attempt === 1
        ? [422, { message: 'Invalid', errors: { code: ['That code is not right. Try the newest code from your app.'] } }]
        : [200, { data: staffSession({ two_factor: { enabled: true, required_by_platform: false } }) }]))
    renderApp('/login')
    await enterPassword()

    expect(await screen.findByRole('heading', { name: 'Two-step sign-in' })).toBeInTheDocument()
    await userEvent.type(screen.getByLabelText(/Authentication code/), '000000')
    await userEvent.click(screen.getByRole('button', { name: 'Verify and sign in' }))
    expect(await screen.findByText('That code is not right. Try the newest code from your app.')).toBeInTheDocument()

    await userEvent.type(screen.getByLabelText(/Authentication code/), '123 456')
    await userEvent.click(screen.getByRole('button', { name: 'Verify and sign in' }))
    await waitFor(() => expect(window.location.pathname).toBe('/admin'))
    expect(server.calls.filter((c) => c.url === '/auth/two-factor-challenge').map((c) => c.body)).toEqual([{ code: '000000' }, { code: '123456' }])
  })

  it('accepts a recovery code and returns to the password step when the sign-in expired', async () => {
    const server = fakeServer().on('GET /site', [200, { data: agencySite }]).on('GET /auth/me', [401, {}])
      .on('POST /auth/login', [200, { data: { two_factor_required: true } }])
      .on('POST /auth/two-factor-challenge', [409, { message: 'Your sign-in has expired. Enter your e-mail and password again.', code: 'two_factor_expired' }])
    renderApp('/login')
    await enterPassword()

    await userEvent.click(await screen.findByRole('button', { name: /Use a recovery code/ }))
    await userEvent.type(screen.getByLabelText(/Recovery code/), 'abcde-12345')
    await userEvent.click(screen.getByRole('button', { name: 'Verify and sign in' }))

    expect(await screen.findByText('Your sign-in has expired. Enter your e-mail and password again.')).toBeInTheDocument()
    expect(screen.getByRole('heading', { name: 'Sign in' })).toBeInTheDocument()
    expect(server.calls.find((c) => c.url === '/auth/two-factor-challenge')!.body).toEqual({ recovery_code: 'abcde-12345' })
  })

  it('shows only the setup when the agency requires it, and asks to save the recovery codes', async () => {
    const server = fakeServer().on('GET /site', [200, { data: agencySite }])
      .on('GET /auth/me', [200, { data: staffSession({}, true) }])
      .on('GET /agency/context', [403, { message: 'This agency requires two-step sign-in.', code: 'two_factor_setup_required' }])
      .on('GET /auth/two-factor', [200, { data: { enabled: false, pending_setup: false, recovery_codes_left: 0, confirmed_at: null } }])
      .on('POST /auth/two-factor', [200, { data: { secret: 'JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP', otpauth_url: 'otpauth://totp/x', qr_svg: '<svg xmlns="http://www.w3.org/2000/svg"></svg>' } }])
      .on('POST /auth/two-factor/confirm', [200, { data: { recovery_codes: ['aaaaa-11111', 'bbbbb-22222'], status: { enabled: true } } }])
    renderApp('/admin')

    expect(await screen.findByRole('heading', { name: 'Set up two-step sign-in' })).toBeInTheDocument()
    expect(screen.queryByRole('navigation', { name: 'Console' })?.textContent ?? '').not.toContain('Bookings')

    await userEvent.click(await screen.findByRole('button', { name: 'Turn on two-step sign-in' }))
    await userEvent.type(await screen.findByLabelText(/Your password/), 'correct-horse1')
    await userEvent.click(screen.getByRole('button', { name: 'Continue' }))

    expect(await screen.findByRole('img', { name: 'QR code for your authenticator app' })).toBeInTheDocument()
    expect(screen.getByText('JBSW Y3DP EHPK 3PXP JBSW Y3DP EHPK 3PXP')).toBeInTheDocument()
    await userEvent.type(screen.getByLabelText(/Code from the app/), '654321')
    await userEvent.click(screen.getByRole('button', { name: 'Turn on' }))

    expect(await screen.findByText('aaaaa-11111')).toBeInTheDocument()
    const done = screen.getByRole('button', { name: 'Done' })
    expect(done).toBeDisabled()
    await userEvent.click(screen.getByLabelText('I have saved these codes somewhere safe'))
    expect(done).toBeEnabled()
    expect(server.calls.find((c) => c.method === 'POST' && c.url === '/auth/two-factor')?.body).toEqual({ current_password: 'correct-horse1' })
    expect(server.calls.find((c) => c.url === '/auth/two-factor/confirm')?.body).toEqual({ code: '654321' })
  })
})
