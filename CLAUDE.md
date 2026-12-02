# Projekt: sw6-opus (Shopware 6 Plugin „Opus“ der Lohndruckerei)

Arbeitsname „Opus“ – interne Produktion: Arbeitsstationen, regelbasiertes Routing anhand der Konfiguration, Jobs, Laufzettel, Stationsansichten.
Konzept und offene Entscheidungen: docs/KONZEPT.md · Schnittstellen: docs/INTEGRATION.md ·
Arbeitsbereiche, Sitzungen, Branches und Prüfung: docs/ENTWICKLUNG.md (bei Änderungen mitpflegen) ·
Vertrag Kern ↔ Arbeitsplatz: docs/contract/.
Gesamtablauf der Familie Ordo/Proba/Opus: ../sw6-ordo/docs/KONZEPT.md

## Umgebung
- Shopware 6.7 läuft im gemeinsamen Docker-Container "shopware" auf der VM **LD-DEV** (10.167.80.175, siehe ../CLAUDE.md),
  nicht mehr in WSL. Entwickelt wird in WSL, getestet nur auf LD-DEV (Abschnitt „Testumgebung LD-DEV“ in docs/ENTWICKLUNG.md).
- Im Container eingebunden ist der Ordner `~/projekte/sw6-entwicklung-lohndruckerei/sw6-opus` **auf LD-DEV**
  (Benutzer `claude_ai`) unter /var/www/html/custom/plugins/LdOpus
- Befehle auf LD-DEV aus der Windows-PowerShell: `ssh claude_ai@10.167.80.175 '<Befehl>'`
- Shopware-Befehle, die Cache oder Build anfassen, nur über die Sperre `docker/sw` auf LD-DEV (Pflicht, ../CLAUDE.md), z. B.:
  ssh claude_ai@10.167.80.175 '~/projekte/sw6-entwicklung-lohndruckerei/docker/sw "bin/console plugin:refresh && bin/console cache:clear"'
- Administration bauen (nur Plugins, siehe ../CLAUDE.md):
  ssh claude_ai@10.167.80.175 '~/projekte/sw6-entwicklung-lohndruckerei/docker/sw "SHOPWARE_ADMIN_BUILD_ONLY_EXTENSIONS=1 bin/build-administration.sh && bin/console assets:install && bin/console cache:clear"'
- Tests im Hauptordner nur nach Anfrage bei der Hauptsitzung (Regeln in docs/ENTWICKLUNG.md)
- Shop: http://ld-dev.lan, Administration: http://ld-dev.lan/admin

## Plugin
- Technischer Name: LdOpus
- Namespace: Lohndruckerei\Opus
- Tabellen-/Entity-Präfix: `ld_opus_`, ACL-Schlüssel `ld_opus`, Flow-Ereignisse `opus.*`
- Admin: Modul `ld-opus` (Routen `ld.opus.*`), Komponenten-/CSS-Präfix `lu-`
- Migrationen: Zeitstempel ab 1796000000 (Bereiche der Familie in ../sw6-ordo/docs/INTEGRATION.md)

## Konventionen
- PHP 8.2+, strict_types, Shopware-Coding-Standards; services.xml mit autowire/autoconfigure
- Texte und Snippets auf Deutsch (de-DE) und Englisch (en-GB)
- Keine Fremdplugins als Abhängigkeit; Composer-Bibliotheken sind erlaubt
- Shopware erweitern, nicht ersetzen: Bestell-/Zahlungs-/Lieferstatus, Dokumente, Mail-Templates, Flow Builder,
  Rule Builder und Rollen bleiben Shopware-Standard
- Nichts doppelt bauen, was Mensura, LieferLotse oder Vectura können (Tabelle in docs/INTEGRATION.md);
  nur lose koppeln (IDs ohne Fremdschlüssel, Events), allein lauffähig
- EK/Marge nur mit eigenem Recht, serverseitig geschützt (setzt `ld_mensura.purchase` voraus), nie in die Store-API
- Admin-Design kommt aus ~/projekte/sw6-entwicklung-lohndruckerei/ld-admin-design – dort ändern, nicht lokal:
  `src/Resources/app/administration/src/ld-admin-design/` ist generiert (`./sync.sh opus`, Präfix `lu-`,
  Store `luDesign`, Mixin `lu-design`); Regeln in dessen DESIGN.md
- Jedes Feld mit Hilfetext und Praxisbeispiel, Erklärkarte je Seite/Arbeitsplatz, Warnungen beim Speichern
- Jede Status- und Datenänderung an Aufträgen protokollieren (wer/Automatik, wann, Grund)
- Kleine, nachvollziehbare Schritte; nach jedem Schritt im Shop testen; Prüfung: `bash .github/scripts/check-all.sh`

## Git
- Repository: git@github.com:Lohndruckerei/sw6-opus.git (Branch `main`, vom Benutzer anzulegen)
- Zugriff über Deploy-Key `~/.ssh/opus_deploy` (in `core.sshCommand` hinterlegt, ohne Passphrase)
- Nach jedem abgeschlossenen und im Shop getesteten Schritt committen und den aktuellen Branch pushen;
  halbfertige Zwischenstände nicht pushen. Kurz melden, was gepusht wurde (Commit-Hash).
- Nie force-pushen und keine Historie umschreiben, außer der Benutzer verlangt es ausdrücklich.
