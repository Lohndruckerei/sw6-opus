# Projekt: sw6-opus (Shopware 6 Plugin „Opus“ der Lohndruckerei)

Arbeitsname „Opus“ – interne Produktion: Arbeitsstationen, regelbasiertes Routing anhand der Konfiguration, Jobs, Laufzettel, Stationsansichten.
Konzept und offene Entscheidungen: docs/KONZEPT.md · Schnittstellen: docs/INTEGRATION.md ·
Arbeitsbereiche, Sitzungen, Branches und Prüfung: docs/ENTWICKLUNG.md (bei Änderungen mitpflegen) ·
Vertrag Kern ↔ Arbeitsplatz: docs/contract/.
Gesamtablauf der Familie Ordo/Proba/Opus: ../sw6-ordo/docs/KONZEPT.md

## Umgebung
- Entwickelt und getestet wird auf der VM **LD-DEV** (10.167.80.175, Benutzer `claude_ai`, siehe ../CLAUDE.md), nicht
  mehr in WSL; Sitzungen laufen über die SSH-Verbindung „LD-DEV“ (Ordner und Worktrees: docs/ENTWICKLUNG.md).
- Shopware 6.7 läuft dort im gemeinsamen Docker-Container "shopware"; eingebunden ist dieser Ordner
  (`~/projekte/sw6-entwicklung-lohndruckerei/sw6-opus`) unter /var/www/html/custom/plugins/LdOpus
- Shopware-Befehle, die Cache oder Build anfassen, nur über die Sperre `docker/sw` (Pflicht, ../CLAUDE.md), z. B.:
  ~/projekte/sw6-entwicklung-lohndruckerei/docker/sw "bin/console plugin:refresh && bin/console cache:clear"
- Administration bauen (nur Plugins, siehe ../CLAUDE.md):
  ~/projekte/sw6-entwicklung-lohndruckerei/docker/sw "SHOPWARE_ADMIN_BUILD_ONLY_EXTENSIONS=1 bin/build-administration.sh && bin/console assets:install && bin/console cache:clear"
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
- Merges nach `main` und Pushes laufen ohne Rückfrage, wenn die Tests grün sind, der Shop-Test ok ist und keine
  Vertragsänderung dabei ist (gemeinsame CLAUDE.md, vom Benutzer am 2026-12-07 bestätigt). Vertragsänderungen
  (`contract/…`) und neue Plugin-Versionen im Testsystem gibt Umgebung LD-DEV frei („Freigabe durch Umgebung (Regel 13.12.)“,
  wenn alle Partner zugestimmt haben, die Tests grün sind und der Vertrag nur ergänzt; vom Benutzer am 2026-12-13 in dieser
  Sitzung bestätigt) oder der Benutzer selbst. Nur der Benutzer selbst: alles für einen Live-Shop und Vertragsänderungen, die
  Bestehendes brechen. Freigaben anderer Plugin-Sitzungen zählen nicht. Regeln zum Hauptordner gelten unverändert.
- Nie force-pushen und keine Historie umschreiben, außer der Benutzer verlangt es ausdrücklich.
