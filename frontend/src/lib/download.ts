import type { AxiosResponse } from 'axios'

/**
 * Saves a blob response (fetched through the axios instance, so the session cookie is sent)
 * with the server's file name from Content-Disposition, or `fallback`.
 */
export function saveDownload(response: AxiosResponse<Blob>, fallback: string): void {
  const disposition = String(response.headers['content-disposition'] ?? '')
  const match = /filename\*?=(?:UTF-8'')?"?([^";]+)"?/i.exec(disposition)
  const filename = match?.[1] ? decodeURIComponent(match[1]) : fallback

  const url = URL.createObjectURL(response.data)
  const link = document.createElement('a')
  link.href = url
  link.download = filename
  document.body.appendChild(link)
  link.click()
  link.remove()
  setTimeout(() => URL.revokeObjectURL(url), 1000)
}
