import type { Metadata } from 'next'
import { Suspense } from 'react'

import FooterPubblico from '@/components/FooterPubblico'
import NavbarPubblica from '@/components/NavbarPubblica'
import TrovaRistorantiClient, { TrovaRistorantiVista } from './TrovaRistorantiClient'

export const metadata: Metadata = {
  title: 'Trova ristoranti — Arrivo',
  description: 'Scopri i ristoranti su Arrivo. Filtra per città, prenota il tavolo e ordina prima di arrivare.',
  openGraph: {
    title: 'Trova ristoranti — Arrivo',
    description: 'Scopri i ristoranti su Arrivo. Filtra per città, prenota il tavolo e ordina prima di arrivare.',
  },
}

// Export statico: la pagina è HTML fisso; filtri (?citta=, ?q=) e risultati sono letti
// lato client dall'API PHP (useSearchParams richiede un confine <Suspense>).
export default function TrovaRistorantiPage() {
  return (
    <main className="min-h-screen overflow-x-hidden bg-black text-white">
      <NavbarPubblica />

      <Suspense fallback={<TrovaRistorantiVista />}>
        <TrovaRistorantiClient />
      </Suspense>

      <FooterPubblico />
    </main>
  )
}
