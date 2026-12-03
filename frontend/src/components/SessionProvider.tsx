'use client'

import type { ReactNode } from 'react'

import { SessionProvider } from '@/lib/auth-client'

export default function NextAuthSessionProvider({ children }: { children: ReactNode }) {
  return <SessionProvider>{children}</SessionProvider>
}
