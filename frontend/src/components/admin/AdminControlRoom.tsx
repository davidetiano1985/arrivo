'use client'

import Link from 'next/link'

import type { AdminStats, SystemStatus } from './types'

// ── Helpers ───────────────────────────────────────────────────────────────────

function StatusPill({ status }: { status: SystemStatus }) {
  const map = {
    green:  { dot: 'bg-emerald-500', label: 'ONLINE',   bg: 'bg-emerald-500/10 border-emerald-500/30 text-emerald-400' },
    yellow: { dot: 'bg-amber-400',   label: 'ATTENZIONE', bg: 'bg-amber-400/10 border-amber-400/30 text-amber-400' },
    red:    { dot: 'bg-red-500',     label: 'CRITICO',  bg: 'bg-red-500/10 border-red-500/30 text-red-400' },
  }
  const s = map[status]
  return (
    <div className={`flex items-center gap-2 rounded-full border px-3 py-1.5 ${s.bg}`}>
      <span className={`h-2 w-2 rounded-full ${s.dot} animate-pulse`} />
      <span className="text-xs font-black tracking-widest">{s.label}</span>
    </div>
  )
}

function MetricCard({
  label, value, sub, status, href,
}: {
  label:  string
  value:  string | number
  sub?:   string
  status?: 'green' | 'yellow' | 'red' | 'neutral'
  href?:  string
}) {
  const borderMap = {
    green:   'border-emerald-500/30',
    yellow:  'border-amber-400/30',
    red:     'border-red-500/30',
    neutral: 'border-white/[0.07]',
  }
  const valueMap = {
    green:   'text-emerald-400',
    yellow:  'text-amber-400',
    red:     'text-red-400',
    neutral: 'text-white',
  }
  const s = status ?? 'neutral'

  const inner = (
    <div className={`rounded-2xl border ${borderMap[s]} bg-white/[0.04] p-4 transition-colors`}>
      <p className="text-[10px] font-black uppercase tracking-widest text-white/35">{label}</p>
      <p className={`mt-2 text-2xl font-black ${valueMap[s]}`}>{value}</p>
      {sub && <p className="mt-0.5 text-xs font-bold text-white/30">{sub}</p>}
    </div>
  )

  if (href) {
    return (
      <Link href={href} className="block hover:opacity-80 transition-opacity">
        {inner}
      </Link>
    )
  }
  return inner
}

// ── Main component ────────────────────────────────────────────────────────────

/**
 * Dashboard live. I dati arrivano dalla pagina (useAdminStats: GET /api/admin/stats
 * al montaggio e poi ogni 60 s), qui vengono solo mostrati.
 */
export default function AdminControlRoom({
  data,
  lastUpdate,
}: {
  data:       AdminStats
  lastUpdate: Date | null
}) {
  const loginTotal = data.successLoginsLastHour + data.failedLoginsLastHour
  const failRate   = loginTotal > 0
    ? Math.round((data.failedLoginsLastHour / loginTotal) * 100)
    : 0

  return (
    <div className="space-y-6">

      {/* ── Status bar ─────────────────────────────────────────────────────── */}
      <div className="flex flex-wrap items-center gap-3">
        <StatusPill status={data.systemStatus} />
        {lastUpdate && (
          <span className="text-xs font-bold text-white/25">
            Aggiornato: {lastUpdate.toLocaleTimeString('it-IT')}
          </span>
        )}
        <span className="text-xs font-bold text-white/15">(polling ogni 60s)</span>
      </div>

      {/* ── Metric grid ────────────────────────────────────────────────────── */}
      <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">

        {/* COLUMN 1 — Users */}
        <div className="space-y-3">
          <p className="px-1 text-[10px] font-black uppercase tracking-widest text-white/25">Utenti</p>
          <MetricCard label="Totali"    value={data.totalUsers}   href="/admin/users" />
          <MetricCard
            label="Nuovi 24h"
            value={data.newUsers24h}
            status={data.newUsers24h > 0 ? 'green' : 'neutral'}
          />
          <MetricCard
            label="Sospesi"
            value={data.suspendedCount}
            status={data.suspendedCount > 0 ? 'yellow' : 'neutral'}
            href="/admin/users?status=sospeso"
          />
        </div>

        {/* COLUMN 2 — Security */}
        <div className="space-y-3">
          <p className="px-1 text-[10px] font-black uppercase tracking-widest text-white/25">Sicurezza</p>
          <MetricCard
            label="Login OK / 1h"
            value={data.successLoginsLastHour}
            status="green"
          />
          <MetricCard
            label="Login FAIL / 1h"
            value={`${data.failedLoginsLastHour} (${failRate}%)`}
            status={failRate > 50 ? 'red' : failRate > 20 ? 'yellow' : 'neutral'}
          />
          <MetricCard
            label="Attacchi / 10min"
            value={data.failedLoginsTenMin}
            status={data.failedLoginsTenMin > 10 ? 'red' : data.failedLoginsTenMin > 3 ? 'yellow' : 'neutral'}
          />
          <MetricCard
            label="Utenti a rischio"
            value={data.usersHighAttempts}
            status={data.usersHighAttempts > 0 ? 'yellow' : 'neutral'}
          />
        </div>

        {/* COLUMN 3 — Sistema */}
        <div className="space-y-3">
          <p className="px-1 text-[10px] font-black uppercase tracking-widest text-white/25">Sistema</p>
          <MetricCard label="Ristoranti"   value={data.totalRestaurants} href="/admin/ristoranti" />
          <MetricCard
            label="Richieste pending"
            value={data.pendingRequests}
            status={data.pendingRequests > 0 ? 'yellow' : 'neutral'}
            href="/admin/richieste"
          />
          <div className="flex items-center justify-between rounded-2xl border border-white/[0.07] bg-white/[0.04] p-4">
            <p className="text-[10px] font-black uppercase tracking-widest text-white/35">Stato Sistema</p>
            <span className={`h-3 w-3 rounded-full animate-pulse ${
              data.systemStatus === 'red' ? 'bg-red-500'
              : data.systemStatus === 'yellow' ? 'bg-amber-400'
              : 'bg-emerald-500'
            }`} />
          </div>

          {/* Quick links */}
          <div className="space-y-2">
            {[
              { href: '/admin/log', label: 'Log Admin' },
            ].map((l) => (
              <Link
                key={l.href}
                href={l.href}
                className="flex items-center justify-between rounded-xl border border-white/[0.07] bg-white/[0.03] px-4 py-3 text-xs font-black text-white/50 transition hover:border-white/20 hover:text-white"
              >
                {l.label}
                <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.5">
                  <path d="M9 18l6-6-6-6" />
                </svg>
              </Link>
            ))}
          </div>
        </div>
      </div>

      {/* ── Quick nav grid ─────────────────────────────────────────────────── */}
      <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
        {[
          { href: '/admin/users',      label: 'Utenti',     desc: 'Gestisci tutti i ruoli'  },
          { href: '/admin/ristoranti', label: 'Ristoranti', desc: 'Crea e modifica locali'  },
          { href: '/admin/richieste',  label: 'Richieste',  desc: 'Approvazione locali'     },
          { href: '/admin/log',        label: 'Log Admin',  desc: 'Audit trail immutabile'  },
        ].map((item) => (
          <Link
            key={item.href}
            href={item.href}
            className="group rounded-2xl border border-white/[0.07] bg-white/[0.03] p-4 transition hover:border-[#ff6b00]/40 hover:bg-white/[0.06]"
          >
            <p className="text-sm font-black text-white group-hover:text-[#ff6b00]">{item.label}</p>
            <p className="mt-0.5 text-xs font-bold text-white/35">{item.desc}</p>
          </Link>
        ))}
      </div>
    </div>
  )
}
