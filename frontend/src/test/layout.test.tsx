import { screen, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { beforeEach, describe, expect, it } from 'vitest'
import type { Session } from '../lib/types'
import { agencySite, fakeServer, platformSite } from './server'
import { renderApp } from './renderApp'

beforeEach(() => {
  localStorage.clear()
  sessionStorage.clear()
  document.documentElement.classList.remove('dark')
})

const admin: Session = {
  user: { id: 1, type: 'platform', name: 'Pat Platform', email: 'pat@platform.test', phone: null, status: 'active', email_verified: true, last_login_at: null, created_at: '' },
  platform_permissions: ['platform.dashboard.view', 'platform.agencies.view'], memberships: [], customer_agency: null,
  two_factor: { enabled: true, required_by_platform: false },
}
const console_ = () => fakeServer().on('GET /site', [200, { data: platformSite }]).on('GET /auth/me', [200, { data: admin }])
  .on('GET /auth/two-factor', [200, { data: { enabled: true, pending_setup: false, recovery_codes_left: 8, confirmed_at: null } }])

describe('console sidebar', () => {
  it('collapses to icons that keep their names, and remembers it', async () => {
    console_()
    const { unmount } = renderApp('/platform/account')
    const nav = await screen.findByRole('navigation', { name: 'Console' })
    expect(within(nav).getByText('Agencies')).toBeVisible()

    await userEvent.click(screen.getByRole('button', { name: 'Collapse sidebar' }))
    expect(within(nav).queryByText('Agencies')).toBeNull()
    const link = within(nav).getByRole('link', { name: 'Agencies' })
    expect(link).toHaveAttribute('href', '/platform/agencies')
    await userEvent.hover(link)
    expect(screen.getByRole('tooltip')).toHaveTextContent('Agencies')
    expect(localStorage.getItem('utp-sidebar-collapsed')).toBe('1')
    unmount()

    console_()
    renderApp('/platform/account')
    const again = await screen.findByRole('navigation', { name: 'Console' })
    expect(within(again).getByRole('link', { name: 'Agencies' })).toBeInTheDocument()
    await userEvent.click(screen.getByRole('button', { name: 'Expand sidebar' }))
    expect(within(again).getByText('Agencies')).toBeVisible()
    expect(localStorage.getItem('utp-sidebar-collapsed')).toBe('0')
  })
})

describe('colour theme', () => {
  it('steps light, dark, device setting, and remembers the choice', async () => {
    fakeServer().on('GET /site', [200, { data: agencySite }]).on('GET /auth/me', [401, { message: 'Unauthenticated.' }])
    renderApp('/')
    const html = document.documentElement
    const button = async () => (await screen.findAllByRole('button', { name: /^Theme: / }))[0]

    expect(await button()).toHaveAccessibleName('Theme: Same as device. Change theme')
    await userEvent.click(await button())
    expect(await button()).toHaveAccessibleName('Theme: Light. Change theme')
    expect(html).not.toHaveClass('dark')
    expect(localStorage.getItem('utp-theme')).toBe('light')

    await userEvent.click(await button())
    expect(await button()).toHaveAccessibleName('Theme: Dark. Change theme')
    expect(html).toHaveClass('dark')
    expect(localStorage.getItem('utp-theme')).toBe('dark')

    await userEvent.click(await button())
    expect(await button()).toHaveAccessibleName('Theme: Same as device. Change theme')
    expect(localStorage.getItem('utp-theme')).toBeNull()
    expect(html).not.toHaveClass('dark') // the test browser reports no dark preference
  })
})
