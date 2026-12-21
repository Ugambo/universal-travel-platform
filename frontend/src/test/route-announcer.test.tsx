import { expect, test } from 'vitest'
import { act, render, screen } from '@testing-library/react'
import { createMemoryRouter, Link, Outlet, RouterProvider } from 'react-router'
import { useEffect, useState } from 'react'
import { RouteAnnouncer } from '../components/layout/RouteAnnouncer'
import { setDocumentMeta } from '../lib/branding'

function Layout() {
  return (
    <>
      <nav><Link to="/b">Go to B</Link> <Link to="/c">Go to C</Link> <Link to="/slow">Slow</Link></nav>
      <RouteAnnouncer />
      <main id="main"><Outlet /></main>
    </>
  )
}

function SeoPage() {
  useEffect(() => setDocumentMeta({ title: 'Custom SEO title' }), [])
  return <h1>Page C</h1>
}

function SlowPage() {
  const [ready, setReady] = useState(false)
  useEffect(() => { const t = setTimeout(() => setReady(true), 50); return () => clearTimeout(t) }, [])
  return ready ? <h1>Loaded later</h1> : <p>Loading…</p>
}

function setup() {
  setDocumentMeta({ title: 'Agency home', site: 'Agency' })
  const router = createMemoryRouter([{ element: <Layout />, children: [
    { path: '/', element: <h1>Home</h1> },
    { path: '/b', element: <h1>Page B</h1> },
    { path: '/c', element: <SeoPage /> },
    { path: '/slow', element: <SlowPage /> },
  ] }])
  render(<RouterProvider router={router} />)
  return router
}

test('the first load keeps its title and focus', () => {
  setup()
  expect(document.title).toBe('Agency home')
  expect(document.activeElement).toBe(document.body)
})

test('navigation names the page after its heading and moves focus to it', async () => {
  setup()
  await act(async () => screen.getByRole('link', { name: 'Go to B' }).click())
  const heading = await screen.findByRole('heading', { name: 'Page B' })
  expect(document.title).toBe('Page B · Agency')
  expect(document.activeElement).toBe(heading)
})

test('a page that sets its own title keeps it', async () => {
  setup()
  await act(async () => screen.getByRole('link', { name: 'Go to C' }).click())
  await screen.findByRole('heading', { name: 'Page C' })
  expect(document.title).toBe('Custom SEO title')
})

test('a heading that appears after loading is announced once it is there', async () => {
  setup()
  await act(async () => screen.getByRole('link', { name: 'Slow' }).click())
  const heading = await screen.findByRole('heading', { name: 'Loaded later' })
  await new Promise((r) => setTimeout(r, 0))
  expect(document.title).toBe('Loaded later · Agency')
  expect(document.activeElement).toBe(heading)
})
