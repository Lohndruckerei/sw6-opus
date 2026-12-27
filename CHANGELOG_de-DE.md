# Changelog LdOpus

## Noch nicht veröffentlicht

Vertrag Kern ↔ Arbeitsplatz: Admin-API 0.33.

- Aktuelle Konfiguration an Karte, Akte, Laufzettel, Prüfliste und Sammelform; kein stiller Start mit altem Stand.
- Laufzettel an jeder Station ansehen und drucken, mit Kasten „GEÄNDERT“ und Block „Bestellt“; Hinweis, wenn der gedruckte veraltet ist.
- Werkzeugkasten „Position bewegen“ an Karte, Akte und für alle markierten Karten, auch für Ersatz-Aufträge (ND, REKLA) mit „Zurückgeben“.
- Akte am RIP: „Weg bestätigen und weiter an …“ ist der Hauptknopf oben, „Start“ steht unter „…“; die Anweisung für alle Stationen öffnet sich auf Klick.
- Feste Wörter: „Verschieben“ statt „Umleiten“, „Verlegen“ und „Andere Maschine“.

## 0.5.0 – 2026-12-25 (Produktionsweg)

Vertrag Kern ↔ Arbeitsplatz: Admin-API 0.31, Ordo-Vertrag 1.52. Migration 1796002700. Braucht Ordo ab Vertrag 1.52 für „Verschieben“.

- Produktionsweg je Arbeitsauftrag lesen, als Vorschau rechnen und speichern: Maschine, Einstellungen, Reihenfolge, Schritte weglassen oder hinzufügen.
- Stufe je Prozess und Station (ansehen, offene Schritte, ganzer Weg), Rechte `ld_opus.route` und `ld_opus.route_all`.
- Anweisungen für alle Stationen und je Schritt, auch auf dem Laufzettel.
- Mehrere Arbeitsgänge auf andere Maschinen legen; eine Station mit offener Arbeit lässt sich nicht abschalten.
- Abweichungen von der Bestellung melden (`opus.order.deviation_changed`), Änderungen am Weg als `opus.route.changed`.
- Ordo „Verschieben“: gleiche Arbeit, Warnungen, Verschieben in Opus-Stationen, Rückgängig, Station leeren.

## 0.4.0 – 2026-12-13 (Stationen Stufe 2)

Vertrag Kern ↔ Arbeitsplatz: Admin-API 0.18.0 (`docs/contract/`, 0.17 und 0.18 nur ergänzt). Migration 1796002200.

### Produktion (Kern)
- Stationen Stufe 2 (Ordo-Vertrag 1.22, 0.18): Opus meldet die Schritte seines Jobs an Ordos Auftragsweg (Verpackung und
  Versand unter „Versand“) und führt Weiterleiten, Zurück, Verschieben und Überspringen aus. Ordo hält Jobs an (`ordo_hold`)
  und gibt sie frei. Nach einer Anfrage an die Datenprüfung startet derselbe Job wieder beim RIP. Beim Wareneingang legt
  Opus einen Job an. „Problem melden“ mit „Job anhalten“ und Ziel-Arbeitsplatz. Stationstyp `opus.station`.
- Sendung wartet auf Druckpositionen, die noch keinen Job haben, mit „Trotzdem freigeben“ (0.17, R-OD-1 a).
- Artikel ohne Druck bekommen bei der Freigabe in Ordo einen Job nur für die Verpackung.
- Außerhalb von Opus versendete Positionen schließen den offenen Job. Der eigene „Versand fertig“ zählt nicht als außerhalb.
- Fehlermeldungen ohne „Converted binary string“, Versandmeldung mit Stationsname.

### Arbeitsplatz (Administration)
- Gemeinsamer Arbeitsplatz-Rahmen mit Leiste, Zählern, Hinweisen, Dunkelmodus und „Nur ansehen“ (Admin-Design bis 4.0.0).
- Ordos Seitenleiste „Auftrag“ in der Akte, Standardfilter „Heute fällig“ in den Warteschlangen.
- Ordo-Link, Sammelstart und -fertig, Laufzettel scannen.
- Einrichtung heißt „Maschinen und Arbeitsschritte“. Texte duzen.

### Startdaten
- `zuordnung.py` ordnet die Testbenutzer `test-sp` und `test-lv` zu; fehlende Benutzer werden übersprungen.

## 0.3.0 – 2026-12-08 (Runde 32)

Vertrag Kern ↔ Arbeitsplatz unverändert: Admin-API 0.16.0 (`docs/contract/`).

### Produktion (Kern)
- Probas Übergabe 1.8: Teil, interner Name und Dateimodus je Druckdatei; ein Paket ersetzt alle vorigen Dateien als eine
  Version (Migration 1796002100).
- Weiß-Regeln S1a–S1c greifen nur noch über die Druckangabe, S1d entfällt (o29-1 b).

### Arbeitsplatz (Administration)
- Sprung aus anderen Arbeitsplätzen (Ü1): `#/opus?term=<Bestellnr>-<Pos>` öffnet bei einem Treffer die Akte, sonst die
  Trefferliste oder einen Hinweis.
- In der Akte führen Links zu Ordo, Proba und Versand.
- Versandfarbe für Deutsche Post (wie DHL), unbekannte Versanddienste neutral. Admin-Design 1.8.2.

### Gemeinsam getestet (2026-12-08)
- Folgeauftrag N3 über den Mensura-Konfigurator und über „Nachbestellen“ im Partnerportal: Maschine des Vorauftrags
  wird übernommen.
- „Abholbereit“ mit Teilmengen: Vecturas Mail je Teilsendung.

## 0.2.0 – 2026-12-07 (Runde 27)

Erster versionierter Stand. Vertrag Kern ↔ Arbeitsplatz: Admin-API 0.16.0 (`docs/contract/`).

### Produktion (Kern)
- Datenmodell für Stationen, Prozesse, Einstellungsarten, Jobs, Schritte und Protokoll (Migrationen ab 1796000000).
- Regelbasiertes Routing anhand der Mensura-Konfiguration. Regelbedingungen auf Optionen, Bestellwerte (N11) und
  Druckangaben (`printSpec`, Vertrag 0.15). Weiß-Regeln S1a–S1c greifen über die Option oder die Druckangabe (o27-1 c).
- Status je Position mit Ereignissen `opus.*` für den Flow Builder, Anbindung an Ordos Statuskatalog.
- Umleiten und Verschieben von Jobs mit gesammelten Feldfehlern (Vertrag 0.8/0.8.1).
- Einstellungen wie eine frühere Bestellung (N3), Nachbestellung, Bezug „wie 10042 - 1“.
- Nummernschema, Nachdruck- und Reklamations-Ersatzjobs (Vertrag 0.14/0.14.1).
- Prüfliste je Prozess (N9), Sammelversand an „Versand“ (N6a), Verpackung und Versand an einer Station mit Teilmengen
  (N6c), Anpassung offener Sendungen bei Wechsel von Abholung, Versandart oder Lieferadresse; Meldung an Vectura.
- Kennzahlen (Recht `ld_opus.metrics`) und Zuordnung Mitarbeiter ↔ Station.
- Warteschlange mit Begrenzung deutlich schneller (Indizes, weniger Abfragen).
- Protokoll der Akte in Seiten (`logTotal`, `logCursor`, `GET job/{jobId}/log`, Vertrag 0.16).

### Arbeitsplatz (Administration)
- Vollbild-Arbeitsplatz mit Stationsübersicht (Kacheln je Prozess), Stationsansicht, Akte und Laufzettel.
- Einrichtung: Stationen, Prozesse, Einstellungsarten, Job-Arten, Regel-Editor, Simulator, Mitarbeiter.
- Kennzahlen-Seite, Umleiten-Dialog, Versand-Dialog mit Prüfliste und Mengen je Position.
- Druckangaben in Zeile, Chip, Regel-Editor und Simulator; Beispieldaten nur im Demo-Modus.
- Alle Dialoge mit den Design-Tokens (Admin-Design 1.7.0), Tooltip der Job-Art mit richtiger Form, „Mehr laden“ im
  Protokoll der Akte.
