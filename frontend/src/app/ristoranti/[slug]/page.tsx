import RistoranteClient from './RistoranteClient'

// Export statico: viene generata solo /ristoranti/_/ e Apache la serve per ogni slug
// (vedi deploy/.htaccess). Lo slug vero è letto dall'URL nel componente client.
export const dynamicParams = false

export function generateStaticParams() {
  return [{ slug: '_' }]
}

export default function PaginaRistorante() {
  return <RistoranteClient />
}
