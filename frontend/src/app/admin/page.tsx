'use client'

import AdminControlRoom from '@/components/admin/AdminControlRoom'
import { useAdminStats } from '@/components/admin/useAdminStats'
import Caricamento from '@/components/Caricamento'
import { useSession } from '@/lib/auth-client'

export default function AdminDashboardPage() {
  const { data: session } = useSession()
  const { stats, error, lastUpdate } = useAdminStats()

  const name = session?.user.firstName || session?.user.name?.split(' ')[0] || 'Admin'

  return (
    <main className="min-h-screen w-full overflow-x-hidden px-4 py-6 sm:px-6 sm:py-8">
      <div className="mx-auto w-full max-w-7xl">

        {/* Header */}
        <div className="mb-6 flex flex-wrap items-start justify-between gap-4">
          <div>
            <p className="text-xs font-black uppercase tracking-widest text-[#ff6b00]">Super Admin</p>
            <h1 className="mt-1 text-3xl font-black">
              Pannello Controllo
              <span className="ml-3 font-bold text-white/30 text-xl">— {name}</span>
            </h1>
          </div>
        </div>

        {/* Live dashboard — statistiche aggiornate ogni 60 s */}
        {stats ? (
          <AdminControlRoom data={stats} lastUpdate={lastUpdate} />
        ) : error ? (
          <div className="rounded-2xl border border-red-500/30 bg-red-500/[0.06] px-5 py-3 text-sm font-black text-red-400">
            {error}
          </div>
        ) : (
          <Caricamento variant="dark" pieno={false} />
        )}
      </div>
    </main>
  )
}
