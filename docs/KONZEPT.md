# Opus – Konzept

Opus steuert, organisiert und überwacht die **interne Folienproduktion**. Ein Auftrag, den Ordo (Automatik
oder Mitarbeiter) in die interne Produktion gibt, wird zum **Job**. Regeln entscheiden anhand der
Konfiguration, welche **Arbeitsschritte** an welchen **Arbeitsstationen** nötig sind.

Stand: 2026-11-12 · Status: Konzept, Gerüst angelegt · Gesamtablauf: `sw6-ordo/docs/KONZEPT.md`

## 1. Begriffe

| Begriff | Bedeutung | Beispiel |
|---|---|---|
| **Station** | Arbeitsplatz, frei anlegbar, mit Reihenfolge, Kapazität und Anzeige | Datenprüfung, Druckdatenerstellung, Druck (Maschine A), Laminieren, Schneiden, Verpacken, Versand |
| **Job** | eine Bestellposition in der internen Produktion | 50 Stk. Folie 500×300 mm, glänzend laminiert, Freiformschnitt |
| **Arbeitsschritt** | Job an einer Station mit Status `waiting`, `in_progress`, `done`, `blocked`, `skipped` | „Laminieren – in Arbeit seit 10:42, M. Muster“ |
| **Routing-Regel** | Bedingung über die Konfiguration → Stationen hinzufügen/entfernen | Laminat ≠ „ohne“ → Station „Laminieren“ |
| **Laufzettel** | Jobticket (PDF) mit QR-Code, Vorschau und allen Angaben | liegt beim Material, wird an jeder Station gescannt |

**Interne Produktion = Coloroprint (COL).** Stationen heute (laut SOM, 2026): Rip → Druck (Mimaki 160 A/B/C/D) → Laminieren → Schneiden
(Mimaki Plott, Hand schneiden, Wild) → Verpacken → Versand (GLS). Engpässe: Laminieren Ø 19 h,
Druck Ø 12–15 h, Plott Ø 16 h Liegezeit (Details: `sw6-ordo/docs/SOM-AUSWERTUNG.md`).

## 2. Regelbasiertes Routing

> Ausbau zu Prozessen, Maschinen mit Fähigkeiten, Einstellungen und Vorbelegung in RIP: Entwurf in
> `KONZEPT-STATIONEN.md` (Stand 2026-12-03, noch nicht entschieden).

Grundidee: Eine **Standard-Route** (alle Stationen in Reihenfolge) wird durch Regeln verändert. Regeln sind
in der Administration pflegbar, erweiterbar und mit einem **Simulator** testbar („Diese Konfiguration
durchläuft: …“).

- **Eingang:** strukturierte Konfiguration aus Mensura (`ldMensura`-Payload/Schnappschuss: Kalkulation,
  Material, Format, Optionen `group`/`value`, Motive). Der Positionstext dient nur der Anzeige; Regeln
  arbeiten auf den technischen Schlüsseln, damit Umbenennungen nichts brechen.
- **Bedingungen:** Kalkulation ist …, Material ist/gehört zu …, Option *Gruppe* = *Wert*, Format größer
  als …, Menge größer als …, Express ja/nein; verknüpft mit UND/ODER. Optional eine Shopware-Regel
  (Rule Builder) für Kunden-/Bestellbedingungen.
- **Aktionen:** Station hinzufügen, entfernen oder ersetzen (z. B. „Schneiden“ → „Plotter“ statt
  „Schneidemaschine“), Hinweis für die Station setzen, Priorität ändern.
- **Reihenfolge:** Regeln mit Priorität; Ergebnis = geordnete Liste der Stationen, beim Anlegen des Jobs
  gespeichert (spätere Regeländerungen ändern laufende Jobs nicht).
- **Erweiterbar:** neue Bedingungstypen per Symfony-Tag (`opus.routing_condition`), neue Stationen ohne
  Programmierung.
- **Von Hand:** an jedem Job lassen sich Schritte hinzufügen, überspringen oder neu ordnen (protokolliert).

Beispiel: *Folie, Laminat glänzend, Freiformschnitt* → Datenprüfung → Druckdatenerstellung (mit Kontur)
→ Druck → Laminieren → Schneiden (Plotter) → Verpacken → Versand.

## 3. Stationsansicht

- Vollbild am PC/Laptop (kein Scanner, keine Tablets – E10), große Knöpfe, je Station eine Liste „wartet / in Arbeit / fertig“, sortiert nach Termin,
  Ampel und Express-Kennzeichen; gruppierbar nach Material (Sammeldruck).
- **Start/Fertig per Knopf**; Job wandert zur nächsten Station. QR auf dem Laufzettel optional
  (Suche per Auftragsnummer, später Smartphone-App).
- **Bedienung seit Dezember 2026 (umg-30-6):** Bestellnummer in Karte, Akte und Versand-Ansicht führt zum Auftrag in Ordo
  (U2, ohne Ordo zur Shopware-Bestellung). Bei gefilterter Liste „Alle gefilterten starten/fertig“ für den Sammeldruck (U3,
  ohne Pflicht-Prüfliste und Sendungen). Feld „Laufzettel scannen“ (U4): QR oder Jobnummer, erster Scan startet, zweiter
  meldet fertig (mit Prüfliste Dialog); ein Scanner ist dafür nicht nötig, Tippen der Jobnummer geht ebenso.
- **Problem melden:** Grund (Datenfehler, Material fehlt, Fehldruck/Nachdruck …) → Schritt `blocked`,
  Kundenservice wird benachrichtigt.
- Mitarbeiter sehen nur ihre Stationen und wo ein Auftrag gerade liegt; keine Preise.
- Versandstation: nutzt den Versandarbeitsplatz aus Ordo/Vectura (Lieferschein, Label).

## 4. Datenmodell (Entwurf)

| Entity | Inhalt |
|---|---|
| `ld_opus_station` | Name, Kürzel, Reihenfolge, Farbe/Icon, aktiv, Kapazität (optional) |
| `ld_opus_routing_rule` | Name, Priorität, Bedingungen (JSON), Aktionen (JSON), aktiv |
| `ld_opus_job` | Bestellposition (ID), Bestellung (ID), Status, Termin, Priorität, Route (Schnappschuss) |
| `ld_opus_job_step` | Job, Station, Position, Status, Start/Ende, Benutzer, Hinweis, Sperrgrund |

## 5. Schnittstellen

- Alle Stationsaktionen auch über die Admin-API, damit eine spätere **Android-App** (eigenes Projekt:
  Station abschließen und weiterleiten, Stand verfolgen) ohne Umbau andocken kann. Kein Scanner nötig;
  QR auf dem Laufzettel bleibt optional (Smartphone-Kamera).
- Ordo → Opus: `JobService::createForLineItem($orderLineItemId)` (beim Freigabe-Tor). Signatur:
  `Lohndruckerei\Opus\Service\JobService::createForLineItem(string $orderLineItemId, Context $context,
  ?string $integrationName = null, ?string $reason = null): string` (Job-ID).
  - Idempotent je Position: Gibt es schon einen nicht abgebrochenen Job, kommt dessen ID zurück; die Position wird
    gesperrt, damit Ordo und Proba nicht gleichzeitig zwei Jobs anlegen.
  - `$integrationName` („Ordo“, „Proba“) steht als Akteur `integration` im Protokoll; ohne ihn gilt der Benutzer
    bzw. die Automatik aus dem Context. `$reason` geht ins Protokoll.
  - Fehler: `JobCreationException` (Position unbekannt, keine aktive Station).
  - Route vorerst Standard (alle aktiven Stationen). Termin aus `payload.ldDeliveryDate`, sonst
    `order.customFields.ld_delivery_date`. Express aus `ldMensura.delivery` (express/overnight/sameday) bzw. Option
    `group = express`, dann Priorität 10.
  - Jobnummer `{Bestellnummer}-{Position}`; nach einem Abbruch mit Zähler, z. B. `10072-2-2`.
  - Ereignis `opus.job.created` nur beim Neuanlegen.
- Proba → Opus: `proba.artwork.released` (target `opus`) legt den Job an bzw. übernimmt die Version und erledigt
  die Datenprüfung; Datentausch über `proba.artwork.exchange_*` (Details: docs/INTEGRATION.md).
- **Positionen ohne Druck (Benutzer 09.12., Branch `kern/ohne-druck`):** Zubehör wie der Abstandshalter SW10501 hat keine
  Mensura-Konfiguration und kein `ldProba.required`; dafür kommt nie `proba.artwork.released`. Opus legt den Job deshalb bei
  `ordo.position.state_changed` mit `to = released` an (`OrdoPositionSubscriber` → `JobService::createWithoutPrint`), wenn
  - die Position keine Druckdaten braucht (dieselbe Regel wie Ordo `ArtworkGate::requiresArtwork` und Proba:
    `ldMensura.configuration` oder `ldProba.required = true` → nur über Proba),
  - Ordos `PositionTargetProvider::forLineItem` (lose, `on-invalid="null"`) das Ziel `internal` meldet; ohne Ordo oder bei
    offenem Ziel kein Job auf diesem Weg.
  - Idempotent wie `createForLineItem`: Gibt es schon einen Job, bleibt es bei ihm; eine spätere Proba-Freigabe nimmt
    denselben Job.
  - **Route:** nur der Prozess der Versand-Station (`code = shipping`, bei der Lohndruckerei „Verpackung“), an genau dieser
    Station, ohne Regeln, ohne RIP/Druck und ohne Druckdaten-Version. „Sortieren/Bündeln“ entfällt (fertige Ware muss nicht
    sortiert werden) und kann an der Akte von Hand ergänzt werden. Ohne Versand-Station: der letzte aktive Pflichtprozess.
  - **Termin und Sendung:** ohne eigenen Liefertermin gilt der späteste `ldDeliveryDate` der übrigen Positionen der
    Bestellung (sonst der Gesamttermin). So fällt der Job in dieselbe Sendungsgruppe wie die Druckjobs (gleiche Bestellung,
    Termin und Lieferadresse), und „Versand fertig“ nimmt ihn mit. Eine Bestellung nur aus Artikeln ohne Druck bildet eine
    eigene Gruppe, die sofort `ready` ist.
  - Protokoll `job.created` mit Akteur `integration` „Ordo“, Grund „Freigabe in Ordo: Artikel ohne Druck (in Ordo: …)“.
  - **Offen:** Wird der Job ohne Druck freigegeben, bevor es den Druckjob derselben Bestellung gibt (Druckdaten noch in
    Proba), ist seine Gruppe so lange allein und damit `ready`. Kommt der Druckjob, tritt er der Gruppe bei, und sie wartet
    wieder (`collecting`). Bis dahin könnte an der Verpackung „Versand fertig“ für den Zubehör-Artikel allein gedrückt werden.
    Ob die Gruppe auf Positionen ohne Job warten soll, berührt den Vertrag (Status `collecting`/`ready`, README 0.12) und ist
    der Opus-Entwicklung zur Entscheidung gemeldet.
- **Außerhalb von Opus versendet (Probedurchlauf 09.12., Bestellung 260144, Entscheidung „Weg b“, Branch
  `kern/ohne-druck-versand`):** Wird eine Position in Ordo von Hand auf „Versandbereit“ gesetzt und über Vectura versendet,
  blieb ihr Job offen und hing in der Versand-Warteschlange. Beide Wege bleiben möglich, Opus räumt nach: Bei
  `ordo.position.state_changed` mit `to = shipped` oder `delivered` schließt `StepService::closeShippedElsewhere` den offenen
  normalen Job der Position (mit und ohne Druck; Ersatz-Jobs nicht).
  - Alle offenen Schritte (wartend, in Arbeit, angehalten) werden `skipped` mit Grund „Außerhalb von Opus versendet (in Ordo:
    …)“, Akteur `integration` „Ordo“ (wie beim Umleiten wird auch ein laufender Schritt übersprungen). Offene Schritte vor
    der Versand-Station bekommen im Grund die Warnung „Achtung: Schritt war noch offen, Produktion nicht abgeschlossen“ –
    geschlossen wird trotzdem, damit nichts hängen bleibt.
  - Danach `job.finished` (Ereignisse `opus.step.skipped`, `opus.job.finished`), der Job verlässt seine offene
    Sendungsgruppe (`shipment.removed`); die Gruppe wird neu bewertet (übrige Jobs ggf. dran) oder entfällt, wenn sie leer ist.
  - Idempotent: Ist der Job schon fertig (z. B. „Versand fertig“ in Opus) oder abgebrochen, passiert nichts.
  - Nur vorhandene Protokoll-Aktionen, Status und Ereignisse – keine Vertragsänderung.
- Opus → Ordo/Proba: Events/Flow `opus.job.created`, `opus.job.started` (erster Schritt nach der Datenprüfung),
  `opus.step.started`, `opus.step.finished`, `opus.step.blocked`, `opus.job.finished` (Position versandbereit).
- Status für Kundenservice, Ordo und Proba: `Lohndruckerei\Opus\Service\JobStatusProvider`
  - `forLineItem(string $lineItemId, Context $context): ?array` mit
    `{lineItemId, jobId, jobNumber, status, started, currentStation: ?{id, name, shortName}, startedAt}`;
    `null` = kein Job.
  - `forOrder(string $orderId, Context $context): list` desselben Eintrags; `forLineItems(array $ids, Context $context)`:
    `lineItemId` → Eintrag (für Listen in Ordo).
  - Je Position zählt der neueste nicht abgebrochene Job, sonst der neueste abgebrochene. `currentStation` ist null,
    wenn der Job fertig oder abgebrochen ist. `startedAt` als ISO 8601 in Europe/Berlin.
- `opus.job.started` kommt genau einmal je Job, sobald der erste Schritt nach der Datenprüfung (Station
  `code = data_check`) beginnt, auch bei „Fertig ohne Start“; ohne Datenprüfung in der Route zählt der erste Start.
  Ereignisklasse `OpusStepEvent` (`getJobId`, `getJobNumber`, `getOrderId`, `getOrderLineItemId`, `getStepId`,
  `getStationId`).
- Laufzettel: Opus druckt für interne Aufträge seinen eigenen; Probas Auftragsblatt hängt als Anhang dran.
- Ab Vertrag 0.6 (Entwurf, Ordo KONZEPT E25): Zeit und Akteur in allen Ereignissen, Stand bei Start/Fertig je Station,
  `customerActionRequired`, `opus.job.cancelled` bei Umleitung/Storno in Ordo, `opus.step.ready`, `opus.step.skipped`,
  `JobStatusProvider` erweitert. Verbindlich ist `docs/contract/README.md` (0.6) mit `schema/events.schema.json` und
  `schema/job-status.schema.json`.

## 6. Fahrplan

1. Gerüst ✔ · 2. Stationen + Jobs + Stationsansicht · 3. Routing-Regeln + Simulator ·
4. Laufzettel mit QR + Scan · 5. Problem melden, Kennzahlen (Durchlaufzeit je Station) ·
6. später: Sammeldruck/Nesting, Kapazitätsplanung, Zeiterfassung.

## 7. Offene Fragen

- Welche Stationen und Maschinen gibt es heute genau (Drucker, Laminator, Plotter/Schneidetisch)?
- Wird an Stationen per Tablet/PC gearbeitet, gibt es Barcode-Scanner und Drucker für Laufzettel?
- Werden Aufträge zu Sammeldrucken zusammengefasst (gleiches Material)? Durch wen?
- Soll Zeiterfassung je Arbeitsschritt erfolgen (Nachkalkulation)?
