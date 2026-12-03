/**
 * Reset password verso l'API PHP (sostituisce la vecchia Server Action).
 * In caso di successo porta l'utente su /login?reset=1.
 */
import { apiPost, errorMessage } from '@/lib/api'

export async function reimpostaPassword(formData: FormData): Promise<{ error: string } | void> {
  const campo = (k: string) => (formData.get(k) as string | null) ?? ''
  try {
    const res = await apiPost<{ ok: true; redirect: string }>('/auth/reset-password', {
      token: campo('token'),
      password: campo('password'),
      conferma: campo('conferma'),
    })
    window.location.assign(res.redirect || '/login?reset=1')
  } catch (err) {
    return { error: errorMessage(err) }
  }
}
