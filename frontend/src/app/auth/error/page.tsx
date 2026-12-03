'use client'

/**
 * /auth/error
 *
 * Pagina di errore del login con Google: il backend PHP reindirizza qui con ?error=<codice>.
 * Mostra messaggi in italiano, mai dettagli tecnici.
 * "Riprova con Google" avvia un nuovo flusso OAuth (nuovo cookie di stato).
 */

import { useSearchParams } from 'next/navigation'
import { Suspense } from 'react'

import AuthErrorClient from './AuthErrorClient'

function AuthErrorConParametri() {
  const searchParams = useSearchParams()
  return <AuthErrorClient error={searchParams.get('error') ?? undefined} />
}

export default function AuthErrorPage() {
  return (
    <Suspense fallback={null}>
      <AuthErrorConParametri />
    </Suspense>
  )
}
