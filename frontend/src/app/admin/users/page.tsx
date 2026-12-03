'use client'

import Link from 'next/link'
import { Suspense } from 'react'
import { useSearchParams } from 'next/navigation'

import { qs } from '@/lib/api'
import { useRequireAuth } from '@/lib/useRequireAuth'
import UsersFilters from './UsersFilters'
import { CaricamentoAdmin, ErroreAdmin, PaginaAdmin, fmtData, fmtId, roleBadge, useApiData } from './shared'

type SortField = 'numericId' | 'firstName' | 'lastName' | 'email' | 'role' | 'createdAt' | 'suspended'

type UtenteLista = {
  id: string
  numericId: number
  firstName: string | null
  lastName: string | null
  email: string
  phone: string | null
  role: string
  suspended: boolean
  createdAt: string
  hasPassword: boolean
}

type RispostaUtenti = {
  users: UtenteLista[]
  totalAll: number
  totalFiltered: number
  activeCount: number
  suspendedCount: number
  perPage: number
  hasNextPage: boolean
  nextCursor: number | null
}

// perPage=0 ("Tutti") rimosso — a regime troppi dati. Massimo 100.
const VALID_PER_PAGE = [25, 50, 100]

// ── page ──────────────────────────────────────────────────────────────────────

export default function AdminUsersPage() {
  return (
    <Suspense fallback={<CaricamentoAdmin />}>
      <AdminUsersContent />
    </Suspense>
  )
}

function AdminUsersContent() {
  const { ready } = useRequireAuth({ roles: ['super_admin'] })
  const searchParams = useSearchParams()

  // Paginazione a cursore: cursor = numericId dell'ultimo elemento della pagina precedente
  const cursorParsed = parseInt(searchParams.get('cursor') ?? '', 10)
  const cursorNumericId = cursorParsed > 0 ? cursorParsed : null
  const perPageParsed = parseInt(searchParams.get('perPage') ?? '25', 10)
  const perPage = VALID_PER_PAGE.includes(perPageParsed) ? perPageParsed : 25
  const search       = searchParams.get('search')?.trim() ?? ''
  const roleFilter   = searchParams.get('role')   ?? ''
  const statusFilter = searchParams.get('status') ?? ''
  const sort  = (searchParams.get('sort') as SortField | null) || 'createdAt'
  const order = searchParams.get('order') === 'asc' ? 'asc' : 'desc'

  const path = ready
    ? '/admin/users' + qs({
        search,
        role: roleFilter,
        status: statusFilter,
        sort,
        order,
        perPage,
        cursor: cursorNumericId,
      })
    : null
  const { data, error, loading, reload } = useApiData<RispostaUtenti>(path)

  if (!ready) return <CaricamentoAdmin />
  if (!data) {
    if (error) return <ErroreAdmin messaggio={error} onRiprova={() => void reload()} />
    return <CaricamentoAdmin />
  }

  const { users, totalAll, totalFiltered, activeCount, suspendedCount, hasNextPage, nextCursor } = data

  function sortLink(field: SortField) {
    const newOrder = sort === field && order === 'asc' ? 'desc' : 'asc'
    const sp = new URLSearchParams(searchParams.toString())
    sp.set('sort', field)
    sp.set('order', newOrder)
    sp.delete('cursor')  // reset pagination when sort changes
    return `/admin/users?${sp.toString()}`
  }

  function sortIcon(field: SortField) {
    if (sort !== field) return <span className="ml-1 opacity-30 text-[10px]">↕</span>
    return <span className="ml-1 text-[10px] text-[#ff6b00]">{order === 'asc' ? '↑' : '↓'}</span>
  }

  function cursorLink(c: number | null) {
    const sp = new URLSearchParams(searchParams.toString())
    if (c) sp.set('cursor', String(c)); else sp.delete('cursor')
    return `/admin/users?${sp.toString()}`
  }

  const COL_HEADERS: [SortField | null, string][] = [
    ['numericId', '#ID'],
    ['createdAt', 'Data reg.'],
    ['firstName', 'Nome'],
    ['lastName',  'Cognome'],
    ['email',     'Email'],
    [null,        'Telefono'],
    ['role',      'Ruolo'],
    [null,        'Metodo'],
    ['suspended', 'Stato'],
  ]

  return (
    <PaginaAdmin>
      <section className="mx-auto w-full max-w-7xl">

        {/* Header */}
        <div className="mb-6 flex items-start justify-between gap-4 flex-wrap">
          <div>
            <p className="text-xs font-black uppercase tracking-widest text-[#ff6b00]">Super admin</p>
            <h1 className="mt-1 text-3xl font-black">Utenti</h1>
          </div>
          <Link
            href="/admin/log"
            className="flex h-9 items-center gap-2 rounded-xl border border-white/10 px-3 text-xs font-black text-white/60 transition hover:border-white/30 hover:text-white"
          >
            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.5">
              <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/>
              <polyline points="14 2 14 8 20 8"/>
              <line x1="16" y1="13" x2="8" y2="13"/>
              <line x1="16" y1="17" x2="8" y2="17"/>
            </svg>
            Log admin
          </Link>
        </div>

        {/* Stats */}
        <div className="mb-6 grid gap-3 sm:grid-cols-3">
          {[
            { label: 'Utenti totali', value: totalAll      },
            { label: 'Attivi',        value: activeCount   },
            { label: 'Sospesi',       value: suspendedCount },
          ].map((s) => (
            <article key={s.label} className="rounded-2xl bg-white p-4 text-black">
              <p className="text-xs font-black uppercase text-black/45">{s.label}</p>
              <p className="mt-2 text-3xl font-black">{s.value}</p>
            </article>
          ))}
        </div>

        {/* Main card */}
        <div className="rounded-2xl bg-white p-5 text-black shadow-[0_8px_30px_rgba(0,0,0,0.25)]">

          <UsersFilters totalUsers={totalAll} totalFiltered={totalFiltered} loading={loading} />

          {error && (
            <div className="mb-4 flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-red-200 bg-red-50 px-4 py-3" role="alert">
              <p className="text-sm font-bold text-red-700">{error}</p>
              <button
                type="button"
                className="rounded-xl border border-red-200 bg-white px-3 py-1.5 text-xs font-black text-red-600 transition hover:bg-red-100"
                onClick={() => void reload()}
              >
                Riprova
              </button>
            </div>
          )}

          {/* ── Mobile: cards ── */}
          <div className="grid gap-4 xl:hidden">
            {users.length === 0 && (
              <p className="py-10 text-center text-sm font-black text-black/40">Nessun utente trovato.</p>
            )}
            {users.map((u) => (
              <Link
                key={u.id}
                href={`/admin/users/${u.id}`}
                className="block rounded-2xl border border-black/8 bg-black/[0.02] p-4 transition hover:border-[#ff6b00]/40 hover:bg-[#ff6b00]/5"
              >
                <div className="flex items-start justify-between gap-2">
                  <div className="min-w-0">
                    <p className="text-xs font-black text-black/35">{fmtId(u.numericId)}</p>
                    <p className="mt-0.5 font-black text-black truncate">
                      {u.firstName ?? ''} {u.lastName ?? ''}
                    </p>
                    <p className="text-sm font-bold text-black/55 break-all">{u.email}</p>
                  </div>
                  <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.5" className="mt-1 shrink-0 text-black/30">
                    <path d="M9 18l6-6-6-6"/>
                  </svg>
                </div>
                <div className="mt-3 flex flex-wrap items-center gap-2">
                  <span className={`rounded-full px-2.5 py-0.5 text-xs font-black ${roleBadge(u.role)}`}>{u.role}</span>
                  <span className={`rounded-full px-2.5 py-0.5 text-xs font-black ${u.suspended ? 'bg-red-100 text-red-700' : 'bg-emerald-100 text-emerald-700'}`}>
                    {u.suspended ? 'sospeso' : 'attivo'}
                  </span>
                  <span className="rounded-full bg-black/5 px-2.5 py-0.5 text-xs font-black text-black/50">
                    {!u.hasPassword ? 'Google' : 'Email'}
                  </span>
                  <span className="ml-auto text-xs font-bold text-black/40">{fmtData(u.createdAt)}</span>
                </div>
              </Link>
            ))}
          </div>

          {/* ── Desktop: table ── */}
          <div className="hidden xl:block">
            <div className="overflow-hidden rounded-2xl border border-black/8">
              <div className="overflow-x-auto">
                <table className="w-full min-w-[960px] border-collapse text-left text-sm">
                  <thead className="bg-black text-white">
                    <tr>
                      {COL_HEADERS.map(([field, label]) => (
                        <th key={label} className="px-4 py-3 text-xs font-black uppercase whitespace-nowrap">
                          {field ? (
                            <Link href={sortLink(field)} className="inline-flex items-center transition hover:text-[#ff6b00]">
                              {label}{sortIcon(field)}
                            </Link>
                          ) : label}
                        </th>
                      ))}
                      <th className="px-4 py-3 text-xs font-black uppercase">Dettaglio</th>
                    </tr>
                  </thead>
                  <tbody>
                    {users.length === 0 && (
                      <tr>
                        <td colSpan={10} className="py-12 text-center text-sm font-black text-black/40">
                          Nessun utente trovato.
                        </td>
                      </tr>
                    )}
                    {users.map((u) => (
                      <tr key={u.id} className="border-t border-black/6 transition hover:bg-[#ff6b00]/5">
                        <td className="px-4 py-3 font-mono text-xs font-black text-black/50">{fmtId(u.numericId)}</td>
                        <td className="px-4 py-3 text-xs font-bold text-black/55 whitespace-nowrap">{fmtData(u.createdAt)}</td>
                        <td className="px-4 py-3 font-black text-black">{u.firstName ?? '—'}</td>
                        <td className="px-4 py-3 font-bold text-black/70">{u.lastName ?? '—'}</td>
                        <td className="px-4 py-3 font-bold text-black/65 break-all max-w-[200px]">{u.email}</td>
                        <td className="px-4 py-3 text-xs font-bold text-black/50 whitespace-nowrap">{u.phone ?? '—'}</td>
                        <td className="px-4 py-3">
                          <span className={`rounded-full px-2.5 py-0.5 text-xs font-black whitespace-nowrap ${roleBadge(u.role)}`}>{u.role}</span>
                        </td>
                        <td className="px-4 py-3">
                          <span className={`rounded-full px-2.5 py-0.5 text-xs font-black ${!u.hasPassword ? 'bg-blue-100 text-blue-700' : 'bg-gray-100 text-gray-600'}`}>
                            {!u.hasPassword ? 'Google' : 'Email'}
                          </span>
                        </td>
                        <td className="px-4 py-3">
                          <span className={`rounded-full px-2.5 py-0.5 text-xs font-black ${u.suspended ? 'bg-red-100 text-red-700' : 'bg-emerald-100 text-emerald-700'}`}>
                            {u.suspended ? 'sospeso' : 'attivo'}
                          </span>
                        </td>
                        <td className="px-4 py-3">
                          <Link
                            href={`/admin/users/${u.id}`}
                            className="inline-flex items-center gap-1 rounded-xl bg-black px-3 py-1.5 text-xs font-black text-white transition hover:bg-[#ff6b00]"
                          >
                            Apri →
                          </Link>
                        </td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
            </div>
          </div>

          {/* ── Cursor Pagination ── */}
          {(cursorNumericId || hasNextPage) && (
            <div className="mt-6 flex flex-wrap items-center justify-between gap-3">
              <p className="text-xs font-black text-black/45">
                {totalFiltered} risultati
              </p>
              <div className="flex gap-2">
                {cursorNumericId && (
                  <Link
                    href={cursorLink(null)}
                    className="rounded-xl border border-black/10 px-3 py-1.5 text-xs font-black text-black transition hover:bg-[#ff6b00] hover:text-white hover:border-[#ff6b00]"
                  >
                    ← Inizio
                  </Link>
                )}
                {hasNextPage && nextCursor && (
                  <Link
                    href={cursorLink(nextCursor)}
                    className="rounded-xl border border-black/10 px-3 py-1.5 text-xs font-black text-black transition hover:bg-[#ff6b00] hover:text-white hover:border-[#ff6b00]"
                  >
                    Successivi {perPage} →
                  </Link>
                )}
              </div>
            </div>
          )}
        </div>
      </section>
    </PaginaAdmin>
  )
}
