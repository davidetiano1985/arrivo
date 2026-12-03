'use client'

import Link from 'next/link'
import { useRouter } from 'next/navigation'
import { useEffect, useState } from 'react'
import type { FormEvent } from 'react'

import { localeFormBody } from '@/components/admin/localeForm'
import { refreshAdminStats } from '@/components/admin/types'
import type { Gestore } from '@/components/admin/types'
import { apiGet, apiPost, errorMessage } from '@/lib/api'

export default function CreaLocalePage() {
  const router = useRouter()

  // Gestori locale per la select del proprietario
  const [gestori, setGestori] = useState<Gestore[]>([])
  const [error,   setError]   = useState('')
  const [saving,  setSaving]  = useState(false)

  useEffect(() => {
    let alive = true
    apiGet<{ gestori: Gestore[] }>('/admin/restaurants/owners')
      .then((res) => { if (alive) setGestori(res.gestori) })
      .catch((err) => { if (alive) setError(errorMessage(err)) })
    return () => { alive = false }
  }, [])

  async function handleCreate(e: FormEvent<HTMLFormElement>) {
    e.preventDefault()
    if (saving) return
    setError('')
    setSaving(true)
    try {
      const res = await apiPost<{ ok: true; id: string }>('/admin/restaurants', localeFormBody(e.currentTarget))
      refreshAdminStats()
      router.push(`/admin/ristoranti/${res.id}?created=1`)
    } catch (err) {
      setError(errorMessage(err))
      setSaving(false)
      window.scrollTo({ top: 0, behavior: 'smooth' })
    }
  }

  return (
    <main className="min-h-screen w-full overflow-x-hidden px-4 py-6 sm:px-6 sm:py-8">
      <div className="mx-auto w-full max-w-2xl space-y-6">

        {/* Header */}
        <div className="flex items-center gap-4">
          <Link
            href="/admin/ristoranti"
            className="inline-flex items-center gap-1.5 text-xs font-black text-white/45 transition hover:text-white"
          >
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.5">
              <path d="M19 12H5M12 19l-7-7 7-7"/>
            </svg>
            Torna ai locali
          </Link>
        </div>

        <div>
          <p className="text-xs font-black uppercase tracking-widest text-[#ff6b00]">Super Admin</p>
          <h1 className="mt-1 text-3xl font-black">Crea locale</h1>
        </div>

        {/* Error banner */}
        {error && (
          <div className="rounded-2xl border border-red-500/30 bg-red-500/[0.06] px-5 py-3 text-sm font-black text-red-400">
            {error}
          </div>
        )}

        <form onSubmit={handleCreate} className="space-y-5">
          <div className="rounded-2xl border border-white/[0.07] bg-white/[0.03] p-5 space-y-4">
            <p className="text-xs font-black uppercase tracking-widest text-white/30">Informazioni base</p>

            <div>
              <label className="mb-1.5 block text-xs font-black text-white/50">
                Nome locale <span className="text-[#ff6b00]">*</span>
              </label>
              <input
                type="text"
                name="name"
                required
                maxLength={200}
                placeholder="Es. Pizzeria da Mario"
                className="w-full rounded-xl border border-white/10 bg-white/[0.04] px-4 py-2.5 text-sm font-bold text-white placeholder:text-white/20 outline-none focus:border-[#ff6b00]/60"
              />
            </div>

            <div className="grid gap-4 sm:grid-cols-2">
              <div>
                <label className="mb-1.5 block text-xs font-black text-white/50">Tipo / Categoria</label>
                <input
                  type="text"
                  name="tipo"
                  maxLength={100}
                  placeholder="Es. Ristorante, Bar, Pizzeria…"
                  className="w-full rounded-xl border border-white/10 bg-white/[0.04] px-4 py-2.5 text-sm font-bold text-white placeholder:text-white/20 outline-none focus:border-[#ff6b00]/60"
                />
              </div>
              <div>
                <label className="mb-1.5 block text-xs font-black text-white/50">Stato</label>
                <select
                  name="status"
                  defaultValue="pending"
                  className="w-full rounded-xl border border-white/10 bg-[#1a1a1a] px-4 py-2.5 text-sm font-bold text-white outline-none focus:border-[#ff6b00]/60"
                >
                  <option value="pending">In attesa</option>
                  <option value="approved">Approvato</option>
                  <option value="rejected">Rifiutato</option>
                </select>
              </div>
            </div>
          </div>

          <div className="rounded-2xl border border-white/[0.07] bg-white/[0.03] p-5 space-y-4">
            <p className="text-xs font-black uppercase tracking-widest text-white/30">Indirizzo</p>

            <div>
              <label className="mb-1.5 block text-xs font-black text-white/50">Via / Indirizzo</label>
              <input
                type="text"
                name="address"
                maxLength={255}
                placeholder="Es. Via Roma 1"
                className="w-full rounded-xl border border-white/10 bg-white/[0.04] px-4 py-2.5 text-sm font-bold text-white placeholder:text-white/20 outline-none focus:border-[#ff6b00]/60"
              />
            </div>

            <div className="grid gap-4 sm:grid-cols-2">
              <div>
                <label className="mb-1.5 block text-xs font-black text-white/50">Città</label>
                <input
                  type="text"
                  name="city"
                  maxLength={100}
                  placeholder="Es. Milano"
                  className="w-full rounded-xl border border-white/10 bg-white/[0.04] px-4 py-2.5 text-sm font-bold text-white placeholder:text-white/20 outline-none focus:border-[#ff6b00]/60"
                />
              </div>
              <div>
                <label className="mb-1.5 block text-xs font-black text-white/50">CAP</label>
                <input
                  type="text"
                  name="zip"
                  maxLength={20}
                  placeholder="Es. 20121"
                  className="w-full rounded-xl border border-white/10 bg-white/[0.04] px-4 py-2.5 text-sm font-bold text-white placeholder:text-white/20 outline-none focus:border-[#ff6b00]/60"
                />
              </div>
            </div>
          </div>

          <div className="rounded-2xl border border-white/[0.07] bg-white/[0.03] p-5 space-y-4">
            <p className="text-xs font-black uppercase tracking-widest text-white/30">Contatti</p>

            <div className="grid gap-4 sm:grid-cols-2">
              <div>
                <label className="mb-1.5 block text-xs font-black text-white/50">Telefono</label>
                <input
                  type="text"
                  name="phone"
                  maxLength={50}
                  placeholder="Es. +39 02 1234567"
                  className="w-full rounded-xl border border-white/10 bg-white/[0.04] px-4 py-2.5 text-sm font-bold text-white placeholder:text-white/20 outline-none focus:border-[#ff6b00]/60"
                />
              </div>
              <div>
                <label className="mb-1.5 block text-xs font-black text-white/50">Email</label>
                <input
                  type="email"
                  name="email"
                  maxLength={191}
                  placeholder="Es. info@locale.it"
                  className="w-full rounded-xl border border-white/10 bg-white/[0.04] px-4 py-2.5 text-sm font-bold text-white placeholder:text-white/20 outline-none focus:border-[#ff6b00]/60"
                />
              </div>
            </div>
          </div>

          <div className="rounded-2xl border border-white/[0.07] bg-white/[0.03] p-5 space-y-4">
            <p className="text-xs font-black uppercase tracking-widest text-white/30">Dettagli</p>

            <div>
              <label className="mb-1.5 block text-xs font-black text-white/50">Descrizione</label>
              <textarea
                name="description"
                rows={3}
                maxLength={5000}
                placeholder="Descrizione del locale…"
                className="w-full rounded-xl border border-white/10 bg-white/[0.04] px-4 py-2.5 text-sm font-bold text-white placeholder:text-white/20 outline-none focus:border-[#ff6b00]/60 resize-none"
              />
            </div>

            <div>
              <label className="mb-1.5 block text-xs font-black text-white/50">Orari di apertura</label>
              <textarea
                name="hours"
                rows={3}
                maxLength={2000}
                placeholder={'Es. Lun-Ven 12:00-15:00, 19:00-23:00\nSab-Dom 12:00-23:00'}
                className="w-full rounded-xl border border-white/10 bg-white/[0.04] px-4 py-2.5 text-sm font-bold text-white placeholder:text-white/20 outline-none focus:border-[#ff6b00]/60 resize-none"
              />
            </div>
          </div>

          <div className="rounded-2xl border border-white/[0.07] bg-white/[0.03] p-5 space-y-4">
            <p className="text-xs font-black uppercase tracking-widest text-white/30">Proprietario</p>

            <div>
              <label className="mb-1.5 block text-xs font-black text-white/50">
                Assegna a utente (opzionale)
              </label>
              <select
                name="ownerId"
                className="w-full rounded-xl border border-white/10 bg-[#1a1a1a] px-4 py-2.5 text-sm font-bold text-white outline-none focus:border-[#ff6b00]/60"
              >
                <option value="">— Nessun proprietario —</option>
                {gestori.map((u) => (
                  <option key={u.id} value={u.id}>
                    {u.firstName ?? ''} {u.lastName ?? ''} ({u.email}) — {u.role}
                  </option>
                ))}
              </select>
            </div>
          </div>

          <div className="flex justify-end gap-3 pb-4">
            <Link
              href="/admin/ristoranti"
              className="rounded-xl border border-white/10 px-6 py-2.5 text-sm font-black text-white/60 transition hover:text-white"
            >
              Annulla
            </Link>
            <button
              type="submit"
              disabled={saving}
              className="rounded-xl bg-[#ff6b00] px-6 py-2.5 text-sm font-black text-black transition hover:bg-[#e55f00] disabled:opacity-50"
            >
              {saving ? 'Creazione…' : 'Crea locale'}
            </button>
          </div>
        </form>
      </div>
    </main>
  )
}
