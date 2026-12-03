'use client'

import Link from 'next/link'
import { Suspense } from 'react'
import { useRouter, useSearchParams } from 'next/navigation'

import Caricamento from '@/components/Caricamento'
import { qs } from '@/lib/api'
import { useRequireAuth } from '@/lib/useRequireAuth'
import { ErroreAdmin, fmtData as fmt, useApiData } from '../users/shared'

type Cliente = {
  id: string
  numericId: number
  firstName: string | null
  lastName: string | null
  email: string
  phone: string | null
  suspended: boolean
  createdAt: string
  hasPassword: boolean
  loginAttempts: number
  isGoogle: boolean
}

type RispostaClienti = {
  clienti: Cliente[]
  total: number
  active: number
  suspended: number
  perPage: number
  hasNextPage: boolean
  nextCursor: number | null
}

function CaricamentoClienti() {
  return (
    <main className="min-h-screen w-full overflow-x-hidden px-4 py-6 sm:px-6 sm:py-8">
      <Caricamento variant="dark" />
    </main>
  )
}

export default function ClientiPage() {
  return (
    <Suspense fallback={<CaricamentoClienti />}>
      <ClientiContent />
    </Suspense>
  )
}

function ClientiContent() {
  const { ready } = useRequireAuth({ roles: ['super_admin'] })
  const router = useRouter()
  const searchParams = useSearchParams()

  const cursorParsed = parseInt(searchParams.get('cursor') ?? '', 10)
  const cursorNumericId = cursorParsed > 0 ? cursorParsed : null
  const status = searchParams.get('status') ?? ''
  const search = searchParams.get('search')?.trim() ?? ''

  const path = ready ? '/admin/clienti' + qs({ search, status, cursor: cursorNumericId }) : null
  const { data, error, reload } = useApiData<RispostaClienti>(path)

  if (!ready) return <CaricamentoClienti />
  if (!data) {
    if (error) return <ErroreAdmin messaggio={error} onRiprova={() => void reload()} />
    return <CaricamentoClienti />
  }

  const { clienti, total, active, suspended, perPage, hasNextPage, nextCursor } = data

  function cursorLink(c: number | null) {
    const sp = new URLSearchParams(searchParams.toString())
    sp.delete('cursor')
    if (c) sp.set('cursor', String(c))
    return `/admin/clienti?${sp.toString()}`
  }

  function onSearch(e: React.FormEvent<HTMLFormElement>) {
    e.preventDefault()
    const fd = new FormData(e.currentTarget)
    const q = fd.get('search')
    router.push(`/admin/clienti${qs({ status, search: typeof q === 'string' ? q.trim() : '' })}`)
  }

  return (
    <main className="min-h-screen w-full overflow-x-hidden px-4 py-6 sm:px-6 sm:py-8">
      <div className="mx-auto w-full max-w-6xl space-y-6">

        {/* Header */}
        <div className="flex flex-wrap items-start justify-between gap-4">
          <div>
            <p className="text-xs font-black uppercase tracking-widest text-[#ff6b00]">Super Admin</p>
            <h1 className="mt-1 text-3xl font-black">Clienti</h1>
          </div>
          <Link href="/admin/users" className="flex h-9 items-center gap-2 rounded-xl border border-white/10 px-3 text-xs font-black text-white/60 transition hover:border-white/30 hover:text-white">
            Tutti gli utenti →
          </Link>
        </div>

        {/* Stats */}
        <div className="grid gap-3 sm:grid-cols-3">
          {[
            { label: 'Clienti totali', value: total,     color: 'text-white'         },
            { label: 'Attivi',         value: active,    color: 'text-emerald-400'   },
            { label: 'Sospesi',        value: suspended, color: suspended > 0 ? 'text-red-400' : 'text-white' },
          ].map((s) => (
            <div key={s.label} className="rounded-2xl border border-white/[0.07] bg-white/[0.04] p-4">
              <p className="text-[10px] font-black uppercase text-white/30">{s.label}</p>
              <p className={`mt-2 text-3xl font-black ${s.color}`}>{s.value}</p>
            </div>
          ))}
        </div>

        {/* Search */}
        <form method="GET" action="/admin/clienti" onSubmit={onSearch} className="flex items-center gap-2">
          {status && <input type="hidden" name="status" value={status} />}
          <div className="relative flex-1 max-w-sm">
            <svg className="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-white/30" width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.5">
              <circle cx="11" cy="11" r="8"/><path d="m21 21-4.35-4.35"/>
            </svg>
            <input
              key={search}
              type="text"
              name="search"
              defaultValue={search}
              placeholder="Cerca per nome, email o #ID…"
              className="w-full rounded-xl border border-white/10 bg-white/[0.04] py-2 pl-8 pr-9 text-xs font-bold text-white placeholder:text-white/25 outline-none focus:border-[#ff6b00]/50"
            />
            {search && (
              <Link
                href={`/admin/clienti?${status ? `status=${encodeURIComponent(status)}` : ''}`}
                className="absolute right-2.5 top-1/2 -translate-y-1/2 text-white/30 hover:text-white"
                aria-label="Cancella ricerca"
              >
                <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="3">
                  <path d="M18 6 6 18M6 6l12 12"/>
                </svg>
              </Link>
            )}
          </div>
          <button
            type="submit"
            className="rounded-xl border border-white/10 px-3 py-2 text-xs font-black text-white/60 transition hover:border-[#ff6b00]/40 hover:text-white"
          >
            Cerca
          </button>
        </form>

        {/* Filter bar */}
        <div className="flex flex-wrap items-center gap-2">
          {[
            { key: '',        label: 'Tutti'   },
            { key: 'attivo',  label: 'Attivi'  },
            { key: 'sospeso', label: 'Sospesi' },
          ].map((f) => {
            const sp = new URLSearchParams(searchParams.toString())
            if (f.key) sp.set('status', f.key); else sp.delete('status')
            sp.delete('page')
            sp.delete('cursor')
            return (
              <Link key={f.key} href={`/admin/clienti?${sp.toString()}`}
                className={`rounded-full px-3 py-1.5 text-xs font-black transition ${
                  status === f.key ? 'bg-[#ff6b00] text-black' : 'border border-white/10 text-white/50 hover:text-white'
                }`}
              >
                {f.label}
              </Link>
            )
          })}
        </div>

        {error && (
          <div className="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-red-500/30 bg-red-500/10 px-4 py-3" role="alert">
            <p className="text-xs font-bold text-red-400">{error}</p>
            <button
              type="button"
              className="rounded-xl border border-white/10 px-3 py-1.5 text-xs font-black text-white/60 transition hover:border-white/30 hover:text-white"
              onClick={() => void reload()}
            >
              Riprova
            </button>
          </div>
        )}

        {/* Table / cards */}
        <div className="overflow-hidden rounded-2xl border border-white/[0.07] bg-white/[0.03]">
          <div className="hidden lg:block">
            <table className="w-full border-collapse text-sm">
              <thead className="bg-white/5">
                <tr>
                  {['#ID', 'Nome', 'Email', 'Telefono', 'Metodo', 'Tentativi', 'Stato', 'Registrato', ''].map((h) => (
                    <th key={h} className="px-4 py-3 text-left text-[10px] font-black uppercase text-white/30">{h}</th>
                  ))}
                </tr>
              </thead>
              <tbody>
                {clienti.length === 0 && (
                  <tr>
                    <td colSpan={9} className="py-12 text-center text-sm font-bold text-white/25">Nessun cliente trovato.</td>
                  </tr>
                )}
                {clienti.map((u) => {
                  const isGoogle = u.isGoogle
                  const method   = isGoogle && !u.hasPassword ? 'Google' : isGoogle ? 'Google+Email' : 'Email'
                  return (
                    <tr key={u.id} className="border-t border-white/[0.05] hover:bg-white/[0.02]">
                      <td className="px-4 py-3 font-mono text-xs text-white/30">#{String(u.numericId).padStart(6,'0')}</td>
                      <td className="px-4 py-3 font-black text-white">{u.firstName ?? ''} {u.lastName ?? ''}</td>
                      <td className="px-4 py-3 text-xs font-bold text-white/50">{u.email}</td>
                      <td className="px-4 py-3 text-xs font-bold text-white/40">{u.phone ?? '—'}</td>
                      <td className="px-4 py-3">
                        <span className={`rounded-full px-2 py-0.5 text-[10px] font-black ${
                          method.includes('Google') ? 'bg-blue-500/20 text-blue-300' : 'bg-white/[0.07] text-white/40'
                        }`}>{method}</span>
                      </td>
                      <td className="px-4 py-3">
                        {u.loginAttempts > 0 && (
                          <span className={`rounded-full px-2 py-0.5 text-[10px] font-black ${
                            u.loginAttempts >= 5 ? 'bg-amber-400/20 text-amber-400' : 'bg-white/10 text-white/40'
                          }`}>{u.loginAttempts}</span>
                        )}
                      </td>
                      <td className="px-4 py-3">
                        <span className={`rounded-full px-2 py-0.5 text-[10px] font-black ${
                          u.suspended ? 'bg-red-500/20 text-red-400' : 'bg-emerald-500/20 text-emerald-400'
                        }`}>{u.suspended ? 'Sospeso' : 'Attivo'}</span>
                      </td>
                      <td className="px-4 py-3 text-xs font-bold text-white/30 whitespace-nowrap">{fmt(u.createdAt)}</td>
                      <td className="px-4 py-3">
                        <Link href={`/admin/users/${u.id}`} className="text-[10px] font-black text-[#ff6b00] hover:underline">
                          Apri →
                        </Link>
                      </td>
                    </tr>
                  )
                })}
              </tbody>
            </table>
          </div>

          {/* Mobile */}
          <div className="grid gap-3 p-4 lg:hidden">
            {clienti.map((u) => (
              <Link key={u.id} href={`/admin/users/${u.id}`}
                className="block rounded-xl border border-white/[0.07] p-4 transition hover:border-[#ff6b00]/30"
              >
                <div className="flex items-start justify-between gap-2">
                  <div>
                    <p className="font-black text-white">{u.firstName ?? ''} {u.lastName ?? ''}</p>
                    <p className="text-xs font-bold text-white/40">{u.email}</p>
                  </div>
                  <span className={`rounded-full px-2 py-0.5 text-[10px] font-black ${
                    u.suspended ? 'bg-red-500/20 text-red-400' : 'bg-emerald-500/20 text-emerald-400'
                  }`}>{u.suspended ? 'Sospeso' : 'Attivo'}</span>
                </div>
              </Link>
            ))}
          </div>
        </div>

        {/* Cursor Pagination */}
        {(cursorNumericId || hasNextPage) && (
          <div className="flex flex-wrap items-center justify-between gap-3">
            <p className="text-xs font-bold text-white/30">{total} clienti totali</p>
            <div className="flex gap-1.5">
              {cursorNumericId && (
                <Link href={cursorLink(null)} className="rounded-xl border border-white/10 px-3 py-1.5 text-xs font-black text-white/60 hover:text-white">← Inizio</Link>
              )}
              {hasNextPage && nextCursor && (
                <Link href={cursorLink(nextCursor)} className="rounded-xl border border-white/10 px-3 py-1.5 text-xs font-black text-white/60 hover:text-white">Successivi {perPage} →</Link>
              )}
            </div>
          </div>
        )}
      </div>
    </main>
  )
}
