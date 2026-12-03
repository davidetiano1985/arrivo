/**
 * Registrazione cliente verso l'API PHP (sostituisce la vecchia Server Action).
 * In caso di successo porta l'utente su /verifica-email.
 */
import { apiPost, errorMessage } from '@/lib/api'

export async function registraCliente(formData: FormData): Promise<{ error: string } | void> {
  const campo = (k: string) => (formData.get(k) as string | null) ?? ''
  try {
    const res = await apiPost<{ ok: true; redirect: string }>('/auth/register', {
      nome: campo('nome'),
      cognome: campo('cognome'),
      email: campo('email'),
      password: campo('password'),
      'conferma-password': campo('conferma-password'),
    })
    window.location.assign(res.redirect || '/verifica-email')
  } catch (err) {
    return { error: errorMessage(err) }
  }
}
