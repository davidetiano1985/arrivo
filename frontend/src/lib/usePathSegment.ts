'use client'

/**
 * Legge un segmento dinamico dall'URL reale del browser.
 *
 * Con l'export statico le pagine dinamiche (es. /admin/users/[id]) vengono generate
 * una sola volta con il segnaposto "_" e Apache (deploy/.htaccess) serve quella pagina
 * per qualsiasi id. Il valore vero va quindi letto dall'URL, non da params.
 *
 *   const id = usePathSegment('/admin/users/')      // '/admin/users/c123/' → 'c123'
 *   const slug = usePathSegment('/ristoranti/')     // '/ristoranti/pizzeria-da-mario/' → 'pizzeria-da-mario'
 *
 * Restituisce null durante il primo render (prima del montaggio) o se il segmento manca.
 */

import { usePathname } from 'next/navigation'
import { useEffect, useState } from 'react'

function extract(pathname: string, prefix: string): string | null {
  if (!pathname.startsWith(prefix)) return null
  const rest = pathname.slice(prefix.length)
  const seg = rest.split('/')[0] ?? ''
  if (!seg || seg === '_') return null
  try {
    return decodeURIComponent(seg)
  } catch {
    return seg
  }
}

export function usePathSegment(prefix: string): string | null {
  const pathname = usePathname()
  const [value, setValue] = useState<string | null>(null)

  useEffect(() => {
    const fromWindow = extract(window.location.pathname, prefix)
    setValue(fromWindow ?? (pathname ? extract(pathname, prefix) : null))
  }, [pathname, prefix])

  return value
}
