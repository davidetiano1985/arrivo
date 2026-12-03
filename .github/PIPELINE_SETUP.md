# Arrivo — CI/CD

## Deploy web (hosting Aruba)

Push su `main` (frontend/, api/, deploy/) → `deploy-web.yml`: build statica Next.js, prepara `site/`
(sito statico + API PHP + `.htaccess`), genera `api/config.php` dai secrets, upload FTP, controllo finale.

Secrets richiesti: `FTP_PASSWORD`, `DB_HOST`, `DB_NAME`, `DB_USER`, `DB_PASSWORD`, `ADMIN_EMAIL`.
Facoltativi: `GOOGLE_CLIENT_ID`, `GOOGLE_CLIENT_SECRET`.
Variabili facoltative: `FTP_USER` (default `1297966@aruba.it`), `FTP_HOST` (default `ftp.arrivoapp.it`),
`FTP_DIR` (default: `/www.arrivoapp.it` se esiste, altrimenti la radice FTP), `APP_URL` (default `https://www.arrivoapp.it`), `DB_PORT`, `MAIL_FROM`.

## Workflow GitHub attivi

| Workflow | Trigger | Cosa fa |
|----------|---------|---------|
| `deploy-web.yml` | Push su main (frontend/, api/, deploy/) | Build statica + upload FTP Aruba + controllo |
| `ci.yml` | Push su altri branch, PR verso main | Test API PHP 7.4/8.2 con MySQL 8 + build statica |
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
