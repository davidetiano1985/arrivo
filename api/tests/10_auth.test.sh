#!/usr/bin/env bash
# Autenticazione: health, sessione, registrazione, verifica email, login/logout,
# CSRF, reset password, profilo, cambio password, bootstrap super_admin, sospensione.
# Eseguito con `source` da run.sh: variabili con prefisso AH_.

sql "DELETE FROM rate_limits"

AH_SFX="$(date +%s)$RANDOM"
AH_PASS='Password123!'
AH_EMAIL="au-cliente-$AH_SFX@test.local"
AH_JAR="$(new_jar)"
AH_JAR2="$(new_jar)"

# ── Stato servizio ──────────────────────────────────────────────────────────
t "health"
req GET /health
expect_status 200
expect_jq '.ok' 'true'
expect_jq '.db' 'true'

t "me anonimo"
req GET /me "" "$AH_JAR"
expect_status 200
expect_jq '.user' 'null'

t "providers"
req GET /auth/providers
expect_status 200
expect_jq '.credentials' 'true'
expect_jq '.google' 'false'

t "endpoint inesistente"
req GET /non-esiste
expect_status 404

# ── CSRF ────────────────────────────────────────────────────────────────────
t "POST senza X-Requested-With"
req_raw POST /auth/logout
expect_status 403

t "POST da origine diversa"
STATUS=$(curl -s -o /dev/null -w '%{http_code}' -X POST -H 'X-Requested-With: arrivo' -H 'Origin: https://evil.example' "$BASE/api/auth/logout")
expect_status 403

# ── Registrazione ───────────────────────────────────────────────────────────
t "registrazione campi mancanti"
req POST /auth/register '{"nome":"","cognome":"","email":"","password":""}'
expect_status 400
expect_jq '.error' 'Tutti i campi sono obbligatori.'

t "registrazione email non valida"
req POST /auth/register '{"nome":"A","cognome":"B","email":"non-una-email","password":"Password123!","conferma-password":"Password123!"}'
expect_status 400
expect_jq '.error' 'Formato email non valido.'

t "registrazione password corta"
req POST /auth/register "{\"nome\":\"A\",\"cognome\":\"B\",\"email\":\"$AH_EMAIL\",\"password\":\"corta\",\"conferma-password\":\"corta\"}"
expect_status 400
expect_jq '.error' 'La password deve avere almeno 8 caratteri.'

t "registrazione password diverse"
req POST /auth/register "{\"nome\":\"A\",\"cognome\":\"B\",\"email\":\"$AH_EMAIL\",\"password\":\"Password123!\",\"conferma-password\":\"Password124!\"}"
expect_status 400
expect_jq '.error' 'Le password non coincidono.'

t "registrazione ok"
req POST /auth/register "{\"nome\":\"Anna\",\"cognome\":\"Utente\",\"email\":\"$AH_EMAIL\",\"password\":\"$AH_PASS\",\"conferma-password\":\"$AH_PASS\"}"
expect_status 200
expect_jq '.redirect' '/verifica-email'
AH_ROLE="$(sql "SELECT role FROM users WHERE email='$AH_EMAIL'")"
if [ "$AH_ROLE" = "cliente" ]; then _ok "ruolo iniziale cliente"; else _fail "ruolo iniziale '$AH_ROLE'"; fi

t "login prima della verifica"
login "$AH_EMAIL" "$AH_PASS" "$AH_JAR"
expect_status 401
expect_jq '.error' 'Email o password non corretti.'

t "registrazione ripetuta (non verificato → reinvio)"
req POST /auth/register "{\"nome\":\"Anna\",\"cognome\":\"Utente\",\"email\":\"$AH_EMAIL\",\"password\":\"$AH_PASS\",\"conferma-password\":\"$AH_PASS\"}"
expect_status 200
expect_jq '.redirect' '/verifica-email'

t "verifica email token sbagliato"
req_raw GET "/auth/verify?token=deadbeef"
expect_status 302
expect_location '/registrati?errore=link-scaduto'

t "verifica email"
AH_TOKEN="$(mail_token "$AH_EMAIL")"
if [ -n "$AH_TOKEN" ]; then _ok "email di verifica inviata"; else _fail "nessun token nel mail.log"; fi
req_raw GET "/auth/verify?token=$AH_TOKEN"
expect_status 302
expect_location '/email-verificata'

t "registrazione con email già verificata"
req POST /auth/register "{\"nome\":\"Anna\",\"cognome\":\"Utente\",\"email\":\"$AH_EMAIL\",\"password\":\"$AH_PASS\",\"conferma-password\":\"$AH_PASS\"}"
expect_status 400
expect_jq '.error' 'Questa email è già registrata. Accedi con le tue credenziali.'

# ── Login / sessione / logout ──────────────────────────────────────────────
t "login password sbagliata"
login "$AH_EMAIL" "Sbagliata123!" "$AH_JAR"
expect_status 401
AH_ATT="$(sql "SELECT loginAttempts FROM users WHERE email='$AH_EMAIL'")"
if [ "$AH_ATT" = "1" ]; then _ok "loginAttempts incrementato"; else _fail "loginAttempts=$AH_ATT"; fi

t "login ok"
login "$(echo "$AH_EMAIL" | tr 'a-z' 'A-Z')" "$AH_PASS" "$AH_JAR"
expect_status 200
expect_jq '.redirect' '/'
expect_jq '.user.email' "$AH_EMAIL"
expect_jq '.user.role' 'cliente'
expect_jq '.user.hasPassword' 'true'
AH_ATT="$(sql "SELECT loginAttempts FROM users WHERE email='$AH_EMAIL'")"
if [ "$AH_ATT" = "0" ]; then _ok "loginAttempts azzerato"; else _fail "loginAttempts=$AH_ATT"; fi
if grep -q 'arrivo_session' "$AH_JAR"; then _ok "cookie di sessione"; else _fail "cookie di sessione assente"; fi

t "me loggato"
req GET /me "" "$AH_JAR"
expect_status 200
expect_jq '.user.email' "$AH_EMAIL"
expect_jq '.user.firstName' 'Anna'
expect_jq '.user.lastName' 'Utente'
expect_jq '.user | has("password")' 'false'

# ── Profilo ─────────────────────────────────────────────────────────────────
t "profilo anonimo"
req POST /user/profile '{"firstName":"X"}'
expect_status 401

t "profilo nome vuoto"
req POST /user/profile '{"firstName":"","lastName":"Y"}' "$AH_JAR"
expect_status 400
expect_jq '.error' 'Il nome è obbligatorio.'

t "profilo aggiornato"
req POST /user/profile '{"firstName":"Annalisa","lastName":"Rossi"}' "$AH_JAR"
expect_status 200
expect_jq '.user.firstName' 'Annalisa'
expect_jq '.user.name' 'Annalisa Rossi'

t "completa profilo cognome mancante"
req POST /user/complete-profile '{"firstName":"Anna","lastName":""}' "$AH_JAR"
expect_status 400
expect_jq '.error' 'Il cognome è obbligatorio'

t "completa profilo"
req POST /user/complete-profile '{"firstName":"Anna","lastName":"Bianchi"}' "$AH_JAR"
expect_status 200
expect_jq '.user.profileIncomplete' 'false'
expect_jq '.user.lastName' 'Bianchi'

# ── Cambio password ─────────────────────────────────────────────────────────
t "cambio password attuale sbagliata"
req POST /user/password '{"currentPassword":"Sbagliata1!","newPassword":"NuovaPass123!","confirmPassword":"NuovaPass123!"}' "$AH_JAR"
expect_status 400
expect_jq '.error' 'Password attuale non corretta.'

t "cambio password diverse"
req POST /user/password "{\"currentPassword\":\"$AH_PASS\",\"newPassword\":\"NuovaPass123!\",\"confirmPassword\":\"Diversa123!\"}" "$AH_JAR"
expect_status 400
expect_jq '.error' 'Le password non coincidono.'

t "cambio password ok"
req POST /user/password "{\"currentPassword\":\"$AH_PASS\",\"newPassword\":\"NuovaPass123!\",\"confirmPassword\":\"NuovaPass123!\"}" "$AH_JAR"
expect_status 200
AH_PASS='NuovaPass123!'

t "login con password nuova"
login "$AH_EMAIL" "$AH_PASS" "$AH_JAR2"
expect_status 200

# ── Logout ──────────────────────────────────────────────────────────────────
t "logout"
req POST /auth/logout "" "$AH_JAR"
expect_status 200
req GET /me "" "$AH_JAR"
expect_jq '.user' 'null'

t "altra sessione ancora valida"
req GET /me "" "$AH_JAR2"
expect_jq '.user.email' "$AH_EMAIL"

# ── Reset password ──────────────────────────────────────────────────────────
AH_RESET="reset$AH_SFX"
sql "UPDATE users SET passwordResetToken='$AH_RESET', passwordResetExpires=DATE_ADD(UTC_TIMESTAMP(3), INTERVAL 1 HOUR) WHERE email='$AH_EMAIL'"

t "reset password token sbagliato"
req POST /auth/reset-password '{"token":"nope","password":"Reset12345!","conferma":"Reset12345!"}'
expect_status 400
expect_jq '.error' 'Link non valido o già utilizzato.'

t "reset password diverse"
req POST /auth/reset-password "{\"token\":\"$AH_RESET\",\"password\":\"Reset12345!\",\"conferma\":\"Reset12345?\"}"
expect_status 400
expect_jq '.error' 'Le password non coincidono.'

t "reset password ok"
req POST /auth/reset-password "{\"token\":\"$AH_RESET\",\"password\":\"Reset12345!\",\"conferma\":\"Reset12345!\"}"
expect_status 200
expect_jq '.redirect' '/login?reset=1'

t "sessioni chiuse dopo il reset"
req GET /me "" "$AH_JAR2"
expect_jq '.user' 'null'

t "token di reset usato una volta sola"
req POST /auth/reset-password "{\"token\":\"$AH_RESET\",\"password\":\"Reset12345!\",\"conferma\":\"Reset12345!\"}"
expect_status 400

t "login dopo reset"
login "$AH_EMAIL" "Reset12345!" "$AH_JAR"
expect_status 200

AH_RESET2="scad$AH_SFX"
sql "UPDATE users SET passwordResetToken='$AH_RESET2', passwordResetExpires=DATE_SUB(UTC_TIMESTAMP(3), INTERVAL 1 HOUR) WHERE email='$AH_EMAIL'"
t "reset password scaduto"
req POST /auth/reset-password "{\"token\":\"$AH_RESET2\",\"password\":\"Reset12345!\",\"conferma\":\"Reset12345!\"}"
expect_status 400
expect_jq '.error' 'Il link è scaduto. Richiedine uno nuovo.'

# ── Sospensione: la sessione aperta smette subito di valere ────────────────
t "sospensione invalida la sessione"
req GET /me "" "$AH_JAR"
expect_jq '.user.email' "$AH_EMAIL"
sql "UPDATE users SET suspended=1, tokenVersion=tokenVersion+1 WHERE email='$AH_EMAIL'"
req GET /me "" "$AH_JAR"
expect_jq '.user' 'null'

t "login utente sospeso"
login "$AH_EMAIL" "Reset12345!" "$AH_JAR"
expect_status 401
sql "UPDATE users SET suspended=0 WHERE email='$AH_EMAIL'"

# ── Bootstrap super_admin (admin_email del config di test) ─────────────────
# Può esistere già se un altro file di test l'ha creato prima.
t "admin_email diventa super_admin"
AH_ADMIN='admin@test.local'
if [ -z "$(user_id "$AH_ADMIN")" ]; then
  crea_utente "$AH_ADMIN" "$AH_PASS" "Admin" "Test"
fi
sql "UPDATE users SET role='cliente' WHERE email='$AH_ADMIN'"
AH_JAR_ADMIN="$(new_jar)"
login "$AH_ADMIN" "$AH_PASS" "$AH_JAR_ADMIN"
expect_status 200
expect_jq '.user.role' 'super_admin'
expect_jq '.redirect' '/admin'

# ── Rate limit login ────────────────────────────────────────────────────────
t "rate limit login"
sql "DELETE FROM rate_limits"
for _i in $(seq 1 10); do login "nessuno-$AH_SFX@test.local" "x" ""; done
login "nessuno-$AH_SFX@test.local" "x" ""
expect_status 429
sql "DELETE FROM rate_limits"
