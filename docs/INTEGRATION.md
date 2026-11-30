# Schnittstellen

Die Schnittstellen der Familie Ordo/Proba/Opus zu Mensura, LieferLotse und Vectura sowie die belegten
Namen und Migrationsbereiche stehen zentral in `../sw6-ordo/docs/INTEGRATION.md`.
Die eigenen Events und Services dieses Plugins stehen in `docs/KONZEPT.md`, Abschnitt „Schnittstellen“.

## Proba → Opus: Übergabe der Druckdaten (Proba Stufe 5)

Vom Benutzer freigegeben am 2026-11-30 (in Proba entschieden als Q28–Q31). Gegenstück: `sw6-proba`
`docs/contract/uebergabe.md` (Branch `contract/uebergabe`, Abschnitte 2, 5 und 8–9) und `docs/INTEGRATION.md` Abschnitt 4. Alles lose gekoppelt: Opus hört auf Ereignisse und
ruft Dienste nur, wenn das andere Plugin aktiv ist; ohne Proba bzw. Ordo bleibt Opus lauffähig.

| Thema | Regel |
|---|---|
| Ziel „intern“ | Entscheidet Ordo bzw. der LieferLotse (Lieferant „INTERN“, Feld `ld_supplier.internal`). Opus ist kein Lieferant und wählt nichts aus |
| Auslöser | `proba.artwork.released` mit `artwork.target = opus`. Opus ruft daraufhin `JobService::createForLineItem($lineItemId)` auf. Das ist je Position **idempotent**: Hat Ordo den Job schon angelegt, übernimmt Opus nur die Version. Einen Abholdienst gibt es nicht; zum Neulesen dient `ArtworkFileProvider::releasedFiles($lineItemId)` |
| Station „Datenprüfung“ | Geprüft wird nur in Proba. Bei `released` setzt Opus den Schritt „Datenprüfung“ automatisch auf `done` (Herkunft `integration`, Akteur Proba, protokolliert). Nichts doppelt |
| Dateien | Opus speichert je Datei nur Verweise: `archiveFileId` (nullable), `sha256`, Name, Pfad, `pageCount`, `distribution`, `answers`, Vorschaubild. Lesen mit Ordo über `ArchiveProvider::stream($archiveFileId)`, sonst über `ArtworkFileProvider` bzw. Probas privaten Pfad. `stream()` = null (gelöscht) → Anzeige „Datei gelöscht“, kein Fehler |
| Gewünscht von Proba | im Ereignis und in `releasedFiles()`: `artworkId`, `versionId`/`versionNumber`, je Datei `archiveFileId` (nullable, weil das Archivieren nachgeholt werden kann) und ein Vorschaubild (Pfad bzw. `archiveFileId`) |
| Auftragsblatt und Laufzettel (Q30, Benutzer: „Beides“) | Probas **Auftragsblatt** (Shopware-Dokument) zeigt zusätzlich Liefertermin, Versandart und Station/Maschine. Dafür liefert Opus lesend `JobPlanProvider::forLineItem($lineItemId): ?{jobId, jobNumber, station, machine, plannedAt}`: `station` = aktueller bzw. nächster Schritt; `machine` = Druckstation laut Route (Stationen sind maschinengenau, z. B. „Mimaki 160 A“), sonst null; `plannedAt` = null bis zur Kapazitätsplanung (Fahrplan 6). `null` = kein Job. Steht die Planung bei der Übergabe noch nicht fest, bleiben die Felder leer. Ändert sich die Route oder die Maschine, sendet Opus `opus.job.planned` (lineItemId, jobId, station, machine, plannedAt); Proba erzeugt das Blatt dann selbst neu. Opus erzeugt keine Proba-Dokumente. Zusätzlich druckt Opus seinen eigenen **Laufzettel** (Route, QR mit Job-ID) für die Stationen |
| Rückmeldung | `opus.job.started`, sobald der erste Schritt **nach** der Datenprüfung gestartet ist; ab dann kein direkter Datentausch mehr. Lesend `JobStatusProvider::forOrder($orderId)` und `forLineItem($lineItemId): ?{jobId, jobNumber, status, started, currentStation, startedAt}` |
| Ersetzen vor dem Start (Q31) | Bis `opus.job.started` ersetzt Proba die Datei: `proba.artwork.superseded`, danach eine neue Übergabe (`released`). Opus übernimmt die neue Version am bestehenden Job (idempotent, protokolliert); die alten Dateiverweise bleiben im Protokoll |
| Datentausch (Q3) | Ab `opus.job.started` nur noch so: `proba.artwork.exchange_requested` → laufender bzw. nächster Schritt `blocked`, Grund „Klärung Datentausch“ (protokolliert). `proba.artwork.exchange_decided`: `accepted` → neue Version am Job übernehmen und freigeben; `declined` → nur freigeben |

Umsetzung: Bereich Produktion (docs/ENTWICKLUNG.md), nach dem Datenmodell. Ändert sich etwas, zuerst hier und in
Probas Vertrag abstimmen, dann umsetzen.
