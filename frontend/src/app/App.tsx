import { useMemo, useState } from 'react'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { RouterProvider } from 'react-router'
import { ToastProvider } from '../components/ui'
import { SiteProvider, useSite } from '../features/site/SiteProvider'
import { createAppRouter } from './routes'
import { LanguageProvider } from '../i18n'

export function makeQueryClient() {
  return new QueryClient({
    defaultOptions: {
      queries: {
        refetchOnWindowFocus: false,
        retry: (count, error: unknown) => {
          const status = (error as { response?: { status?: number } })?.response?.status
          return status !== undefined && status < 500 ? false : count < 1
        },
      },
    },
  })
}

function SiteRouter() {
  const site = useSite()
  const router = useMemo(() => createAppRouter(site.kind), [site.kind])
  return <RouterProvider router={router} />
}

export function App() {
  const [client] = useState(makeQueryClient)
  return (
    <QueryClientProvider client={client}>
      <ToastProvider>
        <SiteProvider>
          <LanguageProvider>
            <SiteRouter />
          </LanguageProvider>
        </SiteProvider>
      </ToastProvider>
    </QueryClientProvider>
  )
}
