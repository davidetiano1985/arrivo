/**
 * "View as user" — shows what the user's data looks like
 * from their perspective. Read-only, no session switching.
 */
import ImpersonateClient from './ImpersonateClient'

// Export statico: una sola pagina generata ("_"); Apache la serve per ogni id
// e il componente client legge l'id vero dall'URL.
export const dynamicParams = false

export function generateStaticParams() {
  return [{ id: '_' }]
}

export default function ImpersonatePage() {
  return <ImpersonateClient />
}
