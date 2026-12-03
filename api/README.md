# Arrivo — backend PHP (hosting Aruba)

Il sito gira su hosting condiviso Aruba (PHP + MySQL, **niente Node.js**).

- Frontend: Next.js con `output: 'export'` → HTML/CSS/JS statici in `frontend/out/`
- Backend: questa cartella, pubblicata in `/api/` sul sito
- Database: MySQL (schema creato/aggiornato in automatico da `lib/db.php`)
- Deploy: GitHub Actions (`.github/workflows/deploy-web.yml`) → FTP Aruba

## Struttura

```
api/
  index.php          front controller (tutte le richieste /api/* passano da qui)
  .htaccess          rewrite verso index.php
  config.php         generato al deploy dai secrets GitHub (MAI nel repo)
  config.sample.php  esempio
  lib/               bootstrap, db, http, router, auth, mail, format, util, ratelimit
  routes/*.php       endpoint, un file per area (caricati in ordine alfabetico)
  tests/             test di integrazione (girano in CI con MySQL)
```

## Convenzioni PHP (compatibile PHP 7.4+)

- Niente `match`, `?->`, argomenti con nome, `str_contains` (usa `str_has()`), enum, readonly.
- Ogni file inizia con `<?php` e `declare(strict_types=1);`.
- Endpoint:

```php
route_get('/admin/users/{id}', function (array $p): array {
    $admin = require_super_admin();
    $u = user_by_id($p['id']);
    if (!$u) fail('Utente non trovato.', 404);
    return ['user' => fmt_user($u)];
});

route_post('/admin/users/{id}/role', function (array $p): array {
    $admin = require_super_admin();
    $role = in_str('role');
    ...
    return ['ok' => true];
});
```

- Le POST richiedono l'header `X-Requested-With: arrivo` (lo mette `apiPost`): protezione CSRF automatica nel router.
- Errori: `fail('Messaggio in italiano.', 4xx)` → JSON `{ "error": "..." }`. Il frontend mostra `error`.
- Input: `in_str('campo', maxLen)`, `in_raw('password')`, `in_bool('flag')`, `body()`; querystring: `q_str('q')`, `q_int('page', 1, 1, 1000)`.
- DB (PDO, prepared statements, **mai concatenare input nelle query**):
  `db_row($sql, $params)`, `db_rows`, `db_val`, `db_exec`, `db_insert($table, $assoc)`, `db_update($table, $id, $assoc)`, `db_tx(fn)`, `db_in($list)`.
  Con i placeholder nominati non riusare lo stesso nome due volte nella stessa query (prepared nativi): usa `?` posizionali o nomi diversi.
  Per `LIMIT ?`/`OFFSET ?` passa interi PHP (`(int)`).
- ID: `new_id()`; date: `now_db()` (UTC, scrittura), `iso()` (lettura → ISO 8601).
- Output: `fmt_row($row)` / `fmt_rows($rows)` convertono date in ISO, booleani e interi.
  `fmt_user($u)` toglie password e token e aggiunge `hasPassword`.
- Auth: `session_user()`, `require_user()`, `require_role([...])`, `require_super_admin()`,
  `admin_log($admin, $targetId, $targetEmail, 'ACTION', $details)`.
- Email: `send_mail()` + template in `lib/mail.php`.
- Rate limit: `rate_limit('bucket', $max, $windowSeconds)`.

## Tabelle (MySQL, colonne camelCase come il vecchio schema Prisma)

| Tabella | Note |
|---|---|
| `users` | id, numericId, name, firstName, lastName, email, emailVerified, image, password, phone, role (super_admin/gestore_locale/manager/staff/cliente), suspended, loginAttempts, passwordResetToken, passwordResetExpires, profileIncomplete, isTest, tokenVersion, createdAt, updatedAt |
| `accounts` | login Google: userId, provider, providerAccountId |
| `sessions` | sessioni login (cookie `arrivo_session`, 24h) |
| `verification_tokens` | token verifica email: token, identifier (email), expires |
| `admin_logs` | id, createdAt, adminId, adminEmail, targetId, targetEmail, action, details |
| `login_events` | id, userId, createdAt, success, ipAddress, provider |
| `locale_requests` | id, nome, tipo, citta, email, telefono, status (pending/approved/rejected), note, createdAt, updatedAt |
| `restaurants` | id, name, slug, tipo, description, address, city, zip, phone, email, hours, status, ownerId, createdAt, updatedAt |
| `rate_limits` | contatori rate limit |

Le tabelle Prisma `SystemAlert`, `SystemEvent`, `ApiMetric` non esistono più (servivano alle pagine infrastruttura della VPS, rimosse).

## Frontend

- `@/lib/api`: `apiGet<T>(path)`, `apiPost<T>(path, body)`, `ApiError`, `errorMessage(err)`, `qs({...})`. I path sono relativi a `/api` (es. `apiGet('/admin/users')`).
- `@/lib/auth-client`: `useSession()` (`{ data, status, update }`), `signIn`, `signOut`, `getProviders` — sostituiscono `next-auth/react`.
- `@/lib/useRequireAuth`: `const { session, ready } = useRequireAuth({ roles: ['super_admin'] })` — sostituisce `middleware.ts` e i controlli `getServerSession`.
- `@/lib/usePathSegment`: legge l'id/slug reale dall'URL nelle pagine dinamiche.
- `@/components/Caricamento`: schermata di caricamento (`variant="dark"` per l'admin).
- Le date arrivano come stringhe ISO: usare `new Date(x)` prima di formattarle.

### Pagine dinamiche con l'export statico

Una cartella `[id]` deve avere `page.tsx` **server component** che esporta:

```tsx
export const dynamicParams = false
export function generateStaticParams() { return [{ id: '_' }] }
export default function Page() { return <DettaglioClient /> }
```

Il componente client legge l'id vero con `usePathSegment('/admin/users/')` e carica i dati dall'API.
`deploy/.htaccess` serve `/admin/users/_/index.html` per ogni `/admin/users/<id>/`.

### Vietato nell'export statico

Server Actions (`'use server'`), `getServerSession`, `cookies()`/`headers()`, `redirect()` lato server,
route handler `app/api/*`, `middleware.ts`, `revalidatePath`, Prisma, `searchParams` nelle props delle pagine
(usare `useSearchParams()` dentro un `<Suspense>`).

## Endpoint (prefisso `/api`)

| Area | File | Endpoint |
|---|---|---|
| Stato/sessione | `routes/auth.php` | `GET /health`, `GET /me`, `GET /auth/providers` |
| Auth | `routes/auth.php` | `POST /auth/login`, `POST /auth/logout`, `POST /auth/register`, `GET /auth/verify?token=`, `POST /auth/reset-password`, `GET /auth/google`, `GET /auth/callback/google` |
| Utente | `routes/user.php` | `POST /user/profile`, `POST /user/complete-profile`, `POST /user/password` |
| Pubblico | `routes/public.php` | `GET /ristoranti?citta=&q=`, `GET /ristoranti/{slug}`, `GET /sitemap.xml` |
| Richiesta locale | `routes/locale_requests.php` | `POST /locale-requests` |
| Gestore | `routes/gestore.php` | `GET /gestore/locale`, `POST /gestore/locale/{id}` |
| Admin utenti | `routes/admin_users.php` | `GET /admin/users`, `POST /admin/users/create`, `GET /admin/users/{id}`, `GET /admin/users/{id}/impersonate`, `POST /admin/users/{id}/role\|suspend\|reset-password\|reset-attempts\|force-logout\|edit\|delete`, `GET /admin/clienti` |
| Admin core | `routes/admin_core.php` | `GET /admin/stats`, `GET /admin/search?q=` |
| Admin locali | `routes/admin_restaurants.php` | `GET /admin/restaurants`, `GET /admin/restaurants/owners`, `GET /admin/restaurants/{id}`, `POST /admin/restaurants`, `POST /admin/restaurants/{id}` |
| Admin richieste | `routes/admin_requests.php` | `GET /admin/requests?status=`, `POST /admin/requests/{id}/approve`, `POST /admin/requests/{id}/reject` |
| Admin log | `routes/admin_logs.php` | `GET /admin/logs?action=&cursor=` |

Test: `api/tests/NN_area.test.sh` (eseguiti in ordine da `run.sh` in CI, ognuno con un proprio prefisso di variabili).
