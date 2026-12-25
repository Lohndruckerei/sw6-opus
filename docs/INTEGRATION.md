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
| Übergabe 1.8 (Probas Vertrag 0.9, Nummernschema Stand 2) | Proba liefert je Datei zusätzlich `part` ("a", "b" … bzw. null) und `internalName` (`[FG_]<Grundnummer>[-Version][_Teil]`, bzw. `<Grundnummer>_Auftragsblatt`), am Ereignis `baseNumber` („270001 - 1“) und `fileMode` (`merged` = eine zusammengeführte Datei, `parts` = Einzeldateien `_a`, `_b` …; null vor 1.8). Bei `parts` kommen **alle Teile samt Auftragsblatt in einem** `proba.artwork.released`, nie einzeln. Opus (Branch `kern/proba-uebergabe-18`, Migration 1796002100) speichert `part`, `internalName` und `fileMode` je Datei an `ld_opus_job_file` und übernimmt das Paket als **eine** Version (alle vorigen Dateien ersetzt, Protokoll `files.version` mit `baseNumber`, `fileMode` und `parts`, nur wenn geliefert). Namen werden nie zerlegt. `part` nur bei Druckdateien und nur Kleinbuchstaben, sonst null; unbekannter `fileMode` = null. Fehlen die Felder (Proba vor 1.8), bleibt alles wie bisher. Die Grundnummer bildet Opus weiter selbst (F27, gleiche Regel); die Felder stehen nicht in der Admin-API (keine Vertragsänderung Kern ↔ Arbeitsplatz). Eine Datenprüfung in Opus gibt es standardmäßig nicht (Runde 8); ist eine Station `data_check` angelegt, wird sie wie bisher erledigt |
| Laufzettel (Q30) | Für interne Aufträge druckt Opus seinen eigenen **Laufzettel** (PDF mit QR der Job-ID, Station, Maschine, Route, Termin, Express). Probas **Auftragsblatt** (Shopware-Dokument) hängt Opus nur als Anhang an. Station, Maschine und Route bestimmt Opus per Routing; Termin und Express nimmt Opus aus Bestellung und Position. Einen Plan-Dienst für Proba gibt es nicht. Opus erzeugt keine Proba-Dokumente |
| Rückmeldung | `opus.job.started`, sobald der erste Schritt **nach** der Datenprüfung gestartet ist; ab dann kein direkter Datentausch mehr. Lesend `JobStatusProvider` (Signatur und Regeln: KONZEPT 5): `forLineItem($lineItemId, $context): ?{lineItemId, jobId, jobNumber, status, started, currentStation, startedAt}`, `forOrder($orderId, $context)` und `forLineItems($ids, $context)` |
| Ersetzen vor dem Start (Q31) | Bis `opus.job.started` ersetzt Proba die Datei: `proba.artwork.superseded`, danach eine neue Übergabe (`released`). Opus übernimmt die neue Version am bestehenden Job (idempotent, protokolliert); die alten Dateiverweise bleiben im Protokoll |
| Datentausch (Q3, Proba `uebergabe.md` 5.1) | Ab `opus.job.started` nur noch so: `proba.artwork.exchange_requested` {versionId, versionNumber, currentVersionId, source, note, target, supplierId, supplierName} → laufender bzw. nächster Schritt `blocked`, Grund „Klärung Datentausch“ (protokolliert). `proba.artwork.exchange_decided` {decision, versionId, versionNumber, previousVersionId, target, supplierId}: `declined` → freigeben; `accepted` → Job **bleibt angehalten** (Grund wird „Neue Daten in Prüfung“), denn Proba prüft die neue Version erst und übergibt sie per Klick. Erst das nächste `proba.artwork.released` mit dieser Version übernimmt Opus am Job und gibt frei (protokolliert). Ereignisse zu anderen Zielen (`target` ≠ opus) ignoriert Opus |

Umsetzung: Bereich Kern (docs/ENTWICKLUNG.md), nach dem Datenmodell. Ändert sich etwas, zuerst hier und in
Probas Vertrag abstimmen, dann umsetzen.

## Mensura → Opus: Vokabular für Regeln und Begründungen (R18-2, ab Kern 0.12.2)

Opus liest Kalkulationen, Materialien und Optionen (technischer Name → Name in der Sprache des Benutzers, ohne Preise)
nur über Mensuras öffentlichen Dienst `Lohndruckerei\Mensura\Service\Integration\VocabularyProvider::forLocale()`
(Mensura INTEGRATION.md 5.1, Antwort `{schema: 1, calculations, materials, optionGroups}`), eingebunden mit
`on-invalid="null"` in `Lohndruckerei\Opus\Routing\MensuraVocabulary`, ohne Mensura-Klassen und ohne Mensuras Tabellen.
Fehlt der Dienst, nimmt Opus die Schlüssel aus den Konfigurationen seiner Jobs (`source jobs`).

## Opus → Vectura: Verpackung und Versand (Opus-Vertrag 0.30, Benutzer 22.12.2026)

Opus verpackt je Position, Vectura bündelt und versendet. „Fertig“ an der Verpackung beendet den Job (`opus.step.finished`,
`opus.job.finished`); Ordo setzt die Position versandbereit, Vectura nimmt sie in den Ausgangskorb. Sendungen, Paketschein,
Teillieferung und Abholbereit gibt es nur in Vectura. Opus ruft Vectura nicht mehr auf und sendet `opus.step.collect_waiting`
und `opus.shipment.pickup_ready` nicht mehr. Der Entwurf „Paketschein an der Station Versand“ vom 03.12.2026 ist hinfällig.

## Ordo → Opus: Zuordnung Mitarbeiter ↔ Maschine (Opus-Vertrag 0.30)

Einzige Quelle ist Ordos Dienst `ordo.station_access` (Ordo-Vertrag 1.35, admin-api.md 5.21): Maschinen aus
`config.opusStationIds` der Stationen `opus.station`, arbeiten nur mit `edit`. Fehlt der Dienst, ist er nicht eingerichtet oder
wirft er, ist die Zuordnung leer und Opus zeigt einen Hinweis auf die Arbeitsplätze in Ordo. Planer, Admins und „nur ansehen“
sehen weiter alle Maschinen.

## Opus → Ordo: Startseiten-Kacheln (Stationen Stufe 5, Ordo-Vertrag 1.25 `admin-api.md` 5.16.4)

Nur ergänzend; Opus' eigener Vertrag (`docs/contract/`) ändert sich nicht. Umgesetzt auf `arbeitsplatz/stationen-5`.

| Thema | Regel |
|---|---|
| Zuhörer | `HomeTileSubscriber` auf `ordo.home_tiles.collect`, nur der Name, Typ-Hinweis `object`, keine Ordo-Klasse (ohne Ordo passiert nichts). Regeln `Service/Home/HomeTileRules`, Abfrage `Service/Home/HomeTileService` (Dienste in `services/arbeitsplatz.xml`) |
| Eigene Stationen | Nur Stationen mit `plugin` `opus` und Typ `opus.station`; Maschinen aus `config.opusStationIds`, nur aktive und nur die, die der Benutzer in Opus sieht (Zuordnung aus den Ordo-Arbeitsplätzen, wie die Leiste). Ohne eigene Station keine Kachel |
| Rechte | `getContext()->isAllowed('ld_opus.viewer')`, sonst nichts; jede Kachel trägt zusätzlich `privilege` `ld_opus.viewer` |
| Rollengruppe | `production`; „heute fällig“ und „angehalten“ zeigt Ordo selbst, Opus doppelt sie nicht |
| Zählung | Je Maschine wie die Zähler des Arbeitsplatzes: offen = wartet und dran + in Arbeit + angehalten, „heute erledigt“ = heute fertig gemeldet (Zeitzone der Startseite `getTimeZone()`), abgebrochene Jobs nie. **Eine** SQL-Abfrage für alle Kacheln und Stationen |
| Fehler | ins Log „Opus: Kacheln der Startseite nicht geliefert“; Ordos übrige Kacheln bleiben |

Kacheln (`format` number, wenn nicht anders angegeben; Texte als Snippet-Schlüssel `ld-opus.home.*`, Maschinennamen wie gepflegt):

| `key` | Wert | `state` | Abschnitt | Zeilen / Balken | `to` |
|---|---|---|---|---|---|
| `opus.load` „Auslastung“ | offene Schritte aller Maschinen | `warn`, wenn eine Maschine über ihrer Kapazität liegt | `metrics` | 5 vollste Maschinen; Balken je Maschine (Kürzel) | vollste Maschine `ld.opus.workspace {stationId}` |
| `opus.done_today` „Heute erledigt“ | heute fertig gemeldete Schritte | `ok`, bei 0 `muted` | `metrics` | 5 Maschinen mit den meisten; Balken je Maschine | Opus-Arbeitsplatz |
| `opus.over_capacity` „Über Kapazität“ | Anzahl Maschinen mit offen > Kapazität | `warn` | `attention`, nur wenn es eine gibt | je Maschine Schritte über der Kapazität | erste dieser Maschinen |

**Stationstyp `opus.metrics` (F10, Benutzer 22.12.2026):** Übersicht „Produktionskennzahlen“ ohne Zähler, Recht `ld_opus.metrics`, Ziel `ld.opus.metrics`. Opus meldet Typ und Vorschlag über `ordo.station_types.collect` und `registerStationType`; Ordo hängt die Station im Arbeitsplatz „Chef“ hinter „Statistik“ ein. Unter „Einrichtung“ gibt es die Kennzahlen nicht mehr.

`opus.station_load` (frühere zweite Kachel „Auslastung“ an der Ordo-Station) entfällt seit U1 (Korrekturen vor Neuaufbau, 15.12.): Sie wiederholte `opus.load`; die Station trägt ihren Zähler selbst. Test: `tests/Backend/Arbeitsplatz/HomeTilesShopTest.php`.

## Ordo ↔ Opus: „Verschieben“ (Opus-Vertrag 0.31 §11, Ordo-Vertrag 1.52, `admin-api.md` 5.34)
Umsetzung in `OrdoPathService`, `Route/OrdoMoveService` und `Route/RelocateService`. Ordo vor 1.52 kennt die neuen Methoden nicht, dann entfällt nur das Neue.

| Ordo | Opus |
|---|---|
| `ordo.position_path.collect` | `alternatives` je Schritt (Stationen mit einer Maschine desselben Prozesses), `setStationSection` (`shipping`, wenn alle Maschinen der Station Verpackung oder Versand sind), `warnTarget` mit Code `unsuitable` (Fähigkeiten) und `skips` („Wird übersprungen: …“) |
| `ordo.position_path.execute` `move`/`back` mit `station:<id>`, `relocate` | Hat die Ordo-Station mehrere Maschinen, zählt zuerst dieselbe Arbeit, dann ein kommender, dann ein früherer Schritt, darin die Maschine, die den Schritt kann. Gleiche Arbeit und wartend: derselbe Schritt, `opus.route.changed`. Sonst Umleiten, `opus.step.rerouted`. Liegt der Auftrag schon dort: nur `handled` |
| `getMoveId()` / `getUndoOfMoveId()` | Tabelle `ld_opus_ordo_move`, je Job der Weg vor der letzten Verschiebung. Rückgängig stellt ihn genau wieder her. `fail`, wenn begonnen oder geändert wurde, und wenn der Auftrag dabei eine Sammelform verlassen hat |
| `ordo.position.state_changed` nach `artwork_check` mit `moveId` | Auftrag angehalten (`ordo_hold`), Neustart über `afterArtworkRequest` |
| `ordo.station.relocate` | legt alle offenen Arbeitsgänge auf die Maschinen der Zielstation, `failed` mit `lineItemId` und `error` |
| `ordo.station_types.collect` | `section`, `acceptsMove`, `addRelocator`, `addStartEvents` |
| `ordo.move_info` | `queueItem.moveIn` auf der Karte des Schritts, an dem der Auftrag liegt |

## Sammelformen (E7, Opus-Vertrag 0.21, Stationen Stufe 6)
Opus fasst Jobs **derselben Bestellung** mit gleichem Material und Laminat zu einer Sammelform `SF[n]_<Best.-Nr.>` zusammen,
die RIP, Druck, Laminieren … gemeinsam durchläuft (README 0.21). Jeder Job bleibt ein eigener Job.
- **Mensura (lesend, Schnappschuss am Job):** Material `configuration.material.key`, Laminat = Optionsgruppe `laminat`,
  Fläche `area.total` (m², Rückfall Breite × Höhe × Menge). Kein Aufruf zur Laufzeit, keine neue Schnittstelle.
- **Ordo:** Ereignisse und Stände weiter **je Job**; alle `opus.*` eines Mitglieds tragen `gang` {gangId, number, share, areaSqm,
  jobCount, joint}, der Stand je Position `gang` {gangId, number}. Nachkalkulation (Vorschlag): gemeinsame Schritte (`joint`) einmal
  zählen und nach Flächenanteil `share` verteilen. `forward` in Ordos Weg meldet die ganze Sammelform an der Maschine fertig,
  `back`/`move`/`skip` lösen die Position heraus; Hinweis „Sammelform SF_… mit …“ am aktuellen Schritt.
- **Proba:** nichts zu bauen. Sammelformen entstehen nur aus Jobs, also nach der Freigabe (S-OP-1 a); ein Datentausch
  (`proba.artwork.exchange_requested`) oder „zurück zur Prüfung“ löst den Job aus der Sammelform.
