'use client'

import { useState } from 'react'

import { refreshAdminStats } from '@/components/admin/types'
import { apiPost, errorMessage } from '@/lib/api'

export default function RichiestaActions({
  id,
  onDone,
}: {
  id:      string
  /** Chiamata dopo un'approvazione/rifiuto riuscito (la pagina ricarica l'elenco). */
  onDone?: () => void
}) {
  // true durante la chiamata all'API: niente doppi clic
  const [isPending, setIsPending] = useState(false)
  const [rifiuto, setRifiuto] = useState(false)
  const [nota, setNota] = useState('')
  const [esito, setEsito] = useState<'approvata' | 'rifiutata' | null>(null)
  const [errore, setErrore] = useState('')

  if (esito === 'approvata') {
    return (
      <span className="inline-block rounded-full bg-emerald-100 px-3 py-1 text-xs font-black text-emerald-800">
        Approvata ✓
      </span>
    )
  }
  if (esito === 'rifiutata') {
    return (
      <span className="inline-block rounded-full bg-red-100 px-3 py-1 text-xs font-black text-red-700">
        Rifiutata ✓
      </span>
    )
  }

  function completato(e: 'approvata' | 'rifiutata') {
    setEsito(e)
    refreshAdminStats()
    onDone?.()
  }

  async function handleApprova() {
    if (isPending) return
    setErrore('')
    setIsPending(true)
    try {
      await apiPost<{ ok: true }>(`/admin/requests/${encodeURIComponent(id)}/approve`)
      completato('approvata')
    } catch (err) {
      setErrore(errorMessage(err))
    } finally {
      setIsPending(false)
    }
  }

  async function handleRifiuta() {
    if (!rifiuto) { setRifiuto(true); return }
    if (isPending) return
    setErrore('')
    setIsPending(true)
    try {
      await apiPost<{ ok: true }>(`/admin/requests/${encodeURIComponent(id)}/reject`, { nota: nota.trim() })
      completato('rifiutata')
    } catch (err) {
      setErrore(errorMessage(err))
    } finally {
      setIsPending(false)
    }
  }

  return (
    <div className="flex flex-col gap-2">
      {errore && (
        <p className="text-xs font-bold text-red-600">{errore}</p>
      )}

      {rifiuto && (
        <input
          className="h-8 w-full rounded-lg border border-black/15 bg-white px-2 text-xs font-bold outline-none placeholder:text-black/30 focus:border-[#ff6b00]"
          onChange={(e) => setNota(e.target.value)}
          placeholder="Nota (opzionale)"
          type="text"
          maxLength={1000}
          value={nota}
        />
      )}

      <div className="flex gap-2">
        <button
          className="rounded-lg bg-emerald-500 px-3 py-1.5 text-xs font-black text-white transition hover:bg-emerald-600 disabled:opacity-50"
          disabled={isPending}
          onClick={() => void handleApprova()}
          type="button"
        >
          {isPending ? '…' : 'Approva'}
        </button>
        <button
          className="rounded-lg bg-black/10 px-3 py-1.5 text-xs font-black text-black/70 transition hover:bg-red-100 hover:text-red-700 disabled:opacity-50"
          disabled={isPending}
          onClick={() => void handleRifiuta()}
          type="button"
        >
          {isPending ? '…' : rifiuto ? 'Conferma rifiuto' : 'Rifiuta'}
        </button>
        {rifiuto && (
          <button
            className="text-xs font-bold text-black/40 hover:text-black/70"
            onClick={() => { setRifiuto(false); setNota('') }}
            type="button"
          >
            Annulla
          </button>
        )}
      </div>
    </div>
  )
}
