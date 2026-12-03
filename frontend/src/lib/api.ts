/**
 * Client per il backend PHP (/api/*) ospitato sull'hosting Aruba.
 *
 *   const data = await apiGet<{ users: User[] }>('/admin/users?q=mario')
 *   const res  = await apiPost<{ ok: true }>('/admin/users/abc/role', { role: 'staff' })
 *
 * In caso di errore lancia ApiError con il messaggio italiano restituito dal server
 * (campo "error" del JSON) e lo status HTTP.
 */

export class ApiError extends Error {
  status: number
  constructor(message: string, status: number) {
    super(message)
    this.name = 'ApiError'
    this.status = status
  }
}

const API_BASE = '/api'

async function request<T>(method: 'GET' | 'POST', path: string, body?: unknown): Promise<T> {
  const url = API_BASE + (path.startsWith('/') ? path : `/${path}`)
  let res: Response
  try {
    res = await fetch(url, {
      method,
      credentials: 'same-origin',
      cache: 'no-store',
      headers: {
        Accept: 'application/json',
        'X-Requested-With': 'arrivo',
        ...(method === 'POST' ? { 'Content-Type': 'application/json' } : {}),
      },
      body: method === 'POST' ? JSON.stringify(body ?? {}) : undefined,
    })
  } catch {
    throw new ApiError('Connessione non riuscita. Controlla la rete e riprova.', 0)
  }

  let data: unknown = null
  const text = await res.text()
  if (text) {
    try {
      data = JSON.parse(text)
    } catch {
      data = null
    }
  }

  if (!res.ok) {
    const msg =
      data && typeof data === 'object' && 'error' in data && typeof (data as { error: unknown }).error === 'string'
        ? (data as { error: string }).error
        : 'Si è verificato un errore. Riprova.'
    throw new ApiError(msg, res.status)
  }
  return data as T
}

export function apiGet<T>(path: string): Promise<T> {
  return request<T>('GET', path)
}

export function apiPost<T>(path: string, body?: unknown): Promise<T> {
  return request<T>('POST', path, body)
}

/** Messaggio leggibile da un errore qualsiasi. */
export function errorMessage(err: unknown): string {
  if (err instanceof ApiError) return err.message
  if (err instanceof Error) return err.message
  return 'Si è verificato un errore. Riprova.'
}

/** Costruisce una querystring ignorando valori vuoti. */
export function qs(params: Record<string, string | number | boolean | null | undefined>): string {
  const sp = new URLSearchParams()
  for (const [k, v] of Object.entries(params)) {
    if (v === undefined || v === null || v === '') continue
    sp.set(k, String(v))
  }
  const s = sp.toString()
  return s ? `?${s}` : ''
}
