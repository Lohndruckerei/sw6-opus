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

## Opus → Vectura: Paketschein an der Station „Versand“ (Entwurf 03.12.2026, mit Vectura abgestimmt, nicht gebaut)

Entscheidung des Benutzers vom 03.12.2026: **Vectura stellt den Dienst** (Packvorschlag, Label, Carrier-Anbindung),
**Opus löst ihn aus** – am Arbeitsplatz an der Station „Versand“. Gegenstück: `sw6-vectura` `docs/KONZEPT.md` §9
Punkt 10 (Vectura `main` 4ef7f84). Entwurf von Vectura, aus Opus-Sicht ergänzt und von Vectura am 03.12.2026
bestätigt; **verbindlich erst mit einem Opus-Vertrag** (eigener
Branch `contract/paketschein`, nach Freigabe durch den Benutzer). Bis dahin baut keine Seite etwas.

| Thema | Regel (Vorschlag Opus Kern) |
|---|---|
| Aufruf | Opus ruft Vecturas **PHP-Dienst** auf, nicht die HTTP-Route (gleicher Shop, kein zweites Login). Dienst `Lohndruckerei\Vectura\Service\LabelService` (öffentlich, Dienst-ID = Klassenname) mit `packaging(string $orderId, Context): array`, `createLabel(array $request, Context): array` und `cancelLabel(string $reference, Context): array`, in denselben Formen wie Vecturas Admin-API (`GET packaging`, `POST label`). Die Routen bleiben für Vecturas Administration |
| Lose Kopplung | Opus prüft `$container->has(<Dienst>)` (wie bei Proba). Ohne Vectura fehlt die Aktion `label` in `allowedActions`; Opus bleibt lauffähig, „Fertig“ an „Versand“ geht immer |
| Station „Versand“ | Opus erkennt sie über einen festen `code` (`shipping`, neu in `StationCode`, wie `data_check`), nicht über den Namen |
| Sendung | **Eine Sendung je Sendungsgruppe** (Vectura 9.1). `packaging(orderId)` liefert je Lieferung Gruppen `{ groupKey, orderDeliveryId, carrierKey, packages[] }`; `createLabel` bekommt den `groupKey`. Mehrere Gruppen = mehrere Aufrufe, je Gruppe ein Label |
| Wann | Je Sendungsgruppe, sobald **alle Opus-Jobs** dieser Gruppe an „Versand“ dran oder in Arbeit sind (Sammelauftrag). Positionen beim Lieferanten (LieferLotse) zählen nicht mit; welche Positionen eine Gruppe bilden, sagt Vecturas Packvorschlag |
| Vorbelegen | Opus holt `packaging(orderId)` beim Öffnen der Versand-Ansicht und zeigt Gruppen, Pakete, Gewichte, Maße und Carrier als Vorschlag; der Mitarbeiter korrigiert und löst aus. Opus speichert den Vorschlag nicht |
| Idempotenz | `reference` erzeugt Opus je Sendungsgruppe: `opus:<orderDeliveryId bzw. orderId>:<groupKey>:<n>`; `n` = 1, erst „Neues Label“ zählt hoch: Opus ruft dann zuerst `cancelLabel(<alte reference>)` auf, danach `createLabel` mit `n + 1`. Ein zweiter Klick – auch von einem anderen Versand-Schritt derselben Gruppe – liefert dasselbe Label |
| Erfolg | Antwort `{ shipmentId, trackingCodes[], labelMediaId }`: Opus speichert nur Verweise am Job (alle Jobs der Sendung) und protokolliert `shipment.label_created` (Akteur = Mitarbeiter). Das Label öffnet die Oberfläche über die Media-ID; Opus druckt nichts selbst. Der Versand-Schritt bleibt offen, „Fertig“ meldet der Mitarbeiter nach der Übergabe |
| Fehler | Vectura antwortet mit `errors[{ code, detail }]`, `code` aus `address_invalid`, `sender_missing`, `credentials_missing`, `carrier_unavailable`, `carrier_rejected`, `weight_exceeded`, `dimensions_exceeded`, `already_cancelled`. Opus hält die Versand-Schritte der Gruppe an mit neuem Grund-Code `label_error` (Text = Vecturas `detail`, Vecturas `code` im Protokoll), protokolliert; Freigeben wie bei „Problem melden“ durch den Mitarbeiter, danach erneut auslösen. `already_cancelled` bei `cancelLabel` ist kein Halt (Label war schon storniert). Neuer Code = Vertragserweiterung |
| Ereignisse | Opus hört auf `ld_vectura.label.created` und `ld_vectura.label.cancelled`: entsteht oder entfällt ein Label außerhalb von Opus (z. B. in Vectura), übernimmt bzw. markiert Opus die Verweise und protokolliert, ohne Schritte zu ändern |
| Rechte | Opus prüft `ld_opus.worker` und die Zuordnung zur Station „Versand“ (Vertrag 0.5); Vecturas Dienst prüft beim internen Aufruf keine eigenen Rechte. Keine Preise oder Versandkosten in Opus-Antworten |

Mit Vectura abgestimmt (03.12.2026): Dienstname, eine Sendung je Sendungsgruppe, `cancelLabel`, Fehler-Codes,
beide Ereignisse. Noch offen für den Opus-Vertrag: Routen und Schemas des Arbeitsplatzes (Versand-Ansicht,
„Label erzeugen“, „Neues Label“), Grund-Code `label_error`, `code` `shipping` der Station. Umsetzung: Opus Kern
(Dienst-Aufruf, Protokoll, Grund-Code), Opus Arbeitsplatz (Versand-Ansicht, Route), erst nach Freigabe.

## Opus → Ordo: Startseiten-Kacheln (Stationen Stufe 5, Ordo-Vertrag 1.25 `admin-api.md` 5.16.4)

Nur ergänzend; Opus' eigener Vertrag (`docs/contract/`) ändert sich nicht. Umgesetzt auf `arbeitsplatz/stationen-5`.

| Thema | Regel |
|---|---|
| Zuhörer | `HomeTileSubscriber` auf `ordo.home_tiles.collect`, nur der Name, Typ-Hinweis `object`, keine Ordo-Klasse (ohne Ordo passiert nichts). Regeln `Service/Home/HomeTileRules`, Abfrage `Service/Home/HomeTileService` (Dienste in `services/arbeitsplatz.xml`) |
| Eigene Stationen | Nur Stationen mit `plugin` `opus` und Typ `opus.station`; Maschinen aus `config.opusStationIds`, nur aktive und nur die, die der Benutzer in Opus sieht (Zuordnung Mitarbeiter ↔ Station, wie die Leiste). Ohne eigene Station keine Kachel |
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
