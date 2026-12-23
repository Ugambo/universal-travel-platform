import { render, screen, waitFor } from '@testing-library/react'
import { AxiosError } from 'axios'
import { createMemoryRouter, RouterProvider } from 'react-router'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { RouteError } from '../app/RouteError'
import { reportError, resetErrorReporting } from '../lib/errorReporting'
import { fakeServer } from './server'

beforeEach(() => {
  resetErrorReporting()
  sessionStorage.clear()
  window.history.replaceState(null, '', '/reset-password?token=secret-token#x')
})

const reports = (server: ReturnType<typeof fakeServer>) => server.calls.filter((c) => c.url === '/client-errors').map((c) => c.body as Record<string, string>)

describe('browser error reporting', () => {
  it('sends the error without the query string, once per distinct error, at most five per page', async () => {
    const server = fakeServer().on('POST /client-errors', [202, { data: { received: true } }])
    const boom = new TypeError('x is undefined')
    reportError(boom, 'error')
    reportError(boom, 'error')
    for (let i = 0; i < 10; i++) reportError(new Error(`other ${i}`), 'unhandledrejection')

    await waitFor(() => expect(reports(server)).toHaveLength(5))
    expect(reports(server)[0]).toMatchObject({ kind: 'error', message: 'TypeError: x is undefined', url: 'http://localhost:3000/reset-password' })
    expect(JSON.stringify(reports(server))).not.toContain('secret-token')
  })

  it('ignores failed API calls, outdated script files and browser extensions', async () => {
    const server = fakeServer().on('POST /client-errors', [202, {}])
    reportError(new AxiosError('Request failed with status code 500'), 'unhandledrejection')
    reportError(new TypeError('Failed to fetch dynamically imported module: /assets/x.js'), 'error')
    const ext = new Error('from an extension')
    ext.stack = 'Error\n    at chrome-extension://abc/content.js:1:1'
    reportError(ext, 'error')
    reportError(new Error('ResizeObserver loop completed with undelivered notifications.'), 'error')
    await new Promise((r) => setTimeout(r, 20))
    expect(reports(server)).toHaveLength(0)
  })

  it('shows an error screen instead of a blank page and reports the crash', async () => {
    const server = fakeServer().on('POST /client-errors', [202, {}])
    const Broken = () => { throw new Error('render failed') }
    vi.spyOn(console, 'error').mockImplementation(() => undefined) // React logs the caught error
    render(<RouterProvider router={createMemoryRouter([{ path: '/', element: <Broken />, errorElement: <RouteError /> }])} />)

    expect(await screen.findByRole('heading', { name: 'Something went wrong on this page' })).toBeInTheDocument()
    expect(screen.getByRole('button', { name: 'Reload page' })).toBeInTheDocument()
    await waitFor(() => expect(reports(server)).toHaveLength(1))
    expect(reports(server)[0]).toMatchObject({ kind: 'render', message: 'Error: render failed' })
  })

  it('asks for a reload, without reporting, when the site was updated while the tab was open', async () => {
    const server = fakeServer().on('POST /client-errors', [202, {}])
    const Outdated = () => { throw new TypeError('Failed to fetch dynamically imported module: /assets/Page-old.js') }
    vi.spyOn(console, 'error').mockImplementation(() => undefined)
    render(<RouterProvider router={createMemoryRouter([{ path: '/', element: <Outdated />, errorElement: <RouteError /> }])} />)

    expect(await screen.findByRole('heading', { name: 'This site has been updated' })).toBeInTheDocument()
    expect(sessionStorage.getItem('utp.reloaded-for-update')).toBe('1') // reloads only once
    expect(reports(server)).toHaveLength(0)
  })
})
