# Arrivo — CI/CD

## Deploy web

Push su `main` (frontend/ o scripts/deploy.sh) → `deploy-web.yml`: TypeScript + lint, poi SSH sulla VPS ed esecuzione di `scripts/deploy.sh` (pull, install, prisma generate/migrate, validazione env, build, `pm2 restart`), infine health check.

Secrets richiesti: `VPS_SSH_KEY`, `VPS_HOST`, `VPS_USER`.

## Workflow GitHub attivi

| Workflow | Trigger | Cosa fa |
|----------|---------|---------|
| `deploy-web.yml` | Push su main (frontend/) | Quality check + deploy VPS + health check |
| `pr-checks.yml` | Ogni Pull Request | TypeScript + lint frontend, TypeScript Android, security scan |
| `build-android.yml` | Push su main (arrivo-build/) | Build APK debug → artifact |
| `release-android.yml` | Manuale | Build APK release firmato → GitHub Release |

## Secrets Android (per APK release firmato)

| Secret | Descrizione |
|--------|-------------|
| `ANDROID_KEYSTORE_BASE64` | Keystore in base64 |
| `ANDROID_STORE_PASSWORD` | Password del keystore |
| `ANDROID_KEY_ALIAS` | Alias della chiave (default `arrivo-key`) |
| `ANDROID_KEY_PASSWORD` | Password della chiave |

Generazione keystore: `bash scripts/generate-keystore.sh`.

## Release APK

1. Genera keystore e aggiungi i 4 secrets
2. Actions → "Release Android APK (Manuale)" → Run workflow
3. Scarica l'APK da Artifacts o dalla GitHub Release
