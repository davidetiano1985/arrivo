'use client'

/**
 * Sostituto di next-auth/react per il backend PHP.
 * Stessa forma di API dove possibile: SessionProvider, useSession, signIn, signOut.
 *
 *   const { data: session, status, update } = useSession()
 *   session?.user.role / firstName / lastName / hasPassword / profileIncomplete
 */

import { createContext, useCallback, useContext, useEffect, useMemo, useState } from 'react'
import type { ReactNode } from 'react'

import { apiGet, apiPost, ApiError } from './api'

export type UserRole = 'super_admin' | 'gestore_locale' | 'manager' | 'staff' | 'cliente'

export type SessionUser = {
  id: string
  email: string
  name: string | null
  image: string | null
  role: UserRole
  firstName: string
  lastName: string
  hasPassword: boolean
  profileIncomplete: boolean
}

export type Session = { user: SessionUser }
export type SessionStatus = 'loading' | 'authenticated' | 'unauthenticated'

type Ctx = {
  data: Session | null
  status: SessionStatus
  update: () => Promise<Session | null>
}

const SessionContext = createContext<Ctx>({
  data: null,
  status: 'loading',
  update: async () => null,
})

async function fetchSession(): Promise<Session | null> {
  try {
    const res = await apiGet<{ user: SessionUser | null }>('/me')
    return res.user ? { user: res.user } : null
  } catch {
    return null
  }
}

export function SessionProvider({ children }: { children: ReactNode }) {
  const [data, setData] = useState<Session | null>(null)
  const [status, setStatus] = useState<SessionStatus>('loading')

  const update = useCallback(async () => {
    const s = await fetchSession()
    setData(s)
    setStatus(s ? 'authenticated' : 'unauthenticated')
    return s
  }, [])

  useEffect(() => {
    void update()
    // ricontrolla la sessione quando la scheda torna visibile
    const onVisible = () => {
      if (document.visibilityState === 'visible') void update()
    }
    document.addEventListener('visibilitychange', onVisible)
    return () => document.removeEventListener('visibilitychange', onVisible)
  }, [update])

  const value = useMemo(() => ({ data, status, update }), [data, status, update])
  return <SessionContext.Provider value={value}>{children}</SessionContext.Provider>
}

export function useSession(): Ctx {
  return useContext(SessionContext)
}

/** Sessione corrente letta direttamente dal server (senza contesto). */
export function getSession(): Promise<Session | null> {
  return fetchSession()
}

type SignInResult = { ok: boolean; error: string | null; status: number; url: string | null }

/**
 * signIn('credentials', { email, password }) → { ok, error, url }
 * signIn('google', { callbackUrl }) → reindirizza a Google
 */
export async function signIn(
  provider: 'credentials' | 'google',
  opts: { email?: string; password?: string; callbackUrl?: string; redirect?: boolean } = {},
): Promise<SignInResult> {
  if (provider === 'google') {
    const cb = opts.callbackUrl && opts.callbackUrl.startsWith('/') ? opts.callbackUrl : '/'
    window.location.href = `/api/auth/google?callbackUrl=${encodeURIComponent(cb)}`
    return { ok: true, error: null, status: 200, url: null }
  }

  try {
    const res = await apiPost<{ ok: true; redirect: string }>('/auth/login', {
      email: opts.email ?? '',
      password: opts.password ?? '',
    })
    return { ok: true, error: null, status: 200, url: res.redirect }
  } catch (err) {
    if (err instanceof ApiError) {
      return { ok: false, error: err.message, status: err.status, url: null }
    }
    return { ok: false, error: 'Si è verificato un errore. Riprova.', status: 0, url: null }
  }
}

export async function signOut(opts: { callbackUrl?: string } = {}): Promise<void> {
  try {
    await apiPost('/auth/logout')
  } catch {
    // anche se la chiamata fallisce, porta l'utente fuori
  }
  window.location.href = opts.callbackUrl && opts.callbackUrl.startsWith('/') ? opts.callbackUrl : '/'
}

/** Provider di login disponibili (Google attivo solo se configurato sul server). */
export async function getProviders(): Promise<{ credentials: boolean; google: boolean }> {
  try {
    return await apiGet<{ credentials: boolean; google: boolean }>('/auth/providers')
  } catch {
    return { credentials: true, google: false }
  }
}
