'use client'

import Link from 'next/link'
import { useEffect, useState } from 'react'

import { useRequireAuth } from '@/lib/useRequireAuth'
import { usePathSegment } from '@/lib/usePathSegment'
import { CaricamentoAdmin, ErroreAdmin, PaginaAdmin, fmtData as fmt, fmtId, roleBadge, useApiData } from '../shared'
import UserActions from './UserActions'

type DettaglioUtente = {
  user: {
    id: string
    numericId: number
    firstName: string | null
    lastName: string | null
    name: string | null
    email: string
    phone: string | null
    role: string
    suspended: boolean
    emailVerified: string | null
    image: string | null
    createdAt: string
    updatedAt: string
    loginAttempts: number
    tokenVersion: number
    hasPassword: boolean
  }
  isSelf: boolean
  isGoogle: boolean
  loginEvents: { id: string; createdAt: string; success: boolean; ipAddress: string | null; provider: string }[]
  adminLogs: { id: string; createdAt: string; adminEmail: string; action: string; details: string | null }[]
  restaurants: { id: string; name: string; slug: string; city: string | null; status: string }[]
}

const ACTION_LABELS: Record<string, string> = {
  ROLE_CHANGE:          'Cambio ruolo',
  SUSPEND:              'Sospensione',
  UNSUSPEND:            'Riattivazione',
  DELETE_USER:          'Eliminazione',
  RESET_PASSWORD:       'Reset password',
  RESET_LOGIN_ATTEMPTS: 'Reset tentativi',
  CREATE_USER:          'Creazione account',
  APPROVA_RICHIESTA:    'Approva richiesta locale',
  RIFIUTA_RICHIESTA:    'Rifiuta richiesta locale',
  RESOLVE_ALERT:        'Risolvi alert',
  CREATE_ALERT:         'Crea alert',
  FORCE_LOGOUT:         'Forza logout',
  VIEW_AS_USER:         'Visualizza come utente',
  EDIT_USER:            'Modifica dati utente',
}

const TORNA_AGLI_UTENTI = { href: '/admin/users', label: 'Torna agli utenti' }

export default function UserDetailClient() {
  const { ready } = useRequireAuth({ roles: ['super_admin'] })
  const segment = usePathSegment('/admin/users/')
  // usePathSegment è null anche prima del montaggio: distinguiamo "non ancora letto" da "mancante"
  const [mounted, setMounted] = useState(false)
  useEffect(() => setMounted(true), [])

  // /admin/users/create/ è una pagina vera, non un id
  const userId = segment && segment !== 'create' ? segment : null
  const path = ready && userId ? `/admin/users/${encodeURIComponent(userId)}` : null
  const { data, error, status, loading, reload } = useApiData<DettaglioUtente>(path)

  if (!ready || !mounted) return <CaricamentoAdmin />
  if (!userId) return <ErroreAdmin messaggio="Utente non trovato." indietro={TORNA_AGLI_UTENTI} />

  // dati di un altro utente (navigazione tra dettagli): aspetta quelli giusti
  const user = data && data.user.id === userId ? data : null
  if (!user) {
    if (error) {
      return status === 404
        ? <ErroreAdmin messaggio="Utente non trovato." indietro={TORNA_AGLI_UTENTI} />
        : <ErroreAdmin messaggio={error} onRiprova={() => void reload()} indietro={TORNA_AGLI_UTENTI} />
    }
    return <CaricamentoAdmin />
  }

  const u = user.user
  const isSelf = user.isSelf
  const isGoogle = user.isGoogle
  const method = isGoogle && !u.hasPassword
    ? 'Solo Google'
    : isGoogle && u.hasPassword
    ? 'Google + Email'
    : 'Email / Password'

  return (
    <PaginaAdmin>
      <div className="mx-auto w-full max-w-4xl space-y-6">

        {/* Back */}
        <Link
          href="/admin/users"
          className="inline-flex items-center gap-1.5 text-xs font-black text-white/45 transition hover:text-white"
        >
          <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.5">
            <path d="M19 12H5M12 19l-7-7 7-7"/>
          </svg>
          Torna agli utenti
        </Link>

        {/* Header card */}
        <div className="rounded-2xl bg-[#ff6b00] p-5 sm:p-6">
          <p className="text-xs font-black uppercase tracking-widest text-black/50">Dettaglio utente</p>
          <div className="mt-3 flex flex-wrap items-start justify-between gap-4">
            <div>
              <h1 className="text-2xl font-black text-black sm:text-3xl">
                {u.firstName ?? ''} {u.lastName ?? ''}
              </h1>
              <p className="mt-1 break-all text-sm font-bold text-black/70">{u.email}</p>
            </div>
            <div className="flex flex-col items-end gap-2">
              <span className="font-mono text-sm font-black text-black/60">{fmtId(u.numericId)}</span>
              <span className={`rounded-full px-3 py-1 text-xs font-black ${u.suspended ? 'bg-red-600 text-white' : 'bg-emerald-500 text-white'}`}>
                {u.suspended ? 'Sospeso' : 'Attivo'}
              </span>
              {!isSelf && (
                <Link
                  href={`/admin/users/${u.id}/impersonate`}
                  className="mt-1 rounded-xl border border-black/20 bg-black/10 px-3 py-1.5 text-xs font-black text-black transition hover:bg-black/20"
                >
                  👁 Visualizza come utente
                </Link>
              )}
            </div>
          </div>
        </div>

        {/* Data + Actions grid */}
        <div className="grid gap-6 lg:grid-cols-2">

          {/* Data */}
          <div className="rounded-2xl bg-white p-5 text-black">
            <p className="mb-4 text-xs font-black uppercase tracking-widest text-black/45">Dati completi</p>
            <dl className="space-y-3">
              {[
                ['ID numerico',         fmtId(u.numericId)],
                ['ID database',         u.id],
                ['Nome',                u.firstName ?? '—'],
                ['Cognome',             u.lastName  ?? '—'],
                ['Email',               u.email],
                ['Telefono',            u.phone ?? '—'],
                ['Ruolo',               null],
                ['Metodo accesso',      method],
                ['Email verificata',    isGoogle ? 'VERIFICATA ✓' : u.emailVerified ? fmt(u.emailVerified) : 'No'],
                ['Registrato il',       fmt(u.createdAt)],
                ['Ultimo aggiornamento', fmt(u.updatedAt)],
                ['Tentativi login fail.', String(u.loginAttempts)],
              ['Token version',        String(u.tokenVersion)],
              ].map(([label, value]) => (
                <div key={label} className="flex flex-col gap-0.5 border-b border-black/5 pb-2 last:border-0 last:pb-0">
                  <dt className="text-xs font-black uppercase text-black/35">{label}</dt>
                  <dd className="break-all text-sm font-bold text-black">
                    {label === 'Ruolo' ? (
                      <span className={`rounded-full px-2.5 py-0.5 text-xs font-black ${roleBadge(u.role)}`}>{u.role}</span>
                    ) : value}
                  </dd>
                </div>
              ))}
            </dl>
          </div>

          {/* Actions */}
          <div className="rounded-2xl bg-white p-5 text-black">
            <p className="mb-4 text-xs font-black uppercase tracking-widest text-black/45">Azioni super admin</p>
            <UserActions
              userId={u.id}
              isSelf={isSelf}
              currentRole={u.role}
              suspended={u.suspended}
              hasPassword={u.hasPassword}
              loginAttempts={u.loginAttempts}
              tokenVersion={u.tokenVersion}
              firstName={u.firstName ?? ''}
              lastName={u.lastName  ?? ''}
              email={u.email}
              phone={u.phone ?? ''}
              refreshing={loading}
              onChanged={reload}
            />
          </div>
        </div>

        {/* Login history */}
        {user.loginEvents.length > 0 && (
          <div className="rounded-2xl bg-white p-5 text-black">
            <p className="mb-4 text-xs font-black uppercase tracking-widest text-black/45">Storico accessi (ultimi 20)</p>
            <div className="space-y-2">
              {user.loginEvents.map((ev) => (
                <div key={ev.id} className="flex flex-wrap items-center justify-between gap-2 rounded-xl bg-black/[0.03] px-4 py-2.5">
                  <div className="flex items-center gap-2">
                    <span className={`h-2 w-2 rounded-full ${ev.success ? 'bg-emerald-500' : 'bg-red-500'}`} />
                    <span className="text-xs font-black text-black/60">{ev.provider}</span>
                    {ev.ipAddress && (
                      <span className="text-xs font-bold text-black/40 font-mono">{ev.ipAddress}</span>
                    )}
                  </div>
                  <div className="flex items-center gap-2">
                    <span className={`rounded-full px-2 py-0.5 text-xs font-black ${ev.success ? 'bg-emerald-100 text-emerald-700' : 'bg-red-100 text-red-700'}`}>
                      {ev.success ? 'Successo' : 'Fallito'}
                    </span>
                    <span className="text-xs font-bold text-black/40">{fmt(ev.createdAt)}</span>
                  </div>
                </div>
              ))}
            </div>
          </div>
        )}

        {/* Admin action history for this user */}
        {user.adminLogs.length > 0 && (
          <div className="rounded-2xl bg-white p-5 text-black">
            <p className="mb-4 text-xs font-black uppercase tracking-widest text-black/45">
              Storico azioni admin su questo utente
            </p>
            <div className="space-y-2">
              {user.adminLogs.map((log) => (
                <div key={log.id} className="flex flex-wrap items-start justify-between gap-2 rounded-xl bg-black/[0.03] px-4 py-3">
                  <div>
                    <p className="text-xs font-black text-black">
                      {ACTION_LABELS[log.action] ?? log.action}
                    </p>
                    {log.details && (
                      <p className="mt-0.5 text-xs font-bold text-black/50">{log.details}</p>
                    )}
                    <p className="mt-0.5 text-xs font-bold text-black/35">da {log.adminEmail}</p>
                  </div>
                  <span className="text-xs font-bold text-black/40 whitespace-nowrap">{fmt(log.createdAt)}</span>
                </div>
              ))}
            </div>
          </div>
        )}
      </div>
    </PaginaAdmin>
  )
}
