# Vertrag Produktion ↔ Arbeitsplatz (Opus)

Die Produktion (Sitzung „Opus Produktion“) und der Arbeitsplatz (Sitzung „Opus Arbeitsplatz“, später auch die
Android-App) reden **nur** über die hier beschriebene Admin-API miteinander. Solange beide Seiten diesen Vertrag
erfüllen, können sie unabhängig entwickelt werden. Vertragsänderungen gehen zuerst auf einem Branch
`contract/<thema>` nach `main`, dann wird umgesetzt. Nur erweitern, nie brechen.

Stand: 2026-11-30 · Admin-API **0.1.1** (0.1 mit der Produktion abgestimmt am 30.11.2026; 0.1.1: Fehlercode
`OPUS__STATION_NOT_FOUND` für unbekannte Stationen) für Fahrplan-Schritt 2:
Stationen mit Zählern, Stationsansicht „wartet / in Arbeit / fertig“, Start/Fertig, Job-Akte, Suche per
Auftragsnummer. Schritte von Hand ändern, Stationen und Routing-Regeln pflegen, Simulator, Problem melden,
Laufzettel und Kennzahlen kommen mit 0.2 ff.

## Admin-API (Produktion ↔ Arbeitsplatz)
Die Produktion liefert Dienste (Statuswechsel der Schritte mit Protokoll, Routing und Simulator, Laufzettel,
Ereignisse `opus.*`), der Arbeitsplatz stellt die Routen unter `/api/_action/ld-opus/…` bereit, prüft die Rechte
`ld_opus.*` und baut die Oberfläche. Preise, EK und Marge kommen in keiner Antwort vor (Schemas geschlossen).
Jede Aktion schickt `expectedStatus` mit; passt er nicht mehr, antwortet der Server 409 mit der aktuellen Akte.

| Datei | Inhalt |
|---|---|
| `admin-api.yaml` | Routen: Stationen, Liste einer Station, Job-Akte, Suche, Schritt starten, Schritt fertig melden; Rechte |
| `schema/admin-station.schema.json` | Station mit Zählern (wartet, in Arbeit, blockiert, heute fertig, kommt noch, überfällig) |
| `schema/admin-queue.schema.json` | Listenanfrage, Liste einer Station in Spalten, Listeneintrag |
| `schema/admin-job.schema.json` | Job-Akte: Position (ohne Preise), Termin/Ampel/Express, Schritte mit Herkunft (Route/Regel/Hand), erlaubte Aktionen, Protokoll; Suchergebnis |
| `schema/admin-action.schema.json` | Bodies „Start“ und „Fertig“, Fehler mit Codes `OPUS__*` |
| `fixtures/checks.json` | Welcher Beispielfall gegen welches Schema geprüft wird (`.github/scripts/check-contract.py`, läuft in der CI); jeder neue Beispielfall braucht hier einen Eintrag |
| `fixtures/` | Beispielfälle als **Sollergebnis**. Die Produktion muss sie liefern, der Arbeitsplatz nutzt sie als Testdaten, solange die Produktion fehlt |

## Beispielfälle
Alle in `fixtures/admin/`, IDs durchgängig (Präfix `019600000000700080000000`, Stationen `…5101`–`…5108`,
Jobs `…a001`–`…a004`, Schritte `…b101`–`…b107` bzw. `…b204`/`…b304`/`…b404`), Stand 30.11.2026 11:20 Uhr.

| Datei | Fall |
|---|---|
| `stations.json` | 8 Stationen der Standard-Route (Datenprüfung, Rip, Druck, Laminieren, Schneiden Plotter/Hand, Verpacken, Versand) mit Zählern |
| `queue-laminieren.json` | Laminieren: wartet 2 (Express überfällig zuerst, dann normal), in Arbeit 1 (seit 10:42, Max Muster), heute fertig 1, kommt noch 7 |
| `job-folie-laminat-freiform.json` | Beispiel aus KONZEPT 2: Folie 500 × 300 mm, glänzend laminiert, Freiformschnitt; Datenprüfung, Rip, Druck fertig; wartet auf Laminieren (Regel), danach Plotter (Regel statt Hand) |
| `search-10061.json` | Suche „10061“ → ein Treffer |
| `step-start-request.json` | Body „Start“ |
| `step-finish-request.json` | Body „Fertig“ mit Hinweis an die nächste Station |
| `job-after-finish-laminieren.json` | Akte nach „Fertig“ an Laminieren: Plotter ist dran, Hinweis übernommen, Protokoll ergänzt |
| `conflict-step-already-started.json` | 409: Kollegin hat Laminieren inzwischen gestartet, aktuelle Akte in `meta.job` |

## Dienste der Produktion (Aufruf aus den Controllern)
Namespace `Lohndruckerei\Opus\Service`, alle mit `Context`. Lesedienste liefern Arrays genau in Schema-Form, der
Controller gibt sie unverändert als JSON aus.

| Dienst | Route | Ergebnis |
|---|---|---|
| `StationReader::withCounts(Context, bool $includeInactive = false)` | `GET stations` (`?inactive=1`) | `stationsResponse` |
| `JobReader::queue(string $stationId, array $request, Context)` | `POST station/{id}/queue` | `queueResponse` |
| `JobReader::job(string $jobId, Context)` | `GET job/{id}` | `job` |
| `JobReader::search(string $term, Context)` | `GET job/search` | `searchResponse` |
| `StepService::start(string $stepId, string $expectedStatus, Context)` | `POST step/{id}/start` | `job` |
| `StepService::finish(string $stepId, string $expectedStatus, ?string $note, Context)` | `POST step/{id}/finish` | `job` |

- Der Benutzer (`startedBy`/`finishedBy`, Protokoll) kommt aus der `AdminApiSource` des Context.
- `allowedActions` berechnet die Produktion **ohne** Rechteprüfung (nur nach Status und `ready`). Der Controller
  prüft `ld_opus.*` und entfernt `start`/`finish`, wenn `ld_opus.worker` fehlt.
- Fehler: `OpusException` (extends `HttpException`) mit Code `OPUS__*` und Status 404/409/422; bei 409 steht die
  aktuelle Akte schon in `meta.job`.
- Stationen haben intern zusätzlich ein `code` (technischer Schlüssel für Regeln); es steht bewusst nicht im Vertrag.
  `shortName` ist nur Anzeige.

## Abgestimmte Punkte (0.1)
Alle von der Produktion bestätigt; dazu ergänzt: `actor.type` = `integration` (z. B. „Ordo“ bei `job.created`),
Stationsname in 0.1 einsprachig.

1. **Status der Schritte:** `waiting` für alle noch nicht begonnenen Schritte, „ist dran“ als abgeleitetes `ready`
   (alle früheren `done`/`skipped`) – statt eines eigenen Status wie `planned`.
2. **Status des Jobs:** `waiting`, `in_progress`, `blocked`, `done`, `cancelled`, abgeleitet aus den Schritten.
3. **Weiterschalten** macht der Dienst der Produktion (nicht der Controller): `done` → nächster Schritt `ready`,
   Hinweis aus „Fertig“ an den nächsten Schritt, letzter Schritt → Job `done` und `opus.job.finished`.
4. **„Fertig“ ohne „Start“** ist erlaubt (Start und Ende gleiche Zeit).
5. **Termin, Express, Priorität** werden beim Anlegen des Jobs übernommen (Termin aus dem Liefertermin der
   Position, Express aus der Option, Priorität Standard 0 / Express 10); die Ampel wird beim Lesen berechnet.
6. **Jobnummer** `{Bestellnummer}-{Position}` (steht auf dem Laufzettel, als Schnappschuss am Job gespeichert);
   der QR-Code enthält die Job-ID. Nachdrucke bekommen später ein Suffix (`10061-1-2`, Erweiterung).
7. **Konfiguration der Position** als Schnappschuss am Job (Kalkulation, Material, Format, Motive, Optionen mit
   Schlüssel und Anzeige), damit Liste und Akte ohne Mensura auskommen.
8. **Welche Stationen ein Mitarbeiter sieht** („nur seine Stationen“): in 0.1 alle aktiven; Zuordnung
   Benutzer ↔ Station kommt mit 0.2.
