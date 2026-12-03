# Arrivo — Documento unico di progetto

> Aggiornato: 2026-12-03 (stato codice: commit `50f3845`).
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
- Dominio: https://arrivoapp.it — Repo: `davidetiano1985/arrivo` (branch `main`).

---

## 2. Stack

| Layer | Tecnologia |
|---|---|
| Frontend + API | Next.js 14.2 App Router, React 18, TypeScript, Tailwind |
| Auth | NextAuth v4 (JWT, 24h) — Credentials + Google OAuth, `@auth/prisma-adapter` |
| DB | PostgreSQL sulla VPS (`arrivo_db`, utente `arrivo_user`, localhost:5432) |
| ORM | Prisma 7.8 + `@prisma/adapter-pg` |
| Email | Nodemailer + SMTP Aruba (casella noreply) |
| Password | bcryptjs (cost 12) |
| Eventi/cache | Redis (ioredis) — pub/sub per eventi admin |
| Server | VPS Aruba Ubuntu 22.04, Nginx (HTTPS Certbot, HSTS), PM2 processo `arrivo` |
| App mobile | `arrivo-build/` (Expo / React Native, build Android via GitHub Actions) |

Il backend FastAPI previsto all'inizio è stato **abbandonato**: tutta la logica server è in Next.js (Server Actions + API routes).

---

## 3. Struttura cartelle

```
Arrivo/
├── frontend/        app Next.js in produzione (l'unica app web)
│   ├── src/app/     pagine e API (App Router)
│   ├── src/lib/     auth.ts, admin-auth.ts, prisma.ts, email.ts, redis*, eventBus…
│   ├── src/components/
│   ├── prisma/      schema.prisma, migrations/, seed-super-admin.cjs
│   ├── prisma.config.ts
│   └── public/      arrivo_logo.svg, favicon.svg, robots.txt
├── arrivo-build/    app Android (Expo) — NON toccare senza richiesta esplicita
├── scripts/         deploy.sh, validate-production-env.js, generate-keystore.sh
├── docs/            questo file + baseline sicurezza + checklist test + specifica
└── .github/         workflow CI/CD
```

Sulla VPS il repo è in `/root/arrivo`, l'app gira da `/root/arrivo/frontend`.
`src/data/*.ts` sono mock legacy: non usarli nelle pagine reali.

---

## 4. Ruoli (nomenclatura bloccata)

| Ruolo | Significato |
|---|---|
| `super_admin` | amministratore piattaforma (creato con seed) |
| `gestore_locale` | titolare/gestore del locale |
| `manager` | manager operativo del locale |
| `staff` | personale del locale |
| `cliente` | utente finale — ruolo iniziale automatico |

- Registrazione e login unici per tutti; il `super_admin` cambia i ruoli da `/admin/users`.
- Approvare una richiesta locale promuove l'utente a `gestore_locale`.
- Obsoleti, non usare: `user`, `admin`, `restaurant_admin`, `gestore`.

---

## 5. Autenticazione

File chiave: `frontend/src/lib/auth.ts`, `src/middleware.ts`, `src/lib/admin-auth.ts`.

**Email/password**
1. `/registrati` → Server Action `registraCliente()` (bcrypt, ruolo `cliente`, `emailVerified = null`).
2. Email con link (token 24h) → `/api/auth/verify?token=` → `/email-verificata`. Link scaduto → `/registrati?errore=link-scaduto`.
3. Login bloccato finché l'email non è verificata. Utenti sospesi bloccati.
4. `redirect()` dentro Server Action: nel `catch` client va rilanciato l'errore con digest `NEXT_REDIRECT`.

**Google OAuth**
- Provider attivo solo se `GOOGLE_CLIENT_ID` e `GOOGLE_CLIENT_SECRET` sono presenti.
- `allowDangerousEmailAccountLinking: true`: stessa email = stesso account, niente duplicati.
- Nuovo utente Google: nome/cognome presi dal profilo; se mancano → `profileIncomplete = true`.
- Callback: `https://arrivoapp.it/api/auth/callback/google`.

**Profilo incompleto**
- Middleware: `profileIncomplete = true` (non super_admin) → redirect a `/completa-profilo`.
- `CompleteProfileGuard` (modale) + `PATCH /api/user/profile` (solo utente corrente, 401 senza token).
- Dopo il salvataggio: `session.update()` → header mostra "Nome Cognome".

**Errori**
- `pages.error = /auth/error`: messaggi in italiano, bottone "Riprova con Google" (nuovo flusso OAuth pulito).
- "State cookie was missing" = lato browser (back/refresh durante OAuth): non disattivare le protezioni.
- "Failed to find Server Action" dopo un deploy: i form mostrano "L'app è stata aggiornata. Ricarica la pagina."

**Sessione**
- JWT con id, role, firstName, lastName, hasPassword, profileIncomplete, tokenVersion.
- Ricontrollo DB ogni 5 minuti: sospensione o `tokenVersion` cambiato → sessione invalidata (forced logout).

**Protezione route**
- Middleware: `/admin/*` solo super_admin; `/ristorante/*` gestore_locale o super_admin; `/profilo` e `/completa-profilo` richiedono login.
- API admin: `requireSuperAdmin()` → 401 se non autenticato, 403 se ruolo sbagliato (i 403 finiscono in AdminLog).
- Dettagli: `docs/admin-security-baseline.md`.

---

## 6. Prisma 7 — regole

- `schema.prisma` **senza** `url` nel datasource (solo `provider = "postgresql"`).
- `DATABASE_URL` letta da `frontend/prisma.config.ts` (contiene anche il comando seed).
- La Prisma CLI legge `.env`, non `.env.local`: sulla VPS usare `set -a; source .env; set +a`.
- Client: `new PrismaClient({ adapter: new PrismaPg({ connectionString }) })` e `previewFeatures = ["driverAdapters"]` nel generator.
- Produzione: solo `npx prisma migrate deploy`, **mai** `migrate dev`.
- Dopo ogni pull che tocca lo schema: `npx prisma generate`.
- Il modello si chiama `Restaurant`: non rinominarlo.

Modelli: `User`, `Account`, `Session`, `VerificationToken`, `Restaurant` (status pending/approved/rejected, slug, tipo), `LocaleRequest`, `AdminLog` (solo create), `LoginEvent`, `SystemAlert`, `SystemEvent`, `ApiMetric`.
Le migrations sono nel repo (`frontend/prisma/migrations/`).

---

## 7. Deploy

**Automatico:** push su `main` (frontend/ o scripts/deploy.sh) → GitHub Actions `deploy-web.yml` (TypeScript + lint, poi SSH) → `scripts/deploy.sh` sulla VPS.

Cosa fa `deploy.sh`:
1. `git pull`, `npm install`, `prisma generate`, `prisma migrate deploy`
2. carica `.env` ed esporta `NODE_ENV=production`
3. `validate-production-env.js` (blocca il deploy se mancano variabili obbligatorie)
4. backup di `.next`, build
5. `pm2 restart arrivo`
6. health check e verifica Google OAuth

Regole:
- **`pm2 restart`, mai `pm2 reload`**: due worker con build diverse causano errori "Failed to find Server Action".
- `NEXTAUTH_URL` esattamente `https://arrivoapp.it` (no www, no slash finale). Nginx fa redirect www → non-www.
- Redirect nel codice: sempre `process.env.NEXTAUTH_URL`, mai `request.url` (dietro Nginx diventa localhost).
- La VPS non ha credenziali GitHub: fa solo `git pull` (funziona perché il repo è pubblico; se diventa privato serve una deploy key). I commit si fanno in locale.
- Variabili obbligatorie (`.env` sulla VPS, mai nel repo): `NODE_ENV`, `DATABASE_URL`, `NEXTAUTH_URL`, `NEXTAUTH_SECRET`, `GOOGLE_CLIENT_ID`, `GOOGLE_CLIENT_SECRET`. Consigliate: `SMTP_*`.

Deploy manuale (emergenza):

```bash
cd /root/arrivo && git pull && bash scripts/deploy.sh
```

Controlli rapidi:

```bash
pm2 list
pm2 logs arrivo --lines 100 --nostream
curl -s https://arrivoapp.it/api/health
curl -s https://arrivoapp.it/api/auth/providers
```

---

## 8. Regole di lavoro (utente)

- **Agire solo dopo la parola "agisci".** Prima: ascoltare e rispondere brevissimo (max 10 parole), una domanda alla volta. Dopo "agisci": esecuzione autonoma del task.
- Ogni ciclo si chiude con il riquadro copiabile **"DIGLI A CHATGPT"** (esito, file toccati, commit, rischi).
- Flusso obbligatorio per le modifiche: codice → build → `git add` dei file specifici → commit → push su `main` → verifica live.
- Patch minime: niente redesign né refactor enormi, una feature alla volta.
- Mobile-first: niente scroll orizzontale, card su mobile e tabelle solo da `lg` in su.
- Distinguere sempre demo UI e logica reale. Niente dati finti spacciati per veri.
- Mai avviare localhost o `next dev`/`next start`, mai porte 3000/3001.
- Mai stampare segreti (niente `cat .env`). Mai committare `.env*`, credenziali, PDF o worktree.
- Mai `git add .` alla cieca. Mai merge di branch Claude, mai force push.
- "Non tirare a indovinare": prima la diagnosi, poi il fix.
- App Android: non toccarla senza richiesta esplicita.

---

## 9. Funzionalità reali completate

- Homepage, 17 pagine pubbliche (navbar e footer condivisi), logo SVG, OG image, 404, robots.txt.
- Registrazione + verifica email, login credentials, Google OAuth, reset password (`/reimposta-password`).
- `/profilo`: modifica nome/cognome, cambio password (solo account con password).
- `/completa-profilo` con enforcement server-side; header con "Nome Cognome" (fallback: name → email → "Account").
- `/auth/error`: recovery UX per OAuth.
- Registrazione locale: `/registrati/locale` → `LocaleRequest` → email all'admin → `/admin/richieste` (approva/rifiuta in transaction, crea Restaurant, promuove a gestore_locale, invia email).
- `/ristorante`: pannello del gestore con modifica dati locale (controllo ownership).
- `/ristoranti/[slug]`: pagina pubblica, solo locali approved.
- Admin: dashboard, utenti (ruolo, sospensione, creazione, dettaglio, impersonate), ristoranti, richieste, alert, eventi, log, sicurezza, observability, system-health, deploy, control-plane.
- Sicurezza: header (X-Frame-Options, nosniff, Referrer-Policy, Permissions-Policy, HSTS), rate limit su login e registrazione, AdminLog immutabile, RBAC centralizzato.
- Storia Safe Browsing ("Pagine ingannevoli"): risolta togliendo log OAuth, form senza azione, finta barra browser e scritte "Demo UI".

---

## 10. Da fare / priorità

**Sicurezza (urgente)**
1. Ruotare le credenziali che in passato sono finite nel repo pubblico (password VPS root, password DB, SMTP) e disattivare il login SSH con password.
2. Valutare la pulizia della history git oppure il passaggio del repo a privato (servirebbe una deploy key sulla VPS).
3. Rigenerare `NEXTAUTH_SECRET` (`openssl rand -base64 32`).
4. Cancellare in Google Cloud il client OAuth obsoleto.

**Prodotto**
5. Prenotazioni: modello `Booking` + gestione dal pannello gestore.
6. Ordini pre-arrivo: modello `Order` (poi menu, tavoli live, pagamenti).
7. `/trova-ristoranti`: lista dei locali approved con ricerca per città; ricerca homepage funzionante.
8. Dashboard e gestione-ordini: oggi sono preview marketing con dati finti.

**Lancio**
9. Revisione legale di privacy, termini e cookie (oggi bozze).
10. Richiesta di revisione su Google Search Console / Safe Browsing; sitemap.
11. Test manuale completo in browser: `docs/auth-manual-test-checklist.md`.

**Futuro (non ora):** app iOS, desktop Electron, loyalty, analytics avanzati, mappa live.

---

## 11. Errori noti già risolti (non riproporre)

| Sintomo | Causa / fix |
|---|---|
| `datasource.url required` | URL in `prisma.config.ts` + `.env` per la CLI |
| `prisma.user` undefined / PrismaClient options | adapter-pg + `previewFeatures = ["driverAdapters"]` |
| Seed "Unable to read User fields" | seed senza DMMF, upsert diretto |
| Shadow DB permission denied | `ALTER USER arrivo_user CREATEDB` (solo per migrate dev) |
| EADDRINUSE su npm start | PM2 occupa già la porta: non è un errore |
| Redirect verso localhost | usare `NEXTAUTH_URL` |
| Registrazione con "Qualcosa è andato storto" ma utente creato | catch che inghiottiva `NEXT_REDIRECT` |
| Credenziali Google perse dopo il deploy | `deploy.sh` carica `.env` prima di `pm2 restart --update-env` |
| "Failed to find Server Action" | `pm2 restart` invece di `reload`; ricaricare la pagina |
| Utente Google senza nome nell'header | parsing del nome nel JWT callback + `profileIncomplete` |
