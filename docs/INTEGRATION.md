# Schnittstellen

Die Schnittstellen der Familie Ordo/Proba/Opus zu Mensura, LieferLotse und Vectura sowie die belegten
Namen und Migrationsbereiche stehen zentral in `../sw6-ordo/docs/INTEGRATION.md`.
Die eigenen Events und Services dieses Plugins stehen in `docs/KONZEPT.md`, Abschnitt „Schnittstellen“.

## Proba → Opus: Übergabe der Druckdaten (Proba Stufe 5)

Vom Benutzer freigegeben am 2026-11-30 (in Proba entschieden als Q28–Q32). Gegenstück: `sw6-proba`
`docs/contract/uebergabe.md` (Branch `contract/uebergabe`, Abschnitte 2, 5 und 8–9) und `docs/INTEGRATION.md` Abschnitt 4. Alles lose gekoppelt: Opus hört auf Ereignisse und
ruft Dienste nur, wenn das andere Plugin aktiv ist; ohne Proba bzw. Ordo bleibt Opus lauffähig.

| Thema | Regel |
|---|---|
| Ziel „intern“ | Entscheidet Ordo bzw. der LieferLotse (Lieferant „INTERN“, Feld `ld_supplier.internal`). Opus ist kein Lieferant und wählt nichts aus |
| Auslöser | `proba.artwork.released` mit `artwork.target = opus`. Opus ruft daraufhin `JobService::createForLineItem($lineItemId, $context, 'Proba')` auf (Signatur: KONZEPT 5). Das ist je Position **idempotent**: Hat Ordo den Job schon angelegt, übernimmt Opus nur die Version. Einen Abholdienst gibt es nicht; zum Neulesen dient `ArtworkFileProvider::releasedFiles($lineItemId)` |
| Station „Datenprüfung“ (Q32) | Geprüft wird nur in Proba. Bei `released` mit `target = opus` setzt Opus den Schritt „Datenprüfung“ automatisch auf `done` (Herkunft `integration`, Akteur Proba, protokolliert). Er bleibt in der Route sichtbar. Nichts doppelt |
| Dateien | Opus speichert je Datei nur Verweise: `archiveFileId` (nullable), `sha256`, Name, Pfad, `pageCount`, `distribution`, `answers`, Vorschaubild. Lesen mit Ordo über `ArchiveProvider::stream($archiveFileId)`, sonst über `ArtworkFileProvider` bzw. Probas privaten Pfad. `stream()` = null (gelöscht) → Anzeige „Datei gelöscht“, kein Fehler |
| Von Proba geliefert | im Ereignis und in `releasedFiles()`: `artworkId`, `versionId`, `versionNumber`, je Datei `archiveFileId` (nullable, weil das Archivieren nachgeholt werden kann), der Pfad als Rückfall und ein Vorschaubild (`preview`, vorerst immer null). Ab Probas Vertrag 1.5 (Abschnitt 4.1) trägt jede Datei `kind`: `artwork` bzw. ohne `kind` = Druckdaten; `job_sheet` = Auftragsblatt (PDF `{Bestellnummer}_{Position}_auftragsblatt.pdf`) als eigener Eintrag, den Opus nur als Anhang an Job bzw. Laufzettel nimmt. Unbekannte `kind` ignoriert Opus |
| Laufzettel (Q30) | Für interne Aufträge druckt Opus seinen eigenen **Laufzettel** (PDF mit QR der Job-ID, Station, Maschine, Route, Termin, Express). Probas **Auftragsblatt** (Shopware-Dokument) hängt Opus nur als Anhang an. Station, Maschine und Route bestimmt Opus per Routing; Termin und Express nimmt Opus aus Bestellung und Position. Einen Plan-Dienst für Proba gibt es nicht. Opus erzeugt keine Proba-Dokumente |
| Rückmeldung | `opus.job.started`, sobald der erste Schritt **nach** der Datenprüfung gestartet ist; ab dann kein direkter Datentausch mehr. Lesend `JobStatusProvider` (Signatur und Regeln: KONZEPT 5): `forLineItem($lineItemId, $context): ?{lineItemId, jobId, jobNumber, status, started, currentStation, startedAt}`, `forOrder($orderId, $context)` und `forLineItems($ids, $context)` |
| Ersetzen vor dem Start (Q31) | Bis `opus.job.started` ersetzt Proba die Datei: `proba.artwork.superseded`, danach eine neue Übergabe (`released`). Opus übernimmt die neue Version am bestehenden Job (idempotent, protokolliert); die alten Dateiverweise bleiben im Protokoll |
| Datentausch (Q3, Proba `uebergabe.md` 5.1) | Ab `opus.job.started` nur noch so: `proba.artwork.exchange_requested` {versionId, versionNumber, currentVersionId, source, note, target, supplierId, supplierName} → laufender bzw. nächster Schritt `blocked`, Grund „Klärung Datentausch“ (protokolliert). `proba.artwork.exchange_decided` {decision, versionId, versionNumber, previousVersionId, target, supplierId}: `declined` → freigeben; `accepted` → Job **bleibt angehalten** (Grund wird „Neue Daten in Prüfung“), denn Proba prüft die neue Version erst und übergibt sie per Klick. Erst das nächste `proba.artwork.released` mit dieser Version übernimmt Opus am Job und gibt frei (protokolliert). Ereignisse zu anderen Zielen (`target` ≠ opus) ignoriert Opus |

Umsetzung: Bereich Produktion (docs/ENTWICKLUNG.md), nach dem Datenmodell. Ändert sich etwas, zuerst hier und in
Probas Vertrag abstimmen, dann umsetzen.
