'use client'

/**
 * Statistiche dell'area admin da GET /api/admin/stats.
 * Caricate al montaggio, poi ogni 60 secondi (solo con la scheda visibile)
 * e subito dopo un'azione che le modifica (refreshAdminStats()).
 * Sidebar e dashboard condividono la stessa richiesta: niente doppioni.
 */

import { useCallback, useEffect, useState } from 'react'

import { ApiError, apiGet, errorMessage } from '@/lib/api'
import { useSession } from '@/lib/auth-client'

import { ADMIN_STATS_EVENT } from './types'
import type { AdminStats } from './types'

export const ADMIN_STATS_INTERVAL_MS = 60_000

let cache: { data: AdminStats; at: number } | null = null
let inflight: Promise<AdminStats> | null = null

function fetchStats(force: boolean): Promise<AdminStats> {
  if (!force && cache && Date.now() - cache.at < 5_000) return Promise.resolve(cache.data)
  if (inflight) return inflight
  inflight = apiGet<AdminStats>('/admin/stats')
    .then((data) => {
      cache = { data, at: Date.now() }
      return data
    })
    .finally(() => {
      inflight = null
    })
  return inflight
}

export function useAdminStats(): {
  stats: AdminStats | null
  error: string
  lastUpdate: Date | null
} {
  const { update } = useSession()
  const [stats, setStats] = useState<AdminStats | null>(() => cache?.data ?? null)
  const [error, setError] = useState('')
  const [lastUpdate, setLastUpdate] = useState<Date | null>(() => (cache ? new Date(cache.at) : null))

  const load = useCallback(
    async (force: boolean) => {
      try {
        const data = await fetchStats(force)
        setStats(data)
        setError('')
        setLastUpdate(new Date(cache?.at ?? Date.now()))
      } catch (err) {
        // sessione scaduta: ricarica la sessione, il layout mostrerà il login
        if (err instanceof ApiError && (err.status === 401 || err.status === 403)) void update()
        setError(errorMessage(err))
        // in caso di errore restano i dati precedenti
      }
    },
    [update],
  )

  useEffect(() => {
    void load(false)
    const timer = setInterval(() => {
      if (document.visibilityState === 'visible') void load(false)
    }, ADMIN_STATS_INTERVAL_MS)
    const onRefresh = () => void load(true)
    window.addEventListener(ADMIN_STATS_EVENT, onRefresh)
    return () => {
      clearInterval(timer)
      window.removeEventListener(ADMIN_STATS_EVENT, onRefresh)
    }
  }, [load])

  return { stats, error, lastUpdate }
}
