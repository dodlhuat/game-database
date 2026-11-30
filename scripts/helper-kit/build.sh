#!/usr/bin/env bash
# Builds a Windows kit for a helper: an own SSH key that may only run the
# actions of scripts/server/aua, double-click files and a short guide.
# Started by `make helper-kit NAME=<name>`; arguments come from the Makefile.
set -euo pipefail

NAME=${1:-}
SERVER=${2:?}
AUA=${3:?}
CONTACT=${4:-}

if ! printf '%s' "$NAME" | grep -Eq '^[a-z0-9-]+$'; then
  echo "Aufruf: make helper-kit NAME=vorname   (Kleinbuchstaben, Ziffern, -)"
  exit 1
fi
CONTACT=${CONTACT:-dem Admin}

ROOT=$(cd "$(dirname "$0")/../.." && pwd)
OUT_DIR="$ROOT/helper-kits"
ZIP="$OUT_DIR/$NAME.zip"
FOLDER="AUA-Werkzeug"

if [ -e "$ZIP" ]; then
  echo "$ZIP gibt es schon. Zum Neu-Erstellen erst löschen (der alte Schlüssel wird dabei ersetzt)."
  exit 1
fi

# Connection details, exactly as the admin's own ssh resolves the alias
host=$(ssh -G "$SERVER" | awk '$1 == "hostname" { print $2 }')
user=$(ssh -G "$SERVER" | awk '$1 == "user" { print $2 }')
port=$(ssh -G "$SERVER" | awk '$1 == "port" { print $2 }')
known_host=$host
[ "$port" = 22 ] || known_host="[$host]:$port"

# The server's fingerprint as the admin already trusts it, so the helper never
# has to answer ssh's "are you sure" question
fingerprint=$(ssh-keygen -F "$known_host" 2>/dev/null | grep -v '^#' || true)
if [ -z "$fingerprint" ]; then
  echo "Der Server $known_host steht nicht in deiner ~/.ssh/known_hosts. Einmal 'ssh $SERVER' ausführen und erneut versuchen."
  exit 1
fi

# The server must already have the script (comes with a deploy)
if ! ssh "$SERVER" "test -x '$AUA'"; then
  echo "$AUA fehlt am Server. Zuerst deployen (make deploy-pull reicht)."
  exit 1
fi

WORK=$(mktemp -d)
trap 'rm -rf "$WORK"' EXIT
KIT="$WORK/$FOLDER"
mkdir -p "$KIT"

ssh-keygen -q -t ed25519 -N "" -C "aua-helper:$NAME" -f "$KIT/schluessel"

# Windows files need CRLF line endings
crlf() { sed 's/$/\r/' "$1" >"$2"; }

for f in "$ROOT"/scripts/helper-kit/template/*.bat; do
  crlf "$f" "$KIT/$(basename "$f")"
done
sed -i '' -e "s/__HOST__/$host/" -e "s/__USER__/$user/" -e "s/__PORT__/$port/" -e "s/__CONTACT__/$CONTACT/" "$KIT/_aua.bat"
sed -e "s/__CONTACT__/$CONTACT/" "$ROOT/scripts/helper-kit/ANLEITUNG.txt" | sed 's/$/\r/' >"$KIT/ANLEITUNG.txt"
printf '%s\r\n' "$fingerprint" >"$KIT/server-fingerabdruck"

# Locks the key to the script: no login, no shell, no forwarding. Replaces an
# older key of the same helper.
line="restrict,command=\"$AUA --as $NAME\" $(cat "$KIT/schluessel.pub")"
printf '%s\n' "$line" | ssh "$SERVER" 'f=~/.ssh/authorized_keys; { grep -v " aua-helper:'"$NAME"'$" "$f" || true; cat; } > "$f.new" && cat "$f.new" > "$f" && rm "$f.new"'
rm "$KIT/schluessel.pub"

# Proves the lock works before handing anything out: the key runs the status
# action and nothing else
if ! ssh -i "$KIT/schluessel" -o IdentitiesOnly=yes -o BatchMode=yes -p "$port" "$user@$host" status >/dev/null; then
  echo "✗ Testlauf mit dem neuen Schlüssel fehlgeschlagen. Zugang wieder entfernen: make helper-revoke NAME=$NAME"
  exit 1
fi
if ssh -i "$KIT/schluessel" -o IdentitiesOnly=yes -o BatchMode=yes -p "$port" "$user@$host" "cat .env" >/dev/null 2>&1; then
  echo "✗ Der neue Schlüssel darf mehr als erlaubt. Zugang wird entfernt."
  make -C "$ROOT" --no-print-directory helper-revoke NAME="$NAME"
  exit 1
fi

mkdir -p "$OUT_DIR"
(cd "$WORK" && zip -qrX "$ZIP" "$FOLDER")

echo "✓ Kit für $NAME: $ZIP"
echo "  Der Schlüssel darf am Server nur: Wartungsmodus, Zahlungen, Cache, Neustart, Status."
echo "  Am besten persönlich oder per Messenger übergeben, nicht per normaler E-Mail."
echo "  Zugang entziehen: make helper-revoke NAME=$NAME"
