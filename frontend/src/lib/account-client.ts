/**
 * Azioni dell'area personale verso l'API PHP.
 * Stessa firma delle vecchie Server Actions: restituiscono { error } oppure { ok: true }.
 */
import { apiPost, errorMessage } from './api'

type Esito = { error?: string; ok?: true }

async function chiama(path: string, body: Record<string, string>): Promise<Esito> {
  try {
    await apiPost(path, body)
    return { ok: true }
  } catch (err) {
    return { error: errorMessage(err) }
  }
}

/** /completa-profilo e CompleteProfileGuard: nome e cognome obbligatori. */
export function completaProfiloGoogle(firstName: string, lastName: string): Promise<Esito> {
  return chiama('/user/complete-profile', { firstName, lastName })
}

/** /profilo: nome obbligatorio, cognome facoltativo. */
export function aggiornaProfilo(firstName: string, lastName: string): Promise<Esito> {
  return chiama('/user/profile', { firstName, lastName })
}

export function cambiaPassword(currentPassword: string, newPassword: string, confirmPassword: string): Promise<Esito> {
  return chiama('/user/password', { currentPassword, newPassword, confirmPassword })
}
