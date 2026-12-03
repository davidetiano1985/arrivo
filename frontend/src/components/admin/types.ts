/**
 * Tipi condivisi dell'area admin (forma del JSON restituito dall'API PHP).
 * Le date arrivano come stringhe ISO 8601.
 */

export type SystemStatus = 'green' | 'yellow' | 'red'

/** GET /api/admin/stats */
export type AdminStats = {
  totalUsers:            number
  newUsers24h:           number
  suspendedCount:        number
  pendingRequests:       number
  failedLoginsLastHour:  number
  successLoginsLastHour: number
  failedLoginsTenMin:    number
  successLoginsTenMin:   number
  usersHighAttempts:     number
  totalRestaurants:      number
  newRestaurants24h:     number
  systemStatus:          SystemStatus
  timestamp:             string
}

export type RestaurantStatus = 'pending' | 'approved' | 'rejected'

export type RestaurantOwner = {
  id:        string
  email:     string
  firstName: string | null
  lastName:  string | null
}

/** Riga di GET /api/admin/restaurants */
export type RestaurantListItem = {
  id:        string
  name:      string
  slug:      string
  city:      string | null
  tipo:      string | null
  email:     string | null
  phone:     string | null
  status:    RestaurantStatus
  createdAt: string
  ownerId:   string | null
  owner:     RestaurantOwner | null
}

/** GET /api/admin/restaurants/{id} → restaurant */
export type RestaurantDetail = RestaurantListItem & {
  description: string | null
  address:     string | null
  zip:         string | null
  hours:       string | null
  updatedAt:   string
}

/** Utente selezionabile come proprietario di un locale */
export type Gestore = {
  id:        string
  email:     string
  firstName: string | null
  lastName:  string | null
  role:      string
}

/** Riga di GET /api/admin/requests */
export type LocaleRequest = {
  id:        string
  nome:      string
  tipo:      string | null
  citta:     string
  email:     string
  telefono:  string | null
  status:    RestaurantStatus
  note:      string | null
  createdAt: string
  updatedAt: string
}

/** Riga di GET /api/admin/logs */
export type AdminLogEntry = {
  id:          string
  createdAt:   string
  adminId:     string | null
  adminEmail:  string
  targetId:    string | null
  targetEmail: string
  action:      string
  details:     string | null
}

/** Evento che chiede a sidebar e dashboard di ricaricare subito le statistiche. */
export const ADMIN_STATS_EVENT = 'arrivo:admin-stats'

export function refreshAdminStats(): void {
  if (typeof window !== 'undefined') window.dispatchEvent(new Event(ADMIN_STATS_EVENT))
}
