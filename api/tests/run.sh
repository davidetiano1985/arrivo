#!/usr/bin/env bash
# Esegue tutti i test api/tests/*.test.sh contro un server PHP già avviato.
# Uso (dalla root del repo): bash api/tests/run.sh
set -u
export BASE="${BASE:-http://127.0.0.1:8080}"
export MAIL_LOG="${MAIL_LOG:-api/mail.log}"

FAILS=0
# shellcheck source=lib.sh
source "$(dirname "$0")/lib.sh"

for f in "$(dirname "$0")"/*.test.sh; do
  echo "── $(basename "$f")"
  # shellcheck disable=SC1090
  source "$f"
done

echo
if [ "$FAILS" -gt 0 ]; then
  echo "❌ $FAILS controlli falliti"
  exit 1
fi
echo "✅ tutti i controlli passati"
