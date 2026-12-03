'use client'

import Link from 'next/link'
import { useRouter, useSearchParams } from 'next/navigation'
import { Suspense, useEffect, useState } from 'react'
import type { FormEvent } from 'react'

import Caricamento from '@/components/Caricamento'
import type { RestaurantListItem } from '@/components/admin/types'
import { apiGet, errorMessage, qs } from '@/lib/api'

type ListResponse = {
  restaurants: RestaurantListItem[]
  total:       number
  perPage:     number
  nextCursor:  string | null
}

function fmt(iso: string) {
  return new Date(iso).toLocaleDateString('it-IT', { day: '2-digit', month: '2-digit', year: 'numeric' })
}

const statusBadge = (s: string) => ({
  approved: 'bg-emerald-500/20 text-emerald-400',
  rejected: 'bg-red-500/20 text-red-400',
  pending:  'bg-amber-400/20 text-amber-400',
}[s] ?? 'bg-white/10 text-white/40')

const statusLabel = { approved: 'Approvato', rejected: 'Rifiutato', pending: 'In attesa' }

function RistorantiContent() {
  const router       = useRouter()
  const searchParams = useSearchParams()
  const spString     = searchParams?.toString() ?? ''

  const cursorId = searchParams?.get('cursor') ?? null
  const status   = searchParams?.get('status') ?? ''
  const search   = searchParams?.get('search')?.trim() ?? ''

  const [data,  setData]  = useState<ListResponse | null>(null)
  const [error, setError] = useState('')

  useEffect(() => {
    let alive = true
    setError('')
    apiGet<ListResponse>(`/admin/restaurants${qs({ status, search, cursor: cursorId })}`)
      .then((res) => { if (alive) setData(res) })
      .catch((err) => { if (alive) setError(errorMessage(err)) })
    return () => { alive = false }
  }, [status, search, cursorId])

  const restaurants = data?.restaurants ?? []
  const total       = data?.total ?? 0
  const perPage     = data?.perPage ?? 25
  const hasNextPage = !!data?.nextCursor
  const nextCursor  = data?.nextCursor ?? null

  function cursorLink(c: string | null) {
    const sp = new URLSearchParams(spString)
    sp.delete('cursor')
    if (c) sp.set('cursor', c)
    return `/admin/ristoranti?${sp.toString()}`
  }

  function handleSearch(e: FormEvent<HTMLFormElement>) {
    e.preventDefault()
    const value = String(new FormData(e.currentTarget).get('search') ?? '').trim()
    router.push(`/admin/ristoranti${qs({ status, search: value })}`)
  }

  return (
    <main className="min-h-screen w-full overflow-x-hidden px-4 py-6 sm:px-6 sm:py-8">
      <div className="mx-auto w-full max-w-6xl space-y-6">

        {/* Header */}
        <div className="flex flex-wrap items-start justify-between gap-4">
          <div>
            <p className="text-xs font-black uppercase tracking-widest text-[#ff6b00]">Super Admin</p>
            <h1 className="mt-1 text-3xl font-black">Locali</h1>
            <p className="mt-1 text-sm font-bold text-white/40">{data ? `${total} totali` : '…'}</p>
          </div>
          <div className="flex items-center gap-2">
            <Link
              href="/admin/ristoranti/create"
              className="flex h-9 items-center gap-2 rounded-xl bg-[#ff6b00] px-4 text-xs font-black text-black transition hover:bg-[#e55f00]"
            >
              <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="3">
                <path d="M12 5v14M5 12h14"/>
              </svg>
              Crea locale
            </Link>
            <Link href="/admin/richieste" className="flex h-9 items-center gap-2 rounded-xl border border-white/10 px-3 text-xs font-black text-white/60 transition hover:border-white/30 hover:text-white">
              Richieste →
            </Link>
          </div>
        </div>

        {/* Search */}
        <form onSubmit={handleSearch} className="flex items-center gap-2">
          <div className="relative flex-1 max-w-sm">
            <svg className="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-white/30" width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.5">
              <circle cx="11" cy="11" r="8"/><path d="m21 21-4.35-4.35"/>
            </svg>
            <input
              key={search}
              type="text"
              name="search"
              defaultValue={search}
              placeholder="Cerca per nome, email, città…"
              className="w-full rounded-xl border border-white/10 bg-white/[0.04] py-2 pl-8 pr-9 text-xs font-bold text-white placeholder:text-white/25 outline-none focus:border-[#ff6b00]/50"
            />
            {search && (
              <Link
                href={`/admin/ristoranti${qs({ status })}`}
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

        {/* Filters */}
        <div className="flex flex-wrap items-center gap-2">
          {[
            { key: '',          label: 'Tutti'       },
            { key: 'pending',   label: 'In attesa'   },
            { key: 'approved',  label: 'Approvati'   },
            { key: 'rejected',  label: 'Rifiutati'   },
          ].map((f) => {
            const sp = new URLSearchParams(spString)
            if (f.key) sp.set('status', f.key); else sp.delete('status')
            sp.delete('cursor')
            return (
              <Link
                key={f.key}
                href={`/admin/ristoranti?${sp.toString()}`}
                className={`rounded-full px-3 py-1.5 text-xs font-black transition ${
                  status === f.key
                    ? 'bg-[#ff6b00] text-black'
                    : 'border border-white/10 text-white/50 hover:text-white'
                }`}
              >
                {f.label}
              </Link>
            )
          })}
        </div>

        {error && (
          <div className="rounded-2xl border border-red-500/30 bg-red-500/[0.06] px-5 py-3 text-sm font-black text-red-400">
            {error}
          </div>
        )}

        {/* Table */}
        {!data ? (
          !error && <Caricamento variant="dark" pieno={false} />
        ) : (
        <div className="overflow-hidden rounded-2xl border border-white/[0.07] bg-white/[0.03]">
          {/* Mobile cards */}
          <div className="grid gap-3 p-4 lg:hidden">
            {restaurants.length === 0 && (
              <p className="py-8 text-center text-sm font-bold text-white/25">Nessun locale trovato.</p>
            )}
            {restaurants.map((r) => (
              <div key={r.id} className="rounded-xl border border-white/[0.07] bg-white/[0.03] p-4">
                <div className="flex items-start justify-between gap-2">
                  <div>
                    <p className="font-black text-white">{r.name}</p>
                    <p className="text-xs font-bold text-white/40">{r.city ?? '—'} · {r.tipo ?? '—'}</p>
                  </div>
                  <span className={`rounded-full px-2.5 py-0.5 text-[10px] font-black ${statusBadge(r.status)}`}>
                    {statusLabel[r.status as keyof typeof statusLabel] ?? r.status}
                  </span>
                </div>
                {r.owner && (
                  <p className="mt-2 text-xs font-bold text-white/35">
                    Proprietario:{' '}
                    <Link href={`/admin/users/${r.owner.id}`} className="text-[#ff6b00] hover:underline">
                      {r.owner.firstName ?? ''} {r.owner.lastName ?? ''} ({r.owner.email})
                    </Link>
                  </p>
                )}
                <div className="mt-2 flex items-center justify-between">
                  <p className="font-mono text-[10px] text-white/25">/{r.slug} · {fmt(r.createdAt)}</p>
                  <Link
                    href={`/admin/ristoranti/${r.id}`}
                    className="rounded-xl border border-white/10 px-2.5 py-1 text-[10px] font-black text-white/50 transition hover:border-[#ff6b00]/50 hover:text-white"
                  >
                    ✏️ Modifica
                  </Link>
                </div>
              </div>
            ))}
          </div>

          {/* Desktop table */}
          <div className="hidden lg:block">
            <table className="w-full border-collapse text-sm">
              <thead className="bg-white/5">
                <tr>
                  {['Nome', 'Città', 'Tipo', 'Email', 'Proprietario', 'Stato', 'Creato', ''].map((h) => (
                    <th key={h} className="px-4 py-3 text-left text-[10px] font-black uppercase text-white/30">
                      {h}
                    </th>
                  ))}
                </tr>
              </thead>
              <tbody>
                {restaurants.length === 0 && (
                  <tr>
                    <td colSpan={8} className="py-12 text-center text-sm font-bold text-white/25">
                      Nessun locale trovato.
                    </td>
                  </tr>
                )}
                {restaurants.map((r) => (
                  <tr key={r.id} className="border-t border-white/[0.05] hover:bg-white/[0.02]">
                    <td className="px-4 py-3 font-black text-white">{r.name}</td>
                    <td className="px-4 py-3 text-xs font-bold text-white/50">{r.city ?? '—'}</td>
                    <td className="px-4 py-3 text-xs font-bold text-white/50">{r.tipo ?? '—'}</td>
                    <td className="px-4 py-3 text-xs font-bold text-white/40">{r.email ?? '—'}</td>
                    <td className="px-4 py-3 text-xs font-bold text-white/50">
                      {r.owner ? (
                        <Link href={`/admin/users/${r.owner.id}`} className="text-[#ff6b00] hover:underline">
                          {r.owner.firstName ?? ''} {r.owner.lastName ?? ''}
                        </Link>
                      ) : '—'}
                    </td>
                    <td className="px-4 py-3">
                      <span className={`rounded-full px-2.5 py-0.5 text-[10px] font-black ${statusBadge(r.status)}`}>
                        {statusLabel[r.status as keyof typeof statusLabel] ?? r.status}
                      </span>
                    </td>
                    <td className="px-4 py-3 text-xs font-bold text-white/30 whitespace-nowrap">
                      {fmt(r.createdAt)}
                    </td>
                    <td className="px-4 py-3">
                      <Link
                        href={`/admin/ristoranti/${r.id}`}
                        className="rounded-xl border border-white/10 px-2.5 py-1.5 text-[10px] font-black text-white/50 transition hover:border-[#ff6b00]/50 hover:text-white"
                      >
                        ✏️ Modifica
                      </Link>
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        </div>
        )}

        {/* Cursor Pagination */}
        {data && (cursorId || hasNextPage) && (
          <div className="flex flex-wrap items-center justify-between gap-3">
            <p className="text-xs font-bold text-white/30">{total} locali totali</p>
            <div className="flex gap-1.5">
              {cursorId && (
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

export default function RistorantiPage() {
  return (
    <Suspense fallback={<Caricamento variant="dark" />}>
      <RistorantiContent />
    </Suspense>
  )
}
