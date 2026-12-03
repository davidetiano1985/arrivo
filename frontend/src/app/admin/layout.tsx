'use client'

import type { ReactNode } from 'react'

import AccessoNegato from '@/components/AccessoNegato'
import Caricamento   from '@/components/Caricamento'
import AdminSidebar  from '@/components/admin/AdminSidebar'
import { useSession } from '@/lib/auth-client'

/**
 * Protezione dell'area admin lato client (con l'export statico non c'è server).
 * La sicurezza vera è nell'API PHP: ogni endpoint /api/admin/* richiede super_admin.
 * Le pagine figlie vengono montate (e chiamano l'API) solo per un super_admin.
 */
export default function AdminLayout({ children }: { children: ReactNode }) {
  const { data: session, status } = useSession()

  if (status === 'loading') {
    return (
      <div className="flex min-h-screen items-center justify-center bg-[#0a0a0a]">
        <Caricamento variant="dark" />
      </div>
    )
  }

  if (!session) return <AccessoNegato tipo="non_autenticato" />

  const role = session.user.role
  if (role !== 'super_admin') return <AccessoNegato tipo="non_autorizzato" ruolo={role} />

  const adminName  = session.user.firstName
    || session.user.name?.split(' ')[0]
    || 'Admin'
  const adminEmail = session.user.email ?? ''

  return (
    <div className="min-h-screen bg-[#0a0a0a] text-white">
      {/* Client component — sidebar + command palette + statistiche live (polling 60 s) */}
      <AdminSidebar adminName={adminName} adminEmail={adminEmail} />
      <div className="md:pl-72">
        {children}
      </div>
    </div>
  )
}
