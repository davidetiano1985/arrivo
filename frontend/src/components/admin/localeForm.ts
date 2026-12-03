/**
 * Campi del form locale (crea / modifica) inviati all'API PHP
 * POST /api/admin/restaurants e POST /api/admin/restaurants/{id}.
 */

const LOCALE_FIELDS = [
  'name', 'tipo', 'address', 'city', 'zip', 'phone', 'email',
  'description', 'hours', 'status', 'ownerId',
] as const

export type LocaleFormBody = Record<(typeof LOCALE_FIELDS)[number], string>

export function localeFormBody(form: HTMLFormElement): LocaleFormBody {
  const fd = new FormData(form)
  const body = {} as LocaleFormBody
  for (const k of LOCALE_FIELDS) {
    const v = fd.get(k)
    body[k] = typeof v === 'string' ? v : ''
  }
  return body
}
