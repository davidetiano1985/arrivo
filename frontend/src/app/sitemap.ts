import type { MetadataRoute } from 'next'

// Export statico: questo file genera /sitemap.xml in fase di build e non può leggere il DB.
// La sitemap completa (con i locali approvati) è servita da PHP: /api/sitemap.xml
// (indicata in public/robots.txt). Tenere l'elenco allineato con api/routes/public.php.
export const dynamic = 'force-static'

export default function sitemap(): MetadataRoute.Sitemap {
  const base = 'https://www.arrivoapp.it'
  const lastModified = new Date()

  return [
    { url: `${base}/`, lastModified, changeFrequency: 'weekly', priority: 1 },
    { url: `${base}/trova-ristoranti/`, lastModified, changeFrequency: 'daily', priority: 0.9 },
    { url: `${base}/come-funziona/`, lastModified, changeFrequency: 'monthly', priority: 0.7 },
    { url: `${base}/chi-siamo/`, lastModified, changeFrequency: 'monthly', priority: 0.6 },
    { url: `${base}/contatti/`, lastModified, changeFrequency: 'monthly', priority: 0.5 },
    { url: `${base}/registrati/`, lastModified, changeFrequency: 'monthly', priority: 0.8 },
    { url: `${base}/registrati/locale/`, lastModified, changeFrequency: 'monthly', priority: 0.7 },
    { url: `${base}/faq/`, lastModified, changeFrequency: 'monthly', priority: 0.5 },
    { url: `${base}/privacy/`, lastModified, changeFrequency: 'yearly', priority: 0.3 },
    { url: `${base}/termini/`, lastModified, changeFrequency: 'yearly', priority: 0.3 },
    { url: `${base}/cookie/`, lastModified, changeFrequency: 'yearly', priority: 0.3 },
  ]
}
