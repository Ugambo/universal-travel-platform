import { useQueryClient } from '@tanstack/react-query'
import { api, ensureCsrf, send } from '../../lib/api'
import type { AgencySettings } from '../../lib/types'

export function useSettingsActions() {
  const qc = useQueryClient()
  const refresh = () => Promise.all([qc.invalidateQueries({ queryKey: ['agency-context'] }), qc.invalidateQueries({ queryKey: ['site'] })])
  return {
    async save(values: Partial<{ [K in keyof AgencySettings]: Partial<AgencySettings[K]> }>) {
      const result = await send<AgencySettings>('put', '/agency/settings', values)
      await refresh()
      return result
    },
    async upload(slot: 'logo' | 'logo_dark' | 'favicon' | 'hero' | 'og_image', file: File) {
      await ensureCsrf()
      const body = new FormData()
      body.append('slot', slot)
      body.append('file', file)
      const res = await api.post<{ data: { url: string } }>('/agency/branding', body)
      await refresh()
      return res.data.data.url
    },
    refresh,
  }
}
