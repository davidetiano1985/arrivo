'use client'

/**
 * Protezione lato client delle pagine private (sostituisce il vecchio middleware.ts).
 * La sicurezza vera è sul server PHP: ogni endpoint controlla sessione e ruolo.
 * Questo hook serve solo a reindirizzare l'utente e a non mostrare pagine vuote.
 *
 *   const { session, ready } = useRequireAuth({ roles: ['super_admin'] })
 *   if (!ready) return <Caricamento />
 */

import { usePathname, useRouter } from 'next/navigation'
import { useEffect } from 'react'

import { useSession } from './auth-client'
import type { Session, UserRole } from './auth-client'

type Opts = {
  /** Ruoli ammessi; se omesso basta essere loggati. */
  roles?: UserRole[]
  /** Dove mandare chi non ha il ruolo giusto (default "/"). */
  forbiddenRedirect?: string
}

export function useRequireAuth(opts: Opts = {}): {
  session: Session | null
  ready: boolean
  status: 'loading' | 'authenticated' | 'unauthenticated'
} {
  const { data, status } = useSession()
  const router = useRouter()
  const pathname = usePathname() || '/'
  const rolesKey = (opts.roles ?? []).join(',')
  const forbidden = opts.forbiddenRedirect ?? '/'

  const role = data?.user.role
  const incomplete = !!data?.user.profileIncomplete && role !== 'super_admin'
  const roleOk = !opts.roles || (role !== undefined && opts.roles.includes(role))

  useEffect(() => {
    if (status === 'loading') return
    if (!data) {
      router.replace(`/login?callbackUrl=${encodeURIComponent(pathname)}`)
      return
    }
    if (incomplete && pathname !== '/completa-profilo') {
      router.replace('/completa-profilo')
      return
    }
    if (!roleOk) {
      router.replace(forbidden)
    }
    // rolesKey rappresenta opts.roles
  }, [status, data, incomplete, roleOk, pathname, router, forbidden, rolesKey])

  const ready = status === 'authenticated' && !!data && roleOk && (!incomplete || pathname === '/completa-profilo')
  return { session: data, ready, status }
}
