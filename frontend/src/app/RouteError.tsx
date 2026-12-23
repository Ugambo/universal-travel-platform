import { useEffect } from 'react'
import { isRouteErrorResponse, useRouteError } from 'react-router'
import { NotFoundPage } from '../features/public/NotFoundPage'
import { isChunkLoadError, reportError } from '../lib/errorReporting'

const RELOADED_KEY = 'utp.reloaded-for-update'

/** Shown instead of a blank page when a page crashes while rendering or loading. */
export function RouteError() {
  const error = useRouteError()
  const outdated = isChunkLoadError(error)

  useEffect(() => {
    if (isRouteErrorResponse(error)) return
    if (outdated) {
      // The site was updated while this tab was open: load the new version once.
      if (!sessionStorage.getItem(RELOADED_KEY)) {
        sessionStorage.setItem(RELOADED_KEY, '1')
        window.location.reload()
      }
      return
    }
    reportError(error, 'render')
  }, [error, outdated])

  if (isRouteErrorResponse(error) && error.status === 404) return <NotFoundPage />

  return (
    <div role="alert" className="mx-auto flex min-h-[60vh] max-w-xl flex-col items-center justify-center px-4 py-24 text-center">
      <h1 className="text-2xl font-bold text-slate-900">{outdated ? 'This site has been updated' : 'Something went wrong on this page'}</h1>
      <p className="mt-2 text-slate-600">
        {outdated
          ? 'Reload the page to get the latest version.'
          : 'The problem has been reported. Reload the page to try again; if it keeps happening, contact us and mention the time it happened.'}
      </p>
      {import.meta.env.DEV && error instanceof Error && <pre className="mt-4 max-w-full overflow-auto rounded bg-slate-100 p-3 text-left text-xs text-slate-700">{error.message}</pre>}
      <div className="mt-6 flex gap-4">
        <button type="button" onClick={() => { sessionStorage.removeItem(RELOADED_KEY); window.location.reload() }} className="rounded-md bg-brand px-4 py-2 text-sm font-medium text-on-brand shadow-sm hover:brightness-110">Reload page</button>
        <a href="/" className="px-4 py-2 text-sm font-medium text-brand-ink hover:underline">Go to home page</a>
      </div>
    </div>
  )
}
