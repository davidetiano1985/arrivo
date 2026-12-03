/**
 * Helper condivisi dalle pagine admin "Utenti" e "Clienti".
 * Importato solo da componenti client.
 */

import Link from 'next/link'
import { useCallback, useEffect, useRef, useState } from 'react'
import type { ReactNode } from 'react'

import Caricamento from '@/components/Caricamento'
import { ApiError, apiGet, errorMessage } from '@/lib/api'
import { useSession } from '@/lib/auth-client'

// ── Formattazione ────────────────────────────────────────────────────────────

export function roleBadge(role: string) {
  const map: Record<string, string> = {
    super_admin:    'bg-[#ff6b00] text-white',
    gestore_locale: 'bg-black text-white',
    manager:        'bg-blue-100 text-blue-800',
    staff:          'bg-emerald-100 text-emerald-800',
    cliente:        'bg-gray-100 text-gray-700',
  }
  return map[role] ?? 'bg-black/10 text-black'
}

/** Data ISO → "gg/mm/aaaa, hh:mm" (ora locale del browser); '—' se assente. */
export function fmtData(iso: string | null | undefined) {
  if (!iso) return '—'
  const d = new Date(iso)
  if (isNaN(d.getTime())) return '—'
  return d.toLocaleString('it-IT', {
    day: '2-digit', month: '2-digit', year: 'numeric',
    hour: '2-digit', minute: '2-digit',
  })
}

export function fmtId(n: number) {
  return `#${String(n).padStart(6, '0')}`
}

// ── Caricamento dati ─────────────────────────────────────────────────────────

/**
 * Carica `path` dall'API PHP (null = non caricare ancora).
 * Durante un nuovo caricamento i dati precedenti restano visibili (loading = true).
 * Su 401 aggiorna la sessione, così useRequireAuth porta al login.
 */
export function useApiData<T>(path: string | null) {
  const { update } = useSession()
  const [data, setData] = useState<T | null>(null)
  const [error, setError] = useState<string | null>(null)
  const [status, setStatus] = useState(0)
  const [loading, setLoading] = useState(false)
  const reqId = useRef(0)

  const load = useCallback(async () => {
    if (!path) return
    const id = ++reqId.current
    setLoading(true)
    try {
      const res = await apiGet<T>(path)
      if (id !== reqId.current) return
      setData(res)
      setError(null)
      setStatus(200)
    } catch (err) {
      if (id !== reqId.current) return
      setError(errorMessage(err))
      const st = err instanceof ApiError ? err.status : 0
      setStatus(st)
      if (st === 401) void update()
    } finally {
      if (id === reqId.current) setLoading(false)
    }
  }, [path, update])

  useEffect(() => {
    void load()
  }, [load])

  return { data, error, status, loading, reload: load }
}

// ── UI comune (tema scuro admin) ─────────────────────────────────────────────

/** Contenitore pagina admin: sfondo nero come le pagine originali. */
export function PaginaAdmin({ children }: { children: ReactNode }) {
  return (
    <main className="min-h-screen w-full overflow-x-hidden bg-black px-4 py-6 text-white sm:px-6 sm:py-8">
      {children}
    </main>
  )
}

export function CaricamentoAdmin() {
  return (
    <PaginaAdmin>
      <Caricamento variant="dark" />
    </PaginaAdmin>
  )
}

/** Errore di caricamento a tutta pagina, con "Riprova" e/o link di ritorno. */
export function ErroreAdmin({
  messaggio,
  onRiprova,
  indietro,
}: {
  messaggio: string
  onRiprova?: () => void
  indietro?: { href: string; label: string }
}) {
  return (
    <PaginaAdmin>
      <div className="flex min-h-[60vh] w-full flex-col items-center justify-center gap-4 text-center" role="alert">
        <p className="max-w-md text-sm font-black text-red-400">{messaggio}</p>
        <div className="flex flex-wrap justify-center gap-2">
          {onRiprova && (
            <button
              type="button"
              onClick={onRiprova}
              className="rounded-xl border border-white/10 px-4 py-2 text-xs font-black text-white/60 transition hover:border-white/30 hover:text-white"
            >
              Riprova
            </button>
          )}
          {indietro && (
            <Link
              href={indietro.href}
              className="rounded-xl border border-white/10 px-4 py-2 text-xs font-black text-white/60 transition hover:border-white/30 hover:text-white"
            >
              {indietro.label}
            </Link>
          )}
        </div>
      </div>
    </PaginaAdmin>
  )
}
