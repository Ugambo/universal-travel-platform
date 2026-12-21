import { useEffect, useState } from 'react'
import { useSearchParams } from 'react-router'

/** Search / sort / page / filters kept in the URL so lists are shareable and back-button friendly. */
export function useListParams(defaults: { sort: string; filters?: string[] }) {
  const [params, setParams] = useSearchParams()
  const [search, setSearch] = useState(params.get('search') ?? '')

  useEffect(() => {
    const t = setTimeout(() => {
      if ((params.get('search') ?? '') !== search) update({ search: search || null, page: null })
    }, 300)
    return () => clearTimeout(t)
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [search])

  function update(changes: Record<string, string | null>) {
    const next = new URLSearchParams(params)
    for (const [k, v] of Object.entries(changes)) {
      if (v === null || v === '') next.delete(k)
      else next.set(k, v)
    }
    setParams(next, { replace: true })
  }

  const query: Record<string, string> = {
    sort: params.get('sort') ?? defaults.sort,
    page: params.get('page') ?? '1',
    ...(params.get('search') ? { search: params.get('search')! } : {}),
  }
  for (const f of defaults.filters ?? []) if (params.get(f)) query[f] = params.get(f)!

  return {
    query,
    search,
    setSearch,
    setSort: (sort: string) => update({ sort, page: null }),
    setPage: (page: number) => update({ page: String(page) }),
    setFilter: (key: string, value: string | null) => update({ [key]: value, page: null }),
    setFilters: (changes: Record<string, string | null>) => update({ ...changes, page: null }),
  }
}

/** Client-side CSV export of the rows currently loaded. */
export function csvCell(v: string | number | null | undefined): string {
  let s = v === null || v === undefined ? '' : String(v)
  if (/^[=+\-@\t\r]/.test(s)) s = `'${s}` // neutralise spreadsheet formula injection
  return /[",\n]/.test(s) ? `"${s.replace(/"/g, '""')}"` : s
}

export function downloadCsv(filename: string, headers: string[], rows: Array<Array<string | number | null | undefined>>) {
  const csv = [headers, ...rows].map((r) => r.map(csvCell).join(',')).join('\n')
  const url = URL.createObjectURL(new Blob([csv], { type: 'text/csv;charset=utf-8' }))
  Object.assign(document.createElement('a'), { href: url, download: filename }).click()
  URL.revokeObjectURL(url)
}
