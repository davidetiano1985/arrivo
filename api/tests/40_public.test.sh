#!/usr/bin/env bash
# Pagine pubbliche (locali approvati, sitemap), richiesta nuovo locale, pannello gestore.
# Eseguito con `source` da run.sh: variabili con prefisso PB_.

# I contatori dei rate limit sono per IP (in CI tutte le richieste arrivano da 127.0.0.1):
# azzerati per non risentire dei test precedenti.
sql "DELETE FROM rate_limits"

PB_SFX="$(date +%s)$RANDOM"
PB_PASS='Password123!'
PB_GEST1="pb-gestore1-$PB_SFX@test.local"
PB_GEST2="pb-gestore2-$PB_SFX@test.local"
PB_CLIENTE="pb-cliente-$PB_SFX@test.local"
PB_RICH="pb-richiesta-$PB_SFX@test.local"

crea_utente "$PB_GEST1" "$PB_PASS" "Gina" "Gestore" gestore_locale
crea_utente "$PB_GEST2" "$PB_PASS" "Gino" "Gestore" gestore_locale
crea_utente "$PB_CLIENTE" "$PB_PASS" "Carla" "Cliente"

PB_GEST1_ID="$(user_id "$PB_GEST1")"
PB_GEST2_ID="$(user_id "$PB_GEST2")"

PB_CITTA="Pbcitta$PB_SFX"
PB_R1_ID="pbr1$PB_SFX"
PB_R2_ID="pbr2$PB_SFX"
PB_R3_ID="pbr3$PB_SFX"
PB_R1_SLUG="pb-approvato-$PB_SFX"
PB_R2_SLUG="pb-pendente-$PB_SFX"
PB_R3_SLUG="pb-altro-$PB_SFX"
PB_R3_NOME="Pbsushi$PB_SFX"

# R1: approvato, di gestore1 — R2: pending, stessa città — R3: approvato, di gestore2, altra città
sql "INSERT INTO restaurants (id, name, slug, tipo, description, address, city, zip, phone, email, hours, status, ownerId, createdAt, updatedAt) VALUES
  ('$PB_R1_ID', 'Pizzeria Pb', '$PB_R1_SLUG', 'pizzeria', 'Pizza buona', 'Via Roma 1', '$PB_CITTA', '20100', '021234567', 'info@pb.test', NULL, 'approved', '$PB_GEST1_ID', '2026-01-01 10:00:00.000', '2026-01-02 10:00:00.000'),
  ('$PB_R2_ID', 'Trattoria Pb', '$PB_R2_SLUG', NULL, NULL, NULL, '$PB_CITTA', NULL, NULL, NULL, NULL, 'pending', NULL, '2026-01-01 11:00:00.000', '2026-01-01 11:00:00.000'),
  ('$PB_R3_ID', '$PB_R3_NOME', '$PB_R3_SLUG', 'sushi bar', NULL, NULL, 'Altracitta$PB_SFX', NULL, NULL, NULL, NULL, 'approved', '$PB_GEST2_ID', '2026-01-01 12:00:00.000', '2026-01-01 12:00:00.000')"

PB_JAR_G1="$(new_jar)"
PB_JAR_C="$(new_jar)"
PB_JAR_ANON="$(new_jar)"

t "setup login"
login "$PB_GEST1" "$PB_PASS" "$PB_JAR_G1"
expect_status 200
login "$PB_CLIENTE" "$PB_PASS" "$PB_JAR_C"
expect_status 200

# ─── Elenco pubblico ────────────────────────────────────────────────────────

t "lista per città: solo approvati"
req GET "/ristoranti?citta=$PB_CITTA"
expect_status 200
expect_jq '.ristoranti | length' '1'
expect_jq '.ristoranti[0].slug' "$PB_R1_SLUG"
expect_jq '.ristoranti[0].name' 'Pizzeria Pb'

t "lista per città: case-insensitive e parziale"
req GET "/ristoranti?citta=pbcitta${PB_SFX:0:6}"
expect_status 200
expect_jq "[.ristoranti[] | select(.slug == \"$PB_R1_SLUG\")] | length" '1'
expect_jq "[.ristoranti[] | select(.slug == \"$PB_R2_SLUG\")] | length" '0'

t "lista con ricerca testo"
req GET "/ristoranti?q=$PB_R3_NOME"
expect_status 200
expect_jq '.ristoranti | length' '1'
expect_jq '.ristoranti[0].slug' "$PB_R3_SLUG"

t "lista senza filtri: niente pending"
req GET "/ristoranti"
expect_status 200
expect_jq "[.ristoranti[] | select(.slug == \"$PB_R1_SLUG\" or .slug == \"$PB_R3_SLUG\")] | length" '2'
expect_jq "[.ristoranti[] | select(.slug == \"$PB_R2_SLUG\")] | length" '0'

t "lista: caratteri jolly LIKE trattati come testo"
req GET "/ristoranti?citta=%25"
expect_status 200
expect_jq '.ristoranti | length' '0'

# ─── Dettaglio per slug ─────────────────────────────────────────────────────

t "dettaglio locale approvato"
req GET "/ristoranti/$PB_R1_SLUG"
expect_status 200
expect_jq '.ristorante.name' 'Pizzeria Pb'
expect_jq '.ristorante.city' "$PB_CITTA"
expect_jq '.ristorante.address' 'Via Roma 1'
expect_jq '.ristorante.ownerId' 'null'

t "dettaglio locale pending → 404"
req GET "/ristoranti/$PB_R2_SLUG"
expect_status 404
expect_jq '.error' 'Locale non trovato.'

t "dettaglio slug inesistente → 404"
req GET "/ristoranti/pb-non-esiste-$PB_SFX"
expect_status 404

# ─── Richiesta nuovo locale ─────────────────────────────────────────────────

t "richiesta locale: campi obbligatori"
req POST /locale-requests "{\"nome\":\"Bar Pb\",\"tipo\":\"\",\"citta\":\"\",\"email\":\"$PB_RICH\",\"telefono\":\"\"}"
expect_status 400
expect_jq '.error' 'Nome attività, città e email sono obbligatori.'

t "richiesta locale: invio"
req POST /locale-requests "{\"nome\":\"Bar Pb $PB_SFX\",\"tipo\":\"pub / birreria\",\"citta\":\"Torino\",\"email\":\"$PB_RICH\",\"telefono\":\"+39 011 000000\"}"
expect_status 200
expect_jq '.ok' 'true'
PB_N="$(sql "SELECT COUNT(*) FROM locale_requests WHERE email='$PB_RICH' AND status='pending' AND nome='Bar Pb $PB_SFX' AND citta='Torino'")"
if [ "$PB_N" = "1" ]; then _ok "richiesta salvata"; else _fail "richiesta non salvata (count=$PB_N)"; fi

t "richiesta locale: email all'admin"
if grep -F '"to":"admin@test.local"' "$MAIL_LOG" | grep -qF "Bar Pb $PB_SFX"; then
  _ok "email admin in mail.log"
else
  _fail "email admin non trovata in $MAIL_LOG"
fi

t "richiesta locale: duplicato pendente"
req POST /locale-requests "{\"nome\":\"Altro Pb\",\"citta\":\"Torino\",\"email\":\"$PB_RICH\"}"
expect_status 409
expect_jq '.error' 'Abbiamo già una richiesta con questa email. Ti risponderemo entro 48 ore.'
PB_N="$(sql "SELECT COUNT(*) FROM locale_requests WHERE email='$PB_RICH'")"
if [ "$PB_N" = "1" ]; then _ok "nessun duplicato salvato"; else _fail "duplicato salvato (count=$PB_N)"; fi

t "richiesta locale: senza X-Requested-With → 403"
req_raw POST /locale-requests
expect_status 403

t "richiesta locale: rate limit 5/ora per IP"
req POST /locale-requests '{"nome":"","citta":"","email":""}'
expect_status 400
req POST /locale-requests '{"nome":"","citta":"","email":""}'
expect_status 400
req POST /locale-requests '{"nome":"","citta":"","email":""}'
expect_status 429

sql "DELETE FROM rate_limits WHERE k LIKE 'locale-request:%'"

# ─── Pannello gestore ───────────────────────────────────────────────────────

t "gestore: anonimo → 401"
req GET /gestore/locale "" "$PB_JAR_ANON"
expect_status 401

t "gestore: cliente → 403"
req GET /gestore/locale "" "$PB_JAR_C"
expect_status 403
req POST "/gestore/locale/$PB_R1_ID" '{"nome":"Hack","citta":"X"}' "$PB_JAR_C"
expect_status 403

t "gestore: legge il proprio locale"
req GET /gestore/locale "" "$PB_JAR_G1"
expect_status 200
expect_jq '.ristorante.id' "$PB_R1_ID"
expect_jq '.ristorante.slug' "$PB_R1_SLUG"
expect_jq '.ristorante.status' 'approved'

t "gestore: modifica il proprio locale"
req POST "/gestore/locale/$PB_R1_ID" "{\"nome\":\"  Pizzeria Pb Nuova  \",\"tipo\":\"\",\"citta\":\"$PB_CITTA\",\"indirizzo\":\"Via Milano 2\",\"telefono\":\"\",\"email\":\"nuova@pb.test\"}" "$PB_JAR_G1"
expect_status 200
expect_jq '.ok' 'true'
expect_jq '.ristorante.name' 'Pizzeria Pb Nuova'
expect_jq '.ristorante.tipo' 'null'
expect_jq '.ristorante.address' 'Via Milano 2'
expect_jq '.ristorante.phone' 'null'
PB_N="$(sql "SELECT name FROM restaurants WHERE id='$PB_R1_ID'")"
if [ "$PB_N" = "Pizzeria Pb Nuova" ]; then _ok "nome aggiornato nel DB"; else _fail "nome nel DB: '$PB_N'"; fi

t "gestore: validazioni"
req POST "/gestore/locale/$PB_R1_ID" "{\"nome\":\" \",\"citta\":\"$PB_CITTA\"}" "$PB_JAR_G1"
expect_status 400
expect_jq '.error' 'Il nome del locale è obbligatorio.'
req POST "/gestore/locale/$PB_R1_ID" '{"nome":"Pizzeria Pb","citta":""}' "$PB_JAR_G1"
expect_status 400
expect_jq '.error' 'La città è obbligatoria.'
req POST "/gestore/locale/$PB_R1_ID" "{\"nome\":\"Pizzeria Pb\",\"citta\":\"$PB_CITTA\",\"email\":\"non-una-email\"}" "$PB_JAR_G1"
expect_status 400
expect_jq '.error' 'Formato email non valido.'

t "gestore: locale di un altro gestore → errore"
req POST "/gestore/locale/$PB_R3_ID" '{"nome":"Rubato","citta":"Altrove"}' "$PB_JAR_G1"
expect_status 403
expect_jq '.error' 'Non autorizzato.'
PB_N="$(sql "SELECT name FROM restaurants WHERE id='$PB_R3_ID'")"
if [ "$PB_N" = "$PB_R3_NOME" ]; then _ok "locale altrui invariato"; else _fail "locale altrui modificato: '$PB_N'"; fi

t "gestore: locale inesistente → 404"
req POST "/gestore/locale/pb-non-esiste" '{"nome":"X","citta":"Y"}' "$PB_JAR_G1"
expect_status 404
expect_jq '.error' 'Locale non trovato.'

t "gestore senza locale → null"
sql "UPDATE restaurants SET ownerId=NULL WHERE id='$PB_R3_ID'"
PB_JAR_G2="$(new_jar)"
login "$PB_GEST2" "$PB_PASS" "$PB_JAR_G2"
req GET /gestore/locale "" "$PB_JAR_G2"
expect_status 200
expect_jq '.ristorante' 'null'

# ─── Sitemap ────────────────────────────────────────────────────────────────

t "sitemap.xml"
req GET /sitemap.xml
expect_status 200
expect_contains "<loc>"
expect_contains "/ristoranti/$PB_R1_SLUG/</loc>"
expect_contains "/trova-ristoranti/</loc>"
case "$BODY" in
  *"$PB_R2_SLUG"*) _fail "la sitemap contiene un locale pending" ;;
  *) _ok "nessun locale pending nella sitemap" ;;
esac
PB_CT="$(curl -s -o /dev/null -w '%{content_type}' "$BASE/api/sitemap.xml")"
case "$PB_CT" in
  application/xml*) _ok "content-type $PB_CT" ;;
  *) _fail "content-type atteso application/xml, ricevuto '$PB_CT'" ;;
esac

rm -f "$PB_JAR_G1" "$PB_JAR_G2" "$PB_JAR_C" "$PB_JAR_ANON"
