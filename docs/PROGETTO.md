# Arrivo — Documento unico di progetto

> Aggiornato: 2026-12-03 — migrazione da VPS Node a hosting Aruba (sito statico + API PHP + MySQL).
> Sostituisce: `PROJECT_STATUS.md`, `CLAUDE_PROJECT_MEMORY.md`, `ARRIVO_HANDOFF_AUTH_ADMIN_REGISTRAZIONE.md`,
> `ARRIVO_HANDOFF_CONTINUAZIONE.md`, `prompt_claude_arrivo.txt`, `ROADMAP_PROGETTO_ARRIVO.txt`.
> Il repository è **pubblico**: qui non vanno mai password, token, IP, DATABASE_URL o email personali.

---

## 1. Cos'è Arrivo

- Piattaforma food-tech italiana, **mobile-first** (~95% utenti da smartphone).
- **NON è delivery** (non è Glovo/Deliveroo). Concetto: *"Arrivi, ti siedi, mangi."*
- Flusso cliente: scegli locale → prenoti tavolo e orario → ordini dal menu → paghi online → arrivi e trovi tavolo e ordine pronti.
- Per qualsiasi locale food: ristoranti, pizzerie, sushi, pub, creperie, bakery, street food…
- Modello di business: nessuna commissione per l'utente; commissioni sui locali.
- Brand: nero `#000000` + arancione `#ff6b00`, premium, UI in italiano. Tagline: "Prenota · Ordina · Arriva".
- Dominio: https://www.arrivoapp.it (il proxy Aruba manda sempre su https + www) — Repo: `davidetiano1985/arrivo` (branch `main`).

---

## 2. Stack (da dicembre 2026: hosting Aruba, niente più VPS)

| Layer | Tecnologia |
|---|---|
| Frontend | Next.js 14.2 App Router con **export statico** (`output: 'export'`), React 18, TypeScript, Tailwind |
| API | **PHP** (7.4+ / 8.x) in `api/`, servita su `https://www.arrivoapp.it/api/...` |
| DB | **MySQL** dell'hosting Aruba (PDO, migrazioni automatiche in `api/lib/db.php`) |
| Auth | sessioni nel DB (cookie `arrivo_session` HttpOnly, 24h) — email/password + Google OAuth |
| Email | `mail()` di PHP, mittente `noreply@arrivoapp.it` |
| Password | bcrypt (`password_hash`, cost 12) |
| Hosting | Aruba Hosting Linux (Apache + PHP + MySQL), upload via FTP da GitHub Actions |
| App mobile | `arrivo-build/` (Expo / React Native, build Android via GitHub Actions) |

La VPS (Node, PostgreSQL, Nginx, PM2) è scaduta a dicembre 2026: il vecchio DB è perso.
Prisma, NextAuth, Redis, Server Actions e API routes di Next **non esistono più**.

---

## 3. Struttura cartelle

```
Arrivo/
├── frontend/        Next.js → build statica in frontend/out/
│   ├── src/app/     pagine (tutte client-side dove serve la sessione)
│   ├── src/lib/     api.ts (fetch verso /api), auth-client.tsx, useRequireAuth.ts, usePathSegment.ts
│   ├── src/components/
│   └── public/      arrivo_logo.svg, favicon.svg, robots.txt
├── api/             API PHP (vedi api/README.md: convenzioni, tabelle, helper)
│   ├── index.php    front controller (tutto passa da qui tramite .htaccess)
│   ├── lib/         bootstrap, db + migrazioni, auth/sessioni, mail, rate limit
│   ├── routes/      un file per area (auth, user, admin_*, public, gestore…)
│   ├── tests/       test di integrazione bash (curl + jq + mysql), eseguiti in CI
│   └── config.sample.php   modello del config (quello vero lo genera il deploy)
├── deploy/          .htaccess della root del sito e di /_next
├── arrivo-build/    app Android (Expo) — NON toccare senza richiesta esplicita
├── scripts/         generate-keystore.sh
├── docs/            questo file + baseline sicurezza + checklist test + specifica
└── .github/         workflow CI/CD
```

`src/data/*.ts` sono mock legacy: non usarli nelle pagine reali.

---

## 4. Ruoli (nomenclatura bloccata)

| Ruolo | Significato |
|---|---|
| `super_admin` | amministratore piattaforma |
| `gestore_locale` | titolare/gestore del locale |
| `manager` | manager operativo del locale |
| `staff` | personale del locale |
| `cliente` | utente finale — ruolo iniziale automatico |

- Registrazione e login unici per tutti; il `super_admin` cambia i ruoli da `/admin/users`.
- L'email messa nel secret `ADMIN_EMAIL` diventa `super_admin` automaticamente al primo login/verifica.
- Approvare una richiesta locale promuove l'utente a `gestore_locale`.
- Obsoleti, non usare: `user`, `admin`, `restaurant_admin`, `gestore`.

---

## 5. Autenticazione

File chiave: `api/lib/auth.php`, `api/routes/auth.php`, `frontend/src/lib/auth-client.tsx`, `frontend/src/lib/useRequireAuth.ts`.

**Sessione**
- Login → riga in `sessions` (token casuale, nel DB solo lo sha256) + cookie `arrivo_session` (HttpOnly, SameSite=Lax, 24h).
- A ogni richiesta: sessione scaduta, utente sospeso o `tokenVersion` cambiato → sessione cancellata (logout immediato).
- Il frontend legge l'utente da `GET /api/me` (`useSession()` di `auth-client.tsx`, stessa forma della vecchia NextAuth).
- Reset password → tutte le sessioni dell'utente vengono chiuse.

**Email/password**
1. `/registrati` → `POST /api/auth/register` (ruolo `cliente`, email da verificare).
2. Email con link (24h) → `GET /api/auth/verify?token=` → `/email-verificata`. Link scaduto → `/registrati?errore=link-scaduto`.
3. Login bloccato finché l'email non è verificata; utenti sospesi bloccati.

**Google OAuth** (implementato in PHP, `api/routes/auth.php`)
- Attivo solo se `GOOGLE_CLIENT_ID` e `GOOGLE_CLIENT_SECRET` sono nei secrets del deploy.
- Stessa email = stesso account. Nome/cognome mancanti → `profileIncomplete = true` → `/completa-profilo`.
- Callback (da registrare in Google Cloud): `https://www.arrivoapp.it/api/auth/callback/google`.
- Errori → `/auth/error?error=OAuthCallbackError|OAuthSignin|AccessDenied`.

**Protezione**
- Pagine: `useRequireAuth({ roles })` (lato browser, sostituisce il vecchio middleware).
- API: `require_user()` / `require_role()` / `require_super_admin()` → 401/403 (i 403 finiscono in `admin_logs`).
- CSRF: ogni POST deve avere l'header `X-Requested-With: arrivo` (lo mette `apiPost`) e Origin uguale al sito.
- Rate limit su login, registrazione, verifica, reset, cambio password (tabella `rate_limits`).
- Dettagli: `docs/admin-security-baseline.md`.

---

## 6. Database (MySQL)

- Le tabelle si creano da sole alla prima richiesta (`db_migrate()` in `api/lib/db.php`, tabella `schema_version`).
- Per cambiare lo schema: aggiungere una nuova versione in `db_migrate()`, mai modificare quelle già pubblicate.
- Colonne con gli stessi nomi del vecchio schema Prisma (camelCase); date in UTC.
- Tabelle: `users`, `accounts`, `sessions`, `verification_tokens`, `admin_logs`, `login_events`, `locale_requests`, `restaurants`, `rate_limits`.

---

## 7. Deploy

**Automatico:** push su `main` (frontend/, api/ o deploy/) → GitHub Actions `deploy-web.yml`:
1. `npm ci` + `npm run build` → sito statico in `frontend/out/`
2. cartella `site/` = sito statico + `.htaccess` + `api/` (senza test)
3. genera `site/api/config.php` dai secrets (mai nel repo)
4. upload FTP (lftp) nella cartella del sito su Aruba
5. controllo `https://www.arrivoapp.it/` e `/api/health`

Secrets GitHub (Settings → Secrets and variables → Actions):
`FTP_PASSWORD`, `DB_HOST`, `DB_NAME`, `DB_USER`, `DB_PASSWORD`, `ADMIN_EMAIL`; facoltativi `GOOGLE_CLIENT_ID`, `GOOGLE_CLIENT_SECRET`.
Variabili facoltative: `FTP_USER`, `FTP_HOST`, `FTP_DIR`, `DB_PORT`, `MAIL_FROM`.

**Test automatici:** `ci.yml` su ogni push di branch diversi da `main` e sulle PR: API PHP 7.4 e 8.2 contro MySQL 8 reale (`api/tests/*.test.sh`) + build statica del frontend.

**Pagine dinamiche:** l'export statico genera una sola pagina con id `_` (es. `/ristoranti/_/`);
`deploy/.htaccess` riscrive `/ristoranti/<slug>/` su quella pagina e il browser legge lo slug dall'URL (`usePathSegment`).

Controlli rapidi:

```bash
curl -s https://www.arrivoapp.it/api/health
curl -s https://www.arrivoapp.it/api/auth/providers
```

---

## 8. Regole di lavoro (utente)

- Dal 2026-12-03: autonomia piena, non serve più scrivere "agisci". Risposte brevi, una domanda alla volta.
- Il riquadro "DIGLI A CHATGPT" non si usa più.
- Flusso: codice → test/build → `git add` dei file specifici → commit → push → verifica live.
- Patch minime: niente redesign né refactor enormi non richiesti.
- Mobile-first: niente scroll orizzontale, card su mobile e tabelle solo da `lg` in su.
- Distinguere sempre demo UI e logica reale. Niente dati finti spacciati per veri.
- Mai avviare localhost o `next dev`/`next start`, mai porte 3000/3001.
- Mai stampare segreti. Mai committare `.env*`, `api/config.php`, credenziali, PDF o worktree.
- Mai `git add .` alla cieca. Mai merge di branch Claude, mai force push.
- "Non tirare a indovinare": prima la diagnosi, poi il fix.
- App Android: non toccarla senza richiesta esplicita.
- Export statico: niente Server Actions, API routes di Next, middleware, `cookies()`/`headers()`, `generateMetadata` dinamico.

---

## 9. Funzionalità reali completate

- Homepage, 17 pagine pubbliche (navbar e footer condivisi), logo SVG, OG image, 404, robots.txt.
- Registrazione + verifica email, login credentials, Google OAuth, reset password (`/reimposta-password`).
- `/profilo`: modifica nome/cognome, cambio password (solo account con password).
- `/completa-profilo` (obbligatoria se mancano nome/cognome); header con "Nome Cognome" (fallback: name → email → "Account").
- `/auth/error`: recovery UX per OAuth.
- Registrazione locale: `/registrati/locale` → `locale_requests` → email all'admin → `/admin/richieste` (approva/rifiuta in transaction, crea il locale, promuove a gestore_locale, invia email).
- `/ristorante`: pannello del gestore con modifica dati locale (controllo ownership).
- `/ristoranti/<slug>/`: pagina pubblica, solo locali approved. `/trova-ristoranti`: ricerca per città o nome. Sitemap completa: `/api/sitemap.xml`.
- Admin: dashboard (statistiche ogni 60s), utenti (ruolo, sospensione, forza logout, creazione, modifica, cancellazione, dettaglio, vista "come utente"), clienti, locali (crea/modifica), richieste (approva/rifiuta), log, impostazioni. Rimosse con il passaggio a PHP: alert, eventi live, sicurezza, observability, system-health, deploy, control-plane, intelligence.
- Sicurezza: header (X-Frame-Options, nosniff, Referrer-Policy, Permissions-Policy, HSTS), rate limit su login, registrazione e richieste locale, admin_logs immutabile, RBAC centralizzato.
- Storia Safe Browsing ("Pagine ingannevoli"): risolta togliendo log OAuth, form senza azione, finta barra browser e scritte "Demo UI".

---

## 10. Da fare / priorità

**Messa online (dicembre 2026)**
1. Hosting Advanced e MySQL attivi (dic 2026): manca che il record A di arrivoapp.it punti all'hosting (89.46.109.15) invece che alla pagina di parcheggio Aruba.
2. Inserire i secrets GitHub del deploy (sezione 7) e lanciare `deploy-web.yml`.
3. Google OAuth: nuovo client secret in Google Cloud (quello vecchio era solo nel `.env` della VPS) e callback `https://www.arrivoapp.it/api/auth/callback/google`.
4. Cambiare la password della casella SMTP (finita in passato nel repo pubblico).

**Prodotto**
5. Prenotazioni: tabella `bookings` + gestione dal pannello gestore.
6. Ordini pre-arrivo: tabella `orders` (poi menu, tavoli live, pagamenti).
7. Dashboard e gestione-ordini: oggi sono preview marketing con dati finti.

**Lancio**
8. Revisione legale di privacy, termini e cookie (oggi bozze).
9. Richiesta di revisione su Google Search Console / Safe Browsing.
10. Test manuale completo in browser: `docs/auth-manual-test-checklist.md`.

**Futuro (non ora):** app iOS, desktop Electron, loyalty, analytics avanzati, mappa live.

---

## 11. Errori noti (non riproporre)

| Sintomo | Causa / fix |
|---|---|
| Sito giù con ERR_SSL_PROTOCOL_ERROR (dic 2026) | VPS mensile non rinnovata: l'IP ora è di un altro cliente. Mai accettare la nuova host key SSH |
| Pagina `/ristoranti/xyz/` vuota o 404 | manca la regola in `deploy/.htaccess` oppure la pagina non usa `usePathSegment` |
| POST all'API → 403 "Richiesta non valida." | chiamata fatta senza `apiPost` (manca `X-Requested-With: arrivo`) |
| API → 503 "Servizio non ancora configurato." | manca `api/config.php` sul server (lo crea il deploy dai secrets) |
| API → 503 "Database non raggiungibile." | dati DB nei secrets sbagliati o database Aruba non attivo |
