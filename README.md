# Arrivo

Web app mobile-first per locali food: il cliente prenota, ordina prima di arrivare e paga. Non è delivery: "Arrivi, ti siedi, mangi."

Online su https://arrivoapp.it

## Struttura

```text
Arrivo/
  frontend/      App Next.js 14 (sito, auth, admin, pannello locale) + Prisma
  arrivo-build/  App Android (Expo)
  scripts/       Deploy VPS e utility
  docs/          Documentazione progetto (parti da docs/PROGETTO.md)
  .github/       Workflow CI (PR checks, build Android)
```

## Stack

Next.js 14 · React · Tailwind · Prisma 7 · PostgreSQL · NextAuth v4 (email + Google) · PM2 + Nginx su VPS.

## Documentazione

- `docs/PROGETTO.md` — stato, architettura, regole, deploy, priorità
- `docs/admin-security-baseline.md` — RBAC e audit admin
- `docs/auth-manual-test-checklist.md` — test manuali auth
- `docs/SPECIFICA_ARRIVO.md` — specifica prodotto iniziale
