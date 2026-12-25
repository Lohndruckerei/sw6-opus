#!/usr/bin/env bash
# Shop-Test direkt aus einem Worktree gegen eine eigene Testdatenbank, ohne den Hauptordner zu wechseln.
# Legt die Testdatenbank als Kopie der Shop-Datenbank an (nur lesend auf den Shop), führt den Test mit den Klassen des
# Worktrees und eigenem Cache aus und löscht Datenbank und Cache danach wieder. Die Klassen tauscht wt-prepend.php.
# EMPTY=1 löscht vorher alle Aufträge der Kopie und vervielfacht die Positionen (für Tests, die Bestellpositionen ohne Auftrag suchen).
# Aufruf im Worktree: bash .github/scripts/wttest.sh ProductionRouteShopTest [weitere …]
set -euo pipefail
WT=$(git rev-parse --show-toplevel)
case "$WT" in */sw6-opus) REL= ;; */sw6-opus/*) REL=/${WT##*/sw6-opus/} ;; *) echo "nicht in sw6-opus"; exit 1 ;; esac
DIR=/var/www/html/custom/plugins/LdOpus$REL
docker exec -e DIR="$DIR" -e TESTS="$*" -e EMPTY="${EMPTY:-}" shopware bash -c '
  set -e; cd /var/www/html
  BASE="$(grep "^DATABASE_URL=" .env | tail -1 | cut -d= -f2- | tr -d "\"")"
  eval "$(php -r "\$u = parse_url(\$argv[1]); foreach ([\"host\" => \"H\", \"user\" => \"U\", \"pass\" => \"MYSQL_PWD\"] as \$k => \$n) { echo \"export \$n=\" . escapeshellarg(\$u[\$k] ?? \"\") . \"\n\"; }" "$BASE")"
  DB=opus_wt_test; export APP_CACHE_DIR=/tmp/opus-wtcache
  clean() { mysql -h"$H" -u"$U" -e "DROP DATABASE IF EXISTS $DB"; rm -rf "$APP_CACHE_DIR"; }
  trap clean EXIT
  RC=0
  for T in $TESTS; do
    clean; mysql -h"$H" -u"$U" -e "CREATE DATABASE $DB"
    mysqldump -h"$H" -u"$U" --single-transaction --no-tablespaces --routines --triggers shopware | mysql -h"$H" -u"$U" $DB
    echo "=== $T"
    export DATABASE_URL="${BASE%/shopware*}/$DB" OPUS_PLUGIN_DIR="$DIR"
    php -r "require \"$DIR/.github/scripts/wt-prepend.php\"; opus_wt_migrate(); getenv(\"EMPTY\") && opus_wt_empty();"
    php -d auto_prepend_file="$DIR/.github/scripts/wt-prepend.php" "$DIR/tests/Backend/Produktion/$T.php" || RC=1
  done
  exit $RC'
