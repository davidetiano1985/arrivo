import ModificaLocaleClient from './ModificaLocaleClient'

// Export statico: una sola pagina con segnaposto "_"; deploy/.htaccess la serve
// per ogni /admin/ristoranti/<id>/ e il client legge l'id vero dall'URL.
export const dynamicParams = false

export function generateStaticParams() {
  return [{ id: '_' }]
}

export default function ModificaLocalePage() {
  return <ModificaLocaleClient />
}
