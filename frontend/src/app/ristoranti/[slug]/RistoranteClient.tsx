'use client'

import Link from 'next/link'
import { useEffect, useState } from 'react'

import NotFound from '@/app/not-found'
import Caricamento from '@/components/Caricamento'
import NavbarPubblica from '@/components/NavbarPubblica'
import { ApiError, apiGet, errorMessage } from '@/lib/api'
import { usePathSegment } from '@/lib/usePathSegment'

type Ristorante = {
  id: string
  name: string
  slug: string
  tipo: string | null
  description: string | null
  address: string | null
  city: string | null
  phone: string | null
  email: string | null
}

type Stato =
  | { tipo: 'caricamento' }
  | { tipo: 'ok'; r: Ristorante }
  | { tipo: 'non-trovato' }
  | { tipo: 'errore'; messaggio: string }

/** Con l'export statico i metadata non possono essere dinamici: titolo e descrizione lato client. */
function impostaMetadati(title: string, description?: string) {
  document.title = title
  if (description !== undefined) {
    document.querySelector('meta[name="description"]')?.setAttribute('content', description)
  }
}

function InfoRow({ label, value }: { label: string; value: string }) {
  return (
    <div className="flex items-start gap-4 border-b border-white/6 px-6 py-4 last:border-0">
      <span className="w-24 shrink-0 text-xs font-black uppercase text-white/30">{label}</span>
      <span className="break-all text-sm font-bold text-white/80">{value}</span>
    </div>
  )
}

function ComingSoonCard({ title, text }: { title: string; text: string }) {
  return (
    <div className="rounded-[1.5rem] border border-white/8 bg-white/[0.04] p-6">
      <p className="text-xs font-black uppercase text-[#ff6b00]">{title}</p>
      <button
        className="mt-3 w-full rounded-xl border border-white/10 bg-white/[0.04] py-3 text-sm font-black text-white/25 cursor-not-allowed"
        disabled
        type="button"
      >
        {text}
      </button>
      <p className="mt-2 text-xs font-bold text-white/20">Disponibile prossimamente</p>
    </div>
  )
}

export default function RistoranteClient() {
  const slug = usePathSegment('/ristoranti/')
  const [montato, setMontato] = useState(false)
  const [stato, setStato] = useState<Stato>({ tipo: 'caricamento' })

  // usePathSegment legge l'URL dopo il montaggio: prima di allora slug è sempre null
  useEffect(() => {
    setMontato(true)
  }, [])

  useEffect(() => {
    if (!montato) return
    if (!slug) {
      setStato({ tipo: 'non-trovato' })
      return
    }
    let annullato = false
    setStato({ tipo: 'caricamento' })
    apiGet<{ ristorante: Ristorante }>(`/ristoranti/${encodeURIComponent(slug)}`)
      .then((res) => {
        if (!annullato) setStato({ tipo: 'ok', r: res.ristorante })
      })
      .catch((err) => {
        if (annullato) return
        if (err instanceof ApiError && err.status === 404) setStato({ tipo: 'non-trovato' })
        else setStato({ tipo: 'errore', messaggio: errorMessage(err) })
      })
    return () => {
      annullato = true
    }
  }, [montato, slug])

  useEffect(() => {
    if (stato.tipo === 'non-trovato') {
      impostaMetadati('Locale non trovato — Arrivo')
    } else if (stato.tipo === 'ok') {
      const r = stato.r
      impostaMetadati(
        `${r.name}${r.city ? ` · ${r.city}` : ''} — Arrivo`,
        r.description || `${r.tipo ? r.tipo + ' a ' : ''}${r.city ?? ''} — prenota e ordina su Arrivo.`,
      )
    }
  }, [stato])

  if (stato.tipo === 'non-trovato') return <NotFound />

  if (stato.tipo !== 'ok') {
    return (
      <main className="min-h-screen bg-black text-white">
        <NavbarPubblica />
        {stato.tipo === 'caricamento' ? (
          <Caricamento variant="dark" />
        ) : (
          <div className="mx-auto max-w-screen-xl px-4 py-16 sm:px-6">
            <p className="text-lg font-black">Impossibile caricare il locale</p>
            <p className="mt-2 text-sm font-bold text-white/45">{stato.messaggio}</p>
          </div>
        )}
      </main>
    )
  }

  const r = stato.r

  const contactRows = [
    r.tipo && { label: 'Tipo', value: r.tipo },
    r.city && { label: 'Città', value: r.city },
    r.address && { label: 'Indirizzo', value: r.address },
    r.phone && { label: 'Telefono', value: r.phone },
    r.email && { label: 'Email', value: r.email },
  ].filter(Boolean) as { label: string; value: string }[]

  return (
    <main className="min-h-screen bg-black text-white">

      <NavbarPubblica />

      <div className="mx-auto max-w-screen-xl px-4 py-6 sm:px-6 sm:py-10">
        <div className="max-w-2xl">

          {/* ── Hero ── */}
          <div className="rounded-[2rem] bg-[#ff6b00] p-6 sm:p-8">
            {r.tipo && (
              <p className="mb-2 text-sm font-black uppercase text-black/55">{r.tipo}</p>
            )}
            <h1 className="break-words text-4xl font-black tracking-tight sm:text-5xl">
              {r.name}
            </h1>
            {r.city && (
              <p className="mt-2 text-lg font-bold text-black/65">{r.city}</p>
            )}
            {r.description && (
              <p className="mt-4 text-base font-semibold leading-relaxed text-black/70">
                {r.description}
              </p>
            )}
          </div>

          {/* ── Info contatto ── */}
          {contactRows.length > 0 && (
            <div className="mt-6 overflow-hidden rounded-[1.5rem] border border-white/8 bg-white/[0.04]">
              <div className="border-b border-white/8 px-6 py-4">
                <p className="text-xs font-black uppercase text-white/35">Informazioni</p>
              </div>
              {contactRows.map(({ label, value }) => (
                <InfoRow key={label} label={label} value={value} />
              ))}
            </div>
          )}

          {/* ── CTA coming soon ── */}
          <div className="mt-6 grid gap-4 sm:grid-cols-2">
            <ComingSoonCard
              text="Prenota un tavolo"
              title="Prenotazioni"
            />
            <ComingSoonCard
              text="Ordina prima di arrivare"
              title="Ordina prima"
            />
          </div>

          {/* ── Footer mini ── */}
          <div className="mt-10 flex items-center justify-between gap-4 border-t border-white/6 pt-6">
            <p className="text-xs font-bold text-white/20">
              Powered by{' '}
              <Link className="font-black text-white/35 hover:text-white transition" href="/">
                Arrivo
              </Link>
            </p>
            <Link
              className="text-xs font-black text-[#ff6b00] transition hover:text-[#e05e00]"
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
