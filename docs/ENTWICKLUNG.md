# Entwicklung Opus

Opus ist **ein Plugin und ein Repository** mit zwei Arbeitsbereichen. Opus hat kein Shop-Frontend:
Stationsansichten und Regeln liegen in der Administration. Jeder Bereich wird in einer eigenen Claude-Sitzung
und einem eigenen Worktree entwickelt. Dazu kommt die Hauptsitzung „Opus-Entwicklung“, die koordiniert.
Kommt die Android-App (eigenes Projekt), spricht sie nur über die Admin-API.

| Bereich (Sitzung) | Ordner | Inhalt |
|---|---|---|
| **Kern** („Opus Kern“, bis 2026-12-01 „Opus Produktion“) | `src/Core/`, `src/Migration/`, `src/Service/`, `src/Routing/`, `src/Event/`, `src/Subscriber/`, `src/Command/`, `src/Document/`, `src/Resources/views/documents/` (Vorlage des Laufzettels), `src/Resources/config/services/produktion.xml`, `tests/Backend/Produktion/` | **Datenmodell** (alle `ld_opus_*`-Entities: Station, Routing-Regel, Job, Arbeitsschritt, Protokoll), Statuswechsel mit Protokoll, **Routing-Engine** (Bedingungen per Tag `opus.routing_condition`, Aktionen, Simulator-Dienst), `JobService::createForLineItem()`, `JobStatusProvider::forOrder()`, Events/Flow `opus.*`, **Laufzettel** (PDF mit QR) |
| **Arbeitsplatz** („Opus Arbeitsplatz“) | `src/Resources/app/administration/` (ohne `ld-admin-design/`), `src/Resources/public/administration/`, `src/Controller/Admin/`, `src/Resources/config/routes.xml` (bindet nur `src/Controller/Admin/` ein), `src/Resources/config/services/arbeitsplatz.xml`, `src/Service/Home/` und `src/Subscriber/HomeTileSubscriber.php` (Startseiten-Kacheln für Ordo, nur lesend), `tests/Backend/Arbeitsplatz/` | **Eigene Arbeitsoberfläche** (Vollbild wie Ordo): Stationsansicht (wartet / in Arbeit / fertig, Start/Fertig, Problem melden), Job-Akte mit Schritten (hinzufügen, überspringen, umordnen), Pflege von Stationen (Fähigkeiten, Vorgaben, Vorlagen), Prozessen, Einstellungsarten und Routing-Regeln mit Simulator, Maschine eines Schritts von Hand wählen (Planer), Kennzahlen, **Admin-API** `/api/_action/ld-opus/…`, ACL `ld_opus.*` |
| **Vertrag** | `docs/contract/` | Admin-API (Kern → Arbeitsplatz, später Android-App): Routen, Schemas, Beispielfälle |
| gemeinsam (Hauptsitzung) | `docs/`, `README.md`, `CLAUDE.md`, `composer.json`, `.github/`, `src/LdOpus.php`, `src/Resources/config/services.xml`, `config.xml` (zurzeit keine) | Doku, Version, Prüfungen, Plugin-Klasse. Version und CLAUDE.md nur in der Hauptsitzung ändern |

Der Bereich Kern hieß bis 2026-12-01 „Produktion“ (umbenannt wie bei Ordo, Entscheidung des Benutzers). Dateinamen
wie `services/produktion.xml` und `tests/Backend/Produktion/` sowie der alte Branch `produktion/datenmodell` bleiben,
damit nichts bricht; der Worktree auf LD-DEV heißt `kern`. In älteren Texten (Vertrag, Commits) steht „Produktion“ für den Kern.

Regeln für die Zusammenarbeit:
- Jeder Bereich ändert nur seine eigenen Ordner. Braucht ein Bereich etwas aus einem anderen, wird es zuerst im
  **Vertrag** beschrieben (Branch `contract/<thema>`). Erst danach wird es umgesetzt.
- **Das Datenmodell gehört der Sitzung Kern.** Sie liefert es als Erstes nach `main` (Entities, Migration,
  Status der Schritte, `JobStatusProvider`). Bis dahin arbeitet der Arbeitsplatz gegen den Vertrag und die
  Beispielfälle in `docs/contract/fixtures/`.
- Der Kern liefert Dienste (Statuswechsel mit Protokoll, Routing, Simulator, Laufzettel, Ereignisse), der
  Arbeitsplatz stellt die Admin-API-Routen bereit, prüft die Rechte `ld_opus.*` und baut die Oberfläche.
- Migrationen: Kern ab `1796000000`, Arbeitsplatz ab `1796050000`. So kommen sich die Zeitstempel nicht in die Quere.
- Services registriert jeder Bereich in seiner eigenen Datei unter `src/Resources/config/services/`; `services.xml`
  bindet alle Dateien dort ein.
- Opus hat eine **eigene Arbeitsoberfläche wie Ordo** (Vollbild ohne Shopware-Menü). Ordo verlinkt nur dorthin.
  Opus bleibt allein lauffähig.

## Branches
- `main` ist immer lauffähig und im Shop getestet.
- `contract/<thema>`: Vertragsänderung, geht zuerst nach `main`.
- Arbeits-Branches `kern/<thema>` bzw. `arbeitsplatz/<thema>`, regelmäßig `main` holen. Der laufende Branch
  `produktion/datenmodell` des Kerns behält seinen Namen (keine Umbenennung auf GitHub); neue Kern-Branches heißen `kern/<thema>`.
- Schnittstellen zu anderen Plugins zuerst in docs/INTEGRATION.md beschreiben (und im anderen Plugin
  abstimmen), dann umsetzen. Nur erweitern, nie brechen.
- Zusammenführen nur bei grüner Prüfung (.github/workflows/ci.yml); kein Force-Push.

## Sitzungen und Worktrees
Seit 2026-12-02 wird **nur auf der VM LD-DEV** entwickelt und getestet (Entscheidung des Benutzers). Opus folgt dem
einheitlichen Schema aus `../CLAUDE.md` („Ordner, Worktrees und Sitzungen“). Die Sitzungen laufen über die
SSH-Verbindung „LD-DEV“ (Benutzer `claude_ai`) und stehen in der Seitenleiste in der Gruppe „Opus“:

| Ebene | Ordner (`~/projekte/sw6-entwicklung-lohndruckerei/sw6-opus/…`) | Branch | Sitzung |
|---|---|---|---|
| Hauptordner | `./` (vom Container geladen) | `main` | **Opus-Entwicklung** (Hauptsitzung): Doku, Version, Vertrag, Merges, Shop-Tests; vergibt den Hauptordner |
| Kern | `.claude/worktrees/kern` | `kern/<thema>` (zuletzt `kern/kennzahlen`) | **Opus Kern**, unter der Hauptsitzung eingehängt |
| Arbeitsplatz | `.claude/worktrees/arbeitsplatz` | `arbeitsplatz/<thema>` (zuletzt `arbeitsplatz/stations-editor`) | **Opus Arbeitsplatz**, unter der Hauptsitzung eingehängt |

- Opus hat kein Shop-Frontend, deshalb keinen Bereich `frontend`. Weitere Bereiche nur nach Rücksprache.
- Die Worktrees bleiben dauerhaft bestehen. Die Sitzung eines Bereichs startet die Hauptsitzung erst, wenn dort
  gearbeitet wird, und zwar mit dem Worktree als Arbeitsordner (nicht im Hauptordner).
- Bestehende Branches werden nicht umbenannt, neue heißen `<bereich>/<thema>`; Vertragsänderungen auf `contract/<thema>`.
- Getestet wird nur im Hauptordner (siehe unten, „Hauptordner belegt/frei“).

Altbestand: Der WSL-Klon auf dem Windows-Rechner wird nicht mehr verwendet. Die WSL-Kopien der alten Worktrees liegen in
`~/projekte/_archiv/opus-worktrees-wsl-kopie-2026-12-02` (dort nicht arbeiten).

### Testumgebung LD-DEV
Der Container `shopware` läuft auf der VM **LD-DEV** (10.167.80.175, siehe ../CLAUDE.md).
- **Hauptordner** für Shop-Tests ist `~/projekte/sw6-entwicklung-lohndruckerei/sw6-opus` (Branch `main`, Deploy-Key
  `~/.ssh/opus_deploy`). Ein Branch aus einem Worktree wird dort mit `git checkout --detach <commit>` getestet; vorher
  committen (pushen ist nicht nötig, der Worktree teilt die Commits mit dem Hauptordner).
- Shop im Browser (Windows-Rechner mit `hosts`-Eintrag): http://ld-dev.lan, Administration http://ld-dev.lan/admin (Sichtprüfungen in Claude in
  Chrome). Auf der VM selbst ist `ld-dev.lan` nicht auflösbar; Skripte dort bzw. im Container nutzen `http://localhost`.
- Merges nach `main`, Build-Commits (z. B. nach einem Design-Sync) und Pushes macht die Hauptsitzung direkt im
  Hauptordner auf LD-DEV, danach `docker/sw` (migrate/assets:install/cache:clear, je nach Änderung) in einem Aufruf.
- **Höchstens eine Bereichssitzung arbeitet gleichzeitig** (Ressourcen der VM, ../CLAUDE.md); die Hauptsitzung stößt
  Kern und Arbeitsplatz nacheinander an.

Testen im Shop: Den Hauptordner auf LD-DEV vergibt die Hauptsitzung, immer nur an eine Sitzung für genau ihren
aktuellen Schritt (Meldung „frei“). Dort `git fetch` und den Branch mit `git checkout --detach <commit>` auschecken,
danach zurück auf `main` mit `cache:clear` und leerem `git status` (kein `chown`/`chmod` mehr, Rechte-Regel seit 2026-12-03 in ../CLAUDE.md „Bauen im Container“). Alternativ zuerst nach `main`
zusammenführen (grüne Prüfung) und dort testen.

Regeln für den Hauptordner und die Shop-DB (es testet immer nur eine Sitzung):
1. Vor dem Test bei der Hauptsitzung anfragen und auf „frei“ warten. Das gilt auch für Tests ohne Hauptordner,
   die in die Shop-DB schreiben (z. B. Worktree-Klassen per `require_once`, Seed-Skripte), weil sie dieselben
   Datensätze und Fixture-IDs nutzen. Meldet die Hauptsitzung gerade einen anderen
   Test, warten.
2. Vor dem Auschecken auf LD-DEV prüfen: `git -C ~/projekte/sw6-entwicklung-lohndruckerei/sw6-opus status -sb` sauber,
   `HEAD` auf `main`, `git reflog -3` ohne fremden Checkout der letzten Minuten.
3. Vorher DB-Dump nach `../docker/backups/`, wenn eine Migration läuft. Migrationen bleiben in der DB; das ist
   gewollt, weil derselbe Stand später nach `main` geht.
4. Direkt nach dem Auschecken und direkt nach dem Zurückstellen auf `main` (in derselben Zeile)
   `docker/sw bin/console cache:clear` ausführen. Sonst fehlen Ordner, die nur der Branch hat (z. B. `views`), und
   der ganze Shop antwortet mit 500. Build-Dateien verwerfen (falls gebaut) und der Hauptsitzung das Ende melden.
5. **Keine dauerhaften Opus-Daten im Entwicklungs-Shop** (Entscheidung des Benutzers, 2026-12-01): Jeder Test legt
   Stationen, Regeln und Jobs selbst an (z. B. per Admin-API oder Seed) und räumt sie danach wieder ab, auch die
   zugehörigen Einträge in `ld_opus_change_log`. Das gilt auch für Tests anderer Plugins (z. B. Proba → Opus).
6. Ein Admin-Build im Container baut **alle** Plugins und schreibt auch in deren `src/Resources/public`. Fremde
   Build-Dateien nie verwerfen, sondern melden.

**Sperre im gemeinsamen Container (Pflicht, `../CLAUDE.md`):** Alle Shopware-Befehle, die Cache oder Build anfassen
(`cache:clear`, `theme:compile`, `assets:install`, `plugin:*`, `database:migrate`, `build-administration.sh`,
`build-storefront.sh`), nur über `~/projekte/sw6-entwicklung-lohndruckerei/docker/sw` ausführen, nie direkt mit
`docker exec`. Das Skript nimmt eine gemeinsame Sperre; ein zweiter Aufruf wartet. Zusammengehörige Schritte in
einen Aufruf. Lesende Befehle (`debug:*`, `plugin:list`, `check-all.sh`) und Shop-Testläufe brauchen sie nicht.
Im Folgenden steht `SW` für `~/projekte/sw6-entwicklung-lohndruckerei/docker/sw` **auf LD-DEV**.

Startauftrag für jede Sitzung, `<Bereich>` ersetzen:
> Du bist die Sitzung „Opus <Bereich>“. Lies CLAUDE.md, docs/ENTWICKLUNG.md (dein Bereich und die Regeln),
> docs/KONZEPT.md, docs/INTEGRATION.md und docs/contract/. Arbeite nur in deinen Ordnern und auf deinem Branch.
> Verschaffe dir einen Überblick und schlage mir den ersten kleinen Schritt vor, bevor du loslegst.

## Prüfen
- Im Container (Stand des Hauptordners, nur lesend, ohne Sperre):
  `docker exec -w /var/www/html/custom/plugins/LdOpus shopware bash .github/scripts/check-all.sh`
- Im Worktree: Auf der VM gibt es weder `php` noch `node`. PHP-Syntax geht ohne Testfenster per stdin im Container
  (`docker exec -i shopware php -l < <datei>`); den vollen `check-all.sh` auf dem Worktree-Stand im Hauptordner
  (Testfenster) oder in der CI.
- Shop-Test aus einem Worktree, ohne Hauptordner und ohne Push (seit 25.12.): `bash .github/scripts/wttest.sh <Testname> …`. Kopiert die
  Shop-Datenbank nach `opus_wt_test`, führt die Migrationen des Worktrees dort aus, lädt dessen Klassen mit eigenem Cache und löscht
  beides danach. Immer nur ein Aufruf gleichzeitig. Ausgaben in `/tmp/opus-out-route` prüft `check-output.py <Ordner>` gegen den Vertrag.
- Shop-Test eines Commits im Hauptordner (Testfenster nötig): `.github/scripts/ldtest.sh` mit `REF=<commit>` und
  `TESTS="<namen>"` (PHP-Testskripte aus `/tmp/kern-tests/`). Das Skript prüft, ob der Hauptordner frei ist, checkt aus,
  löscht den Cache und stellt am Ende auf `main` zurück. Dabei setzt es Build-Dateien unter `src/Resources/public`
  zurück und meldet neue Fehler im Log.
- Prüft PHP-Syntax, Vollständigkeit der Snippets (de-DE/en-GB) und den **Vertrag** (`check-contract.py`:
  Schemas gültig, jeder Beispielfall gegen sein Schema laut `docs/contract/fixtures/checks.json`, keine
  Preisfelder, alle Verweise in `admin-api.yaml` vorhanden). Tests kommen nach `tests/`.
- Im Container fehlen jsonschema/PyYAML; dort meldet `check-all.sh` „Vertrag NICHT geprüft“. Dann auf LD-DEV im
  Plugin- bzw. Worktree-Ordner `python3 .github/scripts/check-contract.py` aufrufen (Python, jsonschema und PyYAML sind
  auf der VM vorhanden). Die CI prüft den Vertrag immer.
- Neuer Beispielfall: auf dem `contract/<thema>`-Branch zugleich in `checks.json` eintragen, sonst schlägt die Prüfung fehl.

## Installieren und bauen
Auf LD-DEV, Hauptordner auf dem gewünschten Stand:
```bash
SW="$HOME/projekte/sw6-entwicklung-lohndruckerei/docker/sw"
$SW "bin/console plugin:refresh && bin/console plugin:install --activate LdOpus && bin/console cache:clear"
$SW "SHOPWARE_ADMIN_BUILD_ONLY_EXTENSIONS=1 bin/build-administration.sh && bin/console assets:install && bin/console cache:clear"
```
Kein `chmod`/`chown` auf Build-Ordner. Bei EACCES einmal `~/projekte/sw6-entwicklung-lohndruckerei/docker/rechte.sh` ausführen.
Die gebauten Dateien unter `src/Resources/public` werden mit eingecheckt (im Ordner auf LD-DEV, wo sie entstehen).

Composer-Bibliotheken (z. B. `chillerlan/php-qrcode` für den QR-Code des Laufzettels) stehen in `composer.json`
unter `require`. `LdOpus::executeComposerCommands()` liefert `true`, deshalb installiert Shopware sie bei
`plugin:install` bzw. `plugin:update` über das Projekt-Composer (wie beim LieferLotse). Nach einer neuen Bibliothek:
`$SW "bin/console plugin:update LdOpus && bin/console cache:clear"`. Nur die Hauptsitzung ändert `composer.json`.

## Admin-Design
```bash
cd ~/projekte/sw6-entwicklung-lohndruckerei/ld-admin-design && ./sync.sh opus
```
Synchronisiert und gebaut wird auf LD-DEV (macht die Sitzung Admin-Design nach Anfrage); committet wird im
Opus-Hauptordner dort.
