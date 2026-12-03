#!/usr/bin/env bash
# Test area admin (core): statistiche, ricerca, locali, richieste, log.
# Viene "source"-ato da run.sh nella stessa shell degli altri test:
# variabili e funzioni con prefisso AC_/ac_, email uniche ac-*@test.local.

AC_SFX="$(date +%s)${RANDOM}"
AC_PASS='Password123!'
AC_ADMIN="ac-admin-${AC_SFX}@test.local"
AC_CLIENTE="ac-cliente-${AC_SFX}@test.local"
AC_RICH="ac-richiedente-${AC_SFX}@test.local"
AC_NOUSER="ac-nouser-${AC_SFX}@test.local"
AC_JAR_ADMIN=$(new_jar)
AC_JAR_CLIENTE=$(new_jar)

# ac_sql_eq "SELECT ..." "valore atteso"
ac_sql_eq() {
  local got; got=$(sql "$1")
  if [ "$got" = "$2" ]; then _ok "sql = $2"; else _fail "sql atteso '$2', ricevuto '$got' — $1"; fi
}

# ac_mail_has EMAIL TESTO — l'ultima email a EMAIL contiene TESTO
ac_mail_has() {
  if grep -F "\"to\":\"$1\"" "$MAIL_LOG" 2>/dev/null | grep -qF "$2"; then
    _ok "email a $1 con '$2'"
  else
    _fail "nessuna email a $1 con '$2'"
  fi
}

# ─── Accesso ────────────────────────────────────────────────────────────────

t "admin core: senza login → 401"
req GET /admin/stats
expect_status 401
req GET /admin/restaurants
expect_status 401
req POST /admin/restaurants '{"name":"X"}'
expect_status 401
req POST /admin/requests/x/approve '{}'
expect_status 401

# Tutti i test girano dallo stesso IP: azzera i contatori di login/registrazione
sql "DELETE FROM rate_limits"
crea_utente "$AC_ADMIN" "$AC_PASS" Admin Core super_admin
crea_utente "$AC_CLIENTE" "$AC_PASS" Cliente Core
crea_utente "$AC_RICH" "$AC_PASS" Richiedente Core
AC_RICH_ID=$(user_id "$AC_RICH")

t "admin core: cliente → 403"
login "$AC_CLIENTE" "$AC_PASS" "$AC_JAR_CLIENTE"
expect_status 200
req GET /admin/stats "" "$AC_JAR_CLIENTE"
expect_status 403
req GET /admin/restaurants "" "$AC_JAR_CLIENTE"
expect_status 403
req GET "/admin/search?q=test" "" "$AC_JAR_CLIENTE"
expect_status 403
req GET /admin/logs "" "$AC_JAR_CLIENTE"
expect_status 403
req POST /admin/restaurants '{"name":"Non permesso"}' "$AC_JAR_CLIENTE"
expect_status 403
req POST /admin/requests/x/reject '{}' "$AC_JAR_CLIENTE"
expect_status 403

t "admin core: login super_admin"
login "$AC_ADMIN" "$AC_PASS" "$AC_JAR_ADMIN"
expect_status 200
expect_jq '.redirect' '/admin'

# ─── Statistiche ────────────────────────────────────────────────────────────

t "admin core: statistiche"
req GET /admin/stats "" "$AC_JAR_ADMIN"
expect_status 200
expect_jq '.totalUsers >= 3' 'true'
expect_jq '.pendingRequests | type' 'number'
expect_jq '.failedLoginsTenMin | type' 'number'
expect_jq '.usersHighAttempts | type' 'number'
expect_jq '.totalRestaurants | type' 'number'
expect_jq '(.systemStatus == "green" or .systemStatus == "yellow" or .systemStatus == "red")' 'true'
expect_jq 'has("activeAlerts")' 'false'
AC_PENDING0=$(echo "$BODY" | jq -r '.pendingRequests')

# ─── Locali ─────────────────────────────────────────────────────────────────

t "admin core: crea locale"
req POST /admin/restaurants "{\"name\":\"Trattoria Ac $AC_SFX\",\"tipo\":\"Trattoria\",\"city\":\"Milano\",\"email\":\"Info-$AC_SFX@Test.Local\",\"status\":\"approved\"}" "$AC_JAR_ADMIN"
expect_status 200
expect_jq '.ok' 'true'
expect_jq '.slug' "trattoria-ac-$AC_SFX"
AC_R1=$(echo "$BODY" | jq -r '.id')

t "admin core: slug unico con duplicati"
req POST /admin/restaurants "{\"name\":\"Trattoria Ac $AC_SFX\"}" "$AC_JAR_ADMIN"
expect_status 200
expect_jq '.slug' "trattoria-ac-$AC_SFX-1"
AC_R2=$(echo "$BODY" | jq -r '.id')
req POST /admin/restaurants "{\"name\":\"Trattoria Ac $AC_SFX\"}" "$AC_JAR_ADMIN"
expect_status 200
expect_jq '.slug' "trattoria-ac-$AC_SFX-2"
ac_sql_eq "SELECT status FROM restaurants WHERE id='$AC_R2'" 'pending'

t "admin core: validazione locale"
req POST /admin/restaurants '{"name":"   "}' "$AC_JAR_ADMIN"
expect_status 400
expect_jq '.error' 'Il nome del locale è obbligatorio'
req POST /admin/restaurants '{"name":"X","status":"boh"}' "$AC_JAR_ADMIN"
expect_status 400
expect_jq '.error' 'Stato non valido.'
req POST /admin/restaurants '{"name":"X","ownerId":"inesistente"}' "$AC_JAR_ADMIN"
expect_status 400
expect_jq '.error' 'Proprietario non trovato.'

t "admin core: dettaglio locale"
req GET "/admin/restaurants/$AC_R1" "" "$AC_JAR_ADMIN"
expect_status 200
expect_jq '.restaurant.name' "Trattoria Ac $AC_SFX"
expect_jq '.restaurant.email' "info-$AC_SFX@test.local"
expect_jq '.restaurant.status' 'approved'
expect_jq '.restaurant.tipo' 'Trattoria'
expect_jq '.restaurant.owner' 'null'
expect_jq '.restaurant.createdAt | test("^[0-9]{4}-[0-9]{2}-[0-9]{2}T[0-9:.]+Z$")' 'true'
expect_jq '.gestori | type' 'array'
req GET /admin/restaurants/inesistente "" "$AC_JAR_ADMIN"
expect_status 404

t "admin core: modifica locale"
req POST "/admin/restaurants/$AC_R1" "{\"name\":\"Trattoria Ac $AC_SFX Nuova\",\"city\":\"Roma\",\"status\":\"rejected\",\"ownerId\":\"$AC_RICH_ID\"}" "$AC_JAR_ADMIN"
expect_status 200
expect_jq '.ok' 'true'
req GET "/admin/restaurants/$AC_R1" "" "$AC_JAR_ADMIN"
expect_jq '.restaurant.name' "Trattoria Ac $AC_SFX Nuova"
expect_jq '.restaurant.slug' "trattoria-ac-$AC_SFX"
expect_jq '.restaurant.city' 'Roma'
expect_jq '.restaurant.status' 'rejected'
expect_jq '.restaurant.email' 'null'
expect_jq '.restaurant.owner.email' "$AC_RICH"
# il proprietario attuale (qui un cliente) compare comunque tra le opzioni
expect_jq "[.gestori[] | select(.id == \"$AC_RICH_ID\")] | length" '1'
req POST /admin/restaurants/inesistente '{"name":"X"}' "$AC_JAR_ADMIN"
expect_status 404
expect_jq '.error' 'Locale non trovato'

t "admin core: elenco locali con filtri"
req GET "/admin/restaurants?search=$AC_SFX" "" "$AC_JAR_ADMIN"
expect_status 200
expect_jq '.total' '3'
expect_jq '.restaurants | length' '3'
expect_jq '.perPage' '25'
expect_jq '.nextCursor' 'null'
req GET "/admin/restaurants?search=$AC_SFX&status=pending" "" "$AC_JAR_ADMIN"
expect_jq '.total' '2'
req GET "/admin/restaurants?search=$AC_SFX&status=rejected" "" "$AC_JAR_ADMIN"
expect_jq '.total' '1'
expect_jq '.restaurants[0].id' "$AC_R1"
expect_jq '.restaurants[0].owner.email' "$AC_RICH"
req GET /admin/restaurants/owners "" "$AC_JAR_ADMIN"
expect_status 200
expect_jq '.gestori | type' 'array'

t "admin core: paginazione locali"
# create un'ora fa (+ i secondi): vengono dopo i 3 locali appena creati, in ordine x1…x26
AC_VALUES=""
for AC_I in $(seq 1 26); do
  AC_VALUES="${AC_VALUES}${AC_VALUES:+,}('cacp${AC_SFX}x${AC_I}','Paginazione Ac ${AC_SFX} ${AC_I}','paginazione-ac-${AC_SFX}-${AC_I}','pending',DATE_SUB(UTC_TIMESTAMP(3), INTERVAL $((AC_I + 3600)) SECOND),UTC_TIMESTAMP(3))"
done
sql "INSERT INTO restaurants (id,name,slug,status,createdAt,updatedAt) VALUES $AC_VALUES"
req GET "/admin/restaurants?search=$AC_SFX" "" "$AC_JAR_ADMIN"
expect_jq '.total' '29'
expect_jq '.restaurants | length' '25'
expect_jq '.nextCursor != null' 'true'
AC_CUR=$(echo "$BODY" | jq -r '.nextCursor')
req GET "/admin/restaurants?search=$AC_SFX&cursor=$AC_CUR" "" "$AC_JAR_ADMIN"
expect_jq '.total' '29'
expect_jq '.restaurants | length' '4'
expect_jq '.nextCursor' 'null'
expect_jq '.restaurants[3].id' "cacp${AC_SFX}x26"
sql "DELETE FROM restaurants WHERE id LIKE 'cacp${AC_SFX}x%'"

# ─── Richieste ──────────────────────────────────────────────────────────────

AC_REQ1="cacq1${AC_SFX}"
AC_REQ2="cacq2${AC_SFX}"
AC_REQ3="cacq3${AC_SFX}"
sql "INSERT INTO locale_requests (id,nome,tipo,citta,email,telefono,status,note,createdAt,updatedAt) VALUES
  ('$AC_REQ1','Pizzeria Ac $AC_SFX','Pizzeria','Napoli','$AC_RICH','3330000000','pending',NULL,UTC_TIMESTAMP(3),UTC_TIMESTAMP(3)),
  ('$AC_REQ2','Pizzeria Ac $AC_SFX','Pizzeria','Salerno','$AC_NOUSER',NULL,'pending',NULL,UTC_TIMESTAMP(3),UTC_TIMESTAMP(3)),
  ('$AC_REQ3','Bar Ac $AC_SFX',NULL,'Torino','$AC_NOUSER',NULL,'pending',NULL,UTC_TIMESTAMP(3),UTC_TIMESTAMP(3))"

t "admin core: elenco richieste"
req GET /admin/requests "" "$AC_JAR_ADMIN"
expect_status 200
expect_jq "[.requests[] | select(.id == \"$AC_REQ1\")][0].status" 'pending'
expect_jq "[.requests[] | select(.id == \"$AC_REQ1\")][0].citta" 'Napoli'
expect_jq '.counts.pending >= 3' 'true'
req GET "/admin/requests?status=pending" "" "$AC_JAR_ADMIN"
expect_status 200
expect_jq '[.requests[] | select(.status != "pending")] | length' '0'
req GET /admin/stats "" "$AC_JAR_ADMIN"
expect_jq '.pendingRequests' "$((AC_PENDING0 + 3))"
expect_jq '.systemStatus != "green"' 'true'

t "admin core: approva richiesta (utente esistente)"
req POST "/admin/requests/$AC_REQ1/approve" '{}' "$AC_JAR_ADMIN"
expect_status 200
expect_jq '.ok' 'true'
expect_jq '.promoted' 'true'
expect_jq '.slug' "pizzeria-ac-$AC_SFX"
ac_sql_eq "SELECT status FROM locale_requests WHERE id='$AC_REQ1'" 'approved'
ac_sql_eq "SELECT role FROM users WHERE email='$AC_RICH'" 'gestore_locale'
ac_sql_eq "SELECT CONCAT(status,'|',ownerId,'|',city,'|',email,'|',phone) FROM restaurants WHERE slug='pizzeria-ac-$AC_SFX'" "approved|$AC_RICH_ID|Napoli|$AC_RICH|3330000000"
ac_mail_has "$AC_RICH" 'Richiesta approvata'

t "admin core: seconda approvazione → errore"
req POST "/admin/requests/$AC_REQ1/approve" '{}' "$AC_JAR_ADMIN"
expect_status 409
expect_jq '.error' 'Richiesta già elaborata.'
ac_sql_eq "SELECT COUNT(*) FROM restaurants WHERE ownerId='$AC_RICH_ID' AND name='Pizzeria Ac $AC_SFX'" '1'

t "admin core: approva richiesta (nessun utente, slug duplicato)"
req POST "/admin/requests/$AC_REQ2/approve" '{}' "$AC_JAR_ADMIN"
expect_status 200
expect_jq '.promoted' 'false'
expect_jq '.slug' "pizzeria-ac-$AC_SFX-2"
ac_sql_eq "SELECT CONCAT(status,'|',IFNULL(ownerId,'nessuno')) FROM restaurants WHERE slug='pizzeria-ac-$AC_SFX-2'" 'approved|nessuno'

t "admin core: rifiuta richiesta con nota"
req POST "/admin/requests/$AC_REQ3/reject" '{"nota":"Zona non coperta"}' "$AC_JAR_ADMIN"
expect_status 200
expect_jq '.ok' 'true'
ac_sql_eq "SELECT CONCAT(status,'|',note) FROM locale_requests WHERE id='$AC_REQ3'" 'rejected|Zona non coperta'
ac_mail_has "$AC_NOUSER" 'Zona non coperta'
req POST "/admin/requests/$AC_REQ3/reject" '{}' "$AC_JAR_ADMIN"
expect_status 409
expect_jq '.error' 'Richiesta già elaborata.'
req POST "/admin/requests/$AC_REQ3/approve" '{}' "$AC_JAR_ADMIN"
expect_status 409
expect_jq '.error' 'Richiesta già elaborata.'
ac_sql_eq "SELECT COUNT(*) FROM restaurants WHERE name='Bar Ac $AC_SFX'" '0'

t "admin core: richiesta inesistente"
req POST /admin/requests/inesistente/approve '{}' "$AC_JAR_ADMIN"
expect_status 404
expect_jq '.error' 'Richiesta non trovata.'
req POST /admin/requests/inesistente/reject '{}' "$AC_JAR_ADMIN"
expect_status 404
expect_jq '.error' 'Richiesta non trovata.'

t "admin core: statistiche dopo le richieste"
req GET /admin/stats "" "$AC_JAR_ADMIN"
expect_jq '.pendingRequests' "$AC_PENDING0"

# ─── Log ────────────────────────────────────────────────────────────────────

t "admin core: log azioni"
req GET "/admin/logs?action=APPROVA_RICHIESTA" "" "$AC_JAR_ADMIN"
expect_status 200
expect_jq '.perPage' '50'
expect_jq '[.logs[] | select(.action != "APPROVA_RICHIESTA")] | length' '0'
expect_jq "[.logs[] | select(.targetEmail == \"$AC_RICH\")] | length" '1'
expect_jq "[.logs[] | select(.targetEmail == \"$AC_RICH\")][0].targetId" "$AC_RICH_ID"
expect_jq "[.logs[] | select(.targetEmail == \"$AC_RICH\")][0].adminEmail" "$AC_ADMIN"
expect_jq "[.logs[] | select(.targetEmail == \"$AC_RICH\")][0].details" "Locale: Pizzeria Ac $AC_SFX (Napoli) — Utente promosso a gestore_locale"
req GET "/admin/logs?action=RIFIUTA_RICHIESTA" "" "$AC_JAR_ADMIN"
expect_jq "[.logs[] | select(.targetEmail == \"$AC_NOUSER\")][0].details" "Locale: Bar Ac $AC_SFX (Torino) — Nota: Zona non coperta"
req GET "/admin/logs?action=CREATE_LOCALE" "" "$AC_JAR_ADMIN"
expect_jq "[.logs[] | select(.targetId == \"$AC_R2\")] | length" '1'
expect_jq "[.logs[] | select(.targetId == \"$AC_R1\")][0].details" "\"Trattoria Ac $AC_SFX\" — stato: approved"
req GET "/admin/logs?action=EDIT_LOCALE" "" "$AC_JAR_ADMIN"
expect_jq "[.logs[] | select(.targetId == \"$AC_R1\")][0].details" "\"Trattoria Ac $AC_SFX\" → \"Trattoria Ac $AC_SFX Nuova\" — stato: rejected"
expect_jq '.logs[0].createdAt | test("Z$")' 'true'

t "admin core: paginazione log"
AC_VALUES=""
for AC_I in $(seq 1 55); do
  AC_VALUES="${AC_VALUES}${AC_VALUES:+,}('cacl${AC_SFX}x${AC_I}',DATE_SUB(UTC_TIMESTAMP(3), INTERVAL ${AC_I} SECOND),NULL,'$AC_ADMIN',NULL,'$AC_ADMIN','AC_TEST_${AC_SFX}',NULL)"
done
sql "INSERT INTO admin_logs (id,createdAt,adminId,adminEmail,targetId,targetEmail,action,details) VALUES $AC_VALUES"
req GET "/admin/logs?action=AC_TEST_$AC_SFX" "" "$AC_JAR_ADMIN"
expect_status 200
expect_jq '.total' '55'
expect_jq '.logs | length' '50'
expect_jq '.logs[0].id' "cacl${AC_SFX}x1"
expect_jq '.nextCursor != null' 'true'
AC_CUR=$(echo "$BODY" | jq -r '.nextCursor')
req GET "/admin/logs?action=AC_TEST_$AC_SFX&cursor=$AC_CUR" "" "$AC_JAR_ADMIN"
expect_jq '.logs | length' '5'
expect_jq '.nextCursor' 'null'
expect_jq '.logs[4].id' "cacl${AC_SFX}x55"

# ─── Ricerca globale ────────────────────────────────────────────────────────

t "admin core: ricerca globale"
req GET "/admin/search?q=$AC_SFX" "" "$AC_JAR_ADMIN"
expect_status 200
expect_jq '.restaurants | length >= 1' 'true'
expect_jq "[.users[] | select(.email == \"$AC_RICH\")] | length" '1'
expect_jq "[.users[] | select(.email == \"$AC_RICH\")][0].suspended" 'false'
expect_jq "[.users[] | select(.email == \"$AC_RICH\")][0].role" 'gestore_locale'
expect_jq '.logs | length' '5'
expect_jq '[.logs[] | select(.action == "admin.search")] | length' '0'
req GET "/admin/search?q=a" "" "$AC_JAR_ADMIN"
expect_status 200
expect_jq '(.users | length) + (.restaurants | length) + (.logs | length)' '0'
ac_sql_eq "SELECT COUNT(*) FROM admin_logs WHERE action='admin.search' AND adminEmail='$AC_ADMIN'" '1'

# pulizia
sql "DELETE FROM admin_logs WHERE action='AC_TEST_${AC_SFX}'"
rm -f "$AC_JAR_ADMIN" "$AC_JAR_CLIENTE"
