# Shop-Test eines Commits im Opus-Hauptordner auf LD-DEV (nur im Testfenster der Hauptsitzung). Erwartet REF (Commit) und TESTS (Namen der Testdateien in /tmp/kern-tests/).
# Optional TESTDB: Name einer Testdatenbank im Container (Kopie aus einem Dump), dann eigener Cache; ohne TESTDB die Shop-Datenbank.
set -e
ROOT=~/projekte/sw6-entwicklung-lohndruckerei
SW=$ROOT/docker/sw
cd $ROOT/sw6-opus
echo "Vorher: $(git status -sb | head -1), HEAD $(git rev-parse --short HEAD)"; git reflog -3 --date=iso | cat
[ "$(git branch --show-current)" = main ] && [ -z "$(git status --porcelain)" ] || { echo "Hauptordner nicht frei"; exit 1; }
back() {
  cd $ROOT/sw6-opus
  # Regel „Ein Build baut alle Plugins“: fremde Build-Dateien genau dieser Pfade zurücksetzen
  BUILD=$(git status --porcelain -- src/Resources/public src/Resources/app/storefront/dist | cut -c4-)
  if [ -n "$BUILD" ]; then
    echo "Fremde Build-Dateien, werden zurückgesetzt:"; echo "$BUILD"
    git status --porcelain -- src/Resources/public src/Resources/app/storefront/dist | grep -v '^??' | cut -c4- | xargs -r git checkout --
    git status --porcelain -- src/Resources/public src/Resources/app/storefront/dist | grep '^??' | cut -c4- | xargs -r git clean -fdq --
  fi
  OTHER=$(git status --porcelain | cut -c4-)
  [ -n "$OTHER" ] && { echo "Weitere offene Dateien, nicht angefasst, Wechsel auf main abgebrochen:"; echo "$OTHER"; return; }
  git checkout -q main && $SW bin/console cache:clear -q
  docker exec -u root shopware bash -c 'rm -rf /tmp/opus-*.php /tmp/opus-out /tmp/opus-testcache' || true
  rm -rf /tmp/kern-tests
  echo "--- zurück: $(git branch --show-current), $(git status --porcelain | wc -l) offene Dateien, $(git log --oneline -1), $(date +%T)"
}
trap back EXIT
LOGF=$(docker exec shopware bash -c 'ls -t /var/www/html/var/log/*.log 2>/dev/null | head -1')
LOGN=$(docker exec shopware bash -c "wc -l < $LOGF 2>/dev/null || echo 0")
git fetch -q origin && git checkout -q --detach "$REF" && $SW bin/console cache:clear -q
echo "Ausgecheckt: $(git log --oneline -1), $(date +%T)"
# alter Test-Cache (z. B. nach Migrationen auf main) kennt noch entfernte Klassen
[ -z "$TESTDB" ] || docker exec -u root shopware rm -rf /tmp/opus-testcache
set +e
RC=0
for t in $TESTS; do
  docker cp /tmp/kern-tests/$t.php shopware:/tmp/opus-$t.php
  echo "=== $t"
  if [ -n "$TESTDB" ]; then
    # eigene Datenbank und eigener Cache: Shop-Daten bleiben unberührt (z. B. TESTDB=opus_test nach einer Bereinigung)
    timeout 600 docker exec -e TESTDB="$TESTDB" shopware bash -c 'cd /var/www/html && export DATABASE_URL="$(grep "^DATABASE_URL=" .env | tail -1 | cut -d= -f2- | tr -d "\"" | sed "s#/shopware#/$TESTDB#")" APP_CACHE_DIR=/tmp/opus-testcache; case "$DATABASE_URL" in */"$TESTDB"*) ;; *) echo "Testdatenbank nicht gesetzt"; exit 9;; esac; php "/tmp/opus-$0.php"' "$t"
  else
    timeout 300 docker exec shopware php /tmp/opus-$t.php
  fi
  RC=$(( RC + $? ))
done
for f in $(docker exec shopware bash -c 'ls /tmp/opus-out 2>/dev/null'); do echo "@@OUT $f"; docker exec shopware cat /tmp/opus-out/$f; echo; echo "@@END"; done
echo "--- Log $LOGF seit Teststart (Fehler/Deprecations):"
docker exec shopware bash -c "tail -n +$((LOGN + 1)) $LOGF 2>/dev/null | grep -i -E 'ERROR|CRITICAL|deprecat' | cut -c1-300 | head -15; echo \"(neue Zeilen gesamt: \$(tail -n +$((LOGN + 1)) $LOGF 2>/dev/null | wc -l))\""
echo "exit tests: $RC"
exit $RC

