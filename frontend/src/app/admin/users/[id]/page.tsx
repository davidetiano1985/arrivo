import UserDetailClient from './UserDetailClient'

// Export statico: una sola pagina generata ("_"); Apache la serve per ogni id
// e il componente client legge l'id vero dall'URL.
export const dynamicParams = false

export function generateStaticParams() {
  return [{ id: '_' }]
}

export default function UserDetailPage() {
  return <UserDetailClient />
}
