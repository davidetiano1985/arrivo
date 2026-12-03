'use client'

import { useRouter, useSearchParams } from 'next/navigation'
import { Suspense, useEffect, useState } from 'react'

import { getProviders, useSession } from '@/lib/auth-client'
import LoginForm from './LoginForm'

const ROLE_REDIRECT: Record<string, string> = {
  super_admin:    '/admin',
  gestore_locale: '/ristorante',
}

function LoginConParametri() {
  const searchParams = useSearchParams()
  const router = useRouter()
  const { data: session, status } = useSession()
  const [googleEnabled, setGoogleEnabled] = useState(false)

  const error = searchParams.get('error') ?? undefined
  const callbackUrl = searchParams.get('callbackUrl') ?? undefined

  useEffect(() => {
    getProviders().then((p) => setGoogleEnabled(p.google))
  }, [])

  // Chi è già loggato non vede il login (salvo quando c'è un errore da mostrare)
  useEffect(() => {
    if (error || status !== 'authenticated' || !session) return
    const safeCallback = callbackUrl && callbackUrl.startsWith('/') && !callbackUrl.startsWith('//') ? callbackUrl : undefined
    router.replace(ROLE_REDIRECT[session.user.role] ?? safeCallback ?? '/')
  }, [error, status, session, callbackUrl, router])

  return <LoginForm callbackUrl={callbackUrl} errorParam={error} googleEnabled={googleEnabled} />
}

export default function LoginPage() {
  return (
    <Suspense fallback={null}>
      <LoginConParametri />
    </Suspense>
  )
}
