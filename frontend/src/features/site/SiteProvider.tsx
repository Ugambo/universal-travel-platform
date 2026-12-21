import { createContext, useContext, useEffect, type ReactNode } from 'react'
import { useQuery } from '@tanstack/react-query'
import axios from 'axios'
import { api } from '../../lib/api'
import { applyBranding, setDocumentMeta } from '../../lib/branding'
import type { Branding, Site } from '../../lib/types'
import { FullPageMessage, Spinner } from '../../components/ui'

const SiteContext = createContext<Site | null>(null)

async function fetchSite(): Promise<Site> {
  try {
    return (await api.get<{ data: Site }>('/site')).data.data
  } catch (e) {
    // 503 carries a body describing an unavailable agency site.
    if (axios.isAxiosError(e) && e.response?.status === 503 && e.response.data?.data) return e.response.data.data as Site
    throw e
  }
}

export function SiteProvider({ children }: { children: ReactNode }) {
  const query = useQuery({ queryKey: ['site'], queryFn: fetchSite, staleTime: 5 * 60_000, retry: 1 })

  useEffect(() => {
    const site = query.data
    if (site?.kind === 'agency') {
      applyBranding(site.settings.branding)
      setDocumentMeta({
        title: site.settings.seo.meta_title || site.settings.website.title || site.agency.name,
        description: site.settings.seo.meta_description || site.settings.website.description,
        noindex: !site.settings.seo.allow_indexing,
        site: site.agency.name,
      })
    } else if (site?.kind === 'platform') {
      // Unset platform colours keep the built-in theme.
      applyBranding(Object.fromEntries(Object.entries(site.platform.branding ?? {}).filter(([, v]) => v)) as Partial<Branding>)
      setDocumentMeta({ title: site.platform.name, site: true })
    }
  }, [query.data])

  if (query.isPending) return <FullPageMessage><Spinner label="Loading" /></FullPageMessage>
  if (query.isError) {
    const notFound = axios.isAxiosError(query.error) && query.error.response?.status === 404
    return (
      <FullPageMessage title={notFound ? 'Site not found' : 'Unable to load this site'}>
        {notFound ? 'No travel agency is configured for this address.' : 'Please check your connection and try again.'}
      </FullPageMessage>
    )
  }
  return <SiteContext.Provider value={query.data}>{children}</SiteContext.Provider>
}

export function useSite(): Site {
  const site = useContext(SiteContext)
  if (!site) throw new Error('useSite must be used inside SiteProvider')
  return site
}

export function useAgencySite() {
  const site = useSite()
  if (site.kind !== 'agency') throw new Error('Not an agency site')
  return site
}
