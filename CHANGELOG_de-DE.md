# Changelog LdOpus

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
