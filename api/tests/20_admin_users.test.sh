#!/usr/bin/env bash
# shellcheck shell=bash
# Test area admin "Utenti" / "Clienti" (api/routes/admin_users.php).
# Viene caricato con `source` da run.sh: variabili e funzioni hanno il prefisso AU_/au_.

AU_RUN="r$(date +%s)${RANDOM}"
AU_PASS='TestPass123!'
AU_ADMIN="au-admin-${AU_RUN}@test.local"
AU_CLIENTE="au-cliente-${AU_RUN}@test.local"
AU_TARGET="au-target-${AU_RUN}@test.local"
AU_TARGET2="au-target2-${AU_RUN}@test.local"
AU_NEW="au-nuovo-${AU_RUN}@test.local"

# au_eq "descrizione" "valore ottenuto" "valore atteso"
au_eq() {
  if [ "$2" = "$3" ]; then _ok "$1 = $3"; else _fail "$1: atteso '$3', ricevuto '$2'"; fi
}

# au_nonempty "descrizione" "valore"
au_nonempty() {
  if [ -n "$2" ]; then _ok "$1 presente"; else _fail "$1 mancante"; fi
}

# ── Setup ────────────────────────────────────────────────────────────────────
sql "DELETE FROM rate_limits"
crea_utente "$AU_ADMIN" "$AU_PASS" Ada Admin super_admin
crea_utente "$AU_CLIENTE" "$AU_PASS" Carlo Cliente
crea_utente "$AU_TARGET" "$AU_PASS" Tina Target

AU_ADMIN_ID=$(user_id "$AU_ADMIN")
AU_CLIENTE_ID=$(user_id "$AU_CLIENTE")
AU_TARGET_ID=$(user_id "$AU_TARGET")
AU_ADMIN_NUM=$(sql "SELECT numericId FROM users WHERE id='$AU_ADMIN_ID'")
AU_TARGET_NUM=$(sql "SELECT numericId FROM users WHERE id='$AU_TARGET_ID'")

AU_JAR_ADMIN=$(new_jar)
AU_JAR_CLIENTE=$(new_jar)
AU_JAR_TARGET=$(new_jar)

t "admin users: login admin e cliente"
login "$AU_ADMIN" "$AU_PASS" "$AU_JAR_ADMIN"
expect_status 200
login "$AU_CLIENTE" "$AU_PASS" "$AU_JAR_CLIENTE"
expect_status 200

# ── Accesso ──────────────────────────────────────────────────────────────────
t "admin users: 401 senza login"
req GET /admin/users
expect_status 401
req GET "/admin/users/$AU_TARGET_ID"
expect_status 401
req POST "/admin/users/$AU_TARGET_ID/role" '{"role":"staff"}'
expect_status 401
req GET /admin/clienti
expect_status 401

t "admin users: 403 per un cliente"
req GET /admin/users "" "$AU_JAR_CLIENTE"
expect_status 403
req GET "/admin/users/$AU_TARGET_ID" "" "$AU_JAR_CLIENTE"
expect_status 403
req POST "/admin/users/$AU_TARGET_ID/role" '{"role":"staff"}' "$AU_JAR_CLIENTE"
expect_status 403
req POST "/admin/users/$AU_TARGET_ID/delete" '{}' "$AU_JAR_CLIENTE"
expect_status 403
req POST /admin/users/create "{\"firstName\":\"X\",\"lastName\":\"Y\",\"email\":\"$AU_NEW\",\"role\":\"cliente\"}" "$AU_JAR_CLIENTE"
expect_status 403
req GET /admin/clienti "" "$AU_JAR_CLIENTE"
expect_status 403
au_eq "utente non creato dal cliente" "$(sql "SELECT COUNT(*) FROM users WHERE email='$AU_NEW'")" "0"

# ── Lista ────────────────────────────────────────────────────────────────────
t "admin users: lista con ricerca"
req GET "/admin/users?search=$AU_RUN" "" "$AU_JAR_ADMIN"
expect_status 200
expect_jq '.users | length' '3'
expect_jq '.totalFiltered' '3'
expect_jq '.perPage' '25'
expect_jq '.hasNextPage' 'false'
expect_jq '.nextCursor' 'null'
expect_jq '(.totalAll >= 3) and (.activeCount + .suspendedCount == .totalAll)' 'true'
expect_jq '[.users[] | has("password")] | any' 'false'

t "admin users: lista filtrata per email"
req GET "/admin/users?search=$AU_TARGET" "" "$AU_JAR_ADMIN"
expect_status 200
expect_jq '.users | length' '1'
expect_jq '.users[0].id' "$AU_TARGET_ID"
expect_jq '.users[0].role' 'cliente'
expect_jq '.users[0].suspended' 'false'
expect_jq '.users[0].hasPassword' 'true'
expect_jq '.users[0].numericId' "$AU_TARGET_NUM"
expect_jq '.users[0].createdAt | test("^[0-9]{4}-[0-9]{2}-[0-9]{2}T")' 'true'

t "admin users: ricerca per #ID"
req GET "/admin/users?search=%23$AU_TARGET_NUM" "" "$AU_JAR_ADMIN"
expect_status 200
expect_jq "[.users[] | select(.id == \"$AU_TARGET_ID\")] | length" '1'

t "admin users: filtro ruolo e stato"
req GET "/admin/users?search=$AU_RUN&role=super_admin" "" "$AU_JAR_ADMIN"
expect_status 200
expect_jq '.users | length' '1'
expect_jq '.users[0].email' "$AU_ADMIN"
req GET "/admin/users?search=$AU_RUN&status=sospeso" "" "$AU_JAR_ADMIN"
expect_status 200
expect_jq '.users | length' '0'
req GET "/admin/users?search=$AU_RUN&status=attivo" "" "$AU_JAR_ADMIN"
expect_status 200
expect_jq '.users | length' '3'

t "admin users: ordinamento e cursore"
req GET "/admin/users?search=$AU_RUN&sort=email&order=asc" "" "$AU_JAR_ADMIN"
expect_status 200
expect_jq '[.users[].email] | join(",")' "$AU_ADMIN,$AU_CLIENTE,$AU_TARGET"
req GET "/admin/users?search=$AU_RUN&sort=email&order=desc" "" "$AU_JAR_ADMIN"
expect_status 200
expect_jq '.users[0].email' "$AU_TARGET"
req GET "/admin/users?search=$AU_RUN&sort=email&order=asc&cursor=$AU_ADMIN_NUM" "" "$AU_JAR_ADMIN"
expect_status 200
expect_jq '[.users[].email] | join(",")' "$AU_CLIENTE,$AU_TARGET"

# ── Dettaglio ────────────────────────────────────────────────────────────────
t "admin users: dettaglio"
login "$AU_TARGET" "$AU_PASS" "$AU_JAR_TARGET"
expect_status 200
req GET "/admin/users/$AU_TARGET_ID" "" "$AU_JAR_ADMIN"
expect_status 200
expect_jq '.user.id' "$AU_TARGET_ID"
expect_jq '.user.email' "$AU_TARGET"
expect_jq '.user.firstName' 'Tina'
expect_jq '.user.hasPassword' 'true'
expect_jq '.user | has("password")' 'false'
expect_jq '.user | has("passwordResetToken")' 'false'
expect_jq '.isSelf' 'false'
expect_jq '.isGoogle' 'false'
expect_jq '.loginEvents | type' 'array'
expect_jq '.adminLogs | type' 'array'
expect_jq '.restaurants | type' 'array'

t "admin users: dettaglio di se stesso e utente inesistente"
req GET "/admin/users/$AU_ADMIN_ID" "" "$AU_JAR_ADMIN"
expect_status 200
expect_jq '.isSelf' 'true'
req GET /admin/users/cnonesiste000000000000000 "" "$AU_JAR_ADMIN"
expect_status 404
expect_jq '.error' 'Utente non trovato'

# ── Cambio ruolo ─────────────────────────────────────────────────────────────
t "admin users: cambio ruolo"
req POST "/admin/users/$AU_TARGET_ID/role" '{"role":"staff"}' "$AU_JAR_ADMIN"
expect_status 200
au_eq "ruolo nel DB" "$(sql "SELECT role FROM users WHERE id='$AU_TARGET_ID'")" "staff"
au_eq "log ROLE_CHANGE" "$(sql "SELECT COUNT(*) FROM admin_logs WHERE action='ROLE_CHANGE' AND targetId='$AU_TARGET_ID' AND adminId='$AU_ADMIN_ID' AND details LIKE 'cliente%staff'")" "1"

t "admin users: ruolo non valido"
req POST "/admin/users/$AU_TARGET_ID/role" '{"role":"imperatore"}' "$AU_JAR_ADMIN"
expect_status 400
expect_jq '.error' 'Ruolo non valido'
au_eq "ruolo invariato" "$(sql "SELECT role FROM users WHERE id='$AU_TARGET_ID'")" "staff"

t "admin users: non puoi togliere super_admin a te stesso"
req POST "/admin/users/$AU_ADMIN_ID/role" '{"role":"cliente"}' "$AU_JAR_ADMIN"
expect_status 400
expect_jq '.error' 'Non puoi togliere il ruolo super_admin a te stesso'
au_eq "admin ancora super_admin" "$(sql "SELECT role FROM users WHERE id='$AU_ADMIN_ID'")" "super_admin"

# ── Sospensione ──────────────────────────────────────────────────────────────
t "admin users: sospensione chiude la sessione"
req GET /me "" "$AU_JAR_TARGET"
expect_status 200
expect_jq '.user.email' "$AU_TARGET"
AU_TV_BEFORE=$(sql "SELECT tokenVersion FROM users WHERE id='$AU_TARGET_ID'")
req POST "/admin/users/$AU_TARGET_ID/suspend" '{"suspended":true}' "$AU_JAR_ADMIN"
expect_status 200
au_eq "sospeso nel DB" "$(sql "SELECT suspended FROM users WHERE id='$AU_TARGET_ID'")" "1"
au_eq "tokenVersion incrementato" "$(sql "SELECT tokenVersion FROM users WHERE id='$AU_TARGET_ID'")" "$((AU_TV_BEFORE + 1))"
au_eq "log SUSPEND" "$(sql "SELECT COUNT(*) FROM admin_logs WHERE action='SUSPEND' AND targetId='$AU_TARGET_ID'")" "1"
req GET /me "" "$AU_JAR_TARGET"
expect_jq '.user' 'null'
req GET "/admin/users?search=$AU_RUN&status=sospeso" "" "$AU_JAR_ADMIN"
expect_jq '.users | length' '1'
expect_jq '.users[0].id' "$AU_TARGET_ID"

t "admin users: riattivazione"
req POST "/admin/users/$AU_TARGET_ID/suspend" '{"suspended":false}' "$AU_JAR_ADMIN"
expect_status 200
au_eq "riattivato nel DB" "$(sql "SELECT suspended FROM users WHERE id='$AU_TARGET_ID'")" "0"
au_eq "tokenVersion invariato" "$(sql "SELECT tokenVersion FROM users WHERE id='$AU_TARGET_ID'")" "$((AU_TV_BEFORE + 1))"
au_eq "log UNSUSPEND" "$(sql "SELECT COUNT(*) FROM admin_logs WHERE action='UNSUSPEND' AND targetId='$AU_TARGET_ID'")" "1"
req GET /me "" "$AU_JAR_TARGET"
expect_jq '.user' 'null'

t "admin users: parametro suspended obbligatorio"
req POST "/admin/users/$AU_TARGET_ID/suspend" '{}' "$AU_JAR_ADMIN"
expect_status 400

t "admin users: non puoi sospendere te stesso"
req POST "/admin/users/$AU_ADMIN_ID/suspend" '{"suspended":true}' "$AU_JAR_ADMIN"
expect_status 400
expect_jq '.error' 'Non puoi sospendere te stesso'
au_eq "admin non sospeso" "$(sql "SELECT suspended FROM users WHERE id='$AU_ADMIN_ID'")" "0"
req GET /me "" "$AU_JAR_ADMIN"
expect_jq '.user.email' "$AU_ADMIN"

# ── Forza logout ─────────────────────────────────────────────────────────────
t "admin users: forza logout"
AU_JAR_TARGET=$(new_jar)
login "$AU_TARGET" "$AU_PASS" "$AU_JAR_TARGET"
expect_status 200
req GET /me "" "$AU_JAR_TARGET"
expect_jq '.user.email' "$AU_TARGET"
AU_TV_BEFORE=$(sql "SELECT tokenVersion FROM users WHERE id='$AU_TARGET_ID'")
req POST "/admin/users/$AU_TARGET_ID/force-logout" '{}' "$AU_JAR_ADMIN"
expect_status 200
au_eq "tokenVersion incrementato" "$(sql "SELECT tokenVersion FROM users WHERE id='$AU_TARGET_ID'")" "$((AU_TV_BEFORE + 1))"
au_eq "non sospeso" "$(sql "SELECT suspended FROM users WHERE id='$AU_TARGET_ID'")" "0"
au_eq "log FORCE_LOGOUT" "$(sql "SELECT COUNT(*) FROM admin_logs WHERE action='FORCE_LOGOUT' AND targetId='$AU_TARGET_ID'")" "1"
req GET /me "" "$AU_JAR_TARGET"
expect_jq '.user' 'null'

# ── Reset tentativi ──────────────────────────────────────────────────────────
t "admin users: reset tentativi login"
sql "UPDATE users SET loginAttempts=7 WHERE id='$AU_TARGET_ID'"
req POST "/admin/users/$AU_TARGET_ID/reset-attempts" '{}' "$AU_JAR_ADMIN"
expect_status 200
au_eq "tentativi azzerati" "$(sql "SELECT loginAttempts FROM users WHERE id='$AU_TARGET_ID'")" "0"
au_eq "log RESET_LOGIN_ATTEMPTS" "$(sql "SELECT COUNT(*) FROM admin_logs WHERE action='RESET_LOGIN_ATTEMPTS' AND targetId='$AU_TARGET_ID' AND details='Tentativi azzerati (erano: 7)'")" "1"

# ── Reset password ───────────────────────────────────────────────────────────
t "admin users: reset password via email"
req POST "/admin/users/$AU_TARGET_ID/reset-password" '{}' "$AU_JAR_ADMIN"
expect_status 200
AU_TOK=$(mail_token "$AU_TARGET")
au_nonempty "token nell'email" "$AU_TOK"
au_eq "token salvato" "$(sql "SELECT passwordResetToken FROM users WHERE id='$AU_TARGET_ID'")" "$AU_TOK"
au_eq "scadenza nel futuro" "$(sql "SELECT passwordResetExpires > UTC_TIMESTAMP() FROM users WHERE id='$AU_TARGET_ID'")" "1"
au_eq "log RESET_PASSWORD" "$(sql "SELECT COUNT(*) FROM admin_logs WHERE action='RESET_PASSWORD' AND targetId='$AU_TARGET_ID'")" "1"

# ── Crea utente ──────────────────────────────────────────────────────────────
t "admin users: crea utente — validazione"
req POST /admin/users/create '{"firstName":"Nino","lastName":"","email":""}' "$AU_JAR_ADMIN"
expect_status 400
expect_jq '.error' 'Nome, cognome ed email sono obbligatori'
req POST /admin/users/create '{"firstName":"Nino","lastName":"Nuovo","email":"non-una-email"}' "$AU_JAR_ADMIN"
expect_status 400
expect_jq '.error' 'Formato email non valido'
req POST /admin/users/create "{\"firstName\":\"Nino\",\"lastName\":\"Nuovo\",\"email\":\"$AU_NEW\",\"role\":\"imperatore\"}" "$AU_JAR_ADMIN"
expect_status 400
expect_jq '.error' 'Ruolo non valido'
req POST /admin/users/create "{\"firstName\":\"Nino\",\"lastName\":\"Nuovo\",\"email\":\"$AU_CLIENTE\",\"role\":\"cliente\"}" "$AU_JAR_ADMIN"
expect_status 409
expect_jq '.error' 'Email già registrata'

t "admin users: crea utente"
req POST /admin/users/create "{\"firstName\":\"Nino\",\"lastName\":\"Nuovo\",\"email\":\"$AU_NEW\",\"phone\":\"+39 333 1234567\",\"role\":\"manager\"}" "$AU_JAR_ADMIN"
expect_status 200
expect_jq '.ok' 'true'
AU_NEW_ID=$(echo "$BODY" | jq -r '.id')
au_eq "id restituito" "$AU_NEW_ID" "$(user_id "$AU_NEW")"
au_eq "ruolo" "$(sql "SELECT role FROM users WHERE id='$AU_NEW_ID'")" "manager"
au_eq "nome completo" "$(sql "SELECT name FROM users WHERE id='$AU_NEW_ID'")" "Nino Nuovo"
au_eq "telefono" "$(sql "SELECT phone FROM users WHERE id='$AU_NEW_ID'")" "+39 333 1234567"
au_eq "senza password" "$(sql "SELECT password IS NULL FROM users WHERE id='$AU_NEW_ID'")" "1"
au_eq "email non verificata" "$(sql "SELECT emailVerified IS NULL FROM users WHERE id='$AU_NEW_ID'")" "1"
AU_TOK=$(mail_token "$AU_NEW")
au_nonempty "email di attivazione in mail.log" "$AU_TOK"
au_eq "token di attivazione salvato" "$(sql "SELECT passwordResetToken FROM users WHERE id='$AU_NEW_ID'")" "$AU_TOK"
au_eq "log CREATE_USER" "$(sql "SELECT COUNT(*) FROM admin_logs WHERE action='CREATE_USER' AND targetId='$AU_NEW_ID' AND targetEmail='$AU_NEW'")" "1"

t "admin users: utente creato nella lista con metodo Google/senza password"
req GET "/admin/users?search=$AU_NEW" "" "$AU_JAR_ADMIN"
expect_status 200
expect_jq '.users | length' '1'
expect_jq '.users[0].hasPassword' 'false'

t "admin users: reset password impossibile senza password"
req POST "/admin/users/$AU_NEW_ID/reset-password" '{}' "$AU_JAR_ADMIN"
expect_status 400
expect_jq '.error' 'Questo utente usa solo Google OAuth e non ha una password da reimpostare'

t "admin users: l'utente creato attiva l'account con il link dell'email"
AU_TOK=$(mail_token "$AU_NEW")
req POST /auth/reset-password "{\"token\":\"$AU_TOK\",\"password\":\"$AU_PASS\",\"conferma\":\"$AU_PASS\"}"
expect_status 200
AU_JAR_NEW=$(new_jar)
login "$AU_NEW" "$AU_PASS" "$AU_JAR_NEW"
expect_status 200
req GET /me "" "$AU_JAR_NEW"
expect_jq '.user.role' 'manager'

# ── Modifica ─────────────────────────────────────────────────────────────────
t "admin users: modifica — validazione"
req POST "/admin/users/$AU_TARGET_ID/edit" "{\"firstName\":\"\",\"lastName\":\"Target\",\"email\":\"$AU_TARGET\",\"phone\":\"\"}" "$AU_JAR_ADMIN"
expect_status 400
expect_jq '.error' 'Nome e cognome sono obbligatori'
req POST "/admin/users/$AU_TARGET_ID/edit" '{"firstName":"Tina","lastName":"Target","email":"","phone":""}' "$AU_JAR_ADMIN"
expect_status 400
expect_jq '.error' 'Email obbligatoria'
req POST "/admin/users/$AU_TARGET_ID/edit" '{"firstName":"Tina","lastName":"Target","email":"sbagliata@","phone":""}' "$AU_JAR_ADMIN"
expect_status 400
expect_jq '.error' 'Formato email non valido'
req POST "/admin/users/$AU_TARGET_ID/edit" "{\"firstName\":\"Tina\",\"lastName\":\"Target\",\"email\":\"$AU_CLIENTE\",\"phone\":\"\"}" "$AU_JAR_ADMIN"
expect_status 409
expect_jq '.error' 'Email già utilizzata da un altro account'

t "admin users: modifica senza cambiamenti"
req POST "/admin/users/$AU_TARGET_ID/edit" "{\"firstName\":\"Tina\",\"lastName\":\"Target\",\"email\":\"$AU_TARGET\",\"phone\":\"\"}" "$AU_JAR_ADMIN"
expect_status 200
expect_jq '.changed' 'false'
au_eq "nessun log EDIT_USER" "$(sql "SELECT COUNT(*) FROM admin_logs WHERE action='EDIT_USER' AND targetId='$AU_TARGET_ID'")" "0"

t "admin users: modifica dati"
req POST "/admin/users/$AU_TARGET_ID/edit" "{\"firstName\":\"Tania\",\"lastName\":\"Bersaglio\",\"email\":\"  $AU_TARGET2  \",\"phone\":\"0612345678\"}" "$AU_JAR_ADMIN"
expect_status 200
expect_jq '.changed' 'true'
au_eq "nome" "$(sql "SELECT firstName FROM users WHERE id='$AU_TARGET_ID'")" "Tania"
au_eq "cognome" "$(sql "SELECT lastName FROM users WHERE id='$AU_TARGET_ID'")" "Bersaglio"
au_eq "nome completo" "$(sql "SELECT name FROM users WHERE id='$AU_TARGET_ID'")" "Tania Bersaglio"
au_eq "email" "$(sql "SELECT email FROM users WHERE id='$AU_TARGET_ID'")" "$AU_TARGET2"
au_eq "telefono" "$(sql "SELECT phone FROM users WHERE id='$AU_TARGET_ID'")" "0612345678"
au_eq "log EDIT_USER" "$(sql "SELECT COUNT(*) FROM admin_logs WHERE action='EDIT_USER' AND targetId='$AU_TARGET_ID' AND targetEmail='$AU_TARGET2' AND details LIKE 'nome:%cognome:%email:%telefono:%'")" "1"
req GET "/admin/users/$AU_TARGET_ID" "" "$AU_JAR_ADMIN"
expect_jq '.user.email' "$AU_TARGET2"
expect_jq 'any(.adminLogs[]; .action == "EDIT_USER")' 'true'

# ── Vista "come utente" ──────────────────────────────────────────────────────
t "admin users: visualizza come utente"
req GET "/admin/users/$AU_TARGET_ID/impersonate" "" "$AU_JAR_ADMIN"
expect_status 200
expect_jq '.user.id' "$AU_TARGET_ID"
expect_jq '.adminEmail' "$AU_ADMIN"
expect_jq '.restaurants | type' 'array'
expect_jq '.user | has("password")' 'false'
au_eq "log VIEW_AS_USER" "$(sql "SELECT COUNT(*) FROM admin_logs WHERE action='VIEW_AS_USER' AND targetId='$AU_TARGET_ID'")" "1"
req GET "/admin/users/$AU_TARGET_ID/impersonate" "" "$AU_JAR_CLIENTE"
expect_status 403

# ── Clienti ──────────────────────────────────────────────────────────────────
t "admin clienti: lista"
req GET "/admin/clienti?search=$AU_RUN" "" "$AU_JAR_ADMIN"
expect_status 200
expect_jq '.clienti | length' '1'
expect_jq '.clienti[0].id' "$AU_CLIENTE_ID"
expect_jq '.clienti[0].isGoogle' 'false'
expect_jq '.clienti[0].hasPassword' 'true'
expect_jq '.clienti[0].loginAttempts' '0'
expect_jq '.total' '1'
expect_jq '.perPage' '25'
expect_jq '(.active >= 1) and (.suspended >= 0)' 'true'
req GET "/admin/clienti?search=$AU_RUN&status=sospeso" "" "$AU_JAR_ADMIN"
expect_status 200
expect_jq '.clienti | length' '0'

# ── Elimina ──────────────────────────────────────────────────────────────────
t "admin users: non puoi eliminare te stesso"
req POST "/admin/users/$AU_ADMIN_ID/delete" '{}' "$AU_JAR_ADMIN"
expect_status 400
expect_jq '.error' 'Non puoi eliminare te stesso'
au_eq "admin ancora presente" "$(sql "SELECT COUNT(*) FROM users WHERE id='$AU_ADMIN_ID'")" "1"

t "admin users: elimina utente"
req POST "/admin/users/$AU_NEW_ID/delete" '{}' "$AU_JAR_ADMIN"
expect_status 200
au_eq "utente eliminato" "$(sql "SELECT COUNT(*) FROM users WHERE id='$AU_NEW_ID'")" "0"
au_eq "log DELETE_USER" "$(sql "SELECT COUNT(*) FROM admin_logs WHERE action='DELETE_USER' AND targetEmail='$AU_NEW' AND details LIKE 'Nino Nuovo ($AU_NEW)%manager'")" "1"
au_eq "log senza riferimento all'utente eliminato" "$(sql "SELECT COUNT(*) FROM admin_logs WHERE targetId='$AU_NEW_ID'")" "0"
req GET "/admin/users/$AU_NEW_ID" "" "$AU_JAR_ADMIN"
expect_status 404
req POST "/admin/users/$AU_NEW_ID/delete" '{}' "$AU_JAR_ADMIN"
expect_status 404
