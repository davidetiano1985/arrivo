'use client'

import Link from 'next/link'
import { useSearchParams } from 'next/navigation'
import { Suspense, useEffect, useState } from 'react'

import GoogleSignInButton from '@/components/GoogleSignInButton'
import { getProviders } from '@/lib/auth-client'
import RegistrazioneForm from './RegistrazioneForm'

function AvvisoLinkScaduto() {
  const searchParams = useSearchParams()
  if (searchParams.get('errore') !== 'link-scaduto') return null
  return (
    <div className="mt-4 rounded-xl bg-red-50 px-3 py-3 text-sm font-bold text-red-600">
      Il link di verifica è scaduto o già utilizzato. Registrati di nuovo per ricevere un nuovo link.
    </div>
  )
}

export default function RegistratiPage() {
  const [googleEnabled, setGoogleEnabled] = useState(false)
  useEffect(() => {
    getProviders().then((p) => setGoogleEnabled(p.google))
  }, [])
  return (
    <main className="flex min-h-screen items-center justify-center bg-black px-4 py-12">
      <div className="w-full max-w-sm">
        <div className="mb-8 flex flex-col items-center">
          <Link href="/">
            <img src="/arrivo_logo.svg" alt="Arrivo" className="h-10 w-auto" />
          </Link>
          <p className="mt-1 text-xs font-bold uppercase text-white/45">
            Prenota · Ordina · Arriva
          </p>
        </div>

        <div className="rounded-[2rem] bg-white p-6 text-black shadow-[0_24px_70px_rgba(0,0,0,0.5)]">
          <h1 className="text-2xl font-black">Crea il tuo account</h1>
          <p className="mt-1 text-sm font-bold text-black/55">
            Registrati come cliente per ordinare e prenotare dai migliori locali.
          </p>

          <Suspense fallback={null}>
            <AvvisoLinkScaduto />
          </Suspense>

          <RegistrazioneForm />

          <p className="mt-5 text-center text-sm font-bold text-black/55">
            Hai già un account?{' '}
            <Link className="font-black text-[#ff6b00]" href="/login">
              Accedi
            </Link>
          </p>

          {googleEnabled && (
            <>
              <div className="relative mt-5">
                <div className="absolute inset-0 flex items-center">
                  <div className="w-full border-t border-black/10" />
                </div>
                <div className="relative flex justify-center">
                  <span className="bg-white px-3 text-xs font-bold text-black/40">
                    oppure
                  </span>
                </div>
              </div>

              <GoogleSignInButton label="Registrati con Google" />
            </>
          )}

          <div className="mt-5 rounded-2xl bg-black/[0.04] p-4">
            <p className="text-xs font-black uppercase text-black/45">
              Sei un gestore di locale?
            </p>
            <p className="mt-2 text-sm font-bold text-black/55">
              Registra ristoranti, creperie, bakery e qualsiasi locale food su
              Arrivo.
            </p>
            <Link
              className="mt-3 inline-block rounded-xl bg-black px-4 py-2 text-xs font-black text-white"
              href="/registrati/locale"
            >
              Registra il tuo locale →
            </Link>
          </div>
        </div>
      </div>
    </main>
  )
}
