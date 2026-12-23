import axios from 'axios'
import { api, toApiError, type ApiErrorShape } from './api'

/**
 * Downloads a generated document (PDF) through the API client, so the session
 * cookie and the agency header go with it, then saves it under the server's name.
 */
export async function downloadDocument(url: string, fallbackName: string, accept = 'application/pdf'): Promise<void> {
  let res
  try {
    res = await api.get<Blob>(url, { responseType: 'blob', headers: { Accept: `${accept}, application/json` } })
  } catch (e) {
    throw await blobError(e)
  }
  const disposition = String(res.headers['content-disposition'] ?? '')
  const name = /filename\*?=(?:UTF-8'')?"?([^";]+)"?/i.exec(disposition)?.[1] ?? fallbackName
  const href = URL.createObjectURL(res.data)
  Object.assign(document.createElement('a'), { href, download: decodeURIComponent(name) }).click()
  setTimeout(() => URL.revokeObjectURL(href), 1000)
}

/** Error bodies of blob requests arrive as a Blob: read the JSON message out of it. */
async function blobError(e: unknown): Promise<ApiErrorShape> {
  if (axios.isAxiosError(e) && e.response?.data instanceof Blob) {
    try {
      const body = JSON.parse(await e.response.data.text()) as { message?: string; code?: string }
      return { status: e.response.status, message: body.message ?? 'Could not download the document.', code: body.code, fieldErrors: {} }
    } catch { /* not JSON */ }
  }
  return toApiError(e)
}
