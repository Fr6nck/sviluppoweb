#!/bin/sh
# Prepara l'aggiornatore in due file (per gli hosting dove l'estrazione dal Gestore file non va a segno):
#   dist/aggiornatore/aggiorna-welcomemyhouse.php   con la chiave (casuale, nuova ogni volta) e l'impronta dello zip
#   dist/aggiornatore/aggiorna-welcomemyhouse.zip   il pacchetto senza cartella esterna e senza app/storage
# Uso:  sh strumenti/prepara-aggiornatore.sh "9Y · 2 dicembre 2026"
# Prima va costruito il pacchetto (sh costruisci-pacchetto.sh welcomebook). La chiave NON va nel repository: sta solo
# nel file generato in dist/ (ignorata da git) e nell'indirizzo da dare a chi aggiorna.
set -e
QUI=$(cd "$(dirname "$0")/.." && pwd)
VERSIONE=${1:-$(date +%Y-%m-%d)}
ZIP="$QUI/dist/welcome-myhouse-welcomebook.zip"
[ -f "$ZIP" ] || { echo "manca $ZIP: prima sh costruisci-pacchetto.sh welcomebook" >&2; exit 1; }
OUT="$QUI/dist/aggiornatore"
TMP=$(mktemp -d)
rm -rf "$OUT"; mkdir -p "$OUT"
unzip -q "$ZIP" -d "$TMP"
( cd "$TMP/welcomebook" && zip -q -r "$OUT/aggiorna-welcomemyhouse.zip" . -x 'app/storage/*' 'app/config.local.php' )
rm -rf "$TMP"
IMPRONTA=$(sha256sum "$OUT/aggiorna-welcomemyhouse.zip" | cut -d' ' -f1)
CHIAVE=$(head -c 24 /dev/urandom | od -An -tx1 | tr -d ' \n')
PESO=$(du -h "$OUT/aggiorna-welcomemyhouse.zip" | cut -f1)
sed -e "s/__CHIAVE__/$CHIAVE/" -e "s/__IMPRONTA__/$IMPRONTA/" -e "s/__PESO__/circa $PESO/" -e "s|__VERSIONE__|$VERSIONE|" \
    "$QUI/strumenti/aggiorna-welcomemyhouse.php" > "$OUT/aggiorna-welcomemyhouse.php"
php -l "$OUT/aggiorna-welcomemyhouse.php" > /dev/null
echo "pronti in $OUT:"
ls -la "$OUT"
echo "indirizzo:  /aggiorna-welcomemyhouse.php?chiave=$CHIAVE"
