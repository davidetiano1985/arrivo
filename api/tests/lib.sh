#!/usr/bin/env bash
# Helper per i test di integrazione dell'API PHP.
# Richiede: curl, jq, client mysql. Variabili: BASE, MAIL_LOG, DB_* (vedi run.sh).
#
# Uso tipico in un file NN_nome.test.sh:
#   t "login admin"
#   req POST /auth/login '{"email":"a@b.it","password":"x"}' "$JAR"
#   expect_status 200
#   expect_jq '.redirect' '/admin'

BASE="${BASE:-http://127.0.0.1:8080}"
MAIL_LOG="${MAIL_LOG:-api/mail.log}"
FAILS="${FAILS:-0}"
CURRENT=""
STATUS=""
BODY=""
_BODY_FILE="$(mktemp)"

# t "nome del test"
t() { CURRENT="$1"; }

# req METODO /percorso [json] [cookiejar]
req() {
  local method="$1" path="$2" data="${3:-}" jar="${4:-}"
  local args=(-s -o "$_BODY_FILE" -w '%{http_code}' -X "$method" -H 'Accept: application/json' -H 'X-Requested-With: arrivo')
  if [ -n "$jar" ]; then args+=(-b "$jar" -c "$jar"); fi
  if [ -n "$data" ]; then args+=(-H 'Content-Type: application/json' --data "$data"); fi
  STATUS=$(curl "${args[@]}" "$BASE/api$path")
  BODY=$(cat "$_BODY_FILE")
}

# req_raw METODO /percorso [cookiejar] — senza X-Requested-With, senza seguire redirect.
# Imposta anche LOCATION (header Location, se presente).
req_raw() {
  local method="$1" path="$2" jar="${3:-}"
  local hdr; hdr="$(mktemp)"
  local args=(-s -o "$_BODY_FILE" -D "$hdr" -w '%{http_code}' -X "$method")
  if [ -n "$jar" ]; then args+=(-b "$jar" -c "$jar"); fi
  STATUS=$(curl "${args[@]}" "$BASE/api$path")
  BODY=$(cat "$_BODY_FILE")
  LOCATION=$(grep -i '^location:' "$hdr" | head -1 | cut -d' ' -f2- | tr -d '\r')
  rm -f "$hdr"
}

_ok()   { echo "ok   [$CURRENT] $1"; }
_fail() { echo "FAIL [$CURRENT] $1"; FAILS=$((FAILS + 1)); }

expect_status() {
  if [ "$STATUS" = "$1" ]; then _ok "status $1"; else _fail "atteso status $1, ricevuto $STATUS — $BODY"; fi
}

# expect_jq '.campo' 'valore atteso'
expect_jq() {
  local got; got=$(echo "$BODY" | jq -r "$1" 2>/dev/null)
  if [ "$got" = "$2" ]; then _ok "$1 = $2"; else _fail "$1 atteso '$2', ricevuto '$got' — $BODY"; fi
}

# expect_contains 'testo'
expect_contains() {
  case "$BODY" in
    *"$1"*) _ok "contiene '$1'" ;;
    *) _fail "non contiene '$1' — $BODY" ;;
  esac
}

# expect_location '/percorso' (confronto sul suffisso dell'header Location)
expect_location() {
  case "$LOCATION" in
    *"$1") _ok "redirect $1" ;;
    *) _fail "redirect atteso '$1', ricevuto '$LOCATION'" ;;
  esac
}

# sql "SELECT ..." — esegue sul DB di test
sql() {
  mysql -h"${DB_HOST:-127.0.0.1}" -P"${DB_PORT:-3306}" -u"${DB_USER:-root}" -p"${DB_PASS:-root}" "${DB_NAME:-arrivo_test}" -N -B -e "$1" 2>/dev/null
}

# token dall'ultima email inviata a un indirizzo (cerca "token=...")
mail_token() {
  grep -F "\"to\":\"$1\"" "$MAIL_LOG" | tail -1 | grep -o 'token=[a-f0-9]*' | head -1 | cut -d= -f2
}

# new_jar → percorso di un cookie jar vuoto
new_jar() { mktemp; }

# crea_utente EMAIL PASSWORD NOME COGNOME [RUOLO]
# Registra, verifica l'email e (opzionale) imposta il ruolo via SQL.
crea_utente() {
  local email="$1" pass="$2" nome="$3" cognome="$4" ruolo="${5:-}"
  local saved_current="$CURRENT"
  CURRENT="setup $email"
  req POST /auth/register "{\"nome\":\"$nome\",\"cognome\":\"$cognome\",\"email\":\"$email\",\"password\":\"$pass\",\"conferma-password\":\"$pass\"}"
  [ "$STATUS" = "200" ] || _fail "registrazione $email fallita: $STATUS $BODY"
  local tok; tok=$(mail_token "$email")
  req_raw GET "/auth/verify?token=$tok"
  if [ -n "$ruolo" ]; then
    sql "UPDATE users SET role='$ruolo' WHERE email='$email'"
  fi
  CURRENT="$saved_current"
}

# login EMAIL PASSWORD JAR
login() {
  req POST /auth/login "{\"email\":\"$1\",\"password\":\"$2\"}" "$3"
}

# id utente da email
user_id() { sql "SELECT id FROM users WHERE email='$1'"; }
