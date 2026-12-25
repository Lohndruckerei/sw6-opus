# Vertrag Kern ↔ Arbeitsplatz (Opus)

Der Kern (Sitzung „Opus Kern“, bis 2026-12-01 „Opus Produktion“; in den Abschnitten unten heißt er noch
„Produktion“) und der Arbeitsplatz (Sitzung „Opus Arbeitsplatz“, später auch die
Android-App) reden **nur** über die hier beschriebene Admin-API miteinander. Solange beide Seiten diesen Vertrag
erfüllen, können sie unabhängig entwickelt werden. Vertragsänderungen gehen zuerst auf einem Branch
`contract/<thema>` nach `main`, dann wird umgesetzt. Nur erweitern, nie brechen.

## 0.33 (25.12.2026): Laufzettel ansehen, Werkzeugkasten „Position bewegen“

**Nur ergänzt**, betrifft nur Kern ↔ Arbeitsplatz. Benutzer, 25.12.2026: „Bzw. sollte der Laufzettel mit der aktuellen Konfiguration angezeigt werden
können. Bei Änderungen oder Abweichungen zur Bestellung sollte dies auf dem Laufzettel vermerkt werden, aber auch die bestellte, ursprüngliche Konfiguration.“
- `GET job/{id}/ticket-preview` (`ld_opus.viewer`): Laufzettel als HTML, bei jedem Aufruf frisch, ohne Dokument. Er ersetzt an Karte und Akte das Fenster
  „Konfiguration“; gedruckt wird aus dem Fenster über `POST job/{id}/ticket`. Auch der Hinweis nach 409 `OPUS__CONFIGURATION_CHANGED` steht darin.
- **Auf dem Laufzettel:** Kasten „GEÄNDERT“ (gilt jetzt, bestellt, wer, wann, Anweisung), Block „Bestellt“ mit der ganzen bestellten Konfiguration, sonst
  „wie bestellt“; Druckdatum und Revision. Mit Wort und Rahmen, also auch schwarzweiß erkennbar.
- `queueItem.ticketOutdated`, `job.ticket.outdated`: Beim Drucken merkt sich Opus den Inhalt; Start und Fertig machen den Zettel nicht veraltet.
- `moveButton`, `returnButton`, `moveOut` an Karte und Akte: von Ordo unverändert (Ordo-Vertrag 1.53.7, 5.34.15), für Ersatz-Aufträge (ND, REKLA) von Opus in
  derselben Form. `POST job/{id}/return` gibt einen Ersatz-Auftrag zurück.
- **Feste Wörter** (`fragenkatalog/BEGRIFFE-VERSCHIEBEN.md`): „Verschieben“ ersetzt „Umleiten“, „Verlegen“, „Andere Maschine“. Schlüssel, Routen und
  Fehlercodes heißen weiter `reroute`/`relocate`; alte Protokolleinträge bleiben, wie sie sind.

## 0.32 (25.12.2026): Aktuelle Konfiguration

**Nur ergänzt**, betrifft nur Kern ↔ Arbeitsplatz. Benutzer, 25.12.2026: „Der Produktionsmitarbeiter sollte stets die aktuelle Konfiguration der
Position sehen. bzw. sich anzeigen lassen können.“ Bisher zeigten Karte, Akte und Laufzettel den Schnappschuss der Bestellung.
- **Eine Stelle:** `CurrentConfiguration` legt die Änderungen aus dem Produktionsweg über den Schnappschuss. `job.configuration` sind fertige Zeilen;
  `ordered` ist gesetzt, wenn ein Wert abweicht (Anzeige „bestellt: …“, auch ohne Farbe erkennbar). `job.lineItem` bleibt das Bestellte.
- `queueItem.material`: Material, das an diesem Schritt gilt. Filter und Suche der Liste, Prüfliste, Laufzettel und Sammelform rechnen damit.
- **Merkmale der Bestellung gelten für den ganzen Auftrag:** Wer Material oder Laminat an einem Schritt ändert, ändert es an allen offenen Schritten,
  die bisher denselben Wert hatten (Vorschau und Speichern). Nennt der Aufrufer für einen Schritt selbst einen Wert, gilt der.
- **Kein stiller Start mit altem Stand:** `configurationVersion` an Karte und Schritt, zurück als `expectedConfiguration` (freiwillig) → sonst 409
  `OPUS__CONFIGURATION_CHANGED`. `job.revision` taugt dafür nicht: Sie steigt auch bei Handgriffen, die die Karte nicht betreffen, und der Start prüfte sie nie.
- **Sammelform:** nur gleiches **aktuelles** Material und Laminat. Ein im Weg eingetragenes Material zählt als gleich, wenn der Name übereinstimmt.
  Der gemeinsame Start ist über die Revision der Sammelform geschützt.
- Druckangaben der Bestellung (Weiß, Seiten) heißen „Druck laut Bestellung“, weil keine Einstellung im Weg sie ersetzt; wie gedruckt wird, steht am Schritt.
- Lesen mit `ld_opus.viewer`, ohne `ld_opus.route`.
- `JobStatusProvider`: neues Feld `currentWork {startedAt, byName}`, solange am aktuellen Schritt gearbeitet wird (für Ordos Warnung vor „Zu mir holen“, Ordo 5.34.15).

## 0.31.2 (Entwurf, 25.12.2026): „Verschieben“ für Ersatz-Aufträge

**Nur ergänzt**, betrifft nur Kern ↔ Arbeitsplatz. Ersatz-Aufträge (ND, REKLA) haben keine Ordo-Position. An der Maschine ist es dieselbe Arbeit, also
derselbe Knopf, dasselbe Fenster und dieselben Worte (Umgebung LD-DEV, 25.12.2026).
- `GET job/{id}/move-targets`, `POST job/{id}/move`, `POST job/{id}/move/{moveId}/undo`; Antwort in der Form von Ordos `move-targets` (5.34.8), damit `ldd-move` sie
  über `client` annimmt. Aufträge mit Ordo-Position → 409, sie gehen weiter über Ordo.
- Neue Fehler 409: `OPUS__MOVE_NOT_POSSIBLE` (Satz für den Benutzer in `detail`) und `OPUS__MOVE_WARNING` (Warnung noch nicht bestätigt).
- **Maschinen:** gleiche Arbeit, Stationen früherer und späterer Schritte dieses Auftrags; wie eine Verschiebung aus Ordo, mit Rückgängig.
- **Kundenservice und Datenprüfung** (`service`, `artwork`): „Problem melden“ (`opus.step.problem_reported`) mit der Nummer des Ersatz-Auftrags im Text. Ordo legt daraus
  wie bisher die Aufgabe beim Kundenservice an: bei REKLA an der Reklamation, bei ND an der ursprünglichen Position. Rückgängig gibt den Schritt frei, Ordo erledigt die Aufgabe.
  War der Auftrag schon angehalten, wird nur gemeldet (`undoable: false`).
- `more` je Ziel wie in Ordo („Weitere Ziele“), hier immer `false`: Die Liste enthält nur Stationen im Weg, gleiche Arbeit, Kundenservice und Datenprüfung.
- Recht `ld_opus.worker` und Zuordnung zur Station, an der der Auftrag liegt.

## 0.31.1 (Entwurf, 25.12.2026): Ordo-Position für „Verschieben“

**Nur ergänzt**, betrifft nur Kern ↔ Arbeitsplatz. `ldd-move` (Admin-Design 7.51) braucht die ID der Ordo-Position; Opus kannte bisher nur die Bestellposition.
- `queueItem.ordoPositionId`: am Schritt, an dem der Auftrag gerade liegt, sonst `null`.
- `job.ordoPositionId` und `job.moveIn` in der Akte.
- Beides kommt aus Ordos Lesedienst `ordo.move_info` (Ordo-Vertrag 1.52, 5.34.4). Ersatz-Aufträge (ND, REKLA) haben keine eigene Ordo-Position: `null`, kein Knopf.

## 0.31 (Entwurf, 25.12.2026): Produktionsweg

Grundlage: `fragenkatalog/BAUPLAN-VERSCHIEBEN-UND-WEG.md` §1, §3 und §7, Benutzer 25.12.2026: „Alles bauen.“ und „Achte dabei, dass die
Änderungen sinnvoll und flexibel sind. Es kommt vielleicht mal eine Station dazu oder fällt weg, eine Maschine ändert sich, etc.“
Beispiel: Sepp plant am RIP den Druck von Mimaki A auf Mimaki D um, setzt Weiß und schreibt eine Anweisung; der Drucker sieht beides.

**Nur erweitert, mit einer Ausnahme:** Eine Station mit offenen Schritten lässt sich nicht mehr einfach abschalten (§7).

### 1. Grundsatz: nichts verdrahtet
- Der Code kennt keine Namen, Codes oder IDs von Stationen, Prozessen und Einstellungsarten. Er richtet sich nach Daten: Prozess der
  Station, Fähigkeiten, Regeln, `routeLevel`, `fields`, die Kennzeichen `shipping` und `dataCheck`.
- Eine neue Station gehört zu ihrem Prozess und ist sofort wählbar, mit Stufe und Feldern des Prozesses.
- Vorgaben setzt die Migration einmal (§9). Danach gehören sie dem Benutzer; kein Update überschreibt sie.
- Protokoll und fertige Schritte behalten die damaligen Namen (Schnappschuss).

### 2. Abgrenzung zu Ordo („Verschieben“, Ordo-Vertrag 1.52)
| Was | Wer |
|---|---|
| Der Job liegt am falschen Platz oder soll zurück (**aktueller** Schritt) | Ordo, „Verschieben“ |
| Reihenfolge, Weglassen, Hinzufügen bei **kommenden** Schritten | Opus, Produktionsweg |
| Andere **Maschine für dieselbe Arbeit**, auch am aktuellen Schritt, solange er wartet | Opus, Produktionsweg; Ordos „Verschieben“ (Gruppe „gleiche Arbeit“) führt zum selben Ergebnis |
| Einstellungen des aktuellen Schritts, solange er wartet | Opus |
| Anweisung am aktuellen Schritt, auch wenn er läuft oder angehalten ist | Opus |
| Mehrere markierte Arbeitsgänge auf eine andere Maschine, Station abschalten | Opus (§7) |

- Hat der aktuelle Schritt noch **keine Maschine**, wählt sie Opus. Er liegt dann an keinem Arbeitsplatz, von dem man verschieben könnte.
- Beide Wege erhöhen `job.revision`. Wer mit altem Stand speichert, bekommt 409 `OPUS__JOB_CHANGED` mit der neuen Akte.
- **Umleiten behält den Plan:** Entsteht beim Zurückschieben ein neuer Schritt eines Prozesses, übernimmt er von Hand gesetzte
  Einstellungen und die Anweisung des letzten Schritts dieses Prozesses. Sonst ginge „Weiß zweimal drucken“ beim Neudruck verloren.

### 3. Wer darf was
- **Stufe** (`routeLevel`): `view` nur ansehen; `open_steps` Maschine, Einstellungen und Anweisungen der offenen Schritte; `full` dazu
  Schritte hinzufügen, weglassen, umordnen, zurückholen. Am Prozess steht die Vorgabe, an der Station der eigene Wert oder `null` = wie der
  Prozess. So wirkt eine Änderung am Prozess auf alle Maschinen ohne eigenen Wert, auch auf neue.
- **`ld_opus.route`** „Produktionsweg anpassen“: Es gilt die höchste Stufe unter den Stationen, an denen der Mitarbeiter arbeiten darf
  (`workStationIds`, 0.23) **und** an denen dieser Job einen Schritt hat (offen oder fertig, nicht weggelassen). Am RIP darf man also auch
  nach dem eigenen „Fertig“ noch umplanen, an fremden Jobs nicht. Der Server bestimmt die Stufe; der Aufrufer schickt keine Station mit.
- **`ld_opus.route_all`** „Produktionsweg jedes Auftrags anpassen“ (neu, §12 A): `full` an jedem Job, ohne eigene Station.
- `ld_opus.planner` und Shopware-Administratoren: `full` wie bisher. Die Planer-Routen (`step/{id}/station`, `move`, `skip`,
  `job/{id}/steps`) bleiben unverändert.
- Ohne passendes Recht liefert `GET …/route` die Stufe `view` mit einem Satz in `access.reason`. Speichern gibt 403 `OPUS__ROUTE_NOT_ALLOWED`.
- Fertige und abgebrochene Jobs sind immer `view`.

### 4. Lesen, Vorschau, Speichern
- `GET job/{jobId}/route`: ganzer Weg mit Feldern, Anweisungen, Maschinen, Vorschlag und Warnungen. Die Karte braucht keinen weiteren Aufruf.
- `POST job/{jobId}/route/preview`: gleicher Body wie das Speichern, ändert nichts. Nach dem Setzen von Weiß zeigt sie, welche Maschine noch passt.
- `PUT job/{jobId}/route` mit `expectedRevision`: eine Transaktion, alles oder nichts, **ein** Protokolleintrag `route.changed` mit alt/neu,
  Name, Zeit und freiwilligem Grund. Ohne tatsächliche Änderung bleibt die Revision, kein Protokoll, kein Ereignis.
- `steps` nennt **alle** noch nicht begonnenen Schritte in neuer Reihenfolge. Fehlt einer, gibt es 422. Weglassen geht nur ausdrücklich mit
  `drop: true`. Der Schritt wird `skipped`, bleibt sichtbar und lässt sich mit `drop: false` zurückholen.
- Neue Schritte haben `ref` und `processId`; `origin` ist `manual`. Der aktuelle Schritt bleibt vorn, der Schritt der Verpackung (Station mit `shipping`) bleibt letzter und
  lässt sich nicht weglassen; der Schritt der Datenprüfung (`dataCheck`) ist gesperrt.
- **„Zurück auf Vorschlag“** ist kein eigener Aufruf: `suggestion.steps` ist der Weg nach den **heutigen** Regeln und kommt fertig fürs
  Formular. Gespeichert wird wie jede Änderung. Heutige statt damaliger Regeln, weil die damalige Maschine inzwischen fehlen kann.
- **Herkunft:** Entspricht ein gespeicherter Wert dem Vorschlag, erhält er dessen Herkunft (Regel, Vorgabe, Vorauftrag), sonst `manual` mit Name und
  Zeit. Von Hand Gesetztes bleibt beim Maschinenwechsel erhalten, Vorgaben der alten Maschine werden ersetzt (0.7).
- **„Weg bestätigen und weiter an …“** sind zwei Aufrufe: speichern (falls geändert), dann „Fertig“ wie bisher. Scheitert „Fertig“, z. B. an der
  Prüfliste, ist der Weg trotzdem richtig gespeichert.

### 5. Maschinen, Felder, Warnungen
- `machines[]`: jede aktive Station des Prozesses mit `waiting`, `upcoming`, `inProgress` und `issues[]`. Die Sätze entstehen aus den Namen der
  Einrichtung („Mimaki A kann „Weiß + 4C“ nicht.“). Unpassende Maschinen bleiben wählbar, dann mit Bestätigung.
- `without_workspace`: Die Station ist in Ordo keinem Arbeitsplatz zugeordnet. Ein Schritt dort wäre für niemanden sichtbar. Das trifft vor
  allem neu angelegte Stationen.
- **Felder:** `process.fields` nennt die Einstellungsarten in Anzeigereihenfolge. Ein gesetzter Wert außerhalb der Liste erscheint trotzdem.
  Eine Art, die in `fields` steht, gilt als benutzt (`inUse`).
- **Warnungen** mit `confirm: true` müssen beim Speichern in `confirmedWarnings` stehen, sonst 409 `OPUS__ROUTE_CONFIRMATION_REQUIRED` mit allen
  Warnungen. Der `key` hängt am Inhalt: Eine alte Bestätigung deckt keine neue Warnung. Bestätigung verlangen nur Warnungen, die dieses
  Speichern neu auslöst.

| `code` | Bestätigen | Wann |
|---|---|---|
| `machine_unsuitable`, `station_without_workspace` | ja | gewählte Maschine kann es nicht oder hat keinen Arbeitsplatz |
| `order_deviation` | ja | Wert weicht von der Bestellung ab |
| `step_dropped` | ja | Pflichtschritt oder Schritt aus einer Regel weggelassen |
| `machine_missing`, `order_unusual`, `values_differ` | nein | keine Maschine; Reihenfolge anders als eingerichtet; dieselbe Einstellung in zwei offenen Schritten verschieden |

- `values_differ` deckt die Schneidmarken ab, ohne Maschinen zu kennen: Hat die Schneidemaschine die Vorgabe „Wild-Punkte“ und der Druck
  „keine“, fällt es beim Planen auf.

### 5a. Abweichung von der Bestellung (Benutzer 25.12.)
- **Warnen, erlauben, melden.** Der Auftrag läuft weiter. Opus meldet, Ordo (1.53) hält die Entscheidung des Kundenservice (Hinweis auf der Rechnung, Nachberechnung,
  stillschweigend), Pecunia druckt. Opus kennt die Entscheidung nicht und ändert weder Bestellung noch Preis.
- **Was zählt**, immer nur von Hand Geändertes:
  - **Geänderte Werte** bei Einstellungsarten mit `reportDeviation`. Verglichen wird mit dem Wert aus der Regel „Einstellung aus der Bestellung“ (0.10), ohne eine solche
    Regel mit dem Vorschlag der Regeln.
  - **Weggelassene Schritte, die aus der Bestellung kommen:** Eine Regel mit Bedingung auf die Bestellung hat den Schritt hinzugefügt. Trägt er eine Einstellung mit
    `reportDeviation`, heißt die Meldung „Laminat: 3J Laminat matt → entfällt“, sonst „Schneiden: bestellt → entfällt“. Pflichtschritte geben nur die Warnung.
  - **Zusätzliche Schritte** mit einer solchen Einstellung: „Laminat: nicht bestellt → 3J Laminat matt“.
- Wird ein Schritt weggelassen und derselbe Prozess mit gleichem Wert neu hinzugefügt, ist das keine Abweichung. Verglichen wird das Ergebnis, nicht der Handgriff.
- **Nie eine Abweichung:** Maschine, Reihenfolge, Marken, Anweisungen und Werte von Arten ohne `reportDeviation`. Die Migration setzt es für die Arten, die heute eine Regel „aus der
  Bestellung“ füllt (auf LD-DEV Material und Laminat). „Weiß“ gehört damit zunächst nicht dazu; ein Häkchen an der Einstellungsart ändert das.
- **Eine Meldung je Merkmal:** Steht dasselbe Material an RIP, Druck und Laminieren, ist das eine Abweichung, nicht drei.
- **Ereignis `opus.order.deviation_changed`** nach dem Commit, nur wenn sich der Stand ändert. `deviation.items` ist immer der **volle** Stand mit Merkmal, Bestellt, Geändert
  (deutsch und englisch), wer und wann. Passt der Wert wieder oder wird der Job abgebrochen, fehlt der Eintrag und sein `key` steht in `clearedKeys`.
- Zum Nachlesen: `orderDeviations` im `JobStatusProvider` und in der Akte. Verglichen wird nur, wenn sich der Job ändert; eine geänderte Regel erzeugt keine Meldungen.
- Kennzeichen auf Karte (`queueItem.orderDeviation`), Akte und Laufzettel; `settings[].deviation` am Feld. Ersatz-Jobs melden für sich.

### 6. Anweisungen
- Eine für alle Stationen (`job.instruction`), eine je Schritt (`step.instruction`), je bis 1000 Zeichen, mit Name und Zeit.
- Sie stehen gut sichtbar auf Karte (`queueItem.instructions`), Akte und Laufzettel (Kasten oben, je Schritt an der Zeile). Ändert sich eine
  Anweisung nach dem Druck des Laufzettels, zeigt die Akte „Laufzettel ist älter als der Weg“ (`ticket.createdAt` gegen den letzten
  Eintrag `route.changed`).
- `note` bleibt, was es ist: Hinweis aus einer Regel oder vom Vorgänger bei „Fertig“. Beides steht getrennt.
- **Nie beim Kunden:** Der Text steht nicht in Ereignissen (nur `instructionChanged`), nicht in den Abweichungen, nicht im Lesedienst `JobStatusProvider`, nicht in der Store-API.

### 7. Maschine wechseln, mehrere auf einmal, Station abschalten
- **Frei** (Benutzer 25.12.): jederzeit, ohne Grund, z. B. wegen Auslastung oder weil das Motiv auf einer anderen Maschine besser wird. Einen Status
  „Maschine gestört“ gibt es nicht. Voraussetzung ist nur das Recht mit Stufe `open_steps` oder `full` (§3).
- **Ein Auftrag:** über den Weg (§4), auch wenn der Schritt schon dran ist und noch wartet. Läuft er oder ist er angehalten, über Ordos „Verschieben“ oder `relocate`.
- **Mehrere markierte:** `GET station/{id}/relocate-preview` liefert die offenen Schritte mit Zielen, `POST station/{id}/relocate` verlegt die gewählten. Vorschlag je
  Schritt ist die nächste passende Station, bei gleich guten die mit den wenigsten Wartenden. Je Job eine eigene Transaktion; `results[]` sagt, was nicht ging.
- Ein wartender Schritt behält ID, Handeinstellungen und Anweisung. Ein laufender oder angehaltener wird umgeleitet (0.8, „andere Maschine“) und nimmt beides mit.
  Gesperrt bleiben Datentausch und Halt durch Ordo.
- Kommende Schritte dürfen auch „Maschine später wählen“ bekommen (`toStationId: null`). Schritte, die dran sind, brauchen ein Ziel.
- **Abschalten mit offener Arbeit → 409 `OPUS__STATION_HAS_WORK`** mit Zahlen. Die Einrichtung fragt dann „N Arbeitsgänge verlegen nach …“, ruft
  `relocate` und schaltet danach ab. Was gesperrt ist, muss vorher frei werden.
  **Das ändert Verhalten:** Bisher ging `active: false` immer. Die Zuordnung kennt aber nur aktive Stationen (`StationAccess`), die Schritte wären für
  Mitarbeiter unsichtbar. Einziger Aufrufer ist die Einrichtung von Opus.
- **Gründe** sind in allen neuen Routen freiwillig (die älteren direkten Routen `reroute`, `skip`, `gang/{id}/leave` bleiben, wie sie sind). Kommt ein Umleiten aus Ordos „Verschieben“ ohne Grund, setzt Opus `reasonCode` `other` und als Text „Verschoben“; das Ereignis
  `opus.step.rerouted` behält damit seine Form. Dasselbe gilt für Schritte, die dabei übersprungen werden, und für das Lösen aus einer Sammelform.

### 8. Sammelformen
- **Gemeinsam** (`shared`) ist ein Schritt, wenn alle aktiven Mitglieder dort einen offenen Schritt desselben Prozesses an derselben Station haben.
  Nach dem Trennen (0.27) sind Schritte nicht mehr gemeinsam und frei änderbar.
- Maschine, Einstellungen, Weglassen oder Umordnen eines gemeinsamen Schritts verlangt `gang.scope`: `gang` ändert ihn bei allen Mitgliedern (eine
  Transaktion, Protokoll und Ereignis je Job), `leave` löst diesen Job vorher. Fehlt es: 409 `OPUS__GANG_DECISION_REQUIRED` mit klarem Satz.
- Bei `gang` prüft der Server Stufe und Stand jedes Mitglieds; passt eines nicht, wird nichts geändert.
- Eine Anweisung gilt nur für den eigenen Job, mit `gang.scope: gang` für alle.
- Gesammelt verlegen: Mitglieder gehen nur zusammen an dieselbe Station (`gang_split`).

### 9. Migration (Vorgaben, einmalig, ohne Namen)
- **Stufe je Prozess:** `full` = erster aktiver Pflichtprozess ohne `dataCheck`-Station. `open_steps` = jeder weitere Prozess, für den eine aktive Regel eine
  Einstellung setzt oder dessen Stationen Fähigkeiten pflegen. Rest `view`. Mit den Daten auf LD-DEV ergibt das genau den Bauplan: RIP ganzer Weg;
  Druck, Laminieren, Schneiden offene Schritte; Rest ansehen. Stationen bekommen `null` (wie der Prozess).
- **Einstellungsarten** `print_marks` (Druckmarken: keine, Rahmen, Beschnittzeichen) und `cut_marks` (Schneidmarken: keine, Wild-Punkte, Mimaki mit
  Cut-Profil, Cut-Profil), nur wenn der Schlüssel fehlt. Danach normale, pflegbare Arten. Abweichung von 0.7 („der Kern legt sie nicht an“), nur für diese zwei.
- **`reportDeviation`:** `true` für Arten, die eine Regel „Einstellung aus der Bestellung“ setzt, sonst `false`.
- **Felder je Prozess:** alle Arten, die Regeln, Vorgaben oder vorhandene Schritte dieses Prozesses benutzen, dazu Auswahl- und Ja/Nein-Arten aus den
  Fähigkeiten seiner Stationen. Die zwei neuen Arten kommen zu jedem Prozess mit Stufe `open_steps`, dessen Stationen Fähigkeiten pflegen (hier Druck und Schneiden).

### 10. Ereignis und Lesedienst
- `opus.route.changed` nach dem Commit, je Job, mit `route` {geänderte, neue, weggelassene Schritte, was sich geändert hat, `orderDeviation`, `revision`}.
  Ordo erneuert damit Weg, Zähler und Restzeit; `remaining` (0.29) rechnet mit dem neuen Weg.
- Wechselt ein Schritt, der **dran** ist, die Maschine, kommt wie in 0.7 zusätzlich `opus.step.ready` für die neue Station.
- Für Weglassen, Hinzufügen und Umordnen über den Weg gibt es nur `opus.route.changed`, kein `opus.step.skipped`.

### 11. Zusammenspiel mit Ordo 1.52 (gelesen: Branch `contract/verschieben`, 44c96a5, Abschnitt 5.34)
**Das liefert Opus** (wie in 5.34.10 gewünscht)
- `alternatives` je Schritt: Ordo-Stationen der aktiven Opus-Stationen desselben Prozesses. `warnTarget` aus den Fähigkeiten. `blockTarget` nutzt Opus nicht.
- `move` zwischen Maschinen **desselben Prozesses**, solange der Schritt wartet: derselbe Schritt bekommt die neue Station (wie `step/{id}/station`),
  kein neuer Schritt, kein `offRoute`. Läuft er schon, wird wie bisher umgeleitet (0.8).
- `relocate` in eine Opus-Station: früherer Abschnitt wie Umleiten zurück; späterer Abschnitt überspringt offene Schritte, die Verpackung nie. Ist der Job
  **fertig**, antwortet Opus mit `fail`: „Die Produktion ist abgeschlossen. Bitte „Ersatz produzieren“ nutzen.“ (§12 F).
- `ordo.position.state_changed` mit `to = artwork_check` und `moveId`: Job angehalten (`ordo_hold`), Neustart wie bisher über `afterArtworkRequest`.
  Handänderungen und Anweisungen bleiben (§2). Eine Sammelform verlässt der Job wie in 0.21 §5.
- `section` je Station: `shipping` für die Station mit Kennzeichen `shipping`, sonst `production`; nie nach Kürzel.
- `addRelocator` für `opus.station`; `ordo.station.relocate` macht dieselbe Verlegung wie §7 mit einem Ziel; was dort nicht passt, steht mit Satz in `failed`.
- `queueItem.moveIn`: Kennzeichen „von …: Grund“ aus `ordo.move_info`.

**Das braucht Opus von Ordo**
1. **Rechte verteilen** (fehlt in 1.52): `ld_opus.route` an Rollen, die `ld_opus.worker` bekommen; `ld_opus.route_all` an Rollen mit `ld_ordo.chef` (§12 A).
2. **Rückgängig erkennbar machen:** Ordo verschiebt dafür an die alte Station zurück. In Opus wäre das ein weiteres Umleiten: übersprungene Schritte blieben
   übersprungen, neue blieben stehen, „Weg verlassen“ bliebe gesetzt. Bitte in `ordo.position_path.execute` zusätzlich `getUndoOfMoveId()`. Opus merkt sich zu jeder
   `moveId` den Weg davor und stellt ihn genau wieder her, oder meldet `fail`, wenn begonnen oder der Weg inzwischen geändert wurde.
3. **`started` enger fassen (5.34.4 c):** „irgendein `opus.*`-Eintrag“ trifft auch `opus.step.ready` und `opus.step.rerouted`, die das Verschieben selbst auslöst, und
   `opus.route.changed`. Rückgängig wäre sofort weg. Bitte nur `opus.step.started`, `.finished`, `.blocked`, `.skipped` und `.problem_reported` zählen.
4. **Abnahme-Beispiel richtigstellen (5.34.13):** „Sepp verschiebt am RIP von Maschine A auf B“ ist Opus' Produktionsweg. Am RIP ist das RIP der aktuelle Schritt;
   ein `move` zur Mimaki B würde ihn überspringen. Für Ordo gilt das Beispiel erst, wenn der Auftrag an Maschine A liegt.
5. **Abschalten nicht doppelt ausführen (5.34.11):** Bei Typen mit Relocator nur `ordo.station.relocate` schicken, keine Verschiebung je Position dazu.
6. **Maschinenwechsel mitgehen:** Bei `opus.step.ready` an einer anderen Station (gesammelt verlegt) die Position dort zeigen und eine offene Verschiebung schließen.
7. **Arbeitsplatz zur Station:** `ordo.station_access` beantwortet „Welche dieser Opus-Stationen haben mindestens einen aktiven Arbeitsplatz?“, für `without_workspace`.
   Fehlt die Antwort, entfällt nur diese Warnung.
8. **Abweichungen (1.53):** Schlüssel `jobId` + `key`. Ändert sich `changed`, gilt eine frühere Entscheidung nicht mehr; fehlt der Eintrag, ist sie hinfällig. `revision` schützt vor
   vertauschter Reihenfolge, `orderDeviations` im Lesedienst hilft beim Nachlesen.

### 12. Abweichungen vom Bauplan, entschieden (Umgebung LD-DEV, 25.12.2026)
- **A Chef:** eigenes Recht `ld_opus.route_all`. `ld_opus.route` liefe beim Chef leer: Er hat seit Ordo 1.33 nur `ld_opus.viewer` und keine eigene Station.
- **B Stufe je Station:** leer (`null`) = wie der Prozess, damit neue Stationen und spätere Änderungen am Prozess richtig wirken.
- **C Abschalten:** §7 gilt; Freigabe nach Regel 13.12. (Bauplan §1.3, kein anderes Plugin schaltet Opus-Stationen ab).
- **D Abweichungen:** geänderte Werte und weggelassene bestellte Schritte werden gemeldet (§5a), die Aufgabe legt Ordo in 1.53 an.
- **E Ersatz-Jobs** (ND, REKLA) wie in 0.14: Schritte, Laminat und Material nach den Regeln, Maschine und Einstellungen mit `repeat` (Druckmodus, RIP-Vorlage …) vom
  ursprünglichen Job, damit auch von Hand geänderte. Weggelassene oder zusätzliche Schritte, andere Handänderungen und Anweisungen kommen nicht mit. Dann ist
  `replacement.originalRouteChanged` `true`, und die Akte zeigt „Der Weg von 270061 - 1 war von Hand geändert“ mit Link.
- **F Fertiger Job zurück in die Produktion:** ablehnen und auf „Ersatz produzieren“ verweisen. Wieder öffnen hieße, dass `opus.job.finished` zweimal käme.

### 13. Umsetzung (nach Freigabe)
- **Kern** (Worktree `kern`): Migration (Spalten `route_level`, `fields`, `report_deviation`, Anweisungen an Job und Schritt, Vorgaben), Dienste zum Lesen, Prüfen und Speichern des
  Wegs, Verlegen, Umleiten mit Übernahme und ohne Pflichtgrund, Abweichungen, Laufzettel, Ereignisse.
- **Oberfläche** nach Admin-Design 4.20: Karte „Produktionsweg“, mehrere markierte Arbeitsgänge verlegen, Einrichtung (Stufe, Felder, Abschalten mit Verlegen).
- **Abnahme:** Bauplan §7, dazu Sammelform, gleichzeitiges Speichern und verbotene Direktaufrufe.

## 0.30 (Entwurf, 22.12.2026): festes Paket, Zweitwege entfallen

Entscheidung des Benutzers vom 22.12.2026 (G-F1/U-2 „festes Paket Ordo/Proba/Opus/Pecunia, Zweitwege entfallen“).
**Bricht Bestehendes.** Die Abschnitte 0.5 (Zuordnung), 0.12, 0.13, 0.13.1, 0.17, 0.19, 0.20 §2 und 0.23 unten bleiben als
Geschichte stehen; wo sie dem hier widersprechen, gilt 0.30.

**Neu**
- **Zählvertrag** (Ordo-Vertrag 1.44, 5.27): Opus antwortet auf `ordo.station_counts.collect` für seine Stationen. `todo` = an der
  Maschine dran (wartet und ist an der Reihe, in Arbeit, angehalten), `info` = kommt noch, `warn` = überfällig plus angehalten;
  `opus.metrics` ohne Zahl (`todo: null`). Dieselbe Abfrage wie `GET stations` (`StationReader::activeCounts`).
- **Recht `ld_opus.setup_view`** „Einrichtung ansehen“ (Ordo-Vertrag 1.46, 5.29.2): Die lesenden Routen der Einrichtung
  (`stations?inactive=1`, `station/{id}/log`, `routing-rules`, `routing-rule/{id}` und `/log`, `routing/conditions`,
  `routing/simulate`, `processes`, `process/{id}/log`, `setting-types`, `setting-type/{id}/log`, `job-kinds`) verlangen
  `ld_opus.setup_view` **oder** `ld_opus.viewer`. Schreiben bleibt bei `ld_opus.admin`. `routing/simulate` mit `jobId` und alle
  Arbeitsaufträge brauchen weiter `ld_opus.viewer`. `stations?inactive=1` zeigt mit `ld_opus.setup_view` alle Maschinen.
  Entity-Leserechte braucht der Schlüssel nicht (Ordo-Vertrag 1.50.1, 5.29.2 Punkt 6): Die Einrichtung liest nur über diese Routen.
  Kommt ein Zugriff über die Entity-API dazu, ergänzt Opus sie selbst (Subscriber auf `acl_role.written` und Migration).

- **Lesedienste** (Ordo-Vertrag 1.48, 5.31): Opus liest weder `ld_ordo_station` noch `ld_supplier` direkt, sondern
  `ordo.station_access::station()` und `supplierName` aus `ordo.position.target_changed`.

**Neues Verhalten**
- **Verpackung** (Station mit `shipping: true`) arbeitet immer je Position, so wie 0.19 §2 bei aktivem Ausgangskorb: `ready` wie
  jeder Schritt, `start`/`finish` in `allowedActions`, Prüfliste beim „Fertig“, Ordos Weg mit `forward`. „Fertig“ beendet den Job;
  `opus.step.finished` und `opus.job.finished` kommen wie bisher synchron nach dem Commit. Vecturas Ausgangskorb wird nicht mehr
  abgefragt. Bündeln, Versenden und Abholbereit macht nur Vectura.
- `opus.step.ready` kommt für einen Verpackungs-Schritt, sobald er dran ist, auch als erster Schritt eines neuen Jobs.
- Meldet Ordo eine Position versendet/zugestellt, schließt Opus den offenen Job wie bisher, ohne Ausnahme.
- `shipping` an der Station lässt sich jederzeit abwählen (keine Prüfung auf offene Sendungen mehr).
- **Zuordnung** Mitarbeiter ↔ Maschine kommt nur aus Ordos Dienst `ordo.station_access`. Fehlt er, ist er nicht eingerichtet
  oder wirft er (Fehler im Log), ist die Zuordnung leer; `visibility.hint` verweist auf die Arbeitsplätze in Ordo. Wer alle
  Stationen sieht (0.5, 0.22), bleibt gleich.

**Entfernte Routen**
- `GET shipping/order/{orderId}`
- `POST shipment-group/{groupId}/move`, `…/release`, `…/start`, `…/finish`, `…/pickup-ready`
- `GET station-assignments`, `PUT user/{userId}/stations`, `GET user/{userId}/stations/log`

**Entfernte Felder**
- `step.collect`, `queueItem.collect`
- `shipmentGroup` in allen Ereignissen `opus.*`
- `visibility.source` (`visibility` steht jetzt in `schema/admin-station.schema.json`)
- Fehler-Meta `groupId`, `shipping`, `vecturaErrors`, `missingSteps`, `userId`, `assignment`
- Schemas `admin-shipping.schema.json` und `admin-assignment.schema.json`

**Entfernte Ereignisse:** `opus.step.collect_waiting`, `opus.shipment.pickup_ready` (auch im Flow Builder)

**Entfernte Fehlercodes:** `OPUS__SHIPMENT_GROUP_NOT_FOUND`, `OPUS__SHIPMENT_GROUP_CHANGED`, `OPUS__SHIPMENT_GROUP_INCOMPLETE`,
`OPUS__SHIPPING_VIA_GROUP`, `OPUS__SHIPMENT_REPORT_FAILED`, `OPUS__USER_NOT_FOUND`, `OPUS__ASSIGNMENT_CHANGED`

**Protokoll:** neue Einträge `shipment.*` gibt es nicht mehr; alte bleiben in der Akte lesbar.

**Datenbank:** Migration `1796002600`, nur im destruktiven Teil: `ld_opus_job.shipment_group_id`, `ld_opus_shipment_group`,
`ld_opus_line_item_closed` und `ld_opus_station_user` entfallen. Bis dahin bleiben die Daten ungenutzt stehen.

## Stand und Verlauf

Stand: 2026-12-01 · Admin-API **0.1.1** gilt und ist umgesetzt (0.1 abgestimmt am 30.11.2026; 0.1.1: Fehlercode
`OPUS__STATION_NOT_FOUND`) für Fahrplan-Schritt 2: Stationen mit Zählern, Stationsansicht „wartet / in Arbeit /
fertig“, Start/Fertig, Job-Akte, Suche per Auftragsnummer.

**0.2 (Entwurf 01.12.2026, mit der Produktion abgestimmt am 01.12.2026)** für Fahrplan-Schritt 3: Stationen pflegen
(anlegen, ändern, sortieren, löschen ohne Schritte), Routing-Regeln pflegen, Bedingungstypen mit Auswahlhilfe für
den Regel-Editor, Simulator – auch mit einer noch nicht gespeicherten Regel und für einen vorhandenen Job zum
Vergleich. Nur erweitert, 0.1 bleibt gültig. 0.2 ist umgesetzt.

**0.3 (Entwurf 01.12.2026, mit der Produktion abgestimmt am 01.12.2026)** für Fahrplan-Schritt 4 und 5: Problem melden
(Schritt anhalten mit Grund-Code und freigeben), Schritte von Hand überspringen, hinzufügen, verschieben, Laufzettel
erzeugen. Neu am Schritt `blockReasonCode`, `blockedAt`, `blockedBy`, `skipReason`; am Job `revision`,
`allowedActions` und `ticket`. Kennzahlen kommen danach. Nur erweitert.

**0.4 (Entwurf 02.12.2026 vom Kern, noch nicht abgestimmt)** für Fahrplan 5: Kennzahlen (Durchlaufzeit je Station,
Termintreue, Halte nach Grund, Tageswerte) über eine neue lesende Route. Nur erweitert.

**0.5 (Entwurf 03.12.2026 vom Kern)**: Recht `ld_opus.metrics`, Zuordnung Mitarbeiter ↔ Station (Planer pflegt,
Sichtbarkeit vom Benutzer bestätigt), inaktive Flow-Vorlage „Problem melden“. Nur erweitert.

**0.6 (Entwurf 03.12.2026 vom Kern)**: Stand je Position für Ordo (KONZEPT E25) – Zeit und Akteur in allen Ereignissen,
Stand bei Start/Fertig an der Station, `customerActionRequired`, Abbruch bei Umleitung/Storno (`opus.job.cancelled`),
`JobStatusProvider` erweitert, neue Ereignisse `opus.step.ready`, `opus.step.skipped` und `opus.step.problem_reported`
(Flow-Vorlage „Problem melden“ hängt daran). Nur erweitert.

**0.7 (Entwurf 03.12.2026 vom Kern, vom Benutzer am 03.12.2026 freigegeben)**: Stations-Editor Stufe 1 (KONZEPT-STATIONEN) – Prozesse, Einstellungsarten,
Fähigkeiten/Vorgaben/Vorlagen an der Station, neue Regel-Aktionen, automatische Maschinenwahl je Prozess, Maschine von
Hand wählen. Regeln mit `addStation` usw. bleiben gültig. Einzige nicht nur erweiternde Änderung: `step.station` darf
`null` sein (Schritt ohne Maschine).

**0.8 (Entwurf 04.12.2026 vom Kern)**: Umleiten und Verschieben (N5) – vom aktuellen Schritt auf jede Station, mit
Grund-Code, Vorschau und Vorschlag für die nötigen Folgeschritte; Kennzeichen „verlässt den geplanten Weg“
(`offRoute`), Ereignis `opus.step.rerouted` für Ordo, „zurück zur Prüfung“ lose gekoppelt an Proba. Nur erweitert.

**0.8.1 (Nachtrag 04.12.2026 vom Kern, Wunsch Arbeitsplatz)**: Ziele für das Umleiten (`GET stations/targets`, alle
aktiven Stationen auch für Mitarbeiter mit Zuordnung) und `stationCounts.offRoute` („x umgeleitet“). Nur erweitert.

**0.9 (Entwurf 04.12.2026 vom Kern)**: „Einstellungen wie eine frühere Bestellung“ (N3) – Opus liest Mensuras
`repeatOf`, sucht den Job des Vorauftrags, übernimmt markierte Einstellungen (alles, was die Farbe bestimmt) und
bevorzugt dessen Maschine, beides vor den Regeln; `job.repeatOf` in der Akte, Kennzeichen in der Liste, Herkunft `repeat`. Nur erweitert.

**0.10 (Entwurf 05.12.2026 vom Kern)**: „Einstellung aus der Bestellung“ (N11) – Regelaktion `setSettingFromOrder`
(Optionsgruppe oder Material → Einstellung, optional `map`), Herkunft `rule` mit `orderSource`, im Ablauf `orderValue`
und die Gründe `unmapped`, `order_value_ignored`, `order_value_missing`; Laminat und Material ohne Regel je Wert. Nur erweitert.

**0.11 (Entwurf 05.12.2026 vom Kern)**: „Prüfliste“ (N9) – Prüfpunkte je Prozess (`checklist`, `checklistRequired`), Sollwerte
aus dem Job am Schritt (`step.checklist`, Stückzahl je Motiv eine Zeile), Haken beim „Fertig“, Abweichung als Halt `check_failed`
mit Vorschlag zum Umleiten, Fehler `OPUS__CHECKLIST_INCOMPLETE`. Nur erweitert.

**0.12 (Entwurf 05.12.2026 vom Kern, mit Vectura abgestimmt)**: „Sammelversand“ (N6a) – interne Positionen mit gleichem
Termin und gleicher Lieferadresse warten an „Versand“ aufeinander (Sendungsgruppen, an „Versand“ änderbar, Planer darf
trotzdem freigeben), „Versand fertig“ bzw. „Abholbereit“ je Gruppe mit Versandmeldung an Vectura. Paketschein (N6b) folgt
später. Nur erweitert.

**0.12.1 (Nachtrag 05.12.2026 vom Kern, vom Benutzer freigegeben)**: „Klartext“ – `setSettingFromOrder` setzt bei einer
Einstellung vom Typ text den Namen aus der Bestellung, sonst den Namen aus dem Vokabular (Mensura), sonst den Schlüssel;
die Texte der Gründe nennen Namen statt Schlüssel. Form unverändert.

**0.13 (Entwurf 06.12.2026 vom Kern, vom Benutzer entschieden, mit Ordo abgestimmt)**: „Verpacken und Versand an einer
Station“ (N6c) – die Sammelstation heißt „Verpackung“, „Verpacken beginnen“ je Gruppe, Prüfliste je Position im Dialog
„Versand fertig“/„Abholbereit“, Teilmengen (der Rest kommt in eine neue Gruppe). Ereignisse nur um
`shipmentGroup.lineItems` (Menge je Position, für Vectura) ergänzt, Positionsstatus unverändert. Nur erweitert.

**0.13.1 (Nachtrag 06.12.2026 vom Kern, R21-2)**: „Versandart wechseln“ – wechselt die Bestellung nachträglich zwischen
Abholung und Versand, die Versandart oder die Lieferadresse, werden offene Sendungen aktualisiert und neu bewertet;
neues Protokoll `shipment.regrouped`. Form unverändert.

**0.14 (Entwurf 06.12.2026 vom Kern, vom Benutzer freigegeben: o24-1 a, o25-1 b, o25-2 a; Zähler nach Empfehlung o26-1 a)**:
„Nummernschema und Reklamation“ – Jobnummer `[ART[n]_]<Best.-Nr.> - <Pos.>`, getrennte Felder `baseNumber`, `kind`,
`counter`, `version`, `complaintId`; Einstellung „Job-Arten“; „Ersatz produzieren“ (ND-Job); REKLA_-Job aus Ordos
Reklamation mit eigener Sendungsgruppe; Suche nach Grundnummer. Nur erweitert; die Schreibweise bestehender Jobnummern
ändert sich einmalig per Migration.

**0.15 (Entwurf 07.12.2026 vom Kern, noch nicht freigegeben)**: „Druckangaben“ – Mensuras `print` {sides, white,
whiteOrder} wörtlich als Regelbedingung `print` und als `lineItem.print` in Warteschlange, Suche und Akte; Bezug
„wie 10042 - 1“ (`repeatOf.reference`, `position` notfalls aus Mensura). Fehlt `print`, bleibt alles wie bisher. Nur erweitert.

**0.16 (Entwurf 07.12.2026 vom Kern, o26-3 a, o26-4 a)**: „Protokoll in Seiten“ – `log` der Akte höchstens 50 Einträge mit
`logTotal`/`logCursor`, ältere über `job/{jobId}/log`; Verschieben einer Sendung verlangt `ld_opus.worker`.

**0.17 (Entwurf 10.12.2026 vom Kern, R-OD-1 a vom Benutzer)**: „Sendung wartet auf Druckpositionen ohne Job“ – eine
Sendung bleibt `collecting`, solange eine interne Druckposition derselben Bestellung (Termin, Adresse) noch keinen Job
hat; `shipmentGroup.pendingPositions`, `groupBrief.pending`, `total` zählt sie mit; Protokoll `shipment.pending_changed`;
in Gruppen mit origin `release` kommen keine Jobs mehr automatisch. Form nur erweitert.

**0.18 (Entwurf 13.12.2026 vom Arbeitsplatz, Ordo-Vertrag 1.22)**: „Stationen Stufe 2“ – Opus meldet seine Schritte an Ordos
Auftragsweg (`ordo.position_path.collect`) und führt Weiterleiten, Zurück, Verschieben, Überspringen aus
(`ordo.position_path.execute`); Anhalten durch Ordo als `ordo_hold`; Neustart desselben Jobs ab RIP nach einer Anfrage an die
Datenprüfung; Job zum Wareneingang; „Problem melden“ mit `holdJob`; Stationstyp `opus.station` von Opus selbst; Oberfläche
„Maschinen und Arbeitsschritte“. Nur erweitert.

**0.19 (Entwurf 13.12.2026 von der Hauptsitzung, Vectura Stufe 4 / Ordo-Vertrag 1.24 §5.15.12)**: „Verpackung je Position“ –
Ist Vecturas Ausgangskorb aktiv, sammelt die Verpackung (Station mit Code `shipping`) nicht mehr: Quittieren beendet den Job,
keine Sendungsgruppe, kein „Versand fertig“/„Abholbereit“, keine Meldung an Vectura. Ohne Ausgangskorb alles wie 0.18.
Keine neuen Felder, keine Migration.

**0.20 (Entwurf 13.12.2026 vom Kern, Auftrag der Hauptsitzung, vom Benutzer freigegeben; Ordo-Vertrag 1.25)**: `opus.job.created`
meldet die Stückzahl des neuen Jobs (`quantity`, für Ordos Nachkalkulation von „Ersatz produzieren“). Ausgangskorb aus: Ein
Verpackungs-Schritt ohne Sendungsgruppe kommt vor „Fertig“ bzw. Ordos `forward` in eine Gruppe (0.19 §4 ergänzt). Nur erweitert.

**0.21 (Entwurf 14.12.2026 vom Arbeitsplatz, Stationen Stufe 6, E7)**: „Sammelformen“ – Jobs derselben Bestellung mit gleichem
Material und Laminat (Mensura-Schnappschuss) an der Maschine (meist RIP) zu einer Sammelform `SF[n]_<Best.-Nr.>` zusammenfassen
(Vorschlag `station/{id}/gang-candidates`, Mitarbeiter entscheidet), gemeinsam starten/fertig melden (`gang/{id}/start|finish`),
je Position lösen; Flächenanteil `share` für die Nachkalkulation, `gang` in Akte, Warteschlange, Stand je Position und allen
`opus.*`; Ordos `forward` wirkt auf die ganze Sammelform an der Maschine. Nur erweitert.

**0.22 (Entwurf 15.12.2026 vom Arbeitsplatz, U1)**: Wer Opus nur ansehen darf, sieht alle Stationen lesend (Abschnitt 0.22).

**0.23 (Entwurf 15.12.2026 von der Hauptsitzung, S-OP-2 a, Testtag-Befund 15.12.; Ordo-Vertrag 1.35)**: Zuordnung Mitarbeiter ↔
Station aus den **Ordo-Arbeitsplätzen** über Ordos Lesedienst `ordo.station_access`; die Opus-Tabelle gilt nur noch ohne Ordo
(oder solange Ordo keine Arbeitsplätze eingerichtet hat). `visibility.source`, `assignmentsResponse.source`. Nur erweitert.

**0.24 (Entwurf 15.12.2026 von der Hauptsitzung, Testtag A6)**: Sammelform nur bei gleicher Weiterverarbeitung (Prozesse der
offenen Folgeschritte); Vorschlag und Prüfung beim Anlegen/Hinzufügen enger, sonst 422 mit Grund. Keine neuen Felder.

**0.25 (Entwurf 16.12.2026 von der Hauptsitzung, Entscheidung des Benutzers 16.12., Testtag A6)**: Sammelformen auch **über
mehrere Bestellungen**. Die Bedingung „gleiche Bestellung“ (0.21 §2 Nr. 2) entfällt; Material, Laminat und Weiterverarbeitung
bleiben Pflicht. Neu `gang.orders[]`, `suggestions[].orders[]`, `openGangs[].orders[]`; `order` bleibt (Leitbestellung). Nummer
`SF[n]_<Leit-Best.-Nr.>+` für gemischte Sammelformen. Keine neuen Ereignisse, keine Migration.

**0.26 (Entwurf 16.12.2026 von der Hauptsitzung, Testtag L6, Entscheidung des Benutzers 16.12.)**: Schalter „Sammelformen an
dieser Station“ (`station.gangs`). Nur dort gibt es „Sammelform bilden“ und Vorschläge; Anlegen/Hinzufügen an anderen Stationen
→ 422. Vorbelegung per Migration: Stationen von Pflicht-Prozessen außer Versand. Neues Feld, engere Prüfung, keine Ereignisse.

**0.27 (Entwurf 16.12.2026 von der Hauptsitzung, Entscheidung des Benutzers 16.12.)**: Andere Weiterverarbeitung verhindert
keine Sammelform mehr (0.24 zurückgenommen), sie gibt nur einen Hinweis in `warnings[]`. Vorschläge wieder nach Material +
Laminat. Keine neuen Felder.

**0.28 (Entwurf 20.12.2026 von der Hauptsitzung, Testtag T20-O1)**: Die Karte in der Warteschlange zeigt die Einstellungen
des Schritts an dieser Maschine (z. B. Schnittart am Plotter): neues Feld `queueItem.settings`. Nur erweitert.

**0.29 (Entwurf 20.12.2026 von der Hauptsitzung, W2/W3, Entscheidung des Benutzers 20.12.)**: Laufzettel zusätzlich mit
Strichcode (Code 128, Jobnummer); Scannen an der Station schließt den Arbeitsgang ab; `JobStatusProvider::findByCode` für Ordos
Suche (W1); `entry.remaining` mit offenen Arbeitsgängen und geschätzter Dauer für Ordos Termin-Ampel (W3). Nur erweitert.

Ungültige Bodies (falscher Typ, zu langer Text) lehnt der Controller mit Shopwares Standardfehler 400
`FRAMEWORK__INVALID_REQUEST_PARAMETER` ab; fachliche Prüfungen beim Speichern kommen als 422
`OPUS__VALIDATION_FAILED` mit `meta.errors` (Pfad + Satz je Feld).

## Admin-API (Kern ↔ Arbeitsplatz)
Der Kern liefert Dienste (Statuswechsel der Schritte mit Protokoll, Routing und Simulator, Laufzettel,
Ereignisse `opus.*`), der Arbeitsplatz stellt die Routen unter `/api/_action/ld-opus/…` bereit, prüft die Rechte
`ld_opus.*` und baut die Oberfläche. Preise, EK und Marge kommen in keiner Antwort vor (Schemas geschlossen).
Jede Aktion schickt `expectedStatus` mit; passt er nicht mehr, antwortet der Server 409 mit der aktuellen Akte.

| Datei | Inhalt |
|---|---|
| `admin-api.yaml` | Routen: Stationen, Liste einer Station, Job-Akte, Suche, Schritt starten, Schritt fertig melden; 0.2: Station anlegen/ändern/löschen/sortieren, Routing-Regeln, Bedingungstypen, Simulator; Rechte |
| `schema/admin-station.schema.json` | Station mit Zählern (wartet, in Arbeit, blockiert, heute fertig, kommt noch, überfällig); 0.2: `inDefaultRoute`, `inUse`, Bodies zum Anlegen, Ändern, Sortieren; 0.8.1: `stationTargetsResponse`, `stationCounts.offRoute`; 0.30: `visibility` (vorher `admin-assignment`) |
| `schema/admin-routing.schema.json` | 0.2: Regel (Bedingungen, Aktionen, lesbare Kurzform), Bodies, Bedingungstypen mit Auswahlhilfe, Simulator (Anfrage mit Entwurf, Route, Ablauf je Regel); 0.10: Aktion `setSettingFromOrder`, `orderValue` im Ablauf |
| `schema/admin-queue.schema.json` | Listenanfrage, Liste einer Station in Spalten, Listeneintrag; 0.8: `offRoute` am Eintrag; 0.9: `repeatOf` am Eintrag |
| `schema/admin-job.schema.json` | Job-Akte: Position (ohne Preise), Termin/Ampel/Express, Schritte mit Herkunft (Route/Regel/Hand), erlaubte Aktionen, Protokoll; Suchergebnis; 0.8: `offRoute`, `reroute` am Schritt, Herkunft `reroute`, Vorschau `reroutePlan`; 0.9: `repeatOf` |
| `schema/admin-action.schema.json` | Bodies „Start“ und „Fertig“, Fehler mit Codes `OPUS__*`; 0.8: `stepReroute`, `stepReroutePreview`; 0.11: `stepFinish.checklist`, `stepBlock.checkKeys`, `OPUS__CHECKLIST_INCOMPLETE` |
| `schema/admin-metrics.schema.json` | 0.4 (Entwurf): Kennzahlen – Durchlaufzeit je Station, Termintreue, Halte nach Grund, Tageswerte |
| `schema/events.schema.json` | 0.6: Werte der Ereignisse `opus.*` (für Ordo, Proba, Flow Builder); 0.8: `opus.step.rerouted` |
| `schema/job-status.schema.json` | 0.6: Stand je Position aus `JobStatusProvider`; 0.7: `currentProcess`; 0.7.1: `blocked.stationId` nullable; 0.8: `offRoute` |
| `schema/admin-process.schema.json` | 0.7: Prozesse, Bodies, Maschinenwahl (Gründe, Kandidaten); 0.11: Prüfliste `checklist`, `checklistRequired` |
| `schema/admin-setting.schema.json` | 0.7: Einstellungsarten, Werte, Fähigkeiten, Vorgaben, Vorlagen, Einstellung am Schritt mit Herkunft; 0.9: `repeat`, Herkunft `repeat`; 0.10: `orderSource` |
| `fixtures/checks.json` | Welcher Beispielfall gegen welches Schema geprüft wird (`.github/scripts/check-contract.py`, läuft in der CI); jeder neue Beispielfall braucht hier einen Eintrag |
| `fixtures/` | Beispielfälle als **Sollergebnis**. Die Produktion muss sie liefern, der Arbeitsplatz nutzt sie als Testdaten, solange die Produktion fehlt |

## Beispielfälle

0.3 (`fixtures/admin/v03/`): Laminieren angehalten, weil Material fehlt (`job-blocked-material.json`, Body
`step-block-request.json`), Freigeben (`step-unblock-request.json`), 409 bei Halt durch Datentausch
(`conflict-blocked-by-exchange.json`), Überspringen (`step-skip-request.json`), Schritt „Schneiden (Hand)“ von Hand
hinzugefügt (`job-add-step-request.json` → `job-manual-steps.json`), Verschieben (`step-move-request.json`), 409 bei
veraltetem Stand (`conflict-job-changed.json`), Laufzettel mit Auftragsblatt (`ticket.json`).

Die Beispielfälle aus 0.1 (`job-*.json`, `queue-laminieren.json`, `conflict-step-already-started.json`) zeigen seit
0.3 die Aktionen, die der Kern heute ohne Rechte berechnet (`StepFlow::allowedActions`/`jobActions`), also auch
`block`, `skip`, `move` und am Job `revision`, `allowedActions`, `ticket` – so, wie ein Benutzer mit allen Rechten
sie bekommt.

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
| `station-create-request.json` | 0.2: neue Station „Rollenschneider“ (RS), nur über Regeln in der Route |
| `station-in-use.json` | 0.2: 409 Laminieren löschen – 124 Arbeitsschritte und eine Regel nennt die Station, bitte deaktivieren |
| `routing/rules.json` | 0.2: drei Regeln – Freiform → Plotter statt Hand, Laminat ≠ ohne → Laminieren (beide Priorität 10), Express → Priorität 20 |
| `routing/rule-create-request.json` | 0.2: neue Regel „Großformat ab 1500 mm → Hinweis an Druck“ (Kalkulation UND Format) |
| `routing/rule-invalid.json` | 0.2: 422 – Option ohne Wert, Aktion ohne Station; je Feld Pfad und Satz |
| `routing/rule-log.json` | 0.2: Protokoll der Regel „Laminat ≠ ohne“: angelegt, später Priorität 0 → 10 |
| `routing/conditions.json` | 0.2: sechs Bedingungstypen mit Hilfe, Auswahlhilfe aus vorhandenen Jobs |
| `routing/simulate-request-folie.json` / `routing/simulate-folie.json` | 0.2: Beispiel aus KONZEPT 2 → DP, RIP, DR, LA (Regel), SP (Regel, Hinweis), VP, VS; Express-Regel greift nicht |
| `routing/simulate-request-draft.json` / `routing/simulate-draft.json` | 0.2: Folie 1600 × 700 mm matt, rechteckig, Express, mit Entwurf „Großformat“: Hinweis an Druck, Laminieren schon drin (nur Hinweis), Priorität 20 |

In 0.2 gehören Laminieren und Schneiden (Plotter) nicht zur Standard-Route (`inDefaultRoute: false`); sie kommen nur
über die Regeln in die Route. So entstehen die Routen der Beispiel-Jobs.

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

### 0.2 (mit der Produktion abgestimmt)
So hat die Produktion die Dienste gebaut (Stand 01.12.2026). `StationService` und `ChangeLog` liegen in
`Lohndruckerei\Opus\Service`, die Routing-Dienste in `Lohndruckerei\Opus\Routing`. `RoutingEngine` bleibt schlank
(Routing beim Anlegen eines Jobs), Katalog und Simulator sind eigene Dienste.

| Dienst | Route | Ergebnis |
|---|---|---|
| `StationService::create(array $data, Context)` / `::update(string $id, array $data, Context)` | `POST station`, `PATCH station/{id}` | `station`; 422 `OPUS__VALIDATION_FAILED` mit `meta.errors`, 404 `OPUS__STATION_NOT_FOUND` |
| `StationService::delete(string $id, Context)` | `DELETE station/{id}` | – ; mit Schritten oder in einer Regel genannt 409 `OPUS__STATION_IN_USE` (`meta.stepCount`, `meta.rules`) |
| `StationService::order(array $stationIds, Context)` | `POST stations/order` | `stationsResponse` (mit inaktiven); fehlende, unbekannte oder doppelte IDs → 422 (`path: stationIds`) |
| `ChangeLog::entries(ChangeLog::STATION \| ChangeLog::ROUTING_RULE, string $id)` | `GET station/{id}/log`, `GET routing-rule/{id}/log` | `changeLogResponse` |
| `RoutingRuleService::list(Context)` | `GET routing-rules` | `rulesResponse` |
| `RoutingRuleService::get/create/update/delete(…, Context)` | `routing-rule[/{id}]` | `rule` mit `summary`; 422 mit Pfaden, 404 `OPUS__RULE_NOT_FOUND`, 409 `OPUS__RULE_CHANGED` mit `meta.rule` (`expectedUpdatedAt` sekundengenau) |
| `RoutingConditionCatalog::conditions(Context)` | `GET routing/conditions` | `routingConditionsResponse` (`vocabulary` aus Jobs, `source` jobs bzw. none) |
| `RoutingSimulator::simulate(array $request, Context)` | `POST routing/simulate` | `simulateResponse`; ungültiger Entwurf → 422 mit Pfaden `draftRule/…` |

`StationReader` liefert `inDefaultRoute`, `inUse` und `dataCheck`; `JobReader::queue` liefert `blockReason` je Eintrag.

Jede Änderung an Stationen und Regeln wird protokolliert (wer, wann, alt/neu), wie die Statuswechsel. Der
Controller prüft `ld_opus.admin` für alles Schreibende, `ld_opus.viewer` fürs Lesen und den Simulator.

## Abgestimmte Punkte (0.2)
1. **Dienstnamen und -grenzen** wie in der Tabelle oben.
2. **Entwurf im Simulator** (`draftRule`): ersetzt die Regel gleicher `id`; ohne `id` kommt er neu dazu; markiert
   mit `draft`.
3. **`reason`-Codes im Ablauf** (`unknown_station`, `not_in_route`, `already_in_route`, `note_added` – angewendet,
   nur Hinweis –, `replacement_unknown`, `empty_note`, `missing_value`, `unknown_action`), dazu `info` in der Sprache
   des Benutzers.
4. **`summary`** liefert die Produktion in der Sprache des Benutzers; Anzeige der Schlüssel aus `vocabulary`, sonst
   der Schlüssel selbst.
5. **`vocabulary`** vorerst nur aus den Konfigurationen vorhandener Jobs (`source: jobs`), läuft ohne Mensura;
   Mensura als zweite Quelle ist eine spätere Erweiterung.
6. **`expectedUpdatedAt`** gegen gleichzeitiges Bearbeiten einer Regel (409 `OPUS__RULE_CHANGED`).
7. **Löschen von Stationen** nur ohne Arbeitsschritte und ohne Regel, die sie nennt (`inUse`), sonst 409 mit
   `meta.stepCount` und `meta.rules`; dann deaktivieren.
8. **Benutzer ↔ Station** („Mitarbeiter sehen nur ihre Stationen“) ist nicht in 0.2, eigener Schritt später.
9. **Datenprüfung** (Wunsch der Produktion): `dataCheck` an der Station, höchstens eine (sonst 422). Diesen Schritt
   erledigt Proba bei der Übergabe; der interne `code` (`data_check`) bleibt außerhalb des Vertrags.
10. **Änderungsprotokoll** für Stationen und Regeln in einer eigenen Tabelle, lesbar über `station/{id}/log` und
    `routing-rule/{id}/log`.
11. **Angehaltene Schritte schon vor „Problem melden“:** Der Datentausch mit Proba hält Schritte an (`blocked`,
    `blockReason` z. B. „Klärung Datentausch“, Job `blocked`, `allowedActions` leer). Spalte `blocked` der Liste und
    `blockReason` sind damit gefüllt; der Listeneintrag hat dafür neu das optionale Feld `blockReason`. Neue
    Protokoll-Aktionen: `step.blocked`, `step.unblocked`, `step.block_reason`, `exchange.requested|declined|accepted|completed`
    (Akteur `integration` „Proba“).

Umsetzung erst nach Freigabe durch den Benutzer; der Vertrag geht wie üblich zuerst nach `main`.

## 0.3 (mit der Produktion abgestimmt)

### Routen und Rechte
| Route | Recht | Zweck |
|---|---|---|
| `POST step/{id}/block` | `ld_opus.worker` | Problem melden: laufender oder wartender Schritt, der dran ist → `blocked` mit Grund-Code |
| `POST step/{id}/unblock` | `ld_opus.worker` | Problem gelöst → Status vor dem Anhalten; nicht bei Datentausch (409 `OPUS__STEP_BLOCKED_BY_EXCHANGE`) |
| `POST step/{id}/skip` | `ld_opus.planner` | wartenden Schritt überspringen, Grund Pflicht |
| `POST job/{id}/steps` | `ld_opus.planner` | Schritt von Hand hinzufügen (`origin: manual`), `expectedRevision` |
| `POST step/{id}/move` | `ld_opus.planner` | wartenden Schritt verschieben, `expectedRevision` |
| `POST job/{id}/ticket` | `ld_opus.worker` | Laufzettel erzeugen; Herunterladen über Shopwares Dokument-Route (`document:read` in der Rolle worker) |

### Dienste
| Dienst | Route | Ergebnis |
|---|---|---|
| `StepService::block(string $stepId, string $expectedStatus, string $reasonCode, ?string $note, Context)` | `step/{id}/block` | `job`; 409 wie start/finish, 422 bei `other` ohne Hinweis |
| `StepService::unblock(string $stepId, string $expectedStatus, ?string $note, Context)` | `step/{id}/unblock` | `job`; 409 `OPUS__STEP_BLOCKED_BY_EXCHANGE` |
| `StepService::skip(string $stepId, string $expectedStatus, string $reason, Context)` | `step/{id}/skip` | `job` |
| `StepService::add(string $jobId, string $stationId, int $position, ?string $note, int $expectedRevision, Context)` | `job/{id}/steps` | `job`; 409 `OPUS__JOB_CHANGED`, 422 Position/Station |
| `StepService::move(string $stepId, int $position, int $expectedRevision, Context)` | `step/{id}/move` | `job`; wie add |
| `JobTicketService::generate(string $jobId, Context)` | `job/{id}/ticket` | `ticket` (wie heute, dazu `createdAt`, `createdBy`) |

`JobReader::job` liefert zusätzlich `revision`, `ticket` (letzter Laufzettel), `allowedActions` am Job und die neuen
Felder am Schritt. `allowedActions` berechnet die Produktion weiter ohne Rechte; der Controller filtert
(`worker`: start, finish, block, unblock, ticket; `planner`: skip, move, addStep).

### Abgestimmte Punkte (0.3)
1. **Problem auch am wartenden Schritt**, wenn er dran ist (z. B. Material fehlt schon vor dem Start); am noch nicht
   dranen Schritt nicht (409 `OPUS__STEP_NOT_READY`). block an einem schon angehaltenen Schritt → 409
   `OPUS__STEP_STATUS_CHANGED`.
2. **Freigeben durch `worker`**; unblock stellt den Status vor dem Anhalten wieder her (`waiting` oder `in_progress`).
3. **Grund-Codes** `data_error`, `material_missing`, `misprint`, `machine_defect`, `other` (Hinweis Pflicht);
   `exchange` setzt nur der Datentausch. `blockReason` ist der lesbare Text in der Sprache dessen, der meldet:
   „<Grund>“ bzw. „<Grund>: <Hinweis>“, z. B. „Material fehlt: Rolle leer“. Ein Datentausch an einem wegen eines
   Problems angehaltenen Schritt ändert nichts; eine Ablehnung gibt ihn dann auch nicht frei.
4. **`revision` am Job** steigt bei jeder Schrittänderung (auch durch Proba oder die Automatik); geprüft wird er nur
   bei add und move. skip/block/unblock arbeiten mit `expectedStatus` wie start/finish.
5. **Fest sind alle Schritte, die nicht mehr warten** (`done`, `skipped`, `in_progress`, `blocked`): kein skip/move;
   add und move nur hinter den letzten davon, sonst 422. skip am Schritt, der dran ist → der nächste ist dran;
   Überspringen des letzten offenen Schritts → Job `done` und `opus.job.finished`.
6. **Laufzettel**: jeder Aufruf erzeugt einen neuen (Nachdruck), die Akte zeigt den letzten; Herunterladen über
   Shopwares `GET /api/_action/document/{documentId}/{deepLinkCode}`, keine eigene Datei-Route. `document:read`
   gehört zur Rolle `ld_opus.worker` (Arbeitsplatz).
7. **Ereignis `opus.step.blocked`** trägt zusätzlich `blockReasonCode` (in `getValues()['opus']`), damit der Flow
   Builder z. B. nur bei `material_missing` den Einkauf benachrichtigt.

Umsetzung erst nach Freigabe durch den Benutzer; der Vertrag geht zuerst nach `main`. Die Produktion braucht dafür
eine Migration (Felder am Schritt und `revision` am Job).

## 0.4 (Entwurf 02.12.2026 vom Kern, noch nicht mit dem Arbeitsplatz abgestimmt)

Kennzahlen für Fahrplan 5: Durchlaufzeit je Station. Nur eine neue lesende Route, nichts Bestehendes ändert sich.

### Route, Recht, Dienst
| Route | Recht | Dienst | Ergebnis |
|---|---|---|---|
| `GET metrics?from=&to=` | `ld_opus.viewer` | `MetricsService::summary(?string $from, ?string $to, Context)` | `metricsResponse`; 422 bei ungültigem Zeitraum |

`from`/`to` sind Daten (`YYYY-MM-DD`); fehlt eines, gilt: `to` = heute, `from` = `to` − 29 Tage. Ein Datum in
falscher Form lehnt der Controller mit 400 ab; fachlich ungültig (from nach to, mehr als 366 Tage) → 422 vom Dienst.

### Vorschlag des Kerns (zum Abstimmen)
1. **Zeitraum in ganzen Tagen**, Europe/Berlin, von `from` 00:00 bis `to` 24:00. Gezählt wird ein Schritt, wenn er im
   Zeitraum fertig (`finishedAt`) bzw. übersprungen wurde (Protokoll `step.skipped`), ein Job, wenn er im Zeitraum
   `done` wurde, ein Halt, wenn er im Zeitraum begann (Protokoll `step.blocked`).
2. **Wartezeit** = `waitingSince` (dran) bis Start, **Bearbeitungszeit** = Start bis Fertig. Bei „Fertig“ ohne
   „Start“ (auch Proba bei der Datenprüfung) ist die Bearbeitungszeit unbekannt: Der Schritt zählt in `finished` und
   `finishedWithoutStart`, aber nicht in `waitTime`/`workTime`. Halte während der Arbeit zählen in die Bearbeitungszeit.
3. **Durchlaufzeit des Jobs** = angelegt bis fertig (Zeit im Haus). **Pünktlich** = fertig am Termin (`dueAt`, Tag in
   Europe/Berlin) oder davor; Jobs ohne Termin stehen in `withoutDueDate` und zählen nicht in `onTimeRate`.
4. **Halte**: Dauer von `step.blocked` bis zum nächsten `step.unblocked` desselben Schritts. Noch offene Halte zählen
   bis jetzt (bzw. bis zum Ende des Zeitraums, wenn der in der Vergangenheit liegt). Ältere Halte ohne Grund-Code
   (vor 0.3, nur Datentausch) zählen als `exchange`.
5. **Werte**: Dauern in ganzen Sekunden; Mittel, Median und 90 %-Wert (Rang-Methode), `null` ohne Werte. Die
   Oberfläche formatiert (z. B. „1 h 30 min“).
6. **Stationen**: alle aktiven nach `position`, dazu inaktive mit Werten im Zeitraum. `blockReasons` nach Anzahl,
   dann Dauer. `days` hat einen Eintrag je Tag, auch ohne Werte.
7. **Nur aus vorhandenen Daten**, keine neue Tabelle und keine Migration. Schritte vor 0.3 haben teils kein
   `waitingSince`; sie fehlen dann in `waitTime`.

### Rückmeldung des Arbeitsplatzes (02.12.2026, in Schema und Beispielfall eingetragen)
Punkte 1–7 passen so. Ergänzt, damit die Seite ohne eigene Rechnerei auskommt:

8. **`throughTime` je Station** = dran (`waitingSince`) bis Fertig, für alle fertigen Schritte mit `waitingSince`,
   auch „Fertig“ ohne „Start“. Das ist die Kennzahl „Durchlaufzeit je Station“ aus dem Fahrplan; `waitTime` und
   `workTime` bleiben als Aufteilung, wo „Start“ gemeldet wurde (bei Datenprüfung und Versand sonst nie ein Wert).
9. **`days[].onTime` / `days[].late`** für ein Diagramm der Termintreue je Tag (Rest = ohne Termin).
10. **`jobs.express`** bekommt wie `jobs` auch `withoutDueDate` und `onTimeRate`.
11. **Kein Filter nach Station und kein Vergleichszeitraum in der Route**: Die Antwort enthält alle Stationen, die
    Oberfläche filtert selbst; für „Vorwoche“ ruft sie die Route ein zweites Mal auf. **Keine Werte je Person**
    (wer wie schnell arbeitet) – bewusst nicht im Vertrag; käme nur nach Entscheidung des Benutzers dazu.

Offen für den Benutzer: Recht `ld_opus.viewer` (Annahme, Empfehlung des Arbeitsplatzes: so lassen, weil keine
Preise und keine Werte je Person enthalten sind) oder `ld_opus.planner` bzw. ein eigenes Recht.

Entschieden am 03.12.2026: eigenes Recht `ld_opus.metrics` (siehe 0.5); Median und 90 %-Wert bleiben (Rang-Methode).

Beispielfall: `fixtures/admin/v04/metrics-woche.json` (Woche 24.–30.11.2026 mit den 8 Stationen aus `stations.json`),
`fixtures/admin/v04/metrics-invalid-period.json` (422).

## 0.5 (Entwurf 03.12.2026 vom Kern, nach den Entscheidungen des Benutzers vom 03.12.2026)

> **0.30:** Die Zuordnung in Opus (Routen, Tabelle, Reiter „Mitarbeiter“) ist entfallen; sie kommt nur aus Ordo.

Drei Dinge, nur erweitert: Recht für die Kennzahlen, feste Zuordnung Mitarbeiter ↔ Station, Flow-Vorlage „Problem
melden“. Löst 0.2 Punkt 8 und 0.1 Punkt 8 ab.

### Recht `ld_opus.metrics`
`GET metrics` prüft `ld_opus.metrics` statt `ld_opus.viewer` (Entscheidung des Benutzers). Das Recht setzt
`ld_opus.viewer` voraus und steht im Arbeitsplatz unter den zusätzlichen Rechten (`acl/index.js`). Die Kennzahlen
filtert die Zuordnung nicht: Wer `metrics` hat, sieht alle Stationen.

### Zuordnung Mitarbeiter ↔ Station
Der Planer (`ld_opus.planner`) ordnet jeden Mitarbeiter fest einer oder mehreren Stationen zu (Entscheidung des
Benutzers; nicht „Meine Stationen“ per `user_config`).

| Route | Recht | Dienst (Kern) | Ergebnis |
|---|---|---|---|
| `GET station-assignments` | `ld_opus.planner` | `StationAssignmentService::list(Context)` | `assignmentsResponse` |
| `PUT user/{userId}/stations` | `ld_opus.planner` | `StationAssignmentService::set(string $userId, array $stationIds, array $expectedStationIds, Context)` | `assignmentUser`; 404 `OPUS__USER_NOT_FOUND`, 409 `OPUS__ASSIGNMENT_CHANGED` (`meta.assignment`), 422 unbekannte Station |
| `GET user/{userId}/stations/log` | `ld_opus.planner` | `ChangeLog::entries(ChangeLog::USER_STATIONS, $userId)` | `changeLogResponse` |

**Wer was sieht – vom Benutzer am 03.12.2026 bestätigt (Fragenkatalog Opus-Entwicklung Nr. 3, Option c), so gebaut:**
1. Wer `ld_opus.planner` oder `ld_opus.admin` hat, Shopware-Administrator ist oder ohne Admin-Benutzer aufruft
   (Integration, Automatik), sieht **alle** Stationen (`visibility.mode: all`).
   **Ab 0.22** auch, wer Opus nur ansehen darf (`ld_opus.viewer` ohne `ld_opus.worker`): alle Stationen, nur lesend.
2. Alle anderen sehen in `GET stations` **nur ihre zugeordneten** Stationen (`mode: assigned`).
3. **Ohne Zuordnung keine Station**, dafür `visibility.hint` „Noch keiner Station zugeordnet – bitte an den Planer
   wenden.“ (in der Sprache des Benutzers). Die Oberfläche zeigt den Satz als leeren Zustand.
4. An fremden Stationen arbeitet nur, wer alle sieht: `POST station/{id}/queue` und `step/{id}/start|finish|block|unblock`
   an einer nicht zugeordneten Station → 403 `OPUS__STATION_NOT_ASSIGNED` (`meta.stationId`). Akte (`job/{id}`), Suche,
   Laufzettel, Regeln und Simulator bleiben mit `ld_opus.viewer` lesbar; in der Akte fehlen an fremden Stationen
   `start`, `finish`, `block`, `unblock` in `allowedActions` (der Kern lässt sie weg, weil die Zuordnung Daten und kein
   Recht ist; der Controller filtert weiter nur nach Rechten).
5. `skip`, `move`, `addStep` (Planer) und die Pflege (Admin) sind von der Zuordnung nicht betroffen.

Dienste dazu im Kern (`Lohndruckerei\Opus\Service`):

| Dienst | Zweck |
|---|---|
| `StationAccess::visibility(Context)` | `visibility` für `GET stations`; `StationReader::withCounts` filtert damit und hängt `visibility` an |
| `StationAccess::visibleStationIds(Context): ?array` | `null` = alle, sonst die zugeordneten IDs |
| `StationAccess::assertStation(string $stationId, Context)` | 403 `OPUS__STATION_NOT_ASSIGNED`; aufgerufen in `JobReader::queue` und `StepService::start/finish/block/unblock` |

Regeln:
- Tabelle `ld_opus_station_user` (`station_id`, `user_id`, `created_at`, `created_by_user_id`), Fremdschlüssel auf die
  eigene Station und Shopwares `user`, beide `ON DELETE CASCADE`.
- Benutzer in der Liste: aktive und inaktive Admin-Benutzer, die `ld_opus.viewer` über eine Rolle haben oder
  Administrator sind. `seesAll` wie Regel 1.
- Jede Änderung im Änderungsprotokoll (`ld_opus_change_log`, `subject_type` `user_stations`, `subject_id` = Benutzer,
  `action` `updated`, alt/neu `stationIds` und `stations` = Namen), lesbar über `user/{userId}/stations/log`. Ohne
  Änderung (gleiche Menge) kein Eintrag und kein 409.
- Inaktive Stationen dürfen zugeordnet bleiben; `GET stations` zeigt sie wie bisher nur mit `?inactive=1`.

### Flow-Vorlage „Problem melden“
Der Kern liefert per Migration einen **inaktiven** Flow „Opus: Problem gemeldet → Kundenservice“ auf dem vorhandenen
Ereignis `opus.step.blocked` mit, dazu einen eigenen Mail-Template-Typ `ld_opus_problem_reported` mit Vorlage (de-DE,
en-GB). Aktion „E-Mail versenden“ an die Shop-E-Mail aus den Grundeinstellungen (Empfänger `admin`); vor dem Aktivieren
im Flow Builder auf die Adresse des Kundenservice ändern. Inhalt: Jobnummer, Position, Station, Grund
(`opus.blockReason`), Hinweis, Bestellnummer. **Korrigiert in 0.6 (entschieden 03.12.2026):** `opus.step.blocked` kommt auch beim Datentausch
mit Proba (`blockReasonCode exchange`). Die Vorlage hängt deshalb ab 0.6 an `opus.step.problem_reported` (nur „Problem melden“), siehe 0.6 Punkt 1. Keine Admin-API, nichts für den Arbeitsplatz.

### Beispielfälle (`fixtures/admin/v05/`)
| Datei | Fall |
|---|---|
| `station-assignments.json` | 7 Mitarbeiter: Jana Folie (Laminieren, Plotter), Lea Druck, Max Muster, Mia Prüfer (Planerin, `seesAll`), Ole Neu (ohne Station), Tom Rip, Paul Alt (inaktiv, Versand) |
| `assignment-request.json` / `assignment-user.json` | Ole Neu bekommt Verpacken und Versand |
| `assignment-changed.json` | 409: jemand hat Oles Stationen inzwischen geändert |
| `assignment-log.json` | Protokoll: Mia Prüfer ordnet Ole Verpacken und Versand zu |
| `stations-jana.json` | `GET stations` als Jana Folie: nur Laminieren und Plotter |
| `stations-unassigned.json` | `GET stations` als Ole Neu vor der Zuordnung: leer mit Hinweis |
| `station-not-assigned.json` | 403: Liste „Druck“ ohne Zuordnung |

Umsetzung erst nach Freigabe durch den Benutzer; der Vertrag geht zuerst nach `main`. Der Kern braucht eine Migration
(Tabelle, Flow, Mail-Vorlage); der Arbeitsplatz baut Recht `metrics` in `acl/index.js`, die Route-Prüfung in
`OpusMetricsController`, die drei neuen Routen und die Pflegeoberfläche.

## 0.6 (Entwurf 03.12.2026 vom Kern, von Ordo gegengelesen 03.12.2026): Stand je Position für Ordo

Grundlage: Ordo KONZEPT E25 (Statusmodell je Position, vom Benutzer bestätigt „Ja, beide a)“, Ordo `main` 983fd63).
Ordo bildet so ab: `opus.job.started` → `in_production`, `opus.job.finished` → `ready_to_ship`, `opus.step.blocked` →
Aufgabe `production_blocked`, die Stände aus dem Statuskatalog über `statusKey` (unbekannter Schlüssel → „In
Produktion“). Opus kennt Ordos Katalog nicht und wertet `statusKey` nicht aus. Nur erweitert; der Stations-Editor
(docs/KONZEPT-STATIONEN.md) ist **nicht** Teil von 0.6: an der Station kommen nur die zwei Stände dazu.

| Datei | Inhalt |
|---|---|
| `schema/events.schema.json` | Werte jedes Ereignisses `opus.*` (`getValues()['opus']`), mit den Regeln je Name |
| `schema/job-status.schema.json` | Eintrag von `JobStatusProvider` (`forLineItem`, `forOrder`, `forLineItems`) |
| `schema/admin-station.schema.json` | `statusMark`; `statusOnStart` und `statusOnFinish` an Station, Anlegen, Ändern |

### (a) Zeit und Akteur in allen Ereignissen
Jedes `opus.*` trägt `occurredAt` (ISO 8601 mit Versatz, Europe/Berlin, gleich dem Protokolleintrag) und `actor`
`{type: user|integration|system, name, userId}` wie im Protokoll der Akte (`admin-job.schema.json#/$defs/actor`):
`user` mit `userId`, `integration` mit dem Namen des Plugins („Proba“, „Ordo“), `system` = „Automatik“. Getter
`getOccurredAt(): \DateTimeImmutable` und `getActor(): array`.

### (b) Stand an der Station
Je Station zwei optionale Stände `statusOnStart` und `statusOnFinish`, je `{key, label}` (freier Text; `key` klein mit
`_ . -`, höchstens 64 Zeichen; `label` bis 255 Zeichen), z. B. Laminieren: `lamination_started` „Wird laminiert“ und
`lamination_done` „Laminiert“. Gepflegt über die vorhandenen Routen `POST station` und `PATCH station/{id}` (Recht
`ld_opus.admin`, Änderungsprotokoll der Station wie die übrigen Felder), gelesen in `GET stations`.
`opus.step.started` trägt `statusOnStart` der Station, `opus.step.finished` `statusOnFinish`, `opus.job.started` den
Stand des Schritts, der ihn ausgelöst hat; alle anderen Ereignisse `statusKey`/`statusLabel` = null. Maßgeblich ist die
Station beim Ereignis; spätere Änderungen an der Station ändern keine alten Ereignisse.

### (c) Muss der Kunde etwas tun?
`opus.step.blocked` trägt `customerActionRequired`, fest abgeleitet aus `blockReasonCode` (nie aus dem Text).
`opus.step.unblocked` trägt immer `false` – auch nach dem Datentausch, sobald der Schritt weiterläuft; daran erledigt
Ordo die Aufgabe `production_blocked` (mit Ordo abgestimmt 03.12.2026). Den Stand während des Datentauschs („In Klärung“,
„Neue Daten in Prüfung“) setzt Ordo aus `proba.artwork.status_changed`, nicht aus Opus.

| `blockReasonCode` | Bedeutung | `customerActionRequired` |
|---|---|---|
| `exchange` | Klärung Datentausch, danach „Neue Daten in Prüfung“ (Proba) | **true** |
| `data_error` | Datenfehler (Problem melden) | **true** |
| `material_missing` | Material fehlt | false |
| `misprint` | Fehldruck | false |
| `machine_defect` | Maschine defekt | false |
| `other` | Sonstiges | false |
| `job_cancelled` | 0.6 neu: lief beim Abbruch (siehe d) | false |

Die Tabelle steht maschinenlesbar in `events.schema.json#/$defs/customerActionByReason`; das Schema prüft sie.

### (d) Job abbrechen, wenn die Position nicht mehr intern ist
Neues Ereignis `opus.job.cancelled` mit `cancelReasonCode` und `cancelReason`. Opus hört (lose, nur wenn Ordo aktiv ist):

| Ordo | Bedingung | `cancelReasonCode` / `cancelReason` |
|---|---|---|
| `ordo.position.target_changed` | `getValues()['target']`: `internal` = false und `previousTarget` = `internal`; die Position (`lineItemId`) hat einen nicht abgebrochenen Job | `target_changed`, „Umgeleitet an <Lieferant>: <reason>“ |
| `ordo.position.state_changed` (Ordos Vertrag `contract/statuskatalog`, Admin-API 0.4 Abschnitt 5.2, in Ordo `main` 4b2e8d2) | `getValues()['position']`: `to` = `cancelled`; die Position (`lineItemId`) hat einen nicht abgebrochenen Job | `position_cancelled`, „Position storniert“ (+ „: <reason>“, wenn gesetzt) |

Werte laut Ordo (03.12.2026): `target` = `{lineItemId, orderId, previousSupplierId, supplierId, internal, reason, actor,
target, previousTarget, source}`; `position` = `{positionId, lineItemId, orderId, from, to, reason, actor}`, ausgelöst
nach dem gespeicherten und protokollierten Wechsel. `actor` ist bei Ordo ein Text (Benutzername oder `system`): Opus
schreibt ihn ins Protokoll, Akteur von Job und Ereignis ist `integration` „Ordo“. Ein `supplierName` fehlt: Den Namen
liest Opus über die `supplierId` aus dem LieferLotse, wenn er aktiv ist, sonst „anderen Lieferanten“. Opus kennt keine
Ordo-Tabellen.

Ablauf in einer Transaktion: Läuft ein Schritt (`in_progress`), wird er angehalten (`blocked`, `blockReasonCode`
`job_cancelled`, Grund „Auftrag abgebrochen“, kein `opus.step.blocked`, nicht freizugeben); der Job wird `cancelled`;
Protokoll `job.cancelled` mit Akteur `integration` „Ordo“ und Grund; dann `opus.job.cancelled` mit `haltedStepId`.
Ein schon fertiger Job (`done`) bleibt fertig (nur Protokolleintrag „Abbruch übergangen: Job schon fertig“), ein
abgebrochener bleibt unverändert (idempotent). Kommt die Position später wieder nach INTERN, legt Ordo bzw. Proba wie
bisher einen neuen Job an (`createForLineItem`, Nummer mit Zähler, z. B. `10061-1-2`). Die Akte zeigt den abgebrochenen
Job wie bisher (`status cancelled`, keine Aktionen); der Arbeitsplatz braucht nur den Text für `job_cancelled`.

### (e) Stand je Position lesen
`JobStatusProvider` (`forLineItem`, `forOrder`, `forLineItems`) liefert zusätzlich zu den Feldern vor 0.6:
`statusKey`/`statusLabel` (zuletzt gemeldeter Stand: der jüngste `opus.step.started`/`finished` dieses Jobs mit Stand,
so wie er im Ereignis stand – Opus speichert ihn dazu am Schritt), `blocked` `{stepId, stationId, blockReasonCode,
blockReason, customerActionRequired, blockedAt}` oder null, `cancelled` `{cancelReasonCode, cancelReason, cancelledAt}`
oder null, `finishedAt` und `updatedAt` (jüngster Protokolleintrag). `currentStation` bleibt `{id, name, shortName}`.

### (f) Neue Ereignisse `opus.step.ready`, `opus.step.skipped` und `opus.step.problem_reported`
- `opus.step.ready`: Ein wartender Schritt ist dran (alle früheren `done`/`skipped`). Kommt beim Anlegen für den ersten
  Schritt, nach Fertig/Überspringen für den nächsten und nach Hinzufügen/Verschieben, wenn dadurch ein anderer Schritt
  dran ist – je Schritt nur beim Wechsel von „nicht dran“ zu „dran“.
- `opus.step.skipped`: Der Planer hat einen Schritt übersprungen (`skipReason`).
- `opus.step.problem_reported`: nur „Problem melden“ am Arbeitsplatz, Werte wie `opus.step.blocked` (siehe Punkt 1 unten).

Reihenfolge innerhalb einer Aktion (gleiche `occurredAt`):

| Aktion | Ereignisse |
|---|---|
| Job anlegen | `opus.job.created`, `opus.step.ready` (erster Schritt) |
| Start | `opus.step.started`, ggf. `opus.job.started` |
| Fertig (auch Datenprüfung durch Proba) | `opus.step.finished`, dann `opus.step.ready` (nächster) oder `opus.job.finished` |
| Überspringen | `opus.step.skipped`, dann `opus.step.ready` oder `opus.job.finished` |
| Fertig ohne Start | `opus.step.started`, ggf. `opus.job.started`, `opus.step.finished`, … wie Fertig |
| Problem melden | `opus.step.blocked`, dann `opus.step.problem_reported` |
| Anhalten durch Proba (Datentausch) | nur `opus.step.blocked` |
| Freigeben | `opus.step.unblocked` |
| Abbrechen (d) | nur `opus.job.cancelled` |

Alle Ereignisse sind im Flow Builder wählbar (Daten `order` und `opus`).

### Korrektur zu 0.5 und geklärte Punkte
1. **Korrektur, vom Benutzer entschieden am 03.12.2026 („Ja, beides“):** 0.5 sagt, der Datentausch feuere kein Ereignis.
   Das stimmt nicht: Auch das Anhalten durch Proba feuert `opus.step.blocked` (`blockReasonCode exchange`), und Ordo
   braucht genau das. Damit die Flow-Vorlage nicht beim Datentausch mailt, kommt das eigene Ereignis
   `opus.step.problem_reported` – nur bei „Problem melden“ am Arbeitsplatz (Codes `data_error`, `material_missing`,
   `misprint`, `machine_defect`, `other`), direkt nach dem zugehörigen `opus.step.blocked`, mit denselben Werten. Nicht beim
   Datentausch, nicht beim Abbruch (d). Eine neue Migration hängt den mitgelieferten Flow
   (`Migration1796001000OpusProblemFlow::flowId()`) auf `opus.step.problem_reported` um, aber nur, solange er inaktiv
   und unverändert ist (`active` = 0, `event_name` = `opus.step.blocked`, Flow und Sequenz ohne `updated_at`). Ein schon
   angepasster oder aktivierter Flow bleibt, wie er ist; Neuinstallationen bekommen die Vorlage gleich auf dem neuen
   Ereignis.
2. ~~Grundwechsel beim Datentausch ohne Ereignis~~ – mit Ordo geklärt (03.12.2026): reicht, siehe (c).
3. ~~Storno über Ordos Tabelle~~ – mit Ordo geklärt (03.12.2026): eigenes Ereignis `ordo.position.state_changed`, siehe (d).
   Ordos Vertrag `contract/statuskatalog` (f172ff1) ist in Ordo `main` 4b2e8d2 (03.12.2026), dort noch nicht gebaut
   (Ordo `kern/statuskatalog`). Ordo nimmt als Schlüssel `statusKey`, bei blocked/unblocked `blockReasonCode`, bei
   job.cancelled `cancelReasonCode`, und übergeht Meldungen, deren `occurredAt` älter als der aktuelle Stand ist.

### Beispielfälle (`fixtures/admin/v06/`, `fixtures/events/v06/`, `fixtures/status/v06/`)
| Datei | Fall |
|---|---|
| `admin/v06/station-laminieren-status.json` / `station-patch-status.json` | Laminieren mit „Wird laminiert“ / „Laminiert“ |
| `events/v06/job-created.json` | Ordo legt 10061-1 an (integration) |
| `events/v06/step-started-laminieren.json` / `step-finished-laminieren.json` | Max Muster startet bzw. meldet fertig, mit Stand |
| `events/v06/step-ready-plotter.json` | danach ist der Plotter dran |
| `events/v06/step-skipped-plotter.json` | Petra Planer überspringt den Plotter mit Grund |
| `events/v06/step-blocked-data-error.json` / `step-blocked-material.json` | Datenfehler (Kunde muss handeln) bzw. Material fehlt (nicht) |
| `events/v06/step-problem-reported-data-error.json` | dasselbe Problem als `opus.step.problem_reported` (für die Flow-Vorlage) |
| `events/v06/step-unblocked-exchange.json` | Proba gibt nach dem Datentausch frei (`customerActionRequired` false) |
| `events/v06/job-cancelled-target-changed.json` | Ordo leitet an Comdatek um, laufendes Laminieren angehalten |
| `status/v06/for-order-10061.json` | `forOrder`: Position 1 angehalten (Datenfehler), 2 fertig, 3 storniert |

Umsetzung erst nach Freigabe durch den Benutzer; der Vertrag geht zuerst nach `main`. Kern: Migration (zwei JSON-Spalten
an der Station, gemeldeter Stand am Schritt, Abbruchgrund am Job, Flow-Vorlage umhängen), Ereignisse, zwei Hörer, `JobStatusProvider`. Arbeitsplatz:
zwei Felder in der Stationspflege, Text für `job_cancelled`.

## 0.7 (Entwurf 03.12.2026 vom Kern): Stations-Editor Stufe 1 – Prozesse, Einstellungen, Maschinenwahl
Grundlage: `docs/KONZEPT-STATIONEN.md` §0 (Entscheidungen des Benutzers vom 03.12.2026), §3–§5, §9 Stufe 1.
Ein **Prozess** sagt, *was* mit dem Job passiert (Druck, Laminieren, Schneiden …), eine **Station**, *wo* (Mimaki D,
Plot Summa …). Die Route eines neuen Jobs entsteht aus Prozessen; die Maschine je Prozess wählt Opus selbst. Die
Mimaki D ist **eine** Station, ihre Druckmodi sind eine Fähigkeit (keine Unterstationen). Ohne Auslastung.

**Nicht in 0.7:** RIP-Planungsansicht und Bestätigung der Vorschläge (Stufe 2), Auslastung bei der Maschinenwahl
(Stufe 3), Hotfolder und Barcode (Stufe 4). Vorlagen (`presets`) werden in 0.7 nur gepflegt und angezeigt.

### Bausteine
| Baustein | Schema | Route | Recht |
|---|---|---|---|
| Prozess: Name de/en, Reihenfolge, `mode` required (Pflicht) oder rule (nur per Regel), Standardstation, aktiv | `admin-process.schema.json` | `GET processes`, `POST process`, `PATCH`/`DELETE process/{id}`, `POST processes/order`, `GET process/{id}/log` | lesen viewer, pflegen admin |
| Einstellungsart: Schlüssel (fest), Name de/en, Typ select/number/bool/text, Auswahlwerte, Einheit, Hilfetext mit Beispiel | `admin-setting.schema.json` | `GET setting-types`, `POST setting-type`, `PATCH`/`DELETE setting-type/{id}`, `GET setting-type/{id}/log` | lesen viewer, pflegen admin |
| Station: `processId`, `capabilities` (Fähigkeiten), `defaults` (Vorgaben), `presets` (Vorlagen) | `admin-station.schema.json` | wie 0.2 (`station`, `station/{id}`) | admin |
| Regel-Aktionen addProcess, removeProcess, setSetting, preferStation, excludeStation | `admin-routing.schema.json#/$defs/action` | wie 0.2 | admin |
| Schritt: `process`, `settings` (mit Herkunft), `machine` (Maschinenwahl), `station` darf null sein | `admin-job.schema.json`, Simulator | `GET job/{id}`, `POST routing/simulate` | viewer |
| Maschine eines wartenden Schritts wählen | `admin-action.schema.json#/$defs/stepAssignStation` | `PUT step/{id}/station` | planner |

Alles wird protokolliert (Änderungsprotokoll mit Gegenstand `process` bzw. `setting_type`, am Job `step.station_assigned`).
Startliste der Einstellungsarten laut Benutzer (Beispielfall `setting-types.json`): Drucker, Druckmodus, Laminat,
Plotter/Handschnitt, Schnittart, RIP-Vorlage/Profil (Text). Der Kern legt sie **nicht** an – der Planer pflegt sie im
Editor; die Beispielwerte sind keine echten Daten.

**Fähigkeiten** (`capabilities`) je Einstellungsart: select → `values` (mögliche Auswahlwerte), number → `min`/`max`,
bool → `supported`; text hat keine Fähigkeit. **Vorgaben** (`defaults`) sind Werte, die die Station mitbringt, wenn
keine Regel etwas setzt (z. B. Plot Summa: Plotter/Handschnitt = Plotter).

### Wie eine Route entsteht (RoutingEngine 0.7)
1. **Absicht (Regeln nach Priorität absteigend, dann Name):** Start sind die aktiven Prozesse mit `mode required`.
   `addProcess`/`removeProcess` nehmen Prozesse dazu bzw. heraus (auch Pflichtprozesse). `setSetting` setzt einen Wert
   für einen Prozess; setzen zwei Regeln denselben Schlüssel, gewinnt die zuerst angewendete (Ablauf:
   `setting_already_set`). `preferStation`/`excludeStation` merken Stationen für Schritt 2 vor. Aktionen für einen
   Prozess, der am Ende nicht in der Route ist, laufen ins Leere (`process_not_in_route`, applied false).
2. **Maschinenwahl je Prozess (§5):**
   1. Kandidaten = aktive Stationen des Prozesses (inaktive stehen mit `inactive` im Ablauf).
   2. Filter nach Fähigkeit: für jede gesetzte Einstellung, die **mindestens ein Kandidat** in `capabilities` pflegt,
      fallen die Kandidaten heraus, die den Wert nicht können (`capability`, mit `settingKey`). Pflegt ein Kandidat den
      Schlüssel nicht, passt er, solange kein anderer ihn pflegt; pflegt ihn ein anderer, gilt er als „kann nicht“.
   3. `excludeStation` streicht (`excluded`); Ausschließen schlägt Bevorzugen.
   4. Bleiben bevorzugte Stationen übrig, nur diese (`not_preferred` für die anderen; `reason preferred`).
   5. Eine übrig → `only`; mehrere → die Standardstation des Prozesses, wenn darunter (`default`), sonst die erste nach
      Reihenfolge (`first`).
   6. Keine übrig → Schritt **ohne Maschine** (`station` null, `reason none`, `info` „… – bitte in RIP wählen“).
      Der Schritt steht trotzdem in der Route; er kann erst gestartet werden, wenn ein Planer eine Maschine wählt
      (`PUT step/{id}/station`, sonst 409 `OPUS__STEP_STATION_MISSING`). `counts.withoutStation` am Prozess zählt sie.
   Danach kommen die Vorgaben der gewählten Station für Schlüssel dazu, die keine Regel gesetzt hat (Herkunft `default`).
3. **Stationsaktionen wie vor 0.7** (siehe unten), danach `setNote`/`setPriority`.

Reihenfolge der Schritte = `position` des Prozesses. `machine` (Gründe und alle Kandidaten) steht im Simulator und als
Schnappschuss am Schritt, damit „warum Mimaki D?“ auch später nachvollziehbar ist. Die Route am Job trägt je Schritt
`process`, `station` (darf null sein), `settings` und die Herkunft (`origin` des Schritts, `origin` je Einstellung).

### Bestehende Routen und Regeln laufen weiter
- Regeln mit `addStation`, `removeStation`, `replaceStation`, `setNote`, `setPriority` bleiben gültig und wirken wie
  bisher, jetzt über den Prozess der Station: `addStation S` nimmt den Prozess von S dazu (falls nicht schon drin) und
  **legt** S fest (`reason pinned`, keine Maschinenwahl); `removeStation S` nimmt den Schritt an S heraus;
  `replaceStation S → T` gibt dem Schritt an S den Prozess und die Station T (festgelegt); `setNote` hängt an den
  Schritt mit Station S. Läuft eine Stationsaktion ins Leere, sind die Gründe die aus 0.2.
- Laufende Jobs behalten ihre Schritte; Regeländerungen wirken nur auf neue Jobs (wie 0.2).
- `inDefaultRoute` an der Station wird abgeleitet (Prozess required **und** Station ist seine Standardstation); wer es
  noch schreibt (Aufrufer vor 0.7), setzt damit `mode` des eigenen Prozesses der Station. Beim Anlegen ohne
  `processId` legt der Kern einen eigenen Prozess mit dem Namen der Station an.
  Präzisiert (04.12.2026): „eigener Prozess“ heißt, die Station wird ohne `processId` angelegt bzw. ist die einzige
  Station ihres Prozesses und der Patch enthält kein `processId`. Mit `processId` oder bei einem Prozess mit weiteren
  Stationen wird `inDefaultRoute` ignoriert (kein Fehler); Pflicht und Standardstation setzt man dann am Prozess
  (`mode`, `defaultStationId`).
  Anzeige: Bei einem gemeinsamen Prozess ist `inDefaultRoute` nur bei der Standardstation eines Pflichtprozesses
  true. Im Prozess Druck (Pflicht, Standard Mimaki A) sind Mimaki B–D also `false`, obwohl sie zur Standard-Route
  gehören können – die Maschinenwahl kann sie wählen. Der Arbeitsplatz zeigt ab 0.7 deshalb nicht `inDefaultRoute`,
  sondern den Prozess (`mode`) und „Standard“ an der Station mit `defaultStationId`; `inDefaultRoute` bleibt nur
  für Aufrufer vor 0.7.
- `POST job/{id}/steps` (0.3) bleibt: der neue Schritt bekommt den Prozess der Station.
- Ereignisse (`events.schema.json`): neu optional `processId`/`processName`; bei einem Schritt ohne Maschine sind
  `stationId`/`stationName` null (nur bei `opus.step.ready`, `opus.step.blocked`/`unblocked` durch Proba,
  `opus.step.skipped`). `JobStatusProvider`: neu `currentProcess` (bei Schritt ohne Maschine ist `currentStation` null).

**Einzige nicht nur erweiternde Änderung:** `step.station` in Akte und Simulator darf `null` sein. Der Arbeitsplatz
muss das vor dem Kern-Update können (Anzeige „ohne Maschine – bitte in RIP wählen“, Aktion `assignStation` in
`allowedActions`). Solange der Planer jedem Prozess höchstens Stationen gibt, die alles können, kommt null nicht vor.

### Migrationspfad für vorhandene Stationen
Die Migration (Kern) legt für **jede Station ohne Prozess einen eigenen Prozess** an – 1:1, ohne etwas zu raten:
Name de-DE = Stationsname, `position` = Position der Station, `mode` = `inDefaultRoute ? required : rule`,
Standardstation = die Station selbst. Vorhandene Schritte bekommen den Prozess ihrer Station, `settings` leer,
`machine` null (vor 0.7 angelegt). Regeln bleiben, wie sie sind. Ergebnis: jede Route, die vorher entstand, entsteht
genauso weiter.

Danach räumt der Planer im Editor auf: Stationen gleicher Arbeit in einen Prozess legen (z. B. Mimaki A–D in
„Druck“, Plot Summa und Handschnitt in „Schneiden“, `PATCH station/{id}` mit `processId`), die Standardstation wählen,
Fähigkeiten und Vorgaben pflegen, die leeren Prozesse löschen (geht nur ohne `inUse`, sonst deaktivieren) und Regeln
nach und nach von `addStation`/`replaceStation` auf `addProcess`/`setSetting`/`preferStation` umstellen. Wird eine
Station in einen anderen Prozess verschoben und war sie im alten Prozess Standardstation, wird dort
`defaultStationId` null.

### Entschieden (Benutzer, 03.12.2026, mit dem Merge nach `main`)
1. Die Einstellungsart „Drucker“ ist nur Vorgabe/Vorlage und Angabe für den Laufzettel; die Maschine wählen Regeln mit
   preferStation/excludeStation bzw. die automatische Maschinenwahl.
2. Beim Wählen von Hand (`PUT step/{id}/station`) werden Fähigkeiten nicht erzwungen – der Planer entscheidet; die
   Akte zeigt danach die Kandidaten der automatischen Wahl.
3. Prozesse und Einstellungsarten pflegt `ld_opus.admin` (wie Stationen und Regeln), lesen geht mit `ld_opus.viewer`.

### Beispielfälle (`fixtures/admin/v07/`, nur Beispiele, keine echten Daten)
| Datei | Fall |
|---|---|
| `processes.json` | fünf Prozesse: Datenprüfung, Druck (Mimaki A–D, Standard A), Laminieren (nur per Regel, ein Schritt ohne Maschine), Schneiden (Plot Summa, Handschnitt, keine Standardstation), Verpacken |
| `process-create-request.json` | Prozess „Laminieren“ anlegen, nur per Regel |
| `process-in-use.json` | 409 „Druck“ löschen – 4 Stationen, 37 Schritte, eine Regel |
| `setting-types.json` | Startliste des Benutzers mit Hilfetexten und Beispielen |
| `setting-type-create-request.json` | Druckmodus mit vier Auswahlwerten anlegen |
| `station-mimaki-d.json` | Mimaki D im Prozess Druck: Druckmodi 4C, 4C+WS, WS+4C, Lack; Vorgaben; eine Vorlage |
| `rule-set-setting-request.json` | Regel „Weiß unterlegt → Druckmodus WS+4C“ (setSetting) |
| `simulate-stations.json` | Weiß unterlegt + Laminat Struktur + Freiform: Druck → Mimaki D (nur sie kann WS+4C), Laminieren ohne Maschine (Struktur kann keine), Schneiden → Plot Summa (Kontur); „Standard-Druckmodus 4C“ läuft ins Leere (`setting_already_set`) |
| `step-assign-station-request.json` | Planer wählt für Laminieren den Laminator von Hand |

### Dienste des Kerns (nach Freigabe)
| Dienst | Route |
|---|---|
| `ProcessService::list/create/update/delete/order(…, Context)` | `processes`, `process[/{id}]`, `processes/order` |
| `SettingTypeService::list/create/update/delete(…, Context)` | `setting-types`, `setting-type[/{id}]` |
| `ChangeLog::entries(ChangeLog::PROCESS \| ChangeLog::SETTING_TYPE, string $id)` | `…/log` |
| `StepService::assignStation(string $stepId, string $stationId, int $expectedRevision, ?string $reason, Context)` | `PUT step/{id}/station` |
| `MachineChooser` (intern, von RoutingEngine und RoutingSimulator genutzt) | – |

Umsetzung erst nach Freigabe durch den Benutzer; der Vertrag geht zuerst nach `main`. Kern: Migration (Tabellen
`ld_opus_process`, Einstellungsarten, Spalten an Station und Schritt, Prozess je Station wie oben), Dienste,
RoutingEngine mit Maschinenwahl, Simulator. Arbeitsplatz danach: Editor für Prozesse, Einstellungsarten und Stationen,
neue Regel-Aktionen, Anzeige „ohne Maschine“ und Maschine wählen.

## 0.7.1 (Nachtrag 03.12.2026 vom Kern, nach dem Shop-Test des Kerns 0.7)

### Angehalten ohne Maschine (`job-status.schema.json`)
Ein Schritt ohne Maschine (Prozess ohne passende Station, `machine.reason` `none`) kann von Proba angehalten werden,
bevor der Planer eine Maschine wählt. Dann ist im Stand je Position `blocked.stationId` **null**, `currentStation`
ist null, und der Prozess steht in `currentProcess`. Das Ereignis `opus.step.blocked` erlaubt das schon seit 0.7
(`stationId`/`stationName` null). Ordo zeigt dann den Prozess statt der Station. Wer `blocked.stationId` liest, muss
null erwarten.

Beispielfall: `fixtures/status/v071/blocked-without-machine.json` – Druck fertig, Laminieren ohne Maschine
(Laminat Struktur kann keine Station), von Proba mit `data_error` angehalten.

### Hinweistext der Maschinenwahl in beiden Sprachen
`machine.info` am Job ist ein Schnappschuss vom Anlegen und wurde bisher nur auf Deutsch gespeichert. Ab 0.7.1
speichert der Kern im JSON-Feld `machine` des Schritts beide Texte; Leser (`JobReader`, Simulator) geben `info` wie
im Vertrag in der Sprache des Benutzers aus. Keine Migration, keine Schemaänderung: das Feld bleibt
`info: string|null`. Schritte, die vor 0.7.1 angelegt wurden, behalten den deutschen Text.

## 0.8 (Entwurf 04.12.2026 vom Kern): Umleiten und Verschieben (N5)

Wunsch des Benutzers (STATIONEN-START, 8. und 9. Runde): Von der Station, an der ein Job gerade ist, kann ein
Mitarbeiter auf jede Station umleiten oder verschieben, mit Häkchen und Bestätigung, Grund-Code und Grund. Die Position
ist danach sichtbar als „verlässt den geplanten Weg“ markiert. Weiter geht es auf der geplanten Route; was nach dem
Umleiten nötig ist (z. B. nach dem Neudruck wieder laminieren), schlägt Opus vor. Grundlage für Ordo: Vorschlag Ordo zu
N5 (STATIONEN-START, 04.12.). Nur erweitert; nichts aus 0.1–0.7 ändert sich.

### Fälle
| Fall | Grund-Code | Ziel | Was Opus tut |
|---|---|---|---|
| Laminieren oder Plotten schlägt fehl → neu drucken | `reprint` | Druck (früherer Prozess) | Rücksprung: neuer Schritt Druck, danach neu Laminieren (Vorschlag), dann weiter wie geplant |
| Daten fehlerhaft → zurück zur Prüfung | `data_error` | Station der Datenprüfung | Rücksprung zur Datenprüfung; Proba prüft neu (siehe unten), danach RIP, Druck … bis zur Station, von der umgeleitet wurde (Vorschlag) |
| Andere Maschine nötig | `other_machine` | andere Station desselben Prozesses | neuer Schritt an der anderen Maschine mit denselben Einstellungen, kein Vorschlag |
| Fehler beim Verpacken | `packing_error` | z. B. Schneiden oder Druck | Rücksprung wie oben |
| Sonstiges | `other` (Hinweis Pflicht) | jede Station | je nach Ziel wie oben |

„Umleiten“ (zurück oder auf eine Station außerhalb der Route) und „Verschieben“ (nach vorn) sind dieselbe Aktion
`reroute`; welcher Fall vorliegt, ergibt sich aus dem Ziel.

### Regeln
1. **Von wo:** nur vom Schritt, an dem der Job gerade ist (`ready`): `waiting`, `in_progress` oder `blocked`, nicht bei
   Datentausch (`blockReasonCode exchange`, 409 `OPUS__STEP_BLOCKED_BY_EXCHANGE`) und nicht ohne Maschine (erst Maschine
   wählen). Job `done`/`cancelled` → 409 `OPUS__STEP_STATUS_CHANGED`.
2. **Wohin:** jede aktive Station (`toStationId`), auch eine, die nicht in der Route ist (z. B. Entgittern). Gleiche
   Station wie der Ausgangsschritt → 422 (path `toStationId`).
3. **Der Ausgangsschritt** wird `skipped`; `skipReason` = Grund als Satz („Umgeleitet nach Druck: Neu drucken – Laminat
   wellt“), neu `reroute` am Schritt (wohin, Grund, wer, wann). Erledigte Schritte bleiben, wie sie sind (Zeiten und
   Kennzahlen stimmen weiter); ein Rücksprung öffnet nie einen alten Schritt, sondern legt neue an.
4. **Rücksprung** (der Prozess des Ziels kam im Job schon vor, oder das Ziel ist die Datenprüfung): neuer Schritt am
   Ziel direkt hinter dem Ausgangsschritt (`origin.type reroute`, `origin.fromStepId`). Einstellungen übernimmt er vom
   letzten Schritt desselben Prozesses im Job (sonst Vorgaben der Station). **Vorschlag** (`followUp recommended`,
   Vorgabe): dahinter je ein neuer Schritt für die Prozesse, die im Job zwischen dem Ziel und dem Ausgangsschritt lagen,
   bis einschließlich des Prozesses des Ausgangsschritts. Die Station wählt Opus **neu nach den Regeln** (Maschinenwahl
   0.7: Einstellungen und Fähigkeiten, `preferStation`/`excludeStation`, Standardstation); die bisherige Station ist
   nur dann wieder dabei, wenn die Regeln sie liefern. Einstellungen kommen wie beim Anlegen aus den Regeln (mit der
   Konfiguration der Position) und den Vorgaben der gewählten Station; `machine` am Schritt zeigt die Wahl. Findet die
   Wahl keine Station, entsteht der Schritt ohne Maschine („bitte in RIP wählen“, wie 0.7). Die Station am Ziel selbst
   wählt der Mitarbeiter (`toStationId`). Danach folgen die noch offenen Schritte der geplanten Route unverändert.
   `followUp none` = nur der Schritt am Ziel.
5. **Andere Maschine** (Ziel im selben Prozess wie der Ausgangsschritt): neuer Schritt an der Zielstation direkt
   dahinter, Einstellungen vom Ausgangsschritt, kein Vorschlag.
6. **Nach vorn** (der Prozess des Ziels hat hinter dem Ausgangsschritt noch einen wartenden Schritt): kein neuer
   Schritt. Die wartenden Schritte dazwischen werden `skipped` (Grund „Übersprungen beim Umleiten nach …“), der Schritt
   des Ziels ist dran; hatte er eine andere Station, bekommt er die Zielstation (wie `assignStation`).
7. **Station außerhalb der Route** (Prozess kommt im Job nicht vor und liegt nicht vorn): neuer Schritt direkt
   dahinter, kein Vorschlag; danach geht es auf der geplanten Route weiter.
8. Alles in einer Transaktion mit `expectedRevision` (409 `OPUS__JOB_CHANGED`) und `expectedStatus` des
   Ausgangsschritts (409 `OPUS__STEP_STATUS_CHANGED`). Der Schritt dahinter wird `ready` (`opus.step.ready`).
9. **Markierung:** `offRoute` am Job (Akte, Warteschlange, `JobStatusProvider`) ab dem ersten Umleiten bis zum Ende des
   Jobs, mit Anzahl und letztem Umleiten. Sie geht nicht wieder weg, auch wenn der Job danach auf der Route bleibt.
10. **Häkchen und Bestätigung** zeigt der Arbeitsplatz: erst `reroute-preview` (was passiert: neue, übersprungene
    Schritte, Vorschlag), dann Bestätigen mit `reroute`. Ohne Bestätigung keine Änderung; der Dienst selbst hat kein
    `confirmed`-Feld.

### Rechte
`ld_opus.worker` an einer Station, die ihm zugeordnet ist (Sichtbarkeit wie 0.5, sonst 403
`OPUS__STATION_NOT_ASSIGNED`), und `ld_opus.planner` an jeder Station. Wunsch des Benutzers: der Mitarbeiter an der
Station leitet selbst um (Vorschlag des Kerns, zum Abstimmen). `allowedActions` am Schritt: neu `reroute` (Rechte
filtert der Controller wie bisher: worker mit Zuordnung bzw. planner).

### Route und Dienst
| Route | Recht | Dienst | Ergebnis |
|---|---|---|---|
| `POST step/{id}/reroute-preview` | worker (zugeordnet) / planner | `StepService::reroutePreview(string $stepId, string $toStationId, string $followUp, Context)` | `reroutePlan`; ändert nichts |
| `POST step/{id}/reroute` | worker (zugeordnet) / planner | `StepService::reroute(string $stepId, string $expectedStatus, int $expectedRevision, string $toStationId, string $reasonCode, ?string $note, string $followUp, Context)` | `job`; 409/422 wie oben |

Body `stepReroute`: `expectedStatus`, `expectedRevision`, `toStationId`, `reasonCode` (`reprint`, `data_error`,
`other_machine`, `packing_error`, `other`), `note` (bei `other` Pflicht, sonst optional), `followUp`
(`recommended` | `none`, Vorgabe `recommended`). Grund als Satz in der Sprache dessen, der umleitet: „<Grund>“ bzw.
„<Grund>: <Hinweis>“, z. B. „Neu drucken: Laminat wellt“.

### Akte und Protokoll
- Job: `offRoute` {`count`, `lastAt`, `lastBy`, `lastReasonCode`, `lastReason`, `lastFromStationName`,
  `lastToStationName`} oder null.
- Ausgangsschritt: `status skipped`, `skipReason`, neu `reroute` {`toStepId`, `toStation`, `reasonCode`, `reason`,
  `at`, `by`}.
- Neue Schritte: `origin.type reroute`, `origin.fromStepId`; der Schritt am Ziel und die vorgeschlagenen Schritte
  sind gleich gekennzeichnet; `origin.followUp` = true bei den vorgeschlagenen.
- Protokoll: `step.rerouted` am Ausgangsschritt (old {status}, new {status skipped, toStation, newSteps, skipped},
  reason), dazu `step.added` je neuem Schritt und `step.skipped` je beim Verschieben übersprungenem Schritt.
- Warteschlange (`queueItem`): `offRoute` (bool), damit die Station das Kennzeichen zeigt.
- `JobStatusProvider` (`job-status.schema.json`): `offRoute` (bool) je Position.

### Ereignis `opus.step.rerouted` (für Ordo)
Entschieden vom Benutzer bei Ordo (E28, 04.12.2026): Beim Umleiten, auch zurück zur Datenprüfung, bleibt der
technische Ordo-Status „In Produktion“; Job und Bestellung bleiben bestehen. Opus bricht den Job **nicht** ab und legt
keinen neuen an, sondern leitet innerhalb des Jobs um (kein `opus.job.cancelled`, kein `opus.job.created`).
Ordo braucht genau: `lineItemId`, `orderId`, `jobId`, `fromStepId`, `fromStatusKey`, `toStepId`, `toStatusKey`,
`reasonCode`, `reason`, `actor`, `occurredAt`, `eventId` – alle enthalten (die `reroute.*`-Felder im Objekt `reroute`).

Wie die anderen `opus.step.*` (Schritt = Ausgangsschritt, `stationId`/`stationName` = von wo), dazu `eventId` und
`reroute`: `fromStepId`, `toStepId`, `toStationId`, `toStationName`, `toProcessId`, `toProcessName`, `fromStatusKey`, `toStatusKey`,
`reasonCode`, `reason`, `toDataCheck` (bool), `versionId` (Proba-Version, nullable), `newStepIds`, `skippedStepIds`.
- `fromStatusKey`/`toStatusKey` = `statusOnStart.key` der Stationen (null, wenn keiner gepflegt ist); für die
  Datenprüfung der von Proba gesetzte Schlüssel, z. B. `prepress_check`.
- Reihenfolge in einer Aktion: `opus.step.rerouted`, dann `opus.step.skipped` für beim Verschieben übersprungene
  Schritte, dann `opus.step.ready` für den Schritt am Ziel. Der Ausgangsschritt bekommt **kein** eigenes
  `opus.step.skipped` (das Umleiten sagt es schon).
- `opus.step.started` an der Zielstation trägt wie immer deren `statusKey`; Ordo setzt den Stand weiter daraus, auch
  rückwärts. Den sichtbaren Stand bei „zurück zur Prüfung“ setzt Proba, nicht Opus.
- `eventId`: ab 0.8 bei allen `opus.*` (Schema optional, fehlt vor 0.8), bei `opus.step.rerouted` Pflicht. Form: UUID
  als 32 Hex-Zeichen klein ohne Bindestriche (wie alle IDs), eindeutig je Ereignis; wird dasselbe Ereignis erneut
  zugestellt, trägt es dieselbe `eventId` – so erkennt Ordo doppelte Zustellung.
- **Zeitfolge (Ordo):** `occurredAt` steigt je Job streng: ein späteres Ereignis eines Jobs (z. B. `opus.step.started`
  an der Zielstation nach dem Umleiten) hat immer ein späteres `occurredAt` als das Ereignis, das den letzten Stand
  gesetzt hat. Fiele eine neue Aktion in dieselbe Sekunde wie die letzte des Jobs, setzt Opus ihr `occurredAt` (und
  den Protokolleintrag) eine Sekunde später. Ereignisse derselben Aktion (z. B. rerouted, dann ready) tragen
  denselben Zeitpunkt; ihre Reihenfolge steht oben.

### Zurück zur Prüfung (Proba, lose gekoppelt)
- Opus erkennt die Datenprüfung über die Station mit `dataCheck` (code `data_check`, wie 0.2).
- Opus legt den neuen Schritt „Datenprüfung“ an (wartend, dran) und sendet `opus.step.rerouted` mit
  `toDataCheck: true` und `reroute.versionId` = die Proba-Version (`versionId` aus dem letzten
  `proba.artwork.released`, mit dem Opus gearbeitet hat; null, wenn unbekannt, z. B. Job ohne Proba angelegt).
  Opus ruft keinen Proba-Dienst. Proba hört auf das Ereignis (wenn installiert), setzt nur zurück, wenn die Version
  noch aktuell ist, und zwar `released` → `manual_review` (Grund `production_data_error`,
  `proba.artwork.status_changed`). Der Kunde erfährt davon nichts automatisch. `actor` und `reason` kommen mit;
  Angaben zu Datei oder Seite braucht Proba nicht (gegengelesen von Proba, 04.12.2026: das Ereignis reicht, kein
  Dienst).
- Gibt Proba danach frei (`proba.artwork.released`, `target opus`), setzt Opus den **offenen** Schritt
  „Datenprüfung“ auf `done` (wie beim ersten Mal, Herkunft integration „Proba“, protokolliert) – **auch wenn die
  `versionId` gleich bleibt** (Freigabe ohne neue Datei). Kommt eine neue Version, übernimmt Opus sie am Job wie beim
  Datentausch. Dann ist RIP dran usw.
- **Ein Job je Position:** Es gibt je Position höchstens einen nicht abgebrochenen Opus-Job (`createForLineItem` ist
  je Position idempotent). Nur er kann umleiten; ein abgebrochener Job kann es nicht (409). `toDataCheck` kommt je
  Position also nie von zwei Jobs gleichzeitig. Wird eine Position nach einem Abbruch wieder intern, gibt es einen neuen
  Job mit neuer `jobId`; Proba kann Ereignisse daran unterscheiden.
- Ohne Proba schließt der Mitarbeiter an der Datenprüfung den Schritt wie jeden anderen ab.

### Beispielfälle (`fixtures/admin/v08/`, `fixtures/events/v08/`, `fixtures/status/v08/`, nur Beispiele)
| Datei | Fall |
|---|---|
| `admin/v08/step-reroute-reprint-request.json` | Laminieren wellt → zurück zu Druck, `reprint`, mit Vorschlag |
| `admin/v08/reroute-preview-reprint.json` | Vorschau dazu: neuer Schritt Druck, danach neu Laminieren |
| `admin/v08/job-rerouted-reprint.json` | Akte danach: Laminieren übersprungen mit `reroute`, Druck und Laminieren neu, `offRoute` |
| `admin/v08/step-reroute-data-check-request.json` | Daten fehlerhaft → zurück zur Prüfung, `data_error` |
| `admin/v08/step-reroute-other-machine-request.json` | Mimaki B defekt → Mimaki A, `other_machine`, ohne Vorschlag |
| `admin/v08/reroute-preview-forward.json` | Verschieben nach vorn: Plotten entfällt, direkt Verpacken |
| `admin/v08/reroute-invalid.json` | 422 `other` ohne Hinweis und Ziel gleich Ausgangsstation |
| `events/v08/step-rerouted-reprint.json` | Ereignis zum Neudruck |
| `events/v08/step-rerouted-data-check.json` | Ereignis „zurück zur Prüfung“ (`toDataCheck`) |
| `status/v08/for-order-rerouted.json` | Stand je Position mit `offRoute` |

### Geklärt (Opus-Entwicklung nach dem Wunsch des Benutzers, 04.12.2026; von Ordo und Proba gegengelesen, Freigabe durch den Benutzer offen)
1. **Rechte:** `ld_opus.worker` an seiner zugeordneten Station darf umleiten („auf jeden Arbeitsplatz“, vom
   Mitarbeiter aus), `ld_opus.planner` überall.
2. **Status des Ausgangsschritts:** `skipped` mit `reroute`, kein neuer Status – der Vertrag bleibt rein erweiternd.
3. **Vorschlag:** Maschine der Folgeschritte neu nach den Regeln (Regel 4), nicht fest die bisherige Station.
4. **`eventId`:** ab 0.8 bei allen `opus.*`-Ereignissen (Schema optional, bei `opus.step.rerouted` Pflicht).

5. **Proba:** das Ereignis `opus.step.rerouted` mit `toDataCheck` und `versionId` reicht, kein Dienst (Proba,
   04.12.2026). Gegengelesen von Ordo (04.12.2026): passt, mit den Klarstellungen zu `eventId` und Zeitfolge.

Umsetzung erst nach Freigabe durch den Benutzer; der Vertrag geht zuerst nach `main`. Kern: kleine Migration (Spalte
`reroute` JSON am Schritt, `off_route` JSON am Job), Dienste, Ereignis, Übernahme der Proba-Freigabe am offenen
Schritt „Datenprüfung“. Arbeitsplatz: Dialog „Umleiten“ mit Ziel, Grund, Vorschau und Häkchen, Kennzeichen
„verlässt den geplanten Weg“ in Akte und Warteschlange.

## 0.8.1 (Nachtrag 04.12.2026 vom Kern): Ziele und Zähler für das Umleiten

Wunsch des Arbeitsplatzes beim Bau des Dialogs „Umleiten“. Nur erweitert; 0.8 gilt unverändert.

### Ziele für das Umleiten
`GET stations` liefert einem Mitarbeiter nur seine zugeordneten Stationen (0.5). Umleiten darf er aber auf jede aktive
Station (0.8 Regel 2). Dafür gibt es eine eigene Liste ohne Zähler:

| Route | Recht | Dienst | Ergebnis |
|---|---|---|---|
| `GET stations/targets` | worker / planner | `StationReader::rerouteTargets(Context)` | `stationTargetsResponse` |

- Alle aktiven Stationen, unabhängig von der Zuordnung, sortiert nach Prozess (`position`), dann Station (`position`).
- Je Ziel: `id`, `name`, `shortName`, `color`, `icon`, `processId`, `processLabel` (Sprache des Benutzers, zum
  Gruppieren), `active` (immer true), `dataCheck` (Ziel „zurück zur Prüfung“).
- Keine Zähler, kein `visibility`: Die Liste verrät nichts über die Arbeit an fremden Stationen.
- Eigene Route statt `GET stations?targets=1`, weil Antwortform und Recht anders sind als bei `GET stations`
  (dort `stationsResponse` mit Zählern, Recht viewer).
- Ob die Station als Ziel taugt (nicht die des Ausgangsschritts), sagt weiter `reroute-preview` (422).

### Zähler „umgeleitet“ an der Station
`stationCounts.offRoute` (optional, ab 0.8.1 immer gesetzt): Zahl der Schritte an der Station, die in `waiting` (dran),
`inProgress` oder `blocked` gezählt sind und deren Job `offRoute` hat. Für die Kachel „x umgeleitet“.

### Umsetzung (kein Vertrag)
`allowedActions` enthält `reroute` nur an Stationen, an denen der Benutzer arbeiten darf: der Kern nimmt `reroute` in
`JobReader::STATION_WORK_ACTIONS` auf (wie start/finish/block/unblock an fremden Stationen).

### Beispielfälle (`fixtures/admin/v081/`, nur Beispiele)
| Datei | Fall |
|---|---|
| `admin/v081/stations-targets.json` | Ziele für das Umleiten (alle aktiven Stationen) |
| `admin/v081/stations-offroute.json` | `GET stations` als Jana Folie mit `counts.offRoute` |

## 0.9 (Entwurf 04.12.2026 vom Kern, vom Benutzer entschieden): Einstellungen wie eine frühere Bestellung (N3)

Wunsch des Benutzers (9. Runde): Bestellt ein Kunde „wie Best.-Nr. …“, soll die Produktion mit denselben Einstellungen
und möglichst an derselben Maschine drucken, damit die Farbe gleich wird – auch bei neuem Motiv oder anderer Menge.
Job-Ticket und Akte zeigen, was vom Vorauftrag kommt. Nur erweitert; nichts aus 0.1–0.8.1 ändert sich.

### Eingang (Mensura, `sw6-mensura/docs/INTEGRATION.md` Abschnitt 1)
`order_line_item.payload.ldMensura.repeatOf` = {`lineItemId` (Pflicht), `orderNumber`, `source` (`configurator` |
`reorder`, unbekannte Werte wie `configurator`), `filesReused`}. Mensura hat geprüft: gleicher Kunde, Mensura-Position;
sonst fehlt das Feld. Opus liest nur; ohne Feld kein Bezug (wie bisher).

### Vorauftrag finden
1. Beim Anlegen des Jobs (`JobService::createForLineItem`, wie bisher idempotent je Position) sucht Opus den Job zur
   Position `repeatOf.lineItemId`: den neuesten nicht abgebrochenen; gibt es nur abgebrochene, den neuesten davon.
2. **Kein Job** (z. B. beim Lieferanten gefertigt, oder vor Opus): `found false`, Hinweis „Vorauftrag Best.-Nr. …
   Pos. … nicht intern gefertigt – normales Routing“. Der Job entsteht ganz normal.
3. Vom Vorauftrag zählt je Prozess der **letzte erledigte** Schritt (sonst der letzte nicht übersprungene): seine
   Station und seine Einstellungen. Nach einem Umleiten (0.8) ist das der neue Schritt, nicht der übersprungene.
4. Die Route selbst (welche Prozesse) kommt **nur aus der neuen Konfiguration**: Der Vorauftrag fügt keine Prozesse
   hinzu und nimmt keine heraus (Motiv, Material, Optionen können anders sein).

### Was übernommen wird und mit welchem Vorrang (entschieden vom Benutzer, 04.12.2026)
Grundsatz: **Der Vorauftrag geht vor die Regeln.** Gegen ihn gewinnt nur, was technisch nicht geht oder ausdrücklich
ausgeschlossen ist. Ziel ist dieselbe Farbe wie beim Vorauftrag.

- **Einstellungen:** nur Einstellungsarten mit `repeat: true` (neu an der Einstellungsart, Admin pflegt das). Je
  Prozess, der in beiden Jobs vorkommt, und je solcher Einstellung des Vorauftrags:
  1. Kann die gewählte Station den Wert (Fähigkeit wie 0.7), gilt der Wert des Vorauftrags – **auch wenn eine Regel
     `setSetting` aus der neuen Konfiguration denselben Schlüssel anders setzt** (Herkunft `repeat`,
     `repeatJobNumber`; `result applied`).
  2. Kann sie ihn nicht, bleibt es beim Wert der Regel bzw. der Vorgabe der Station (`result capability`).
  3. Fehlt der Prozess im neuen Job: `result not_in_route`.
  Für alle übrigen Schlüssel wie bisher: Regel, sonst Vorgabe der Station (`default`).
  Startdaten (`repeat: true`, alles, was die Farbe bestimmt): `print_mode`, `rip_preset`, `rip_customer_profile`,
  `rip_no_cm`, `rip_pure_color`, `rip_white`, `layers`. Nicht übernommen: `ink`, `media_width_mm`, `media_length_mm`,
  `print_speed_m2h`, `laminate`, `cut_type`, `rip_tiling`, `rip_scale`.
  Die Kalkulation (Mensura) wirkt nur über die Regeln; einen Preis- oder Mengenbezug hat `repeatOf` nicht.
- **Maschine:** Die Station des Vorauftrags wird in der Maschinenwahl 0.7 (§5) **vor** `preferStation` aus Regeln
  bevorzugt. Gegen sie gewinnen nur, in dieser Reihenfolge:
  1. Stationsaktionen wie vor 0.7 (`result pinned`),
  2. Station inaktiv (`inactive`), gelöscht (`deleted`) oder inzwischen in einem anderen Prozess (`other_process`),
  3. Fähigkeit: sie kann eine Einstellung nicht (`capability`, mit den Einstellungen nach der Regel oben),
  4. `excludeStation` aus Regeln (`excluded`).
  Sonst wird sie gewählt (`result chosen`, `machine.reason repeat`, andere Kandidaten `not_preferred` ohne Regel,
  `info` „Wie Vorauftrag 10042-1: Mimaki D (gleiche Farbe)“), auch wenn eine Regel eine andere Station bevorzugt.
  **Fällt sie aus (1–4), wählt Opus wie immer:** dann greift `preferStation` aus Regeln, sonst Standardstation bzw.
  erste nach Reihenfolge. Ein eigenes Ergebnis „Regel greift ersatzweise“ gibt es nicht; die Maschinenwahl am Schritt
  (`machine.reason preferred` usw.) zeigt, was stattdessen gewählt wurde.
- **Datei/Motiv:** nur als Verweis (Dateien des Vorauftrags, aktuelle Version: Name, Version, Seiten); geöffnet wird die
  Akte des Vorauftrags. `filesReused` (Mensura) zeigt Opus an; die Druckdaten selbst kommen wie immer von Proba.

### Sichtbar für den Arbeitsplatz
- Akte (`admin-job.schema.json`): `repeatOf` (Schnappschuss beim Anlegen, ändert sich danach nicht) mit Vorauftrag
  (`jobId`, `jobNumber`, `orderNumber`, `position`, `lineItemLabel`, `jobStatus`), `source`, `filesReused`, `found`,
  `settings[]` (je Einstellung `result` applied|capability|not_in_route), `machines[]` (je Prozess `result`
  chosen|inactive|deleted|other_process|capability|excluded|pinned), `files[]`, `info`.
- Am Schritt: Einstellungen mit Herkunft `repeat` (`settingOrigin.repeatJobNumber`), Maschinenwahl `reason repeat`.
- Liste der Station (`queueItem.repeatOf`): Kennzeichen „wie Best.-Nr. 10042 Pos. 1“ (`orderNumber`, `position`,
  `jobNumber`, `found`).
- Laufzettel (Dokument, kein Schema): Zeile „Wie Best.-Nr. 10042 Pos. 1 (Job 10042-1)“ und die übernommenen
  Einstellungen am Schritt (wie die übrigen Einstellungen, mit Kennzeichen „wie Vorauftrag“).
- Einstellungsarten (`settingType`, Bodies `settingTypeWrite`/`settingTypePatch`): `repeat` (bool, Vorgabe false,
  Recht wie die übrigen Felder, Änderungsprotokoll).

### Protokoll
Neue Aktion `job.repeat_of` direkt nach `job.created`, Akteur wie `job.created`. Grund „Einstellungen wie Best.-Nr.
10042 Pos. 1 (Job 10042-1)“ bzw. „Vorauftrag Best.-Nr. 10043 Pos. 2 nicht intern gefertigt – normales Routing“;
`newValue` {`found`, `jobNumber`, `orderNumber`, `position`, `applied` (Schlüssel), `preferredStation` (Name oder null)}.
Unbekannte Aktionen zeigt die Oberfläche schon heute mit ihrem Namen.

### Ereignisse
Keine Änderung. Ordo und Proba lesen `repeatOf` selbst aus dem Payload der Position (Mensura); `opus.job.created`
bleibt, wie es ist. Braucht später jemand die Opus-Sicht (z. B. `found`), kommt sie als optionales Feld dazu.

### Umsetzung im Kern (nach Freigabe)
Spalte `repeat_of` (JSON) am Job, `repeat` an der Einstellungsart (Migration), `RoutingInput` mit Vorauftrag, Wahl in
`MachineChooser` (Herkunft repeat nach den Regel-Bevorzugungen), `JobReader` (Akte, Liste), Laufzettel. Simulator:
später optional `repeatOfLineItemId` im Simulator-Body (nicht in 0.9).

### Beispielfälle (`fixtures/admin/v09/`, nur Beispiele)
| Datei | Fall |
|---|---|
| `admin/v09/job-repeat-found.json` | Akte: Vorauftrag 10042-1 gefunden, Druckmodus und RIP-Vorlage übernommen, Mimaki D wieder gewählt |
| `admin/v09/repeat-of-not-found.json` | `repeatOf` ohne Opus-Job (Lieferant), `reorder` mit `filesReused` |
| `admin/v09/repeat-of-machine-inactive.json` | Maschine des Vorauftrags inaktiv, Einstellungen trotzdem übernommen |
| `admin/v09/setting-type-print-mode-repeat.json` | Einstellungsart Druckmodus mit `repeat: true` |
| `admin/v09/queue-item-repeat.json` | Listeneintrag mit Kennzeichen `repeatOf` |

## 0.10 (Entwurf 05.12.2026 vom Kern, vom Benutzer freigegeben): Einstellung aus der Bestellung (N11)

Entscheidung 9. Runde (docs/STATIONEN-START.md): **Laminat und Material** kommen als Einstellung aus der Bestellung an
die Schritte, ohne eine Regel je Wert. Umsetzung nach Vorschlag des Kerns (Option C, Freigabe des Benutzers
05.12.2026): eine neue **Regelaktion**, keine neue Herkunftsart. Nur erweitert; nichts aus 0.1–0.9 ändert sich.

### Eingang (Mensura, `sw6-mensura/docs/INTEGRATION.md` Abschnitt 1)
Payload `ldMensura` der Position: `material {id, key, name}` und `options[] {group, groupName, value, valueName}`.
Opus liest daraus wie bisher Schlüssel und Namen (Akte `lineItem.material`, Simulator `configuration.material` bzw.
`options[].valueLabel`). Stärke und Breite des Materials stehen nicht im Payload; dafür bräuchte es später eine
Erweiterung bei Mensura (nicht Teil von 0.10). Mensura ändert für 0.10 nichts.

### Regelaktion `setSettingFromOrder` (`admin-routing.schema.json#/$defs/action`)
`{type: "setSettingFromOrder", processId, settingKey, source, map?}`

- `source`: `{type: "option", group: "laminat"}` (gewählter Wert der Optionsgruppe) oder `{type: "material"}`
  (Material der Position).
- **Abbildung** in dieser Reihenfolge:
  1. `map` hat den Schlüssel aus der Bestellung (Optionswert bzw. Material-Schlüssel): dessen Wert; `null` heißt
     „bewusst ignorieren“ (z. B. `kein-laminat`).
  2. sonst `select`: der Schlüssel aus der Bestellung, wenn er eine Option der Einstellungsart ist (Startdaten
     `laminate` hat dieselben Schlüssel wie Mensura);
     `text`: der Name aus der Bestellung (`valueName` bzw. `material.name`), ohne Namen der Schlüssel;
     `number`/`bool`: nur über `map`.
  3. passt nichts: nicht gesetzt (`reason unmapped`). Der Job entsteht trotzdem, nie eine Sperre.
- **Speichern** (422 wie `setSetting`): Prozess und Einstellungsart müssen existieren, jeder Wert in `map` muss zur
  Einstellungsart passen; `group` ist frei (Auswahlhilfe aus `routing/conditions` `vocabulary.options`).
- **Vorrang:** wie `setSetting`. Je Prozess und Schlüssel gewinnt die zuerst angewendete Regel (Priorität absteigend,
  dann Name); spätere melden `setting_already_set`. Eine feste Ausnahme („Platten immer Laminat X“) bekommt also eine
  höhere Priorität als die Übernahme. Gegenüber der Vorgabe der Station (`default`) gewinnt die Regel.
  Vorauftrag (0.9) wirkt nur auf Einstellungsarten mit `repeat: true`; `laminate` und `material` bleiben ohne
  `repeat`, weil der Kunde Material und Laminat bei „gleiche Einstellungen wie …“ ändern darf und die neue Bestellung
  gelten soll. Hat ein Admin trotzdem `repeat` gesetzt, gilt 0.9 unverändert (Vorauftrag vor Regel).
- **Fähigkeit (0.7):** Der übernommene Wert zählt bei der Maschinenwahl wie ein Wert aus `setSetting`. `text` taugt
  nicht als Fähigkeit, `material` sperrt also keine Maschine („jedes Medium geht auf jeder Maschine“).
- Fehlt der Prozess in der Route: `process_not_in_route` wie bei `setSetting`. Die Aktion fügt keinen Prozess hinzu;
  dafür steht `addProcess` in derselben Regel (S6).

### Herkunft am Schritt (`admin-setting.schema.json#/$defs/settingOrigin`)
Herkunft bleibt `type: "rule"` (mit `ruleId`, `ruleName`), dazu optional `orderSource` = `{type, group, groupLabel,
key, label}` (Schnappschuss beim Routing), z. B. `{type: option, group: laminat, groupLabel: "Laminat", key:
"3j-laminat-matt", label: "3J Laminat matt"}`. Akte, Simulator und Laufzettel zeigen damit „aus der Bestellung“.
Bei allen anderen Herkünften fehlt das Feld oder ist `null`. Gespeichert wird es mit den übrigen Einstellungen des
Schritts; keine Migration für die Herkunft nötig.

### Ablauf und Simulator (`simulateResponse.trace[].actions[]`)
- Aktionsart `setSettingFromOrder`; `process` und `setting` wie bei `setSetting` (abgebildeter Wert, auch wenn
  `setting_already_set`).
- Neu `orderValue` (nur bei dieser Aktion): der Wert aus der Bestellung als `orderSource`, auch bei `unmapped` und
  `order_value_ignored`; `null` bei `order_value_missing`.
- Neue Gründe (`applied false`):
  - `unmapped`: Wert passt nicht zur Einstellungsart und steht nicht in `map`; `info` z. B. „Laminat: „Anti-Graffiti-
    Laminat“ (anti-graffiti) aus der Bestellung passt zu keinem Wert der Einstellungsart – nicht gesetzt.“
  - `order_value_ignored`: `map` bildet den Wert auf `null` ab.
  - `order_value_missing`: Optionsgruppe nicht gewählt bzw. kein Material in der Position.
- Regel-Zusammenfassung (`summary.actions`), Beispiel: „Laminieren: Laminat = Option Laminat“, „RIP: Material = Material
  der Bestellung“.

### Einstellungsart `material` (Startdaten, kein Vertragsfeld)
`kind text`, Name „Material“, ohne `repeat`, Hilfetext mit Beispiel. Wert = Materialname der Bestellung, z. B.
„Orafol 3551 7J weiß glänzend“; der Schlüssel steht weiter in der Akte (`lineItem.material`).

### Startdaten (nach dem Kern, `.github/scripts/startdaten/`)
- S6 „Laminieren bei Laminat“: zusätzlich `setSettingFromOrder` Laminieren · `laminate` ← Option `laminat`, `map` für
  abweichende Schlüssel.
- Neue Regel „Material übernehmen“ (gilt immer, Priorität 5): `material` ← Material an RIP, Druck und Laminieren.
- `sim.py`: Fälle mit Laminat- und Materialwerten, darunter ein nicht abgebildeter Laminatwert.

### Protokoll und Ereignisse
Keine neue Protokollaktion: Regeländerungen protokolliert das Änderungsprotokoll wie bisher, die Einstellungen am
Schritt entstehen mit dem Job (`job.created`). Ereignisse unverändert.

### Umsetzung im Kern (nach dem Vertrags-Merge, `kern/bestellwerte`)
`RoutingInput` mit Namen von Material und Optionswerten, Aktion in `RoutingEngine` (Validierung beim Speichern,
Anwendung, Ablauf), `SettingCatalog`/`JobReader` für `orderSource`, Laufzettel mit Kennzeichen „aus Bestellung“,
Zusammenfassung der Regel. Arbeitsplatz: Editor für die Aktion (Quelle, Gruppe mit Auswahlhilfe, Abbildungstabelle),
Anzeige „aus Bestellung“ in Akte und Simulator.

### Beispielfälle (`fixtures/admin/v010/`, nur Beispiele)
| Datei | Fall |
|---|---|
| `admin/v010/rule-laminate-from-order-request.json` | S6: Prozess Laminieren + Laminat aus Option `laminat`, `map` mit `kein-laminat → null` und einem abweichenden Schlüssel |
| `admin/v010/rule-material-from-order-request.json` | „Material übernehmen“: ohne Bedingung, Material an RIP, Druck und Laminieren |
| `admin/v010/setting-type-material-create-request.json` | Einstellungsart `material` (text, ohne repeat) |
| `admin/v010/simulate-from-order.json` | Simulator: Laminat und Material übernommen, Herkunft mit `orderSource` |
| `admin/v010/simulate-from-order-unmapped.json` | Simulator: Laminatwert ohne Abbildung (`unmapped`), kein Material (`order_value_missing`) |

## 0.11 (Entwurf 05.12.2026 vom Kern, vom Benutzer entschieden): Prüfliste (N9)

Wunsch des Benutzers (STATIONEN-START N9, Entscheidung 05.12.2026): Beim Verpacken prüft der Mitarbeiter Stückzahl,
Material, Laminat und Schnitt gegen den Auftrag – bisher nur mit dem Laufzettel. Jetzt als abzuhakende Liste, je Prozess
konfigurierbar (Startdaten nur für Verpacken), Pflicht je Prozess abschaltbar, Abweichung = Halt mit Vorschlag zum
Umleiten. Nur erweitert; nichts aus 0.1–0.10.1 ändert sich.

### Prüfpunkte am Prozess (`admin-process.schema.json`)
- `checklist`: Liste von `checklistItemDef` `{key, type, settingKey?, group?, label?, emptyLabel?, hideIfEmpty?, rerouteProcessId?}`
  (höchstens 20, `key` je Prozess eindeutig), `checklistRequired` (Vorgabe true). Lesen in `process`, schreiben in
  `processWrite`/`processPatch` (Recht wie die übrigen Felder, Änderungsprotokoll des Prozesses).
- Typen und Sollwert im Job:

| type | Sollwert (`expected` / `expectedLabel`) | Vorgabe für `label` |
|---|---|---|
| `quantity` | Stückzahl der Position, je Motiv eine Zeile (unten) | „Stückzahl“ |
| `setting` | Wert der Einstellung `settingKey` vom letzten nicht übersprungenen Schritt des Jobs, der sie trägt (`source`), lesbar wie in der Akte | Name der Einstellungsart |
| `option` | gewählter Wert der Optionsgruppe `group` aus der Bestellung (Schnappschuss am Job) | Name der Gruppe aus der Bestellung |
| `material` | Material der Position (Name, Schlüssel als `expected`) | „Material“ |
| `text` | kein Sollwert (`expected` null, `expectedLabel` leer), nur der Prüfsatz | `label` Pflicht |

- Kein Wert im Job: `expected` null, `expectedLabel` = `emptyLabel` (sonst „–“); der Punkt bleibt abzuhaken, außer
  `hideIfEmpty` (dann entfällt er).
- Prüfung beim Speichern (422, Pfad `checklist/<i>/<feld>`): `settingKey` nur und Pflicht bei `setting` (Einstellungsart muss
  existieren), `group` nur und Pflicht bei `option`, `label` Pflicht bei `text`, `rerouteProcessId` muss existieren.
- Änderungen wirken auf alle Schritte, die noch nicht fertig sind (Sollwerte werden beim Lesen aufgelöst); fertige behalten
  ihr Ergebnis.

### Stückzahl je Motiv (Entscheidung d)
- **Ein Motiv** (`motifs` 1 oder unbekannt): eine Zeile, `key` = `itemKey` (z. B. `quantity`), `label` „Stückzahl“,
  `expected` = Menge der Position, `expectedLabel` „50 Stk“, `motif` null.
- **Mehrere Motive** (n ≥ 2): **eine Zeile je Motiv**, `key` = `<itemKey>.<Nummer>` (z. B. `quantity.1` … `quantity.3`),
  `label` „Stückzahl Motiv 2 von 3“, `motif` {`number`, `of`, `name`}. `name` ist null, bis Proba Motivnamen liefert
  (dann „Stückzahl Motiv 2 von 3 – Rückseite“ o. ä.; der `key` bleibt die Nummer).
  - Menge je Motiv (`expected`): `perMotif` aus Mensura, wenn Menge = Motive × `perMotif` (Mensura `motifMode multiply`).
  - Sonst (freie Aufteilung, `split`): `expected` null, `expectedLabel` „Teilmenge – gesamt 100 Stk, freie Aufteilung“.
- Mensura erlaubt bis 1.000 Motive; es gibt keine Obergrenze für Zeilen. Der Arbeitsplatz darf bei vielen Motiven
  „alle Motive abhaken“ anbieten, schickt aber jeden `key` einzeln.

### Am Schritt (`admin-job.schema.json#/$defs/step`)
- `checklist`: `stepChecklist` {`required`, `items[]`, `checkedAt`, `checkedBy`} oder null (Prozess ohne Prüfliste).
- `items[]` = `checkItem` {`key`, `itemKey`, `type`, `label`, `expected`, `expectedLabel`, `motif`, `source`, `rerouteHint`, `ok`}.
  `rerouteHint` = Vorschlag für das Umleiten: `rerouteProcessId` des Punkts, sonst bei `setting` der Prozess aus `source`,
  sonst null; mit `station` (stationBrief oder null) = Ziel für `stepReroute.toStationId`: Standardstation des Prozesses,
  wenn aktiv, sonst erste aktive nach Reihenfolge, null ohne aktive Station (Mitarbeiter wählt).
  `ok` null vor dem „Fertig“, true danach, false für Punkte einer gemeldeten Abweichung.
- Arbeitsliste (`admin-queue.schema.json#/$defs/queueItem`): `checklist` {`required`, `count`} oder null, fehlt vor 0.11.
  `count` = abzuhakende Zeilen (mit Zeilen je Motiv) für das Kennzeichen „Prüfliste (n)“; die Punkte selbst nur in der Akte.
- Abgehakt wird im Gerät (Arbeitsplatz, abgestimmt 05.12.2026): Haken lokal je `stepId` (sessionStorage), ab zwei
  Motiven „alle Motive abhaken“ als Bedienhilfe (geschickt wird trotzdem jeder Schlüssel einzeln). Verbindlich ist das „Fertig“. Nach dem „Fertig“ sind Sollwerte, `ok`,
  `checkedAt` und `checkedBy` eingefroren (gespeichert am Schritt).

### Fertig (`stepFinish.checklist`)
- `[{key, ok: true}]` je abgehaktem Punkt (Adresse = `items[].key`, also auch `quantity.2`).
- `required` true: Fehlt ein Punkt → 422 `OPUS__CHECKLIST_INCOMPLETE` mit `meta.missing` (Schlüssel) und `meta.job`;
  gilt auch für „Fertig ohne Start“. `ok: false` oder unbekannter `key` → 422 `OPUS__VALIDATION_FAILED`
  (Pfad `checklist/<i>`). Abweichungen gehen nicht über „Fertig“, sondern über „Problem melden“.
- `required` false: Liste ist Hinweis; mitgeschickte Haken werden gespeichert, fehlende bleiben `ok` null.
- Erledigt eine Integration den Schritt (`finishByIntegration`, z. B. Proba), gilt die Prüfliste nicht.

### Abweichung (`stepBlock` mit `check_failed`, Entscheidung c)
- „Problem melden“ mit `reasonCode check_failed` und `checkKeys` (Pflicht, bekannte `items[].key`), `note` optional.
- Opus hält den Schritt an (wie 0.3), `blockReason` z. B. „Prüfung: Laminat – erwartet 3J Laminat matt“ (+ note),
  setzt `ok` false an diesen Punkten, Ereignis `opus.step.problem_reported` mit `blockReasonCode check_failed`,
  `customerActionRequired` false (intern zu lösen; `customerActionByReason` ergänzt).
- Weiter wie bisher: freigeben (`stepUnblock`, Punkte wieder `ok` null) oder Umleiten (0.8, z. B. „Neu drucken“); der
  Arbeitsplatz bietet `rerouteHint` (Prozess und `station`) der gemeldeten Punkte als Ziel an und belegt `reasonCode`
  mit `reprint` vor. Opus leitet nicht selbst um.
- Ordo: neuer `blockReasonCode` `check_failed` (bisher unbekannte Codes zeigt Ordo mit dem Text `blockReason`).

### Protokoll und Ereignisse
- `step.finished`: `newValue.checklist` = [{`key`, `label`, `expectedLabel`, `ok`}] (nur bei Schritten mit Prüfliste),
  Akteur und Zeit wie bisher – damit ist „wer hat wann was abgehakt“ belegt.
- `step.blocked` mit `check_failed`: `newValue.checkKeys` und die Punkte wie oben.
- Keine neue Protokollaktion und kein neues Ereignis; `opus.step.finished` unverändert.

### Laufzettel (Dokument, kein Schema)
Am Schritt mit Prüfliste je Punkt ein Kästchen ☐ mit `label` und `expectedLabel`, bei mehreren Motiven je Motiv eine Zeile.

### Abgrenzung
- N9: Sichtprüfung der Ware gegen den Auftrag an einem Schritt, Folgen bei Abweichung.
- Nicht N9: Pakete, Gewicht, Maße, Packvorschlag und Label (Vectura an „Versand“, contract/paketschein); Freigabe erst,
  wenn alle internen Positionen fertig sind (N6); Versandstatus (`statusOnFinish` `shipping_ready` am Verpacken bleibt).
  Bohrungen entfallen für die interne Produktion (Mensura I8-13), daher kein Prüfpunkt.

### Migration (nur beschrieben, baut der Kern)
`ld_opus_process`: `checklist` JSON NULL, `checklist_required` TINYINT(1) NOT NULL DEFAULT 1.
`ld_opus_job_step`: `checklist` JSON NULL (Ergebnis beim „Fertig“ bzw. `ok` false bei Abweichung). Idempotent, Zeitstempel
im Opus-Bereich. Startdaten: Prüfliste für Verpacken (Stückzahl → Druck, Material → Druck, Laminat mit „kein Laminat“,
Schnittart mit „kein Schnitt (auf Rolle)“).

### Beispielfälle (`fixtures/admin/v011/`, `fixtures/events/v011/`, nur Beispiele)
| Datei | Fall |
|---|---|
| `admin/v011/process-verpacken-checklist.json` | Prozess Verpacken mit Prüfliste (Pflicht) |
| `admin/v011/process-patch-checklist-request.json` | Prüfliste ändern, mit Prüfsatz (`text`) |
| `admin/v011/step-verpacken-checklist.json` | Schritt in Arbeit: 3 Motive × 5 Stk, Material, Laminat, Schnitt mit Herkunft und Umleit-Vorschlag |
| `admin/v011/step-verpacken-checklist-done.json` | derselbe nach „Fertig“: alle ok, `checkedAt`/`checkedBy` |
| `admin/v011/step-checklist-one-motif.json` | ein Motiv, kein Laminat und kein Schnitt (`emptyLabel`), Prüfsatz |
| `admin/v011/step-checklist-split.json` | zwei Motive mit freier Aufteilung (`expected` null) |
| `admin/v011/step-finish-checklist-request.json` | „Fertig“ mit allen Haken |
| `admin/v011/step-block-check-failed-request.json` | Abweichung Laminat (`check_failed`, `checkKeys`) |
| `admin/v011/checklist-incomplete.json` | 422 `OPUS__CHECKLIST_INCOMPLETE` mit `meta.missing` und `meta.job` (Verpacken in Arbeit) |
| `admin/v011/queue-item-checklist.json` | Eintrag der Arbeitsliste mit `checklist` {`required`, `count`} |
| `events/v011/step-problem-reported-check-failed.json` | `opus.step.problem_reported` mit `check_failed` |

## 0.12 (Entwurf 05.12.2026 vom Kern, vom Benutzer entschieden, mit Vectura abgestimmt): Sammelversand (N6a)

> **Mit 0.30 entfallen**, nur noch zum Nachlesen (alte Protokolleinträge).

Entscheidungen des Benutzers (05.12.2026, über Opus-Entwicklung): Gewartet wird an „Versand“; Opus speichert die
Gruppen, sie sind an „Versand“ änderbar (Protokoll); ein Planer darf trotz fehlender Position freigeben (z. B.
Teillieferung, Grund Pflicht); jetzt N6a, Paketschein und Carrier (N6b) später; „ohne Verpackung“ heißt ein gemeinsames
Paket für mehrere Positionen; Kundenmail bei „Versand fertig“ auch ohne Sendungsnummer, Nummern vorher von Hand
eintragbar; bei Abholung „Abholbereit“ mit eigenem Ereignis. Grundlage: INTEGRATION.md „Opus → Vectura“, Auskunft Ordo
(main 7ec1fa6) und Vectura (main c3fc017), Vectura hat den Vorschlag am 05.12. gegengelesen. Nur erweitert.
Fassung 2 (05.12.): Rückmeldungen von Vectura (actor, Ablehnung per Ausnahme, Wiederholung) und Arbeitsplatz (Warnungen,
Adresse/Versandart, angehaltene Jobs, Aktionen am Versand-Schritt, stornierte Jobs) eingearbeitet.

### Station „Versand“
- Neu `station.shipping` (lesen, anlegen, ändern), höchstens eine Station, wie `dataCheck`. Opus erkennt „Versand“
  daran, nicht am Namen. Ohne Station `shipping` gibt es keine Gruppen und alles läuft wie bisher.

### Sendungsgruppen
- **Bildung:** Opus ordnet jeden Job, dessen Route einen Schritt an „Versand“ hat, beim Anlegen einer Gruppe zu:
  dieselbe Bestellung, derselbe Termin (`ldDeliveryDate` der Position bzw. `ld_delivery_date` der Bestellung; ohne
  Termin zählt „ohne Termin“ als ein Wert) und dieselbe Lieferadresse (heute die eine Lieferung der Bestellung; gibt es
  später Adressen je Position, deren Schlüssel). Externe Positionen (Lieferanten) gehören nie dazu
  (`externalLineItems` nur zur Info). Liefert Vectura später Gruppen (`packaging`, N6b), übernimmt Opus deren interne
  Gruppen (`sourceType internal`).
- **Anzeige je Gruppe:** Lieferadresse (`address`, null bei Abholung) und Versandart (`shippingMethod`, ohne Preis),
  damit an „Versand“ das Ziel sichtbar ist. Fehlt ein Job und steht er angehalten an seiner Station, trägt
  `groupJob.blocked` Grund und Text, `waitingFor[].blocked` true („fehlt noch: 10070-3 · Laminieren · angehalten (Material
  fehlt)“).
- `groupKey` vergibt Opus je Bestellung (`opus-1`, `opus-2` …), Anzeige „Sendung 1“. `origin` rule, manual (an
  „Versand“ neu gebildet), release (beim Freigeben abgeteilt).
- **Status:** `collecting` (es fehlen Jobs an „Versand“), `ready` (alle da), `done` (Versand fertig bzw. abholbereit;
  danach fest). „Angekommen“ = alle Schritte vor „Versand“ erledigt oder übersprungen.
- **Gemeinsames Paket:** Eine Gruppe ist eine Sendung; die Positionen gehen zusammen raus (auch in ein Paket). Wie viele
  Pakete und was in welches, sagt in N6b Vecturas Packvorschlag; N6a speichert keine Pakete.

### Warten an „Versand“
- Der Versand-Schritt eines Jobs ist `ready` erst, wenn seine Gruppe `ready` ist. Bis dahin: status `waiting`,
  `ready` false, `step.collect`/`queueItem.collect` mit `arrived`/`total` und `waitingFor` (Job und aktuelle Station),
  `allowedActions` ohne start/finish. Die Liste zeigt ihn in „wartet“ mit Chip „Sammelversand 2 von 3 da“.
- **Aktionen am Versand-Schritt** (Rückmeldung Arbeitsplatz): `finish` gibt es an Schritten mit `collect` nie; der
  Arbeitsplatz bietet stattdessen „Sendung öffnen“ bzw. „Versand fertig …“ (Versand-Ansicht über `job.order.id`). Sonst
  wie bisher: `block` („Problem melden“ an der Ware im Versand), `reroute`, `skip`, `move`, bei ready auch `start`.
  Ein angehaltener Versand-Schritt hält die Gruppe an: kein finish/pickupReady in `allowedActions` (sonst 409
  `OPUS__SHIPMENT_GROUP_INCOMPLETE`), bis er freigegeben ist. **Überspringen** des Versand-Schritts nimmt den Job aus der
  Gruppe (Protokoll `shipment.removed`, er wird nicht über Opus versendet); danach wird die Gruppe neu bewertet.
- Kommt ein Job an „Versand“ an und die Gruppe ist noch unvollständig: Ereignis `opus.step.collect_waiting`
  (statusKey `collect_waiting`, „Wartet auf andere Positionen“) – Ordo braucht nur den Katalogeintrag.
- Wird die Gruppe vollständig (letzter Job kommt an, Job abgebrochen, verschoben, freigegeben): alle Versand-Schritte
  der Gruppe werden gleichzeitig dran, `opus.step.ready` je Job (mit `shipmentGroup`).
- **„Fertig“ am Versand-Schritt** geht nicht mehr einzeln (409 `OPUS__SHIPPING_VIA_GROUP`), sondern je Gruppe. „Start“
  am Schritt bleibt (Stand `statusOnStart` wie bisher).

### Ändern an „Versand“
- **Verschieben** (`shipment-group/{id}/move`, ld_opus.worker an „Versand“ oder ld_opus.planner): Jobs in eine andere
  offene Gruppe derselben Bestellung oder in eine neue (`toGroupId` null). Leere Gruppen entfallen. Danach werden beide
  Gruppen neu bewertet (dran bzw. wartet wieder). Protokoll `shipment.moved` je Job (von/nach Gruppe, Hinweis).
- **Trotzdem freigeben** (`…/release`, nur ld_opus.planner, nur collecting): Grund Pflicht – `partial_delivery`
  „Teillieferung“ (vorgegeben) oder `other` mit Hinweis. Die angekommenen Jobs bilden eine neue Gruppe (origin release,
  ready), die fehlenden warten in der alten weiter. Protokoll `shipment.released` je Job.
- Jede Änderung erhöht `revision`; `expectedRevision` veraltet → 409 `OPUS__SHIPMENT_GROUP_CHANGED` mit aktueller
  Versand-Ansicht (`meta.shipping`). Beim Verschieben gilt das auch, wenn die Zielgruppe inzwischen `done` oder entfallen
  ist (ihre Revision wird nicht mitgeschickt); Zielgruppe einer anderen Bestellung → 422 `OPUS__VALIDATION_FAILED`
  (Pfad `toGroupId`).

### Versand fertig und Abholbereit
- **„Versand fertig“** (`…/finish`, ld_opus.worker an „Versand“, nur ready, nicht bei Abholung): Feld für
  Sendungsnummern (von Hand, mehrere oder keine) und Häkchen „Kunden benachrichtigen“ (Vorgabe an). Ablauf:
  1. Mit Vectura: zuerst Meldung an Vectura (unten). Lehnt Vectura ab → 422 `OPUS__SHIPMENT_REPORT_FAILED`
     (`meta.vecturaErrors`), nichts geändert. Warnungen (z. B. `duplicate_tracking`) sind kein Fehler; sie kommen in
     `warnings` der Antwort (nur bei finish), der Arbeitsplatz zeigt sie als Hinweis.
  2. Alle Versand-Schritte der Gruppe erledigt (wartende mit Start zur selben Zeit), `opus.step.finished` je Job
     mit `statusOnFinish` (z. B. `shipping_ready`) und `shipmentGroup`; Gruppe `done` mit Nummern, `notifyCustomer`,
     `vecturaShipmentId`. Protokoll `shipment.finished` je Job.
  3. Ohne Vectura nur Schritt 2; Ordo zeigt „Übergabe an Versand“.
- Gruppe `collecting` → 409 `OPUS__SHIPMENT_GROUP_INCOMPLETE`.
- **„Abholbereit“** (`…/pickup-ready`, nur bei Abholung = `order.customFields.ld_vectura_pickup`): wie Schritt 2, aber
  keine Meldung an Vectura; Ereignis `opus.shipment.pickup_ready` einmal je Gruppe (statusKey `pickup_ready`, jobId =
  erster Job, alle Positionen in `shipmentGroup.lineItemIds`). Vectura schickt darauf später die Mail „Abholbereit“
  (Vectura, noch nicht gebaut). Protokoll `shipment.pickup_ready` je Job.

### Meldung an Vectura (mit Vectura abgestimmt, Vertragserweiterung dort)
Opus ruft `Lohndruckerei\Vectura\Service\ShipmentService::registerExternal` (PHP-Dienst, `$container->has()`), nicht die
HTTP-Route:

| Feld | Wert |
|---|---|
| `source` / `origin` | `internal` (neu bei Vectura; Vorgabe `notifyCustomer` true, Opus gibt es immer ausdrücklich mit) |
| `externalId` | `opus:<groupId>` – Idempotenz; „Trotzdem freigeben“ ergibt eine neue Gruppe und damit eine neue ID |
| `groupKey` | `groupKey` der Gruppe (neu, optional bei Vectura; dort gespeichert und in `getShipments` zurück) |
| `orderId`, Positionen | Bestellung und `lineItems[{orderLineItemId, quantity}]` aller Jobs der Gruppe (ohne abgebrochene); `quantity` immer ausdrücklich = Menge des Jobs (nie null – bei Vectura hieße das „ganze offene Menge“) |
| `trackingCodes` | die von Hand eingetragenen Nummern, auch leer (Pflichtfeld, leere Liste erlaubt; Mail ohne Block mit Sendungsnummern, Ereignisse mit leeren Listen) |
| `notifyCustomer` | Häkchen „Kunden benachrichtigen“ |
| `actor` | Pflicht: `{type: 'user', userId, name}` des Mitarbeiters, der „Versand fertig“ drückt |
| `occurredAt` | Zeitpunkt von „Versand fertig“ (ISO 8601) |

**Ablehnung:** Vectura wirft `Lohndruckerei\Vectura\Service\ShipmentException` (erbt von `\RuntimeException`). Opus bindet
keine Vectura-Klassen fest ein: Es fängt `\RuntimeException`, liest den Code über `method_exists($e, 'getErrorCode')`
(`invalid_input`, `order_not_found`, `line_item_not_found`, `delivery_not_found`; sonst `unknown`) und den Text aus
`getMessage()` → `meta.vecturaErrors[{code, detail}]`. Warnungen stehen in `warnings[]` der normalen Antwort (neben
`created`).

**Klartext in `detail`** (Ergänzung 06.12.2026, R21-1, kein neues Feld): In `meta.vecturaErrors[].detail` und
`warnings[].detail` steht bei bekannten Codes Opus' Klartext aus Vecturas Zusatzfeldern, in der Sprache des Benutzers;
eine Position heißt wie im Arbeitsplatz Jobnummer und Name, z. B. „Position 10011-1 „Aufkleber rund“: bestellt 500,
gemeldet 600“ (`quantity_exceeded`) oder „Nummer ZX123 ist schon an einer anderen Sendung, keine neue Sendung“
(`duplicate_tracking`). Bekannt sind die Warnungen `quantity_exceeded`, `tracking_code_invalid`, `carrier_unknown`,
`duplicate_tracking` und die Ablehnungen `line_item_not_found`, `order_not_found`, `delivery_not_found`. Sonst, oder wenn
Zusatzfelder fehlen, bleibt Vecturas Text (`detail` bzw. `message` der Warnung, `getMessage()` der Ablehnung).

**Reihenfolge und Wiederholung:** zuerst Vectura, danach ändert Opus seine Daten (eine Transaktion). Scheitert Opus nach
erfolgreicher Meldung, liefert ein erneuter „Versand fertig“ mit derselben `externalId` dieselbe Sendung (`created`
false, keine zweite Mail); Opus speichert die `vecturaShipmentId` auch dann. `externalId` bleibt deshalb streng stabil
(`opus:<groupId>`, nie neu vergeben) – ohne Sendungsnummern ist sie der einzige Schutz vor doppelten Sendungen.

Vectura legt die Sendung an und löst `ld_vectura.shipment.shipped` aus (eine Sendung, eine Mail, auch mit mehreren
Nummern); Ordo setzt daraus „Versendet“. Die Prüfung auf doppelte Nummern (Vectura sendungen.md 5.3) gilt unverändert.
In N6b kommt `labelReference` dazu (vorbereitete Sendung aus dem Label wird versendet).

### Sonderfälle
- **Abbruch/Teilstorno** (opus.job.cancelled, auch Ordo „cancelled“ bzw. Position extern): Job zählt sofort nicht mehr
  mit (bleibt in `jobs` mit jobStatus `cancelled`, Anzeige „storniert“, wird nicht an Vectura gemeldet); sind danach alle
  übrigen da, wird die Gruppe ready.
- **Umleiten:** Ein Job, der von „Versand“ (oder davor) zurückgeleitet wird, ist nicht mehr angekommen – eine `ready`
  Gruppe wird wieder `collecting`, die übrigen warten (gestartete Versand-Schritte bleiben in Arbeit, „Versand fertig“
  geht erst wieder bei ready). Gruppen `done` bleiben unverändert; ein danach neu angelegter Versand-Schritt bekommt
  eine neue Gruppe.
- **Neue Position später** (Job nachträglich angelegt, gleicher Termin und Adresse): kommt in die offene Gruppe
  (collecting oder ready → collecting), sonst in eine neue.
- **Termin ändert sich** nach dem Anlegen: Gruppe bleibt; umsortieren per Verschieben.
- 0.13.1: **Abholung/Versand, Versandart oder Lieferadresse ändern sich** nach dem Anlegen: siehe README 0.13.1.

### Ereignisse und Protokoll
- Neu `opus.step.collect_waiting`, `opus.shipment.pickup_ready`; neues Feld `shipmentGroup` {groupId, groupKey, label,
  status, arrived, total, pickup, lineItemIds} bei diesen und bei opus.step.ready/started/finished an „Versand“.
- Protokoll (Job): `shipment.grouped` (beim Anlegen), `shipment.moved`, `shipment.released`, `shipment.finished`
  (newValue: groupKey, trackingCodes, notifyCustomer, vecturaShipmentId), `shipment.pickup_ready`, `shipment.removed`
  (Versand-Schritt übersprungen), `shipment.waiting`
  (Gruppe wieder unvollständig).
- `JobStatusProvider.statusKey` nimmt auch `collect_waiting` und `pickup_ready`.

### Rechte
Ansicht `ld_opus.viewer`; verschieben, Versand fertig, Abholbereit `ld_opus.worker` mit Zuordnung zur Station „Versand“
(0.5) oder `ld_opus.planner` (nur verschieben); trotzdem freigeben nur `ld_opus.planner`. Keine Preise, keine
Versandkosten.

### Migration (nur beschrieben, baut der Kern)
- `ld_opus_shipment_group`: id, order_id, order_version_id, group_key, label, origin, status, due_date (DATE NULL),
  address_key, pickup, tracking_codes (JSON), notify_customer, vectura_shipment_id, release (JSON), finished_at,
  finished_by_type/_id/_name, revision, created_at, updated_at; eindeutig (order_id, group_key).
- `ld_opus_job.shipment_group_id` BINARY(16) NULL (ohne Fremdschlüssel nach außen; abgebrochene Jobs behalten den Verweis
  zur Nachverfolgung, zählen aber nicht mit).
- `ld_opus_station.code` `shipping` (neben `data_check`), gesetzt über `station.shipping`; zweite Station → 422
  `OPUS__VALIDATION_FAILED` (Pfad `shipping`, wie `dataCheck`).
- Bestehende offene Jobs: beim Update einmal gruppieren (gleiche Regel); Startdaten setzen `shipping` an „Versand“.

### Abstimmung
- **Vectura** (bestätigt 05.12.): `registerExternal` mit `source internal`, `origin internal`, optional `groupKey`,
  Vorgabe `notifyCustomer` true bei `internal`; leere `trackingCodes` gehen schon heute; keine `packages` in N6a (kommen
  mit `packaging`/`createLabel` in N6b). Vectura baut das als eigenen Vertrag `contract/sendung-intern` nach der Freigabe
  von N6a, vor dem Opus-Kern. N6b (Packvorschlag,
  Label, `prepared`, `labelReference`, Carrier) später.
- **Ordo:** Katalogeintrag `collect_waiting` → „Wartet auf andere Positionen“ (optional `pickup_ready` → „Abholbereit“);
  „Versendet“ bleibt `ld_vectura.shipment.shipped`. Sonst nichts.
- **Arbeitsplatz:** Versand-Ansicht (Gruppenkarten mit Jobs und fehlenden Stationen, Verschieben, Freigeben mit Grund,
  Versand fertig mit Nummernfeld und Häkchen, Abholbereit), Chip in der Liste, Station-Editor Schalter „Versand“.

### Beispielfälle (`fixtures/admin/v012/`, `fixtures/events/v012/`, nur Beispiele)
| Datei | Fall |
|---|---|
| `admin/v012/shipping-view-collecting.json` | Bestellung 10070: 2 von 3 da, die Platte angehalten am Laminieren, ein stornierter Job, eine externe Position |
| `admin/v012/shipping-view-released.json` | nach „Trotzdem freigeben“ (Teillieferung): Sendung 2 ready, Sendung 1 wartet auf die Platte |
| `admin/v012/shipping-view-done.json` | Sendung 2 versendet mit zwei Nummern, Vectura-Sendung |
| `admin/v012/shipping-view-pickup.json` | Abholung: „Abholbereit“ statt „Versand fertig“ |
| `admin/v012/shipping-view-no-vectura.json` | ohne Vectura, alle da |
| `admin/v012/group-move-request.json` | Job in eine neue Gruppe |
| `admin/v012/group-release-request.json` | Freigeben mit Teillieferung |
| `admin/v012/group-finish-request.json` / `group-finish-no-tracking-request.json` | Versand fertig mit bzw. ohne Nummer |
| `admin/v012/group-pickup-ready-request.json` | Abholbereit |
| `admin/v012/step-shipping-collecting.json` | Versand-Schritt wartet (`collect`), fehlender Job angehalten |
| `admin/v012/step-shipping-ready.json` | Versand-Schritt dran, `allowedActions` ohne finish |
| `admin/v012/shipping-view-finish-warning.json` | Antwort auf „Versand fertig“ mit Warnung `duplicate_tracking` |
| `admin/v012/queue-item-collecting.json` | Listeneintrag mit Chip |
| `admin/v012/shipment-group-incomplete.json`, `shipment-group-changed.json`, `shipping-via-group.json`, `shipment-report-failed.json`, `release-invalid.json` | Fehler |
| `admin/v012/station-versand.json`, `station-patch-shipping.json` | Station mit `shipping` |
| `admin/v012/station-shipping-duplicate.json` | zweite Versand-Station (422) |
| `events/v012/step-collect-waiting.json`, `shipment-pickup-ready.json`, `step-finished-shipping.json` | Ereignisse |

## 0.12.1 (Nachtrag 05.12.2026 vom Kern, vom Benutzer freigegeben): Klartext statt Schlüssel

Gefunden beim Nachschliff-Test des Arbeitsplatzes. Die Form bleibt gleich; nur Wert und Texte werden genauer.

- **`setSettingFromOrder`, Einstellung vom Typ text** (z. B. Druck: Material): Wert ist der Name aus der Bestellung
  (`label`), sonst der Name aus dem Vokabular (Mensura, z. B. Materialname „Fassadenfolie“), sonst wie bisher der
  Schlüssel (`fassadenfolie`). `orderValue.label` bzw. `orderSource.label` bleiben, was die Bestellung trägt (auch
  `null`); select, number und bool unverändert.
- **Texte der Gründe** (`info` bei `unmapped`, `order_value_ignored`, `order_value_missing`): Gruppe und Wert mit Namen
  aus der Bestellung, sonst aus dem Vokabular, sonst Schlüssel, z. B. „Option „Veredelung“ in der Bestellung nicht
  gewählt – … nicht gesetzt.“ statt „Option „veredelung“ …“. Der Arbeitsplatz zeigt `info` wie bisher unverändert an.
- Das Vokabular ist dasselbe wie in `routingConditionsResponse.vocabulary` (Mensura, wenn aktiv); ohne Mensura bleibt
  es beim Schlüssel. Später liefert es Mensuras `VocabularyProvider` (R18-2), ohne Änderung am Vertrag.

## 0.13 (Entwurf 06.12.2026 vom Kern, vom Benutzer entschieden, mit Ordo abgestimmt): Verpackung und Versand zusammen, Teilmengen (N6c)

> **Mit 0.30 entfallen**, nur noch zum Nachlesen (alte Protokolleinträge).

Bisher lagen „Verpacken“ (Prüfliste) und „Versand“ (Sammelstation, 0.12) hintereinander: jede Position musste an
„Verpacken“ einzeln fertig werden, bevor sie an „Versand“ auf die anderen wartete. In der Praxis wird eine Sendung
zusammen verpackt und gleich verschickt. 0.13 legt beides an **einer** Sammelstation zusammen und erlaubt, eine Sendung
in Teilen zu verschicken.

**Entscheidungen des Benutzers (06.12.2026):**

| Nr. | Entscheidung |
|---|---|
| 1 | Nur Fall B1: die Ware ist fertig, nur der Versand geht in Teilen (keine Teilproduktion). |
| 2 | Die Prüfliste wird je Position im Dialog „Versand fertig“ bzw. „Abholbereit“ abgehakt; fehlt bei Pflicht-Prüfliste ein Haken → `OPUS__CHECKLIST_INCOMPLETE`. |
| 3 | Neue Aktion `shipment-group/{id}/start` („Verpacken beginnen“). |
| 4 | Eine Teilmenge legt den Rest automatisch in eine neue Gruppe (origin `partial`, status `ready`). |
| 5 | Umstellung per Startdaten-Skript: VERS-Schritte offener Jobs überspringen (Automatik, mit Grund); Abbruch mit Liste, wenn an VERS noch eine Gruppe offen ist. |

**Ablauf an der Station „Verpackung“** (Station mit `shipping: true`, `statusOnStart` packing_started, `statusOnFinish`
shipping_ready, Beispiel `station-verpackung.json`):

1. Positionen kommen an, warten wie in 0.12 (collecting → ready; Schritt `collect_waiting`).
2. **„Verpacken beginnen“** (`POST /_action/ld-opus/shipment-group/{groupId}/start`, Body `groupStart`, nur `ready`):
   startet alle noch nicht begonnenen Schritte der Gruppe (`opus.step.started` mit packing_started, wie bisher an
   „Verpacken“). `groupJob.started` wird true. Ist keiner mehr offen, einer angehalten oder die Revision veraltet →
   409 `OPUS__SHIPMENT_GROUP_CHANGED` mit `meta.shipping`. Ohne „beginnen“ dürfen `finish`/`pickup-ready` trotzdem
   direkt aus `ready` kommen (die Schritte werden dann im selben Zug begonnen und erledigt, wie in 0.12).
3. **„Versand fertig“ / „Abholbereit“** mit Prüfliste je Position (`checklists`) und optional Teilmengen (`quantities`).

**Jobkarte und Einzelschritt** (Rückmeldung Arbeitsplatz, 06.12.2026):

- `groupBrief` (`step.collect`, `queueItem.collect`) trägt ab 0.13 `started` (Anzahl begonnener Schritte der Gruppe)
  und `allowedActions` der Gruppe (start, finish, pickupReady). So bietet die Jobkarte „Verpacken beginnen“ bzw.
  „Versand fertig“ selbst an.
- Wie seit 0.12: `start` am einzelnen Schritt der Sammelstation bleibt erlaubt; `block` („Problem melden“) geht an
  ready- und in_progress-Schritten über die normale Schritt-Route; `finish` am Schritt nicht (409
  `OPUS__SHIPPING_VIA_GROUP`, nur je Gruppe).
- Ein angehaltener Schritt setzt `groupJob.blocked`; solange fallen start, finish und pickupReady aus den
  `allowedActions` der Gruppe.
- `groupJob.allowedActions` (ab 0.13) = Aktionen am Schritt wie `step.allowedActions` (praktisch start, block,
  unblock), damit der Dialog je Position weiß, was geht.

**Prüfliste bei jeder Teilsendung.** Jeder `groupJob` trägt ab 0.13 `checklist` (Form wie `step.checklist` aus 0.11;
`null` = Prozess ohne Prüfliste). Der Dialog „Versand fertig“/„Abholbereit“ zeigt je Position die Punkte; im Body
`checklists: [{stepId, checklist: [keys]}]`.

- Gilt bei **jeder** Teilsendung, nicht nur bei der letzten (sonst gingen 300 Stück ungeprüft raus): Pflicht für jeden
  Schritt der Gruppe, dessen Prüfliste `required` ist (checklistRequired).
- Sollwert der Stückzahl: in einer offenen Gruppe `items[quantity].expected` = `groupQuantity`. Schickt der Dialog eine
  kleinere Menge in `quantities`, nimmt der Server diese Menge als Sollwert und hält sie so fest. Bei Stückzahl je
  Motiv (`quantity.<n>`) gilt der Sollwert je Motiv nur bei der vollen Menge der Position; bei einer Teilmenge friert der
  Server `expected` null und `expectedLabel` „Teilmenge“ ein (abgehakt wird trotzdem).
- Ablage: je Teilsendung an der Gruppe (`ld_opus_shipment_group.checklists`, JSON je jobId: items mit ok, checkedAt,
  checkedBy) und im Protokoll `shipment.finished` bzw. `shipment.pickup_ready`. In der Admin-API ist das
  `groupJob.checklist` der **fertigen** Gruppe (eingefroren, Sollwert = versendete Menge, checkedAt/checkedBy gesetzt).
  In einer neuen oder offenen Gruppe ist `groupJob.checklist` immer frisch (ok null, checkedAt/checkedBy null).
  `step.checklist` bekommt erst mit der letzten Teilsendung den Stand (der letzten Teilsendung).
- Fehlt etwas → 422 `OPUS__CHECKLIST_INCOMPLETE` mit `meta.groupId` und `meta.missingSteps` (`[{stepId, jobId,
  jobNumber, missing}]`), wie die anderen 422 **ohne** `meta.shipping`; nichts geändert, nichts an Vectura gemeldet.
  Schritt nicht in der Gruppe oder unbekannter Schlüssel → 422 `OPUS__VALIDATION_FAILED`. Abweichung → wie bisher
  „Problem melden“ (`check_failed`, 0.11).
- Statuscode **422** wie `OPUS__CHECKLIST_INCOMPLETE` am Schritt (0.11), damit der Arbeitsplatz denselben Fehler gleich
  behandelt (bestätigt von Opus-Entwicklung 06.12.2026).
behandelt (bestätigt von Opus-Entwicklung 06.12.2026).

**Teilmengen** (`quantities: [{jobId, quantity}]`, nur für Positionen, die nicht ganz gehen; bei „Versand fertig“ und
bei „Abholbereit“ gleich):

- Mengen sind in Opus immer **Stück** (Shopwares Menge der Position, z. B. 500 Aufkleber); Maße und Flächen gelten je
  Stück. Deshalb hat `groupJob` keine Einheit.

- `groupJob.groupQuantity` = Menge dieser Position in dieser Gruppe, `shippedQuantity` = schon mit anderen, fertigen
  Gruppen versendet bzw. abholbereit, `quantity` = bestellte Menge (unverändert).
- Fehlt ein Job in `quantities`, geht seine ganze `groupQuantity`. 1 ≤ quantity ≤ groupQuantity, sonst 422
  `OPUS__VALIDATION_FAILED` (Pfad `quantities/<i>/quantity` bzw. `quantities/<i>/jobId`).
- Weniger als `groupQuantity`: die Gruppe wird mit der Teilmenge done; der Rest kommt in eine **neue Gruppe** (origin
  `partial`, status `ready`, `fromGroupId` = diese Gruppe, gleiche Adresse und Versandart). Der Schritt bleibt
  `in_progress`, bis die letzte Teilmenge geht; erst dann `opus.step.finished` (und ggf. `opus.job.finished`).
- An Vectura geht je Position die Menge dieser Teilsendung (`registerExternal`, Positionen mit quantity). Hinweise von
  Vectura (z. B. `quantity_exceeded`) kommen wie in 0.12 in den Warnungen der Antwort zurück.
- Beispiel `shipping-view-partial.json`: 500 Folien bestellt, 300 mit „Sendung 2“ versendet (Prüfliste mit Sollwert 300
  eingefroren), „Sendung 3“ (partial) mit 200 bereit (Prüfliste frisch, Sollwert 200), `shippedQuantity` 300.

**Ordo und Ereignisse unverändert.** Ordo hat bestätigt (06.12.2026): Reihenfolge collect_waiting → ready →
started[packing_started] passt; Mengen nimmt Ordo nur von Vectura, Mengen in Opus-Ereignissen werden ignoriert;
Regel 7 behandelt „teilweise versendet“ als Endzustand; erst versendet, dann `step.finished` und `job.finished`. Deshalb
keine neuen Ereignisse und kein neuer Positionsstatus.

**Ein Ereignis-Feld für Vectura** (Wunsch von Vectura, 06.12.2026): `shipmentGroup` bekommt in allen Ereignissen, die
es tragen (vor allem `opus.shipment.pickup_ready`), zusätzlich `lineItems: [{orderLineItemId, quantity}]` mit der Menge
der Position **in dieser Gruppe** – dieselbe Form wie bei `registerExternal`. Sonst zeigt Vecturas Abholbereit-Mail bei
300 von 500 Stück „500 ד. Rein additiv: `lineItemIds` bleibt, Ordo ignoriert das Feld. `quantity` ist immer > 0, an
Vectura wie im Ereignis (Positionen ohne Menge in der Gruppe gibt es nicht). Beispiel
`fixtures/events/v013/shipment-pickup-ready-partial.json`.

**Bekannte Grenze (Ordo, 06.12.2026):** Bei „Abholbereit“ mit Teilmenge setzt Ordo schon beim ersten Teil „Abholbereit“
für die ganze Position – nach Regel 7 ein End-Stand; „Teilweise abholbereit“ gibt es bei Ordo nicht. Mit
`shipmentGroup.lineItems` (Menge je Position) kann Ordo das später ergänzen, ohne dass Opus etwas ändern muss.

**Umstellung** (`.github/scripts/startdaten/startstationen.py`, idempotent, DB-Dump vorher):

- Station PACK wird Sammelstation: `shipping: true`, Name „Verpackung“; die Prüfliste des Prozesses bleibt.
- VERS ist danach nicht mehr in der Standard-Route; VERS-Schritte offener Jobs werden übersprungen (skipped, Automatik,
  Grund „Versand jetzt an Verpackung (N6c)“).
- Hat VERS noch eine offene Gruppe (collecting/ready), bricht das Skript ab und listet die Gruppen; erst abschließen,
  dann umstellen.

**Neue und geänderte Formen:**

| Form | Änderung |
|---|---|
| `admin-shipping#/$defs/groupStart` | neu: `expectedRevision`, `note` |
| `groupFinish`, `groupPickupReady` | neu optional: `quantities`, `checklists` |
| `groupJob` | neu (ab 0.13 immer gesetzt): `groupQuantity`, `shippedQuantity`, `started`, `checklist`, `allowedActions` |
| `groupBrief` (`step.collect`, `queueItem.collect`) | neu (ab 0.13 immer gesetzt): `started`, `allowedActions` |
| `shipmentGroup` | neu: `fromGroupId`; `origin` + `partial`; `allowedActions` + `start` |
| `events#shipmentGroup` | neu (ab 0.13 immer gesetzt): `lineItems` [{orderLineItemId, quantity ≥ 1}] |
| `admin-action#/$defs/errors` | `CHECKLIST_INCOMPLETE` auch je Gruppe, `meta.missingSteps` |

**Beispiele** (`fixtures/admin/v013/`): `group-start-request.json`, `shipping-view-started.json`,
`group-finish-partial-request.json`, `group-pickup-ready-checklist-request.json`, `shipping-view-partial.json`,
`group-checklist-incomplete.json`, `group-quantity-invalid.json`, `station-verpackung.json`, `step-collect-started.json`; Ereignis
`fixtures/events/v013/shipment-pickup-ready-partial.json`.

## 0.13.1 (Nachtrag 06.12.2026 vom Kern, R21-2): Abholung, Versandart oder Lieferadresse ändern sich

> **Mit 0.30 entfallen**, nur noch zum Nachlesen (alte Protokolleinträge).

Benutzer (Runde 21): „Sofern von „Versand“ auf „Abholung“ manuell gewechselt wird, oder umgekehrt, soll dies
entsprechend auch überall angepasst werden.“ Vectura hält dazu `order.customFields.ld_vectura_pickup` aktuell und meldet
`ld_vectura.pickup.changed` (Vectura-Vertrag „Wechsel der Versandart im Admin“).

**Auslöser** (lose gekoppelt, Opus hört auf die Namen):
- `ld_vectura.pickup.changed` (payload `orderId`, `pickup`, `previous`) – Wechsel zwischen Abholung und Versand.
- `order_delivery.written` an der Live-Version mit geändertem `shippingMethodId` oder `shippingOrderAddressId` (Admin-
  Bestellbearbeitung, Admin-API) – auch ohne Vectura. Eine Adresse, die an derselben `order_address` bearbeitet wird,
  braucht nichts: die Ansicht liest Adresse und Versandart immer frisch.

**Was Opus tut** (nur offene Sendungen der Bestellung, collecting/ready; fertige bleiben unberührt):
- Die Sendungen **bleiben**, wie sie sind (Jobs, Schlüssel, Name, origin, Teilmengen, begonnene Schritte) – wie beim
  Termin (0.12). Eine Bestellung hat eine Lieferung, also teilen alle ihre Sendungen dieselbe Adresse; es entsteht keine
  neue Aufteilung. Umsortieren bleibt „Verschieben“.
- Aktualisiert werden Abholung (`pickup`) und der Adress-Schlüssel; `revision` + 1, damit ein offener Dialog beim
  nächsten Speichern 409 `OPUS__SHIPMENT_GROUP_CHANGED` mit frischer Ansicht bekommt. Danach neu bewertet
  (collecting/ready wie gehabt).
- `allowedActions` folgen von selbst: Abholung → `pickupReady` statt `finish` (und umgekehrt); die Adresse fällt bei
  Abholung weg (`address` null).
- **Protokoll** je Job der Sendung: `shipment.regrouped`, Akteur Automatik, `oldValue`/`newValue` {pickup,
  shippingMethod (Name), groupKey}, Grund z. B. „Versandart geändert: DHL Paket → Abholung“ bzw. „Lieferadresse
  geändert“. Kein Eintrag, wenn sich für die Sendung nichts ändert (gleiches Ereignis doppelt, nur Termin).
- Keine Opus-Ereignisse (Ordo und Vectura kennen den Wechsel schon); Positionsstatus unverändert.

**Arbeitsplatz:** nichts Neues nötig – Protokoll-Text für `shipment.regrouped` („Sendung angepasst“), sonst erscheint
der Name der Aktion.

## 0.14 (Entwurf 06.12.2026 vom Kern): Nummernschema und Reklamation

Grundlage: `fragenkatalog/VORSCHLAG-NUMMERNSCHEMA.md` (Stand 2, mit Ordo und Proba abgestimmt),
`fragenkatalog/VORSCHLAG-REKLAMATION.md` (Abschnitt Opus), Entscheidungen o24-1 a, o25-1 b, o25-2 a. Das Zählerzeichen
ist noch offen (o26-1); geschrieben ist die Empfehlung **a** (Zähler im Präfix, `ND2_`). Fällt o26-1 anders aus, ändert
sich nur die Bildung von `jobNumber`, nicht die Felder.

### Jobnummer
```
[ART[n]_]<Best.-Nr.> - <Pos.>
```
| Teil | Beispiel | Regel |
|---|---|---|
| Grundnummer `baseNumber` | `270001 - 1` | Bestellnummer, „ - “ (Leerzeichen-Bindestrich-Leerzeichen), Positionsnummer = `order_line_item.position` der obersten Position (Ordo F27). Opus bildet sie selbst, ohne Ordo |
| Art `kind` | `ND`, `REKLA` | Kürzel aus der Einstellung „Job-Arten“, 2–6 Großbuchstaben; ohne Art = normale Produktion |
| Zähler `counter` | `2` in `ND2_` | zweiter, dritter … Job **derselben Art** an derselben Position; beim ersten weggelassen (`null`). Opus zählt bei ND und eigenen Arten; bei REKLA zählt **Ordo** (über alle Reklamationen der Position, auch beim Lieferanten) und schickt die fertige Nummer als `reference` |

- Beispiele: `270001 - 1` (normal), `ND_270001 - 1`, `ND2_270001 - 1`, `REKLA_270001 - 1`, `REKLA2_270001 - 1`.
- Die **Datenversion** (`-2`, Proba) ist **nicht** Teil der Jobnummer; sie steht getrennt in `version` (Zahl aus dem
  letzten `proba.artwork.released` des Jobs, Feld `version` ab Proba 0.9; sonst `null`). Laufzettel und Dateinamen zeigen
  sie dort, wo die Datei gemeint ist (Proba: `REKLA2_270001 - 1-3`).
- Präfix-Muster für alle Plugins: `^([A-Z]{2,6})([2-9]|[1-9][0-9]+)?_`. Niemand muss die Nummer zerlegen: `baseNumber`,
  `kind`, `counter` (und bei REKLA `complaintId`) stehen als eigene Felder daneben.
- `jobNumber` ist eindeutig **unter den nicht abgebrochenen Jobs** (Opus-Entwicklung 06.12.). Ein **zweiter normaler Job**
  derselben Position (nur nach Abbruch des ersten, z. B. Ordo leitet die Position zurück nach intern) bekommt wieder die
  normale Nummer `270001 - 1`; der abgebrochene behält sie und ist über `id` und `status` unterscheidbar. Suche und Akte
  zeigen beide, den abgebrochenen gekennzeichnet. ND heißt immer „Nachdruck nach einem Fehler“ und zählt in Auswertungen
  nur das. Zähler von ND, REKLA und eigenen Arten zählen abgebrochene Jobs mit, damit eine Nummer nie zweimal vorkommt.

### Neue Felder
Überall, wo es eine `jobNumber` gibt, kommen hinzu (fehlt vor 0.14, ab 0.14 immer gesetzt):
`baseNumber`, `kind` (null | `ND` | `REKLA` | eigene Art), `counter` (null | 2…), `complaintId` (nur bei REKLA, sonst null).
Am Job (Akte), im Stand je Position und in den Ereignissen zusätzlich `version`.
- Admin-API: `jobBrief` (Warteschlange, Suche) und `job` (Akte, dazu `replacement`), `groupJob.kind` in der
  Versand-Ansicht (Chip).
- Ereignisse `opus.*` (`events.schema.json`): alle mit Jobbezug, also alle. Ordo liest daraus `kind` („Nachdruck läuft“,
  Zuordnung zur Reklamation über `complaintId`) statt die Nummer zu zerlegen.
- `JobStatusProvider` (`job-status.schema.json`): die Felder ebenso. **Ersatz-Jobs zählen dort nicht** (siehe unten): der
  Stand der Position bleibt der der normalen Produktion, damit ein Ersatz nach „Komplett versendet“ nichts zurückdreht.
- `job.replacement` (`admin-job.schema.json#/$defs/replacement`): `source` (manual | complaint), `reason`, `quantity`,
  `originalJob` {jobId, jobNumber, status}, `complaint` {complaintId, complaintNumber (Ordos Nummer der Reklamation,
  unverändert), problemType}, `requestedAt`,
  `requestedBy`, `summary` (Hinweiszeile in der Sprache des Benutzers, z. B. „Ersatz für 270001 - 1: Druckfehler,
  50 Stück“). Akte verlinkt `originalJob`; Warteschlange und Laufzettel zeigen Chip (Name und Farbe der Art) und
  `summary` an jeder Station.

### Einstellung „Job-Arten“ (`admin-job-kind.schema.json`)
- Tabelle `ld_opus_job_kind`: Kürzel, Name de-DE/en-GB, Farbe, aktiv, vorbelegt. Vorbelegt (Migration): `ND`
  „Nachdruck“/„Reprint“ und `REKLA` „Reklamation“/„Complaint“; Kürzel fest, nicht löschbar, Name und Farbe änderbar.
- Routen: `GET job-kinds` (ld_opus.viewer), `POST job-kind`, `PATCH job-kind/{code}`, `DELETE job-kind/{code}`
  (ld_opus.admin). Löschen nur eigene ohne Jobs, sonst 409 `OPUS__JOB_KIND_IN_USE`; dann deaktivieren. Das Kürzel ist
  nach dem Anlegen nicht änderbar (steht schon in Jobnummern). Änderungen im Änderungsprotokoll.
- Eigene Arten (z. B. `MUSTER`) sind bei „Ersatz produzieren“ wählbar. Keine gemeinsame Tabelle mit Proba/Ordo; die
  Übersicht aller Kürzel führt INTEGRATION.md.

### „Ersatz produzieren“ (von Hand, ohne Kundenvorgang)
`POST job/{jobId}/replacement` (ld_opus.planner, `admin-action.schema.json#/$defs/jobReplacement`): `reason` Pflicht,
`quantity` Pflicht (Vorgabe in der Oberfläche: Menge des Jobs), optional `kind` (Vorgabe `ND`; nicht `REKLA`), `dueDate`,
`express`, `expectedRevision`.
- Erlaubt an jedem Job außer `cancelled` (z. B. Fehldruck, der erst nach Abschluss auffällt); `jobAction` `replacement`.
  Sonst 409 `OPUS__REPLACEMENT_NOT_ALLOWED`.
- Neuer Job derselben Position: Nummer `ND_<Grundnummer>` bzw. mit Zähler, Menge `quantity`, Route aus denselben Regeln
  mit Maschine und Farbeinstellungen des Jobs (Mechanik wie 0.9 „wie eine frühere Bestellung“, Herkunft `repeat`), **ohne
  Datenprüfung** (Schritte an Stationen mit Code `data_check` entfallen), Druckdaten = Dateien der zuletzt freigegebenen
  Version (aus dem ursprünglichen Job übernommen). Ohne freigegebene Daten steht der erste Schritt `blocked` mit dem
  Systemgrund `data_missing` „Keine freigegebenen Druckdaten“ (nur durch Opus, nicht über „Problem melden“;
  `customerActionRequired` false, in Auswertungen eigener Grund). Gibt Proba danach Daten der Position frei
  (`proba.artwork.released`, auf das Opus schon hört), übernimmt Opus die Dateien in den Ersatz-Job und gibt den Schritt
  selbst frei (`opus.step.unblocked`, Protokoll Akteur Automatik). Von Hand („Problem gelöst“, ld_opus.worker) geht es
  ebenfalls, z. B. wenn die Daten anders kommen.
- Protokoll: `job.created` am neuen Job (Grund, `newValue` mit kind, counter, replacement), `job.replacement_created` am
  ursprünglichen Job. Ereignis `opus.job.created` mit `kind`. Antwort 201: Akte des neuen Jobs.
- Ein eigenes Recht gibt es nicht (Ordo-Vorschlag: Grund Pflicht und Protokoll reichen).

### REKLA_-Job aus Ordo (`ordo.complaint.replacement_requested`)
Opus hört lose auf den Namen (Ordo-Vertrag 1.10, 5.7.9) und liest `getValues()['replacement']`
(`inbound.schema.json#/$defs/ordoReplacementRequested`): `complaintId`, `complaintNumber`, `orderId`, `orderLineItemId`,
`baseNumber`, `quantity`, `reason`, `problemType`, `target`, `requestedAt`, `eventId`, optional `dueDate`
(mit Ordo abgestimmt am 06.12.).
- **Genau ein Job je `complaintId` und `orderLineItemId`**; doppelte Zustellung legt nichts an (idempotent, auch nach
  Abbruch des REKLA-Jobs). **jobNumber = Ordos `reference` unverändert** (`REKLA_270001 - 1`, `REKLA2_…`); `counter` liest
  Opus daraus. Passt `reference` nicht zum Muster `REKLA[n]_<Grundnummer>` oder ist sie schon an einem anderen Job
  vergeben, bildet Opus die Nummer selbst (nächster freier Zähler) und schreibt einen Hinweis ins Shopware-Log.
- Nur `target` `internal` legt an; `supplier` (und alles andere) übergeht Opus still, Ordo bestellt beim Lieferanten.
  Position ohne Mensura-Konfiguration ebenso. Alle Mengen in Stück.
- Route, Maschine und Farbeinstellungen wie beim ursprünglichen Job (neuester nicht abgebrochene Job ohne Art der Position,
  sonst der neueste; gab es keinen: Route nur aus den Regeln), wie 0.9; **ohne Datenprüfung**, mit der zuletzt
  freigegebenen Proba-Version (wie oben, sonst `blocked` „Keine freigegebenen Druckdaten“).
- Menge = `quantity` (auch Teilmenge). **Eilauftrag** standardmäßig: Einstellung `LdOpus.config.complaintExpress`
  (Plugin-Konfiguration, Vorgabe an; aus = Express wie die Position). `dueDate` → `due_at` des Jobs; fehlt es oder ist es
  null, gilt der Termin der Originalposition (wie beim normalen Job aus dem Liefertermin der Position).
- `job.replacement` mit `source` complaint, Akteur integration „Ordo“. Protokoll wie oben; `opus.job.created` mit `kind`
  REKLA, `complaintId` (Ordo verknüpft Job und Reklamation). Alle weiteren `opus.*` des Jobs tragen `complaintId`.
- Weicht Ordos `baseNumber` von der eigenen ab, gilt die eigene (Hinweis im Shopware-Log).

### Ersatz zurückgenommen (`ordo.complaint.replacement_cancelled`)
Werte in `getValues()['replacement']`: `complaintId`, `orderLineItemId`, `reference`, `reason`, `eventId`
(`inbound.schema.json#/$defs/ordoReplacementCancelled`). Opus sucht den REKLA-Job über `complaintId` und `orderLineItemId`:
- **noch nicht begonnen** (kein Schritt gestartet) → Job abbrechen wie 0.6: `opus.job.cancelled` mit `cancelReasonCode`
  `complaint_cancelled`, Grund „Ersatz von Ordo zurückgenommen: <reason>“; seine offene Sendungsgruppe wird aufgelöst.
- **läuft schon oder fertig** → nichts abbrechen, nur Warnung: `replacement.cancelRequested` {at, reason, result warning,
  warning} in der Akte (Hinweiszeile), Protokoll `complaint.replacement_cancelled`. Der Planer entscheidet (z. B. „Schritt
  überspringen“ oder weiterlaufen lassen).
- Kein Job bzw. schon zurückgenommen → nichts. Akteur integration „Ordo“.

### Versand des Ersatzes
- Ein REKLA-Job kommt an der Sammelstation in eine **eigene neue Sendungsgruppe** (`origin` complaint), mit Lieferadresse
  und Versandart der Bestellung; nie in eine bestehende oder fertige. Andere Jobs werden nicht automatisch hinzugefügt
  (Verschieben an „Versand“ bleibt möglich).
- Meldung an Vectura wie 0.12 mit der Menge des Ersatzes und zusätzlich `complaintId` und `complaintNumber` in
  `registerExternal`. `complaintNumber` ist **Ordos Nummer der Reklamation** aus dem Eingang, unverändert – nicht die
  jobNumber: Umfasst eine Reklamation mehrere Positionen, heißt sie z. B. `REKLA_270001 - 1`, der Job der zweiten Position
  aber `REKLA_270001 - 2`. Vectura zeigt sie in der Mail „Ersatzlieferung zu Reklamation …“ (Vectura-Vertrag sendungen.md 7.5: keine Versandkosten, Mengen kommen zur
  Originalmenge dazu ohne `quantity_exceeded`, Lieferstatus nicht doppelt, Mail „Ersatzlieferung zu Reklamation …“).
- Ereignisse mit `shipmentGroup` tragen ab 0.14 `shipmentGroup.origin`, `shipmentGroup.complaintId` und
  `shipmentGroup.complaintNumber` (bei `origin` complaint gesetzt, sonst null; `complaintNumber` wie oben = Ordos Nummer
  der Reklamation).
- ND-Jobs gruppieren sich wie normale Jobs (`origin` rule).

### Suche
`GET job/search` findet die Grundnummer mit und ohne Leerzeichen (`270001 - 1`, `270001-1`) und übergeht Präfix und
Suffix: Präfix nach dem Muster bis `_`, `-Version` und `_Datei` nur ohne Leerzeichen davor
(`REKLA2_270001 - 1-3_a` → Bestellung 270001, Position 1). Treffer: alle Jobs der Position (normal, ND, REKLA), die genau
passende Jobnummer zuerst. Bestellnummer allein findet weiter alle Jobs der Bestellung; die alte Schreibweise `10061-1`
findet die umgestellten Jobs.

### Migration (nur beschrieben, baut der Kern)
- Spalten an `ld_opus_job`: `base_number`, `kind`, `counter`, `version`, `complaint_id` (BINARY(16), ohne Fremdschlüssel),
  `replacement` (JSON). Tabelle `ld_opus_job_kind` mit ND und REKLA. Eindeutiger Index auf `complaint_id` +
  `order_line_item_id` (idempotent).
- Der eindeutige Index auf `job_number` wird ersetzt: generierte Spalte `active_job_number` =
  `IF(status = 'cancelled', NULL, job_number)` mit UNIQUE darauf (mehrere NULL erlaubt), dazu ein normaler Index auf
  `job_number` für die Suche.
- Bestehende Nummern einmalig umstellen, aus Bestellnummer und Position der Datenbank (nicht durch Zerlegen):
  `10070-3` → `10070 - 3`; Zähler-Jobs `10061-1-2` → `ND_10061 - 1`, `10061-1-3` → `ND2_10061 - 1` (kind ND,
  `replacement` null; so vom Benutzer mit o24-1 entschieden). Protokoll `job.renumbered` je Job (Automatik, alt/neu). Im Testshop gibt es derzeit keine Jobs.
- Laufzettel werden nicht neu erzeugt; der nächste Laufzettel trägt die neue Nummer.

### Beispielfälle (`fixtures/admin/v014/`, `fixtures/events/v014/`, `fixtures/status/v014/`, `fixtures/inbound/v014/`)
- `job-rekla.json`: Akte `REKLA_10061 - 1` mit `replacement` (Reklamation, 20 Stück, Original fertig), Express.
- `search-base-number.json`: Suche nach `10061 - 1` → REKLA, ND und normaler Job.
- `job-replacement-request.json`, `replacement-not-allowed.json`: „Ersatz produzieren“ und 409.
- `job-kinds.json`, `job-kind-create-request.json`, `job-kind-in-use.json`: Einstellung „Job-Arten“.
- `log-job-replacement-created.json`, `log-job-renumbered.json`: Protokoll.
- `shipping-view-complaint.json`: Versand-Ansicht mit eigener Gruppe `origin` complaint für den REKLA-Job.
- `events/v014/job-created-rekla.json`, `job-created-normal.json`, `step-started-nd2.json`: Ereignisse mit den neuen Feldern.
- `status/v014/for-order-base-number.json`: Stand je Position mit Grundnummer.
- `inbound/v014/ordo-replacement-requested.json`, `ordo-replacement-cancelled.json`: was Opus von Ordos Ereignissen liest.
- `events/v014/job-cancelled-complaint.json`, `step-finished-shipping-complaint.json`: Rücknahme und Versand des Ersatzes. Im Versand-Beispiel umfasst die Reklamation `REKLA_10070 - 1` zwei Positionen; der Job der zweiten heißt `REKLA_10070 - 2`, `complaintNumber` bleibt `REKLA_10070 - 1`.
- `events/v014/step-blocked-data-missing.json`: REKLA-Job ohne freigegebene Daten (Systemgrund `data_missing`).

### Abstimmung
- Ordo (abgestimmt 06.12., Ordo-Vertrag 1.10, Stand bfa1c00 gegengelesen): Werte in `getValues()['replacement']` mit `eventId`, `reference` (REKLA-Nummer,
  Ordo zählt), `target` internal|supplier, optional `dueDate` (fehlt → Termin der Originalposition); Mengen in Stück;
  `ordo.complaint.replacement_cancelled`. Ordo ordnet REKLA-Jobs über `complaintId` zu, ND-Jobs über `kind`.
- Proba: Feld `version` in `proba.artwork.released` (Proba 0.9).
- Vectura: `complaintId`/`complaintNumber` in `registerExternal` und `shipmentGroup` (sw6-vectura contract/reklamation,
  sendungen.md 7.5).

## 0.14.1 (Nachtrag 06.12.2026 vom Kern, Rückfrage Arbeitsplatz): Ersatz in Warteschlange und Suche
`jobBrief` (Warteschlange `queueItem.job`, Suche) bekommt zwei Felder, damit Chip, Hinweiszeile und Warnung ohne Laden
der Akte gehen. Rein additiv; Akte und Ereignisse unverändert.
- `replacementSummary` (string|null): wie `job.replacement.summary` in der Sprache des Benutzers, z. B.
  „Ersatz für 270001 - 1: Druckfehler, 50 Stück“; null bei normalen Jobs.
- `cancelRequested` (bool): true, wenn Ordo den Ersatz zurückgenommen hat und der Job schon lief
  (`job.replacement.cancelRequested.result` warning); sonst false. Bei `cancelled` zeigt `status` den Abbruch.
- Beispiel: `fixtures/admin/v0141/search-replacement.json` (REKLA mit Warnung, ND, normaler Job).
- Chip (Name und Farbe der Art) weiter aus `GET job-kinds` über `kind`.
- Kennzahlen (`admin-metrics.schema.json`): `data_missing` ist ein eigener Grund in `blockReasons` (gezählt mit Dauer bis
  zur Freigabe), aber nicht in `stations[].blocked` – das Warten eines Ersatz-Jobs auf Daten ist kein Problem der Station.

## 0.15 (Entwurf 07.12.2026 vom Kern, noch nicht freigegeben): Druckangaben und Bezug „wie Best.-Nr. - Pos.“ aus Mensura

Mensura schreibt seit main 8dc8c41 (`sw6-mensura/docs/INTEGRATION.md` §1) zwei Dinge verlässlich in den Payload der Position:
die Druckangaben `print` (M25-1) und beim Bezug auf eine frühere Bestellung immer `repeatOf.position` (N3, Erweiterung
06.12.2026). Opus nutzt beides: (a) als Bedingung im Regelwerk, (b) als Anzeige in Warteschlange, Suche, Akte und
Laufzettel. Nur erweitert; nichts aus 0.1–0.14.1 ändert sich.

**Grundsatz: Fehlt `print`, bleibt das Verhalten wie heute.** Ältere Bestellungen, Positionen ohne gepflegte Angaben und
Shops ohne Mensura ergeben `lineItem.print = null`. Keine vorhandene Regel ändert ihr Ergebnis, weil es die Bedingung
`print` vor 0.15 nicht gibt. Eine Druck-Bedingung trifft bei fehlender Angabe nie zu, auch nicht bei `notIn`
(wie alle Bedingungen, `conditionNode`). Route, Einstellungen, Maschinenwahl, Ereignisse und Protokoll bleiben dann
genau wie bisher.

### Eingang (Mensura, wörtlich aus INTEGRATION.md §1)
`order_line_item.payload.ldMensura.print` = {`sides`, `white`, `whiteOrder`}; Opus liest nur und übernimmt die Werte
unverändert, ohne eigene Werte:

| Feld | Werte | Bedeutung (Mensura) |
|---|---|---|
| `sides` | `1` \| `2` \| `null` | bedruckte Seiten; `null` = keine Angabe |
| `white` | `"none"` \| `"partial"` \| `"full"` \| `null` | Weißdruck: keiner, partiell (Sonderfarbe in der Datei nötig), vollflächig |
| `whiteOrder` | `"under"` \| `"over"` \| `"only"` \| `null` | Weiß unter den Farben, darüber (Konterdruck, Day & Night) oder nur Weiß ohne 4C |

- `print` fehlt, wenn Mensura keines der drei Felder bestimmen konnte → Opus: `null`.
- Unbekannte Werte (Mensura nimmt nur neue dazu) liest Opus wie `null`, bis ein späterer Vertrag sie aufnimmt.
- Schema: `admin-routing.schema.json#/$defs/printSpec` (mit `printSides`, `printWhite`, `printWhiteOrder`), von
  `admin-job.schema.json` mitbenutzt.

### Schnappschuss am Job
- Beim Anlegen (`JobService::createForLineItem`) kommt `print` wie die übrige Konfiguration in den Schnappschuss
  (`configuration.print`). Spätere Änderungen an Mensuras Optionswerten wirken nicht auf laufende Jobs.
- Jobs von vor 0.15: Opus liest `print` beim Lesen aus dem gespeicherten Mensura-Payload des Schnappschusses, falls
  vorhanden, sonst `null`. Keine Migration, keine Datenänderung.
- Ersatz-Jobs (ND, REKLA, 0.14) übernehmen die Konfiguration der Position wie bisher, also auch `print`.

### (a) Regelbedingung `print` (`admin-routing.schema.json#/$defs/printCondition`)
```json
{ "type": "print", "field": "white", "operator": "in", "values": ["partial", "full"] }
```
- `field`: `sides` | `white` | `whiteOrder`; `operator`: `in` | `notIn`; `values`: mindestens ein Wert aus der Tabelle oben,
  passend zum Feld (`sides` als Zahl 1/2).
- Wahr, wenn der Wert des Felds in `values` liegt (`in`) bzw. nicht darin (`notIn`). Ist das Feld `null`, fehlt `print`
  oder ist der Wert unbekannt: falsch, auch bei `notIn`. Mehrere Felder verknüpft wie immer `all`/`any`.
- Beispiel: „Weiß partiell oder vollflächig, aber nicht nur Weiß → Mimaki D bevorzugen, Hinweis an RIP“
  (`fixtures/admin/v015/rule-white-request.json`); „beidseitig → Hinweis Wenden“ (`rule-sides-request.json`).
- Speichern: ein Wert, der nicht zum Feld passt (z. B. `white: "gold"`), → 422 `OPUS__VALIDATION_FAILED` mit Pfad und Satz,
  der die erlaubten Werte nennt (`rule-print-invalid.json`), wie die übrigen Prüfungen der Regel.
- Bedingungstypen (`GET routing/conditions`): neuer Typ `print` mit `kind: "printKeys"` (Oberfläche: Feld wählen, dann
  Werte), Operatoren `in`/`notIn`. Dazu `vocabulary.print`: feste Liste der drei Felder mit ihren Werten und Texten in der
  Sprache des Benutzers – immer vollständig, unabhängig von `source` und davon, ob Mensura installiert ist
  (`conditions-print.json`). Texte wie im Beispiel (de-DE; en-GB siehe „Offene Fragen“, F4 beantwortet).
- Simulator: `configuration.print` (optional, wie `lineItem.print`); mit `jobId` aus dem Schnappschuss des Jobs. Form von
  `simulateResponse` und `trace` unverändert (`simulate-request-print.json`).
- Zusammenfassung der Regel in der Liste (Kern-Text) z. B. „Druck: Weißdruck partiell oder vollflächig“.
- Nicht in 0.15: `setSettingFromOrder` mit einer Druckangabe als Quelle (z. B. RIP-Weiß aus `print.white`), offene Frage F6.

### (b) Anzeige
- `lineItem.print` (`printSpec` oder `null`) in `jobBrief` und `job`, also in Warteschlange (`queueItem.job`), Suche und
  Akte (`search-print.json`, `job-repeat-reference.json`, `queue-item-repeat-print.json`). Ab 0.15 immer gesetzt.
- `lineItem.printLabel` (string|null, Antwort Arbeitsplatz F2): der Text in der Sprache des Benutzers, gebildet vom Kern
  aus denselben Bausteinen wie `vocabulary.print`. Eine Quelle für Akte, Laufzettel und Regel-Zusammenfassung, keine
  doppelten Texte in JS und PHP. `null`, wenn `print` null ist oder kein Feld einen Wert hat.
- **Wortlaut** (Antwort F1, keine „4/4“-Schreibweise, die mit der Farbigkeit der Optionen verwechselt würde): zuerst die
  Seiten, dann Weiß mit Lage, getrennt durch „ · “; Felder mit `null` fallen weg.

  | Baustein | de-DE | en-GB |
  |---|---|---|
  | `sides` 1 / 2 | einseitig / beidseitig | single-sided / double-sided |
  | `white` none | ohne Weiß | no white |
  | `white` partial / full | Weiß partiell / Weiß vollflächig | partial white / full white |
  | dazu `whiteOrder` under | … unter den Farben | … under the colours |
  | dazu `whiteOrder` over | … über den Farben (Konterdruck, Day & Night) | … over the colours (reverse print, day & night) |
  | `whiteOrder` only (bei white partial/full/null) | nur Weiß (ohne Weiß-Art) | white only |

  - `whiteOrder` null: nur die Weiß-Art, z. B. „Weiß partiell“. Bei `white` none zählt `whiteOrder` nicht.
  - Beispiele: „beidseitig · Weiß partiell unter den Farben“, „einseitig · ohne Weiß“,
    „Weiß vollflächig über den Farben (Konterdruck, Day & Night)“ (ohne Seiten), „nur Weiß“.
- **Wo** (Antwort F3, entscheidet der Arbeitsplatz anhand von `print`; kein eigenes Feld nötig):
  - Akte: Zeile „Druck“ im Konfigurationsblock mit `printLabel`, nicht in der Kopfkarte.
  - Warteschlange und Suche: Chip nur, wenn die Angabe Arbeit auslöst (Weiß partiell, vollflächig oder nur Weiß, oder
    beidseitig); Tooltip mit dem ganzen `printLabel`. Kein Chip bei einseitig ohne Weiß und ohne Angabe.
  - Laufzettel (Kern, Dokument, kein Schema): Zeile „Druck“/„Print“ mit `printLabel`; ohne `print` keine Zeile.

### `repeatOf.position` und Bezug „Best.-Nr. - Pos.“
- `repeatOf.position` (seit 0.9 im Schema) bleibt `order_line_item.position` der früheren Position. Neu: Kann die
  Position nicht mehr gelesen werden, nimmt Opus Mensuras `repeatOf.position`; erst wenn beides fehlt, `null`.
  Eingang wie 0.9: Mensura setzt `lineItemId`, `orderNumber` und `position` immer (auch bei Eingabe von Hand), ohne
  gültige `lineItemId` kein Bezug.
- Neu `repeatOf.reference` (Akte, `admin-job.schema.json#/$defs/repeatOf`) und `queueItem.repeatOf.reference`
  (Warteschlange): „<Best.-Nr.> - <Pos.>“ wie der Kunde den Bezug im Konfigurator angibt, z. B. „10042 - 1“; `null`, wenn
  Bestellnummer oder Position fehlt. Gleiche Schreibweise wie die Grundnummer seit 0.14.
- `repeatOf.info`, Protokollgrund `job.repeat_of` und Laufzettel-Zeile nennen den Bezug in dieser Schreibweise (Antwort
  F5): „Wie 10042 - 1 (Job 10042 - 1): …“ bzw. „Vorauftrag 10043 - 2 nicht intern gefertigt – normales Routing“ statt
  „Best.-Nr. 10042 Pos. 1“; en-GB „As 10042 - 1 (job …)“ bzw. „Previous 10043 - 2 not produced in-house – normal routing“.
  Die Klammer nennt immer die Nummer des früheren Jobs, auch wenn sie anders lautet, z. B. „(Job ND_10042 - 1)“.
  Ist `reference` null, bleibt die bisherige Form. Der Arbeitsplatz zeigt das Kennzeichen der Karte mit `reference`
  (Rückfall auf die bisherige Form bei null).

### Ereignisse, Protokoll, Rechte
- Ereignisse `opus.*` unverändert; Proba und Ordo lesen `print` und `repeatOf` selbst aus dem Payload (Mensura).
- Protokoll: keine neue Aktion; `job.created` und `job.repeat_of` wie bisher, Grund in der neuen Schreibweise (F5).
- Rechte unverändert (Regeln pflegen wie bisher, lesen mit `ld_opus.viewer`).

### Umsetzung im Kern (nach Freigabe, ohne Migration)
`JobService::configuration` liest `print` (prüft die Werte, Unbekanntes → null), `JobReader` (Akte, Liste, Suche, Rückfall
auf den gespeicherten Mensura-Payload), `PrintCondition` und `RoutingConditionCatalog` (Typ und `vocabulary.print`),
Prüfung beim Speichern der Regel, Zusammenfassung, Simulator, `JobService::previous` (Rückfall `position`, `reference`),
`printLabel` (eine Klasse für Akte, Laufzettel, Zusammenfassung und `vocabulary.print`, de-DE/en-GB), Laufzettel-Zeilen
„Druck“ und „Vorauftrag“. Shop-Test mit und ohne `print`, unbekanntem Wert und alter Bestellung.

### Offene Fragen
Vom Arbeitsplatz beantwortet (07.12.2026, eingearbeitet): F1 Wortlaut (Kurzform, keine „4/4“), F2 `printLabel` vom Kern,
F3 Ort (Akte Konfigurationsblock, Chip nur bei Arbeit, Laufzettel), F4 Texte in `vocabulary.print` wie vorgeschlagen, dazu
en-GB („Printed sides: single-sided/double-sided“, „White ink: none/partial/full“, „White position: under the colours/
over the colours (reverse print, day & night)/white only, no CMYK“), Hilfetext „Ohne Angabe aus dem Konfigurator trifft
die Bedingung nie zu, z. B. bei älteren Bestellungen.“, F5 Bezug „wie 10042 - 1“.

An den Benutzer:
- **F6 Einstellung aus der Druckangabe:** Soll eine Regel später eine Einstellung direkt aus `print` setzen können
  (z. B. RIP „Weiß“ aus `white`, Erweiterung von `setSettingFromOrder` 0.10)? Nicht Teil von 0.15.
- **F7 „kein Weiß“ ≠ „keine Angabe“:** Eine Regel „Weißdruck in kein Weiß“ trifft auf Jobs ohne `print` nicht zu. So
  gewollt (Vorschlag: ja, es gilt nur, was der Konfigurator sicher sagt)?

### Beispielfälle (`fixtures/admin/v015/`, nur Beispiele)
| Datei | Fall |
|---|---|
| `admin/v015/conditions-print.json` | Bedingungstypen mit `print` (`printKeys`) und `vocabulary.print` |
| `admin/v015/rule-white-request.json` | Regel: Weiß partiell oder vollflächig, nicht nur Weiß → Mimaki D bevorzugen, Hinweis an RIP |
| `admin/v015/rule-sides-request.json` | Regel: beidseitig → Hinweis Wenden |
| `admin/v015/rule-print-invalid.json` | 422: unbekannter Wert „gold“ für Weißdruck |
| `admin/v015/simulate-request-print.json` | Simulator mit `configuration.print` (einseitig, Weiß partiell unter) |
| `admin/v015/search-print.json` | Suche: Job mit Weiß über den Farben, Job beidseitig ohne Weiß, Job ohne Angabe (`print`, `printLabel` null) |
| `admin/v015/job-repeat-reference.json` | Akte: `lineItem.print`/`printLabel` und `repeatOf.reference` „10042 - 1“ |
| `admin/v015/repeat-of-position-from-mensura.json` | Vorauftrag nicht intern gefertigt, Bezug „10043 - 2“ |
| `admin/v015/queue-item-repeat-print.json` | Listeneintrag mit `repeatOf.reference` und Druckangaben |

## 0.16 (Entwurf 07.12.2026 vom Kern, o26-3 a und o26-4 a vom Benutzer): Protokoll in Seiten, Recht beim Verschieben

Die Akte lädt heute das ganze Protokoll; bei langen Jobs (Sammelversand, Umleitungen, Datentausch) wächst es mit jedem
Schritt. Ab 0.16 kommen in der Akte nur die neuesten 50 Einträge, ältere holt „Mehr laden“. Dazu verlangt das Verschieben
einer Sendung schon an der Schnittstelle das Recht „Mitarbeiter“. Sonst nur erweitert.

### (a) Protokoll in Seiten (o26-3)
- `GET job/{jobId}`: `log` wie bisher, neueste zuerst, aber **höchstens 50 Einträge**. Neu `logTotal` (alle Einträge des
  Jobs) und `logCursor` (Marke für die nächste Seite, `null` = `log` ist vollständig). Ab 0.16 immer gesetzt.
- Neu `GET job/{jobId}/log?cursor=…&limit=50` (`limit` 1–200, Vorgabe 50, Recht `ld_opus.viewer`) →
  `logPage` {`items`, `nextCursor`, `total`}: die nächsten älteren Einträge, neueste zuerst, direkt nach dem Eintrag, zu
  dem die Marke gehört. Ohne `cursor` die neuesten (wie `job.log`).
- Die Marke ist undurchsichtig (Zeichen `A–Z a–z 0–9 _ -`, höchstens 100); der Arbeitsplatz schickt sie unverändert
  zurück. Sie zeigt auf einen Eintrag, nicht auf eine Stelle: Kommen inzwischen neue Einträge dazu, entstehen beim
  Weiterladen weder Lücken noch Doppelte. Die neuen erscheinen beim nächsten Laden der Akte (z. B. nach einer Aktion).
- Reihenfolge: Zeitpunkt absteigend, bei gleichem Zeitpunkt fest nach ID. Fremde oder verfälschte Marke bzw. Marke
  eines anderen Jobs → 400 `FRAMEWORK__INVALID_REQUEST_PARAMETER`.
- Oberfläche (Arbeitsplatz): unter dem Protokoll „Mehr laden (noch N)“ mit N = `logTotal` − geladene Einträge, solange
  `logCursor` bzw. `nextCursor` nicht null ist; die geladenen Seiten werden unten angehängt. Lädt die Akte neu, beginnt
  das Protokoll wieder mit den neuesten 50.
- Andere Stellen mit Protokoll (Zuordnungs-Protokoll `user/{userId}/stations/log`, Kennzahlen) ändern sich nicht.

### (b) Recht beim Verschieben einer Sendung (o26-4)
- `POST shipment-group/{groupId}/move` verlangt an der Schnittstelle `ld_opus.worker` (bis 0.15 `ld_opus.viewer`, das
  eigentliche Recht prüfte erst der Dienst). Gleiche Wirkung, weil `ld_opus.planner` von `ld_opus.worker` abhängt; die
  Zuordnung des Mitarbeiters zur Sammelstation prüft weiter der Dienst (403 `OPUS__STATION_NOT_ASSIGNED`).
- Nur „Ansehen“ ohne „Mitarbeiter“: 403 `FRAMEWORK__MISSING_PRIVILEGE_ERROR` statt bisher 403 `OPUS__STATION_NOT_ASSIGNED`.
  Die Oberfläche zeigt „Verschieben“ ohnehin nur mit `move` in `allowedActions` der Gruppe (unverändert).

### Beispielfälle (`fixtures/admin/v016/`, nur Beispiele)
| Datei | Fall |
|---|---|
| `admin/v016/job-log-more.json` | Akte mit 63 Einträgen: `log` (im Beispiel gekürzt), `logTotal` 63, `logCursor` gesetzt |
| `admin/v016/job-log-complete.json` | Akte mit kurzem Protokoll: `logTotal` = Länge von `log`, `logCursor` null |
| `admin/v016/log-page.json` | „Mehr laden“: zwei ältere Einträge, `nextCursor` gesetzt |
| `admin/v016/log-page-last.json` | letzte Seite mit `job.created`, `nextCursor` null |

Zusagen des Kerns zum Anhängen (Wunsch Arbeitsplatz):
- `items` kommen in derselben Reihenfolge wie `log`, neueste zuerst. Die erste Seite beginnt direkt nach dem letzten Eintrag
  von `log`, jede weitere direkt nach dem letzten Eintrag der vorigen Seite.
- Eine Marke bleibt gültig, wenn inzwischen neue Einträge dazugekommen sind; sie verschiebt sich dadurch nicht. Beim Anhängen
  gibt es also weder Doppelte noch Lücken. Neue Einträge erscheinen erst beim nächsten Laden der Akte.

Vom Arbeitsplatz beantwortet (07.12.2026, eingearbeitet): F1 Seitengröße 50 (Vorgabe 50, höchstens 200). F2 „Mehr laden
(noch N)“ unter der Liste, unten angehängt; der Knopf verschwindet bei `nextCursor` null, nach einem Neuladen der Akte
beginnt es wieder mit den neuesten 50. o26-4: Die Oberfläche zeigt „Verschieben“ schon nur mit `move` und
`ld_opus.worker` oder `ld_opus.planner`; am Arbeitsplatz ist nichts zu ändern.

## 0.17 (Entwurf 10.12.2026 vom Kern, R-OD-1 a vom Benutzer am 10.12.2026): Sendung wartet auf Druckpositionen ohne Job

> **Mit 0.30 entfallen**, nur noch zum Nachlesen (alte Protokolleinträge).

Zubehör ohne Druck (z. B. SW10501) wird oft schon bei der Zahlung in Ordo freigegeben und bekommt sofort einen Job nur
für die Verpackung. Den Job der Druckposition legt Opus erst bei der Freigabe in Proba an. Bis dahin war die Sendung
`ready`, und an der Verpackung ging „Versand fertig“ nur fürs Zubehör (Shop-Test 260141). Ab 0.17 wartet eine Sendung
auch auf interne Druckpositionen derselben Bestellung, die noch keinen Job haben. Form nur erweitert; die Bedeutung von
`collecting`/`ready` und `total` wird neu gefasst.

### Offene Druckposition
Eine Position der Bestellung ist eine **offene Druckposition**, wenn alles zutrifft:
1. Ordos `PositionTargetProvider` meldet das Ziel `internal` (ohne Ordo, ohne Akte oder bei offenem Ziel: nein),
2. sie braucht Druckdaten: `ldMensura.configuration` oder `ldProba.required` im Payload (dieselbe Regel wie Ordos
   ArtworkGate und Proba),
3. sie hat keinen Job, der nicht abgebrochen ist (normaler Job, ohne Ersatz-Jobs aus 0.14),
4. Ordo hat sie Opus nicht als storniert, versendet oder zugestellt gemeldet (`ordo.position.state_changed` mit to
   `cancelled`, `shipped` oder `delivered`; Opus merkt sich das je Position, auch ohne Job).

Sie gehört zu der Sendung, in die ihr Job käme: die älteste offene Gruppe derselben Bestellung mit gleichem Termin
(`ldDeliveryDate` der Position, sonst `ld_delivery_date` der Bestellung) und gleicher Lieferadresse, nicht `release` und
nicht `complaint`. Gibt es keine solche Gruppe, wartet keine Sendung auf sie; eine offene Druckposition allein bildet
keine Gruppe.

### Bedeutung der Status (neu gefasst)
- `collecting`: es fehlen Jobs an der Sammelstation **oder** die Gruppe hat offene Druckpositionen.
- `ready`: alle Jobs angekommen **und** keine offene Druckposition.
- `done` unverändert. Eine Gruppe ohne aktive Jobs entfällt wie bisher, auch wenn sie offene Druckpositionen hätte.
- `total` zählt die offenen Druckpositionen mit (`arrived` nie), auch in `shipmentGroup` der Ereignisse; `lineItemIds`
  und `lineItems` der Ereignisse enthalten nur Positionen mit Job. Ohne offene Druckpositionen bleibt alles wie bisher.

### Anzeige (Nötigstes)
- `shipmentGroup.pendingPositions` [{`lineItemId`, `positionNumber` „10070 - 1“, `lineItemLabel`, `quantity`}], nach
  Positionsnummer, leer bei `done`. Der Arbeitsplatz zeigt sie in der Versand-Ansicht unter den fehlenden Jobs, z. B.
  „fehlt noch: 10070 - 1 · Folie 500 × 300 mm · noch kein Job (wartet auf Druckdaten/Freigabe)“.
- `groupBrief.pending` (Anzahl, in `total` enthalten). Der Chip „Sammelversand 1 von 2 da“ stimmt dadurch ohne Änderung;
  `waitingFor` bleibt bei Jobs. Optional ein Hinweis „wartet auf 1 Druckposition ohne Job“, wenn `pending` > 0.
- 409 `OPUS__SHIPMENT_GROUP_INCOMPLETE` nennt im Text auch die offenen Druckpositionen.

### Neu bewerten
Opus bewertet die Gruppen der Bestellung neu (wie 0.12: Status, „dran“ der Versand-Schritte, Ereignisse) bei:
- **Job angelegt** (Proba-Freigabe, Freigabe ohne Druck, Job von Hand): die Position ist nicht mehr offen, ihr Job kommt
  in die Gruppe (wartet dort bis zur Ankunft wie jeder Job),
- **Position storniert, versendet oder zugestellt** (`ordo.position.state_changed` to `cancelled`/`shipped`/`delivered`),
  mit und ohne Job,
- **Ziel geändert** (`ordo.position.target_changed`, in beide Richtungen: nach extern fällt die Position heraus, zurück
  nach intern wartet die Gruppe wieder),
- **Trotzdem freigeben** (unverändert ld_opus.planner, nur `collecting`, mindestens ein Job angekommen): die angekommenen
  Jobs bilden die neue Gruppe (origin `release`, `ready`); offene Druckpositionen bleiben bei der alten Gruppe, die ohne
  übrige Jobs entfällt. Das ist der Ausweg, wenn eine Druckposition hängt (Daten fehlen, Klärung), aber das Zubehör
  raus soll.
- **Neu:** In eine Gruppe mit origin `release` kommt kein Job mehr automatisch (bisher nur nachrangig). Der spätere Job
  einer beim Freigeben offenen Druckposition bildet so eine eigene Sendung, statt die freigegebene wieder auf
  `collecting` zu setzen. Verschieben an der Sammelstation bleibt möglich.

Idempotent: Die Bewertung richtet sich nur nach dem Stand. Doppelte Ereignisse von Ordo ändern nichts und schreiben
kein zweites Protokoll.

### Protokoll und Ereignisse
- Neu `shipment.pending_changed` am Versand-Schritt jedes aktiven Jobs der Gruppe, wenn sich die Liste der offenen
  Druckpositionen ändert: oldValue/newValue `{pending: ["10070 - 1"]}`, newValue dazu `groupKey` und `status`; Grund im
  Klartext („Wartet auf Druckposition ohne Job: 10070 - 1“, „10070 - 1 storniert“, „10070 - 1 an Lieferant …“,
  „10070 - 1 außerhalb von Opus versendet“). Fällt eine Position heraus, weil ihr Job angelegt wurde, gibt es keinen
  Eintrag (dafür `shipment.grouped` am neuen Job). Akteur: Ordo bei Ereignissen aus Ordo, sonst wie der Auslöser.
- Wird eine `ready` Gruppe dadurch wieder `collecting`: `shipment.waiting` wie in 0.12. Keine neuen Ereignisse; Ordo
  sieht weiter `collect_waiting` bzw. `opus.step.ready`, wenn die Gruppe vollständig wird.

### Migration (nur beschrieben, baut der Kern)
- `ld_opus_shipment_group.pending_line_items` JSON NULL: zuletzt bewertete offene Druckpositionen (für Anzeige und
  Protokoll; Lesen fragt Ordo nicht).
- `ld_opus_line_item_closed` (line_item_id BINARY(16) PK, order_id BINARY(16), reason `cancelled`/`shipped`, created_at):
  von Ordo gemeldete Stornos und Versand, ohne Fremdschlüssel.

### Beispielfälle (`fixtures/admin/v017/`, nur Beispiele)
| Datei | Fall |
|---|---|
| `admin/v017/shipping-view-pending.json` | Bestellung 10070: Zubehör 10070 - 2 an der Verpackung, Folie 10070 - 1 noch ohne Job → `collecting`, 1 von 2 |
| `admin/v017/queue-item-pending.json` | Listeneintrag: alle Jobs da, Chip 2 von 3, `pending` 1, `waitingFor` leer |
| `admin/v017/log-shipment-pending-added.json` | Protokoll: Sendung wartet auf 10070 - 1 |
| `admin/v017/log-shipment-pending-cancelled.json` | Protokoll: 10070 - 1 in Ordo storniert, Sendung `ready` |

### Arbeitsplatz
Nötig ist nur die Anzeige von `pendingPositions` in der Versand-Ansicht (und optional der Hinweis bei `pending`). Ohne
diese Änderung zeigt der Arbeitsplatz die Gruppe korrekt als „wartet“ mit „1 von 2 da“, nennt aber nicht, worauf.

## 0.18 (Entwurf 13.12.2026, Sitzung „Opus Arbeitsplatz“): Stationen Stufe 2 „Eine Akte, ein Weg“ (Ordo-Vertrag 1.22)

Grundlage: Ordo-Vertrag 1.22 (`sw6-ordo` main 80b3633, `docs/contract/admin-api.md` §5.13, für Opus §5.13.12),
`fragenkatalog/KONZEPT-STATIONEN.md` Fassung 2.1 (§4.5, §4.7, §11.4). Eingearbeitete Opus-Einwände: Verpacken und
Versand-Sammelstation gehören zum Opus-Job; nach einer Anfrage an die Datenprüfung startet **derselbe** Job beim RIP neu;
„Problem melden“ gibt es nur einmal, als Opus-Dialog; Opus entscheidet, was übersprungen werden darf, und ein Überspringen
ist genau ein Protokolleintrag; Opus' Stationen heißen in der Oberfläche „Maschinen und Arbeitsschritte“.
**Nur erweitert.** Ohne Ordo (oder Ordo vor 1.22) kommen die neuen Ereignisse nicht, alles bleibt wie 0.17.

### 1. Auftragsweg: `ordo.position_path.collect` (Priorität 10)
Opus hört nur auf den Namen (Typ-Hinweis `object`) und meldet je Position mit Job `addSteps('opus', <Abschnitt>, positionId, …)`.
- **Welcher Job:** der normale Job der Position (`kind` null), nicht abgebrochen. Ohne ihn meldet Opus nichts (Ordos Rückfall
  „Produktion“). Ersatz-Jobs (ND, REKLA) stehen nicht im Weg, sie haben ihre Akte in Opus.
- **Welche Schritte:** alle Schritte des Jobs in ihrer Reihenfolge, außer an der Station der Datenprüfung (Code `data_check`,
  gehört zu Proba). Abschnitt `shipping` für Stationen mit Code `shipping` (Verpackung mit Sammelversand) und `vers`,
  alle übrigen `production`.

| Feld | Wert |
|---|---|
| `key` | `opus:step:<stepId>` |
| `label` | Name der Maschine, ohne Maschine der Prozess (`{de-DE, en-GB}`) |
| `state` | `done` ← done · `skipped` ← skipped · `blocked` ← blocked · `current` ← in_progress oder wartend und dran · sonst `planned` |
| `at`, `by` | erledigt: `finishedAt`, Name aus `finishedBy`; angehalten: `blockedAt`, `blockedBy` |
| `hint` | übersprungen: `skipReason`; angehalten: Grund-Text; wartend und dran: Hinweis des Vorgängers (`note`) |
| `stationTypeKey`, `stationRef` | `opus.station`, `opus.station:<opusStationId>` (Ordo ordnet über `config.opusStationIds` zu) |
| `actions` | nur am aktuellen Schritt: `forward` (nicht angehalten, nicht am Sammelversand-Schritt Code `shipping`: „Versand fertig“ bleibt in der Versand-Ansicht je Sendung), `back`, `move`, `skip` (wenn `skippable`), Fachaktion `specific:opus_open` „In Opus öffnen“ (`handler` `opus.open`) |
| `skippable` | **Opus' Regel:** nur wartende Schritte im Abschnitt `production`. Verpackung und Versand nie (dort wird das Teil geprüft und die Sendung gebildet, §4.7), laufende und angehaltene nie |
| `problemHandler` | `opus.problem` an jedem offenen Schritt (Opus-Dialog, Abschnitt 5) |
| `privileges` | keine zusätzlichen (Bearbeiten des Typs `opus.station` = `ld_opus.worker`) |

Ein abgebrochener Job wird nicht gemeldet. Fehler beim Sammeln schreibt Opus ins Shopware-Log, der Weg bricht nie ab.

### 2. Ausführen: `ordo.position_path.execute`
Opus antwortet nur, wenn `getPlugin() === 'opus'` und der Schritt zum normalen Job der Position gehört; sonst `fail()`.
Akteur ist der angemeldete Benutzer aus dem Context (wie bisher); Opus prüft selbst die Zuordnung Mitarbeiter ↔ Maschine
(wie bei Start/Fertig, 0.5), nicht `ld_opus.planner` (die Ausnahme-Rechte prüft Ordo, Konzept 4.5).

| `getAction()` | Opus tut | wie |
|---|---|---|
| `forward` | Schritt fertig melden, weiter zum nächsten | `step/{id}/finish` (0.1), Grund als Hinweis; Pflicht-Prüfliste (0.11) → `fail("… bitte in Opus quittieren")` |
| `back` mit `step:<key>` | zurück auf die Maschine des früheren Schritts | Umleiten (0.8), Grund-Code `other` + Grund, Vorschlag `recommended` |
| `move` mit `step:<key>` | vor: Umleiten mit Vorschlag `none` (Schritte dazwischen übersprungen); zurück: wie `back` | 0.8 |
| `move` mit `station:<ordoStationId>` | auf eine Maschine ohne Schritt im Job | erste Opus-Station aus `config.opusStationIds` der Ordo-Station; Umleiten mit Vorschlag `recommended` (Opus fügt den Schritt ein) |
| `skip` | Schritt als „übersprungen“ quittieren | `step/{id}/skip` (0.3) mit Grund; nur `skippable` |

Fehler aus Opus (409, 422) gehen mit ihrem Text als `fail()` zurück. **Ein Eintrag je Vorgang:** Die Opus-Ereignisse
dieses Vorgangs (`opus.step.finished`, `opus.step.skipped`, `opus.step.rerouted`) tragen als `eventId` die `getEventId()`
von Ordo, damit Ordo sie mit seinem `path_*`-Eintrag zusammenfasst (5.13.9). Opus' eigenes Protokoll an der Akte bleibt.

### 3. Anhalten durch Ordo: `ordo.position.state_changed` (5.13.6)
- **`to = on_hold`:** der aktuelle Schritt des normalen Jobs (in Arbeit, sonst wartend und dran) wird `blocked` mit neuem
  `blockReasonCode` **`ordo_hold`** (Text „In Ordo angehalten: <Grund>“, Akteur integration „Ordo“, `customerActionRequired`
  false). Ist er schon angehalten (Problem, Datentausch), bleibt er so. Nie abbrechen.
- **Raus aus `on_hold`:** `to` in der Datenprüfung (`awaiting_artwork`, `artwork_check`, `artwork_rejected`, `awaiting_approval`)
  → bleibt angehalten, Grund wird „Wartet auf die Datenprüfung“ (`step.block_reason`). Jeder andere Stand außer `cancelled`
  → **nur** die `ordo_hold`-Schritte frei (Status vor dem Anhalten). Schritte mit anderem Grund bleiben angehalten.
- **`ordo_hold` gibt nur Ordo frei:** `step/{id}/unblock` → 409 `OPUS__STEP_BLOCKED_BY_ORDO` („In Ordo angehalten – in der
  Seitenleiste „Auftrag“ fortsetzen“); `allowedActions` ohne `unblock`. Umleiten bleibt möglich.
- **Neustart ab RIP (`afterArtworkRequest`, 5.13.5):** Kommt `to = released` mit `afterArtworkRequest`, löst Opus den Ordo-Halt
  und setzt **denselben** Job auf den ersten Schritt nach der Datenprüfung (RIP) zurück: Umleiten (0.8) vom aktuellen
  Schritt auf die Maschine dieses ersten Schritts, Vorschlag `recommended`, Grund-Code `data_error` „Neue Druckdaten nach
  Anfrage an die Datenprüfung“, Akteur integration „Ordo“. Steht der Job schon dort, wird er nur freigegeben; ein fertiger
  Job bleibt fertig. Verlauf, Einstellungen und Dateien bleiben, kein zweiter Job. Doppelte Ereignisse ändern nichts.

### 4. Wareneingang: `ordo.position.goods_received` (`getValues()['path']`, 5.13.6, 5.13.8)
- `next = production` mit `processes[]` (IDs aus `ld_opus_process`): normaler Job mit je einem Schritt je aktivem Prozess
  (Reihenfolge der Prozesse, Maschine per Automatik wie 0.7) plus Verpackung (Station mit Code `shipping`).
- `next = shipping` oder ohne `processes`: Job nur mit Verpackung (wie Artikel ohne Druck). Ohne `processes` bei `production`
  steht im Grund „Weiterverarbeitung ohne Auswahl – Schritte in Opus hinzufügen“ (Abweichung von 5.13.6, an Ordo gemeldet:
  RIP und Druck lassen sich in Opus nicht sicher erkennen).
- Idempotent: Gibt es schon einen normalen Job der Position, bleibt es bei ihm. Termin wie bei Artikeln ohne Druck;
  Sammelversand wie 0.12/0.17. Protokoll `job.created` mit Grund „Wareneingang in Ordo“.

### 5. Problem melden mit „Job anhalten“ (S-OP-3 c)
- `POST step/{id}/block` Body neu: `holdJob` (bool, Vorgabe **true** = wie bisher), `workspaceId` (Ordo-Arbeitsplatz, optional,
  nur durchgereicht). Mit `holdJob: false` bleibt der Schritt, wie er ist (wartend, in Arbeit oder angehalten); Protokoll
  `step.problem_reported` mit Grund, nur `opus.step.problem_reported` (kein `opus.step.blocked`).
- `opus.step.problem_reported` trägt neu `holdJob`, `text` (Grund-Text wie `blockReason`), `workspaceId` (oder null). Ordo legt
  daraus die Aufgabe an und hält mit `holdJob` die Position an (der Schritt ist dann schon angehalten, `ordo_hold` kommt nicht
  dazu).
- Neu `GET step/{stepId}` (`ld_opus.viewer`) → Akte des Jobs, zu dem der Schritt gehört (für den Dialog aus der Seitenleiste).

### 6. Stationstyp `opus.station` meldet Opus selbst
- Server `ordo.station_types.collect` (Priorität 0, vor Ordos Übergang): `addType` `{key: opus.station, plugin: opus, kind: flow,
  label: {de-DE: „Opus-Maschine oder Arbeitsschritt“, en-GB: „Opus machine or work step“}, icon: regular-cog, configSchema:
  [{name: opusStationIds, type: ids, required: true}], privileges: {view: [ld_opus.viewer], edit: [ld_opus.worker]},
  orderStates: [released, in_production, ready_to_ship]}`.
- Browser `registerStationType('opus.station')` (ersetzt Ordos Übergang): Ziel = erste Maschine, Zähler = Summe der Maschinen
  aus der Opus-Leiste (eine Abfrage), `actions` mit den Handlern `opus.problem` (Opus-Dialog „Problem melden“ mit
  „Job anhalten“ und Arbeitsplatz) und `opus.open` (Akte bzw. Versand-Ansicht in Opus).

### 7. Oberfläche
Opus' Stationen heißen in allen Texten „Maschinen“, Überschriften „Maschinen und Arbeitsschritte“ (§11.4); „Station“ heißt
nur noch die Ordo-Station. Technik (Routen, Felder, Rechte-Schlüssel) bleibt. Die Akte zeigt Ordos Seitenleiste
`lo-order-panel` mit Weg und Knöpfen (`station-id` der geöffneten Ordo-Station) und lädt nach `changed` neu.

### Schema (nur erweitert)
- `admin-job.schema.json`: `blockReasonCode` + `ordo_hold`; Protokoll `step.problem_reported`.
- `admin-action.schema.json`: `stepBlock.holdJob`, `stepBlock.workspaceId`.
- `events.schema.json`: `opus.step.problem_reported` + `holdJob`, `text`, `workspaceId`; `customerActionByReason.ordo_hold` false.
- Fehler `OPUS__STEP_BLOCKED_BY_ORDO` (409, wie `OPUS__STEP_BLOCKED_BY_EXCHANGE` mit aktueller Akte).

## 0.19 (Entwurf 13.12.2026, Hauptsitzung „Opus-Entwicklung“): Verpackung je Position, Versand im Ausgangskorb (Vectura Stufe 4)

> **0.30:** §2 gilt immer; §1 und §4 (Erkennung des Ausgangskorbs, Umschalten) sind entfallen.

Grundlage: `fragenkatalog/KONZEPT-STATIONEN.md` §4.7 (Verpackung arbeitet je Position; Sammeln je Bestellung, Paketschein,
Teillieferung und „Abholbereit“ macht die Vectura-Station „Versand“, der Ausgangskorb), Ordo-Vertrag 1.24 §5.15.12
(Verpackung = Schritt PACK im Opus-Job, VERS wird nicht mehr eingerichtet), Abstimmung mit „Vectura Arbeitsplatz: Stationen
Stufe 4“ vom 13.12.2026. **Nur erweitert.** Ohne Vectura, Vectura ohne Ausgangskorb oder Ausgangskorb ausgeschaltet: N6a/0.12–0.17
gelten unverändert.

### 1. Erkennung (lose Kopplung, keine Vectura-Klassen)
- Opus prüft `container->has('Lohndruckerei\Vectura\Service\Dispatch\OutboxService')` (Dienst-ID = Klassenname, öffentlich)
  und ruft `isActive(?string $salesChannelId): bool` mit dem Verkaufskanal der Bestellung auf. `true` nur, wenn Vecturas
  Einstellung `LdVectura.config.outboxActive` („Bestellungen im Ausgangskorb sammeln“, Vorgabe an) an ist **und** Ordo da ist.
- Kein Dienst, `false` oder Fehler beim Aufruf (Shopware-Log) → „Sammeln“ wie bisher (sicherer Rückfall).
- **Entschieden wird je Job, wenn er an der Verpackung ankommt** (dort, wo heute die Sendungsgruppe zugeordnet wird). Ein Job,
  der schon in einer Sendungsgruppe ist, bleibt dort (Abschnitt 4).

### 2. Verhalten im Korb-Betrieb (Schritt an der Station mit Code `shipping`)
- Der Schritt ist ein gewöhnlicher Schritt: `ready` wie jeder andere, `collect` **null**, `allowedActions` mit `start`/`finish`
  (kein 409 `OPUS__SHIPPING_VIA_GROUP`). Die Pflicht-Prüfliste (0.11) bleibt und wird beim Fertigmelden quittiert.
- Fertig an der Verpackung = Job fertig: `opus.step.finished`, `opus.job.finished` wie bisher → Ordo setzt `ready_to_ship`,
  Vectura nimmt die Position in den Ausgangskorb.
- **Entfällt:** Sendungsgruppe (`ld_opus_shipment_group`), `opus.step.collect_waiting`, `opus.shipment.pickup_ready`,
  „Versand fertig“ mit `registerExternal`, Wartestand „Sendung wartet auf Druckpositionen“ (0.17), Chip „Sammelversand“.
  `shipmentGroup` in Ereignissen ist null.
- **Bleibt bei Opus:** „Problem melden“ (0.18 §5, mit „Job anhalten“), „Ersatz produzieren“, Umleiten/Zurück.
- **Ordos Weg (0.18 §1):** Abschnitt bleibt `shipping`; `actions` am aktuellen Verpackungs-Schritt jetzt **mit** `forward`
  (Quittieren). `skippable` bleibt false. Ordos `forward` → `finish` wie 0.18 §2.
- Versand außerhalb von Opus (eigener Versand, Plugin 0.4.0) schließt den offenen Job wie bisher. **0.30:** nur noch, wenn
  die Position vorher `ready_to_ship` war; sonst wird der aktuelle Schritt angehalten (`opus.step.blocked`, `other`).
- Die Versand-Ansicht je Sendung bleibt für Gruppen aus der Zeit vor dem Umschalten; für neue Jobs ist sie leer.

### 3. Station und Weg
- Keine Datenänderung: PACK behält Code und Merker `shipping` (sie bleibt die Verpackung, Abschnitt `shipping` in Ordos Weg,
  Ziel für Wareneingang und Artikel ohne Druck). Was sich ändert, steuert nur Abschnitt 1.
- VERS (seit 0.13 nicht mehr in der Standard-Route) wird nicht mehr eingerichtet; Opus ändert daran nichts.

### 4. Umschalten (an → aus, aus → an)
- **aus → an:** Offene Sendungsgruppen (`collecting`, `ready`) laufen nach altem Weg zu Ende (Warten, „Versand fertig“ mit
  `registerExternal`, „Trotzdem freigeben“); Vectura nimmt `registerExternal` dafür weiter an. Neue Jobs gehen in den Korb.
- **an → aus:** Jobs, die schon fertig sind, bleiben im Korb (Vectura). Jobs, die danach an der Verpackung ankommen, sammeln
  wieder nach N6a; ein noch wartender Verpackungs-Schritt ohne Gruppe wird bei der nächsten Bewertung einer Gruppe zugeordnet.
- **0.20 ergänzt (an → aus):** Spätestens beim Fertigmelden (`step/{id}/finish`, auch durch Ordos `forward`) prüft Opus einen
  Verpackungs-Schritt (Code `shipping`) ohne Sendungsgruppe: Ist der Ausgangskorb aus, ordnet Opus ihn **vorher** einer Gruppe zu
  wie N6a (Protokoll `shipment.grouped`, Ereignisse wie bei der Ankunft). Danach gilt der Gruppenweg: das einzelne Fertigmelden
  wird mit 409 `OPUS__SHIPPING_VIA_GROUP` abgelehnt (die Gruppe ist jetzt bekannt, `meta.groupId`), Ordos `forward` scheitert
  mit dem Hinweis auf die Versand-Ansicht, und in Ordos Weg fehlt `forward` am Schritt. Ist der Korb an, bleibt es beim
  gewöhnlichen Schritt (Abschnitt 2). Ein Job, der so nur auf dem Papier „ohne Gruppe“ war, wird damit nie am Sammeln vorbei
  fertig.
- Kein Befehl, keine Migration nötig.

### 5. Ereignisse, Protokoll, Schema
- Keine neuen Ereignisse oder Felder; `collect`/`shipmentGroup` sind schon heute nullable. Im Korb-Betrieb kommen
  `opus.step.collect_waiting` und `opus.shipment.pickup_ready` nicht mehr.
- Protokoll an der Akte wie bei jedem Schritt (`step.finished` mit Prüfliste).

### 6. Umsetzung (nach Freigabe, Sitzung „Opus Kern“)
- Kleiner Dienst `OutboxProbe` (Erkennung, Abschnitt 1) im Kern; `ShipmentGroupKeeper` ordnet im Korb-Betrieb keine Gruppe zu,
  `StepService`/`JobReader` geben `finish` frei, `OrdoPathService` setzt `forward` am Verpackungs-Schritt.
- Tests: Shop-Test mit Ausgangskorb an/aus (Gruppe entsteht nicht bzw. wie bisher), Umschalten mit offener Gruppe.
- Arbeitsplatz: keine Änderung nötig (richtet sich nach `allowedActions` und `collect`).

## 0.20 (Entwurf 13.12.2026, Sitzung „Opus Kern“, Auftrag der Hauptsitzung „Opus-Entwicklung“, vom Benutzer freigegeben 13.12.2026)

> **0.30:** §2 ist entfallen.

Grundlage: Ordo-Vertrag 1.25 (Nachkalkulation „Ersatz produzieren“, Teil `rework`), Shop-Test zu 0.19 (Lücke beim Ausschalten
des Ausgangskorbs). **Nur erweitert**, bestehende Hörer und Aufrufer bleiben verträglich.

### 1. `quantity` in `opus.job.created`
- Neues Feld `quantity` (integer ≥ 1) in `getValues()['opus']` (Schema `events.schema.json`): Stückzahl des neuen Jobs, so wie
  sie am Job steht (`ld_opus_job.quantity`). Normale Produktion: Menge der Bestellposition. Ersatz („Ersatz produzieren“ von Hand,
  REKLA aus Ordo, eigene Job-Arten): die beim Anlegen gewählte Menge.
- Nur bei `opus.job.created` gesetzt; bei allen anderen Ereignissen `null` (wie andere unpassende Felder). Im Flow Builder als
  `{{ opus.quantity }}`.
- Beispiele: `fixtures/events/v020/job-created-normal-quantity.json`, `fixtures/events/v020/job-created-rekla-quantity.json`.

### 2. Verpackung ohne Gruppe bei ausgeschaltetem Korb (Ergänzung zu 0.19 §4)
- Siehe 0.19 §4 „0.20 ergänzt“: Vor `finish` (Arbeitsplatz, Ordos `forward`, Integration) wird ein Verpackungs-Schritt ohne
  Gruppe bei ausgeschaltetem Korb erst nach N6a zugeordnet; danach Gruppenweg (409 `OPUS__SHIPPING_VIA_GROUP`, kein `forward`).
- Lesen (Akte, Arbeitsliste, Ordos Weg) zeigt einen solchen Schritt bis zur nächsten Bewertung noch ohne `collect`; die
  Zuordnung beim Fertigmelden ist die verbindliche Stelle. Ordos Weg (`ordo.position_path.collect`) fragt den Korb selbst ab
  (OutboxProbe) und gibt bei ausgeschaltetem Korb am Verpackungs-Schritt kein `forward` mehr aus.
- Keine neuen Fehlercodes, Ereignisse oder Felder.

### 3. Umsetzung (Sitzung „Opus Kern“, Branch `kern/ausgangskorb-2`)
- `JobService` setzt `quantity` beim Anlegen in `opus.job.created`; `OpusStepEvent` kennt das Feld.
- `StepService` ordnet vor `finish` zu (`ShipmentGroupKeeper::sync` in derselben Transaktion), `OrdoPathService` prüft den Korb.
- Shop-Tests: `OutboxShopTest` (an → aus vor dem Fertigmelden), `quantity` an normalem Job und Ersatz.

## 0.21 (Entwurf 14.12.2026, Sitzung „Opus Arbeitsplatz: Stationen 6“): Sammelformen (E7)

Grundlage: `fragenkatalog/KONZEPT-STATIONEN.md` §7 Stufe 6, §9 E7 und §11.4 („nur ‚diese Positionen werden zusammen gedruckt‘
– Gruppe, gemeinsamer Durchlauf; das Anordnen auf dem Bogen macht die RIP-Software“), Antworten Runde 35: S-OP-1 **a** (RIP
nach der Freigabe), E7 **jetzt**. Beispiel des Benutzers: 500 runde 80 × 80 und 1000 eckige 100 × 100, gleiche Folie, gleiches
Laminat, gleiche Bestellung, im RIP zusammengefasst. **Nur erweitert:** neue Routen, neue nullable Felder, neue Protokollaktionen
und Fehlercodes. Ohne Sammelform bleibt alles wie 0.20.

### 1. Begriff
Eine **Sammelform** (`gang`) fasst mehrere Jobs **derselben Bestellung** zusammen, die gemeinsam gerippt, gedruckt, laminiert …
werden. Opus merkt sich nur die Gruppe und führt die Schritte gemeinsam; wie die Motive auf dem Bogen liegen, entscheidet die
RIP-Software. Jeder Job bleibt ein eigener Job: eigener Status, eigene Menge, eigenes Protokoll, eigene Ereignisse für Ordo.
- Nummer `SF[n]_<Best.-Nr.>` wie das Präfix-Schema 0.14, z. B. `SF_10042`, die zweite Sammelform derselben Bestellung `SF2_10042`.
- Status `open` (läuft), `closed` (alle verbliebenen Jobs fertig oder abgebrochen), `dissolved` (aufgelöst: weniger als zwei
  Jobs übrig oder „Sammelform auflösen“). Nur `open` nimmt Aktionen an.
- Ein Job ist höchstens in **einer offenen** Sammelform. Wer sie verlässt, bleibt in der Geschichte (Mitglied mit `leftAt`).
- `revision` an der Sammelform (wie an Job und Sendung): jede Änderung zählt hoch; schreibende Aufrufe nennen `expectedRevision`.

### 2. Bilden (Opus schlägt vor, der Mitarbeiter entscheidet)
- **Wo:** an der Maschine, an der die Jobs gerade warten, in der Regel am RIP (S-OP-1 a: der RIP ist der erste Schritt nach der
  Freigabe). Nicht an Stationen mit Code `shipping` (Verpackung arbeitet je Position, 0.19).
- **Vorschlag** `GET station/{stationId}/gang-candidates`: Jobs, deren aktueller Schritt an dieser Maschine **wartet und dran ist**
  (nicht gestartet, nicht angehalten), die nicht abgebrochen und in keiner offenen Sammelform sind. Gruppiert nach
  **Bestellung + Material + Laminat** (ab 0.24 zusätzlich **+ Weiterverarbeitung**); Vorschläge nur ab zwei Jobs. Dazu offene Sammelformen an dieser Maschine, in die
  einzelne Kandidaten passen (`openGangs[].addableJobIds`).
- **Material** (abgestimmt mit Mensura 14.12.): verglichen wird Mensuras `material.id` (ändert sich nie), nur ohne id der
  technische Name `material.key`; angezeigt werden `configuration.material` {key, label}. **Laminat/Veredelung** = Werte der
  Optionsgruppen `laminat` (Folien) und `veredelung` (Platten) aus demselben Schnappschuss; eine fehlende Gruppe oder ein Wert
  wie `kein-laminat`, `keine`, `ohne` gilt als „keine“ (Schlüssel `none`). Bereits kaschierte Materialien deckt „gleiches
  Material“ ab. `gang.laminate.key` ist der zusammengesetzte Vergleichsschlüssel (z. B. `laminat:3j-laminat-matt`), `label`
  die Namen.
- **Bedingungen beim Anlegen und Hinzufügen** (`POST gang`, `POST gang/{gangId}/jobs`), sonst 422 `OPUS__VALIDATION_FAILED`
  mit `meta.errors` (Pfad `jobIds/<i>` bzw. `jobIds`):
  1. zwei bis 20 Jobs (Hinzufügen: mindestens einer);
  2. **gleiche Bestellung** (Pflicht, keine Ausnahme; **entfällt ab 0.25**, siehe Abschnitt 0.25);
  3. **gleiches Material und gleiches Laminat/Veredelung**. Fehlt der Mensura-Schnappschuss (Material unbekannt), geht es mit
     Warnung (`warnings[]`, z. B. „Material unbekannt bei 10042 - 2 – bitte am Auftrag prüfen“);
  3a. **ab 0.24 gleiche Weiterverarbeitung** (siehe Abschnitt 0.24; **ab 0.27 nur noch Hinweis**, siehe Abschnitt 0.27);
  4. jeder Job: aktueller Schritt an `stationId`, `waiting` und dran, nicht angehalten, nicht abgebrochen, in keiner offenen
     Sammelform. **Nur freigegebene Daten:** Opus legt Jobs erst nach der Freigabe an (S-OP-1 a); ein Job im Datentausch
     (Halt `exchange`) ist angehalten und damit ausgeschlossen.
- Recht `ld_opus.worker` und der Maschine zugeordnet (0.5), wie Start/Fertig.

### 3. Flächenanteil (für die Nachkalkulation)
- Fläche je Job `areaSqm` = Mensuras `area.total` (m², Schnappschuss); fehlt sie: Breite × Höhe × Menge aus dem Schnappschuss;
  fehlt auch das: null.
- `share` = Fläche des Jobs ÷ Summe der Flächen aller **aktiven** Mitglieder, vier Nachkommastellen, Summe genau 1 (der letzte
  Job nimmt den Rest). Hat ein Mitglied keine Fläche, teilen alle zu gleichen Teilen. Neu berechnet bei jedem Hinzufügen und
  Verlassen; Ereignisse tragen den Anteil zum Zeitpunkt der Aktion.
- Vorschlag an Ordo (Nachkalkulation, Ordo 1.25 §5.16.6, Zeiten ab E10): Zeiten und Kosten eines **gemeinsamen** Schritts
  (`gang.joint` true) einmal zählen und nach `gang.share` auf die Positionen verteilen.

### 4. Gemeinsamer Lauf
- „An der Maschine X“ sind die aktiven Mitglieder, deren **aktueller** Schritt an X liegt. Wer weiter ist oder woanders steht,
  wird nicht berührt.
- `POST gang/{gangId}/start` {stationId, expectedRevision, note?}: startet alle wartenden, dranen Schritte der Mitglieder an X,
  je Job wie `step/{id}/start` (Protokoll `step.started` mit Grund „Sammelform SF_10042“, `opus.step.started` je Job, ggf.
  `opus.job.started`). Ist ein Mitglied an X angehalten → 409 `OPUS__GANG_MEMBER_BLOCKED` (`meta.jobIds`, `meta.gang`): erst
  freigeben oder das Mitglied lösen. Nichts zu starten bzw. Revision veraltet → 409 `OPUS__GANG_CHANGED` (`meta.gang`).
- `POST gang/{gangId}/finish` {stationId, expectedRevision, note?, checklists?}: meldet alle wartenden oder laufenden Schritte
  der Mitglieder an X fertig, je Job wie `step/{id}/finish` (Hinweis `note` geht an den nächsten Schritt jedes Jobs). Pflicht-
  Prüfliste (0.11) je Schritt in `checklists` [{stepId, keys}] wie 0.13; fehlt eine → 422 `OPUS__CHECKLIST_INCOMPLETE` wie am Schritt
  (0.11: `meta.missing`, `meta.job` des ersten unvollständigen Mitglieds), nichts wird gemeldet. Angehalten → 409
  `OPUS__GANG_MEMBER_BLOCKED`.
- Alles in **einer** Transaktion: entweder alle Mitglieder an X oder keines. Ereignisse nach dem Commit, je Job.
- An Stationen mit Code `shipping` gibt es keine Sammelaktionen (422 `OPUS__VALIDATION_FAILED`, Pfad `stationId`).
- **Trennen je Position:** Die Einzelaktionen (`step/{id}/start|finish|block|skip|reroute`, 0.1–0.18) bleiben erlaubt. Wer
  einzeln weitermacht, geht ab dort allein weiter (z. B. Schneiden auf verschiedenen Plottern) und bleibt Mitglied. Laufen die
  Mitglieder später wieder an derselben Maschine zusammen, gelten die Sammelaktionen dort wieder.
- **Ordos Weg (0.18 §2):** `forward` am aktuellen Schritt eines Mitglieds meldet **die ganze Sammelform an dieser Maschine**
  fertig (wie `gang/{id}/finish`, ein Bogen ist ein Vorgang). Ordos `eventId` trägt nur das `opus.step.finished` der Position,
  an der Ordo gehandelt hat (Ordo fasst es mit seinem `path_*`-Eintrag zusammen, 0.18); die übrigen Mitglieder melden sich mit
  eigener `eventId` und `gang.joint` true. Lässt sich die Sammelform dort nicht gemeinsam melden (ein Mitglied angehalten, nur
  eines an der Maschine), meldet `forward` die Position allein fertig wie bisher. `back`, `move`, `skip`
  wirken nur auf die Position und lösen sie aus der Sammelform (Abschnitt 5). Im Weg trägt der aktuelle Schritt eines Mitglieds
  den Hinweis „Sammelform SF_10042 mit 10042 - 2“ (`hint`; ein anderer Hinweis folgt nach „ · “, gekürzt auf 200 Zeichen).
- „Problem melden“ (0.18 §5) wirkt auf den einzelnen Job. Mit `holdJob` hält es die Sammelform an dieser Maschine auf
  (409 oben), bis der Halt gelöst ist oder der Job die Sammelform verlässt.

### 5. Verlassen und Auflösen
- `POST gang/{gangId}/leave` {jobId, reason (Pflicht, bis 1000 Zeichen), expectedRevision}: „Aus Sammelform lösen“.
- **Automatisch** (Akteur wie die Ursache, Grund im Protokoll): Job abgebrochen (`opus.job.cancelled`), Umleiten oder
  Verschieben eines einzelnen Mitglieds (0.8, auch Ordos `back`/`move`, Neustart ab RIP nach Anfrage an die Datenprüfung 0.18 §3),
  Datentausch angefordert (Proba `exchange_requested`: die Sammelform würde alte Daten drucken).
- Bleibt weniger als zwei aktive Mitglieder, wird die Sammelform `dissolved`. `POST gang/{gangId}/dissolve` {reason,
  expectedRevision} löst sie von Hand auf (alle Mitglieder verlassen sie). Sind alle aktiven Jobs fertig oder abgebrochen: `closed`.
- Recht `ld_opus.worker` (Lösen, Auflösen, Hinzufügen) mit Zuordnung zur Maschine eines aktuellen Mitglieds-Schritts.

### 6. Lesen
- `GET gang/{gangId}` → `{gang, warnings: []}` (`admin-gang.schema.json#/$defs/gangResponse`); dieselbe Antwort geben alle
  schreibenden Gang-Routen zurück.
- `gang.stations[]`: je Maschine, an der aktive Mitglieder gerade stehen, die Job-IDs, ob gemeinsam gestartet bzw. fertig gemeldet
  werden kann (`allowedActions` `gangStart`, `gangFinish`) und welche Mitglieder angehalten sind.
- Akte: `job.gang` (die Sammelform, in der der Job aktiv ist, sonst die zuletzt verlassene; null ohne Sammelform).
- Warteschlange: `queueItem.gang` {id, number, status, revision, jobCount, here, share, allowedActions} – `here` = Mitglieder
  an dieser Maschine; `allowedActions` aus Sicht dieser Maschine. Die Oberfläche zeigt die Mitglieder als eine Karte.
- Stand je Position (`JobStatusProvider`, `job-status.schema.json`): `gang` {gangId, number} oder null.
- **Laufzettel:** Kasten „Sammelform SF_10042“ mit allen Mitgliedern (Jobnummer, Bezeichnung, Menge, Format, Anteil).

### 7. Protokoll und Ereignisse
- Protokoll je Job: `gang.joined` (newValue {gangId, number, share, jobNumbers}), `gang.left` (oldValue {gangId, number},
  Grund), `gang.dissolved` (am letzten Mitglied bzw. bei „auflösen“ an allen), `gang.closed`. Gemeinsame Schritte: `step.started`
  bzw. `step.finished` mit Grund „Sammelform SF_10042“.
- **Keine neuen Ereignisnamen.** Alle `opus.*` eines aktiven Mitglieds tragen neu `gang` {gangId, number, share, areaSqm,
  jobCount, joint, triggeredBy} (sonst null); `joint` true, wenn die Aktion für die ganze Sammelform lief (Sammelaktion oder
  Ordos `forward`); `triggeredBy` = lineItemId der Position, an der Ordo per `forward` gemeldet hat (Wunsch Ordo 14.12., für
  „fertig über Sammelform SF_… (gemeldet an 10042 - 1)“), sonst null.
  Ordo bekommt die Stände weiter **je Job**.

### 8. Migration und Umsetzung (nach Freigabe, Branch `arbeitsplatz/stationen-6`)
- Kern: Migration `1796002300` mit `ld_opus_gang` (id, order_id, order_version_id, number, counter, status, station_id,
  material_key/-match/-label, laminate_key/-label, note, revision, created_by_*, closed_at, Zeitstempel) und `ld_opus_gang_job` (gang_id,
  job_id, area_sqm, share, joined_at, left_at, left_reason; ein offener Eintrag je Job). Dienst `GangService`, Lesen in
  `JobReader`/`JobStatusProvider`, `gang` in `OpusStepEvent`, automatisches Verlassen in `GangSubscriber` (Abbruch, Umleiten,
  Überspringen, Datentausch), `OrdoPathService` (Hinweis, `forward` gemeinsam), Laufzettel.
- Arbeitsplatz: Routen in `OpusGangController`, Knopf „Sammelform bilden“ an der Maschine, Sammelform-Karte in der Warteschlange
  mit „Alle starten/fertig“, Karte „Sammelform“ in der Akte mit „Aus Sammelform lösen“.

### Beispielfälle (`fixtures/admin/v021/`, `fixtures/events/v021/`, `fixtures/status/v021/`, nur Beispiele)
`gang-candidates-rip.json`, `gang-create-request.json`, `gang-created.json`, `gang-finish-request.json`, `gang-after-print.json`,
`gang-leave-request.json`, `gang-member-blocked.json`, `queue-item-gang.json`, `log-gang-joined.json`,
`events/v021/step-finished-joint.json`, `status/v021/for-order-gang.json`.

## 0.22 (Entwurf 15.12.2026, Sitzung „Opus Arbeitsplatz“, Auftrag Umgebung: Korrekturen vor Neuaufbau U1)

Befund der Bedienungsprüfung 14.12.: Für Rollen, die Opus nur ansehen dürfen (Chefin, Kundenservice, „Andere ansehen“), waren
die Opus-Maschinen eine Sackgasse: „Noch keiner Station zugeordnet – bitte an den Planer wenden“, die Warteschlange leer bzw. 403.
Maßstab KONZEPT-STATIONEN §11.10 und DESIGN 7.12 („Nur ansehen“: alles sehen, Aktionen ausgeblendet).

- `StationAccess::seesAll` gilt zusätzlich für `ld_opus.viewer` **ohne** `ld_opus.worker` → `visibility.mode: all`, alle
  Stationen in `GET stations`, `POST station/{id}/queue` ohne 403 `OPUS__STATION_NOT_ASSIGNED`, Kacheln und Sammelformen wie bei
  Planern. `allowedActions` bleibt leer, weil der Controller weiter nach Rechten filtert (ohne `worker` kein Start/Fertig).
- `GET station-assignments`: `seesAll` je Benutzer genauso (Administrator, Planer/Admin oder nur ansehen).
- Wer `ld_opus.worker` hat, sieht wie bisher nur seine zugeordneten Stationen (Regel 2–4 unverändert).
- **Nur erweitert:** keine neue Route, kein neues Feld, kein Fehlercode; Schemas unverändert. Mehr sichtbar wird nur für Benutzer,
  die nichts ändern dürfen.

## 0.23 (Entwurf 15.12.2026, Hauptsitzung): Zuordnung aus den Ordo-Arbeitsplätzen (S-OP-2 a)

> **0.30:** Der Rückfall auf die Opus-Tabelle und `visibility.source` sind entfallen.

Entscheidung des Benutzers S-OP-2 a (Runde 35): „Nur noch die Arbeitsplätze in Ordo zählen. Die Zuordnung in Opus fällt weg,
solange Ordo da ist, und gilt nur noch ohne Ordo.“ Befund Testtag 15.12.: Nach dem Neuaufbau ist `ld_opus_station_user` leer,
`test-sp` sah in `#/opus` nur „Noch keiner Station zugeordnet“, obwohl Ordo ihm alle Produktionsstationen gibt.

1. **Quelle.** Hat der Container den Dienst `ordo.station_access` (Ordo-Vertrag 1.35, admin-api.md 5.21; nur `has()`, keine
   Ordo-Klasse) und meldet `isConfigured()` `true`, kommt die Zuordnung **nur** aus `stationsOfUser($userId)`: Maschinen =
   `config.opusStationIds` aller Stationen mit `typeKey` `opus.station` (ohne Doppelte, nur aktive Opus-Stationen, Reihenfolge
   nach `position`, Name). Sonst wie bisher aus `ld_opus_station_user` (Rückfall). Wirft der Dienst wider Erwarten, gilt der Rückfall
   (Log-Eintrag).
2. **Sehen und Arbeiten.** Sehen (`GET stations`, Kacheln, Widgets, Sammelformen, `POST station/{id}/queue`) gilt für alle
   gelieferten Stationen, ob `edit` oder nicht. **Arbeiten** an einer Maschine (`step/{id}/start|finish|block|unblock`, Sammelform
   bilden, ergänzen, gemeinsam melden) nur an Maschinen aus Stationen mit `edit: true`; sonst 403 `OPUS__STATION_NOT_ASSIGNED` wie
   bisher. Fachrecht bleibt `ld_opus.worker` (Ordo-Vertrag 1.33: der Chef bekommt es nicht automatisch). Im Rückfall ist jede
   zugeordnete Maschine auch Arbeitsmaschine (wie bisher).
3. **Wer alles sieht** (Regel 1, 0.22) bleibt unverändert: Planer, Admin, Shopware-Administrator, Integration, nur ansehen.
4. **Felder (nur ergänzt):** `visibility.source` `ordo|opus` (woher `assignedStationIds` kommt); Hinweis bei leerer Zuordnung
   mit Ordo: „Keine Maschine über deine Arbeitsplätze – bitte an die Einrichtung wenden.“ `assignmentsResponse.source` und
   `assignmentUser.stationIds` aus derselben Quelle. `PUT user/{userId}/stations` bleibt erlaubt, wirkt aber nur im Rückfall; der
   Reiter **Mitarbeiter** zeigt bei `source: ordo` einen Hinweis „Zuordnung über die Ordo-Arbeitsplätze“ und nur lesend.
5. **Kein Abgleich in die Opus-Tabelle:** Opus schreibt die Ordo-Zuordnung nicht nach `ld_opus_station_user`; die Tabelle bleibt
   als Rückfall stehen (von Hand gepflegte Zeilen schaden nicht, zählen aber nicht, solange Ordo eingerichtet ist).

## 0.24 (Entwurf 15.12.2026, Hauptsitzung; Testtag-Anforderung A6): Sammelform nur bei gleicher Weiterverarbeitung

Benutzer (Testtag 15.12.): „Positionen lassen sich zu einer Sammelform zusammenfassen, aber nur bei gleichem Material, Laminat,
Weiterverarbeitung usw.; unpassende Jobs werden nicht angeboten bzw. mit Grund abgelehnt.“

1. **Weiterverarbeitung** eines Jobs = die Prozesse (`ld_opus_process`, nicht die einzelnen Maschinen) der noch offenen Schritte
   **hinter** dem aktuellen Schritt, in der Reihenfolge der Route (`GangReader::finishing`). Zwei Jobs, die danach z. B. beide
   „Laminieren → Schneiden → Verpackung“ durchlaufen, passen; läuft einer ohne Laminieren weiter, nicht.
2. **Vorschlag** (`gang-candidates`) gruppiert nach Bestellung + Material + Laminat + Weiterverarbeitung; `openGangs[].addableJobIds`
   nur bei gleicher Weiterverarbeitung wie die verbliebenen Mitglieder. Wartende Jobs ohne Partner stehen wie bisher in `single`.
3. **Anlegen und Hinzufügen** mit abweichender Weiterverarbeitung → 422 `OPUS__VALIDATION_FAILED`, `meta.errors` mit Pfad
   `jobIds/<i>` und Grund („… wird anders weiterverarbeitet (X statt Y) …“).
4. **Nur enger, nichts Neues:** keine neue Route, kein neues Feld, kein neuer Fehlercode, Schemas unverändert. Bestehende Sammelformen
   bleiben, wie sie sind. Die Bedingung „gleiche Bestellung“ (0.21 Nr. 2) bleibt; Sammelformen über Bestellungen hinweg wären eine
   eigene Entscheidung des Benutzers (Nummer `SF[n]_<Best.-Nr.>`, Zähler je Bestellung, Nachkalkulation in Ordo).

## 0.25 (Entwurf 16.12.2026, Hauptsitzung; Entscheidung des Benutzers 16.12.): Sammelformen über mehrere Bestellungen

Grundlage: Testtag A6 (15.12.): Drei Aufträge B, C, E mit gleicher Folie, gleichem Laminat und gleicher Weiterverarbeitung
kamen aus drei Bestellungen und ließen sich nach 0.21 nicht zusammenfassen. Der Benutzer hat am 16.12. entschieden:
**Sammelformen dürfen Jobs aus mehreren Bestellungen enthalten.** Das lockert eine Bedingung, die Partner bisher annehmen
durften („alle Mitglieder einer Sammelform gehören zu einer Bestellung“); deshalb gibt der Benutzer frei, nicht Umgebung.
Felder kommen nur hinzu; Fehlercodes, Routen, Ereignisse und Tabellen bleiben.

### 1. Was sich ändert
- **0.21 §2 Nr. 2 entfällt.** Beim Anlegen und Hinzufügen gelten weiter: zwei bis 20 Jobs, gleiches Material, gleiches
  Laminat/Veredelung, ab 0.24 gleiche Weiterverarbeitung, Schritt an der Maschine wartend und dran.
- **Vorschlag** `gang-candidates`: gruppiert nach **Material + Laminat + Weiterverarbeitung** (`key` ohne Bestellung).
  Innerhalb einer Gruppe stehen die Jobs nach Fälligkeit (`dueAt`, ohne Termin zuletzt), dann Jobnummer. `openGangs[].addableJobIds`
  nimmt passende Jobs jeder Bestellung auf.
- **Warnung, kein Verbot** (`warnings[]`, wie 0.21 „Material unbekannt“): liegen die Termine der Bestellungen mehr als einen
  Arbeitstag auseinander oder ist nur ein Teil Express, z. B. „Unterschiedliche Termine: 10042 bis 18.12., 10050 bis 22.12. –
  die Sammelform richtet sich nach dem frühesten.“ Gilt beim Anlegen, Hinzufügen und in den Vorschlägen.

### 2. Bestellbezug und Nummer
- `gang.order` bleibt Pflicht und ist die **Leitbestellung**: die Bestellung des ersten Jobs beim Anlegen (Reihenfolge von
  `jobIds`). Sie ändert sich nie, auch wenn ihre Jobs die Sammelform später verlassen.
- Neu `gang.orders[]` {id, orderNumber, jobCount}: alle Bestellungen der **aktiven** Mitglieder, Leitbestellung zuerst (solange
  sie aktive Mitglieder hat), danach nach Bestellnummer. Ebenso `suggestions[].orders[]` (Leitbestellung = Bestellung des
  ersten Jobs der Gruppe) und `openGangs[].orders[]`. Partner, die nur `order` lesen, sehen weiter eine gültige Bestellung.
- **Nummer:** mit einer Bestellung unverändert `SF[n]_<Best.-Nr.>`. Kommen beim **Anlegen** Jobs aus mehreren Bestellungen,
  `SF[n]_<Leit-Best.-Nr.>+`, z. B. `SF_10042+` („und weitere Bestellungen“); `n` zählt je Leitbestellung wie bisher (eine
  Zählung für beide Formen). Die Nummer ändert sich danach nie: Wer später eine fremde Bestellung hinzufügt, behält `SF_10042`;
  die Oberfläche zeigt die Bestellungen aus `orders[]` daneben („SF_10042 · mit 10050, 10061“).
- Datenbank: `ld_opus_gang.order_id` ist die Leitbestellung; `orders[]` liest Opus aus den Mitgliedern. Keine Migration.

### 3. Lauf, Ereignisse, Protokoll
- Gemeinsamer Lauf, Verlassen und Auflösen bleiben wie 0.21 §4/§5, jetzt auch über Bestellungen hinweg. Die Sammelaktionen
  prüfen das Recht und die Maschinenzuordnung wie bisher je Maschine, nicht je Bestellung.
- **Ordos Weg:** `forward` an einer Position meldet die ganze Sammelform an dieser Maschine fertig, also auch Positionen anderer
  Bestellungen. Deren `opus.step.finished` tragen `gang.joint` true und `gang.triggeredBy` = lineItemId der Position, an der Ordo
  gemeldet hat – sie kann zu einer **anderen Bestellung** gehören. Ordo zeigt dann „fertig über Sammelform SF_10042+ (gemeldet an
  10042 - 1)“ auch in der Akte von 10050.
- Ereignisse bleiben je Job und tragen weiter die Bestellung des Jobs. `gang` im Ereignis ist unverändert (keine Bestellliste).
- **Flächenanteil** (0.21 §3) über alle aktiven Mitglieder, egal aus welcher Bestellung. Vorschlag an Ordo für die
  Nachkalkulation unverändert: Zeiten und Kosten eines gemeinsamen Schritts einmal zählen und nach `share` auf die
  **Positionen** verteilen – damit auch auf verschiedene Bestellungen.
- Stand je Position (`JobStatusProvider`) und Protokoll unverändert; `gang.joined` nennt in `jobNumbers` die Jobnummern aller
  Mitglieder (mit Bestellnummer, z. B. `10050 - 1`).
- **Laufzettel:** Der Kasten „Sammelform“ zeigt bei mehreren Bestellungen je Mitglied die Bestellung mit Kunde und Termin.
- Versand bleibt je Bestellung bzw. Position (0.12, 0.19): Eine Sammelform fasst nur den Lauf an den Maschinen zusammen.

### 4. Umsetzung (nach Freigabe)
- Kern: `GangService` (Bedingung Bestellung entfernen, Nummer, Warnung Termine), `GangReader` (`orders[]`, Vorschläge ohne
  Bestellung im Schlüssel), Laufzettel. Tests: `GangShopTest` Abschnitt „über Bestellungen“.
- Arbeitsplatz: `lu-gang-modal` und Sammelform-Karte zeigen die Bestellungen aus `orders[]`.

### Beispielfälle (`fixtures/admin/v025/`, nur Beispiele)
`gang-candidates-orders.json` (Vorschlag über drei Bestellungen, nach Termin sortiert, ohne Termin zuletzt, mit `orders[]`),
`gang-created-orders.json` (angelegt als `SF_10042+` mit `orders[]` und Termin-Warnung).

## 0.26 (Entwurf 16.12.2026, Hauptsitzung; Testtag L6, Entscheidung des Benutzers 16.12.): Sammelformen je Station

Grundlage: Testtag 16.12. (L6): „Sammelform bilden“ stand an allen Maschinen außer der Verpackung, auch an Plottern,
Entgittern oder Sortieren, wo das keinen Sinn hat. Gewünscht: nur am RIP und an den Druckern. Opus kennt keine feste Art
„RIP“ oder „Druck“ (Codes und Prozesse sind frei); der Benutzer hat am 16.12. einen **Schalter je Station** gewählt.

### 1. Feld
- `station.gangs` (bool, `admin-station.schema.json`): lesen in `station`, setzen beim Anlegen (Vorgabe false) und Ändern.
  Einrichtung → Stationen: Schalter „Sammelformen an dieser Station“ mit Hilfetext, z. B. „An RIP und Druckern an: dort werden
  Jobs mit gleicher Folie, gleichem Laminat und gleicher Weiterverarbeitung zu einem Bogen zusammengefasst.“
- Nie zusammen mit `shipping` (422 `OPUS__VALIDATION_FAILED`, Pfad `gangs`).
- Datenbank: `ld_opus_station.gangs` TINYINT(1) NOT NULL DEFAULT 0. Migration `1796002500` setzt einmalig `gangs = 1` für
  aktive Stationen, deren Prozess Modus `required` hat, außer der Station mit Code `shipping` (heute: RIP, Mimaki A–D).

### 2. Wirkung
- Stationsansicht: Knopf „Sammelform bilden“ nur bei `station.gangs` true (bisher: nicht an `shipping`).
- `GET station/{id}/gang-candidates` an einer Station ohne `gangs`: `suggestions` und `openGangs` leer (kein Fehler, damit
  ältere Oberflächen nicht scheitern).
- `POST gang` und `POST gang/{gangId}/jobs` an einer Station ohne `gangs` → 422 `OPUS__VALIDATION_FAILED`, Pfad `stationId`,
  „An Plot Summa T160 werden keine Sammelformen gebildet – bitte am RIP oder Drucker zusammenfassen.“
- **Bestehende Sammelformen laufen weiter:** Gemeinsam starten/fertig melden, Lösen und Auflösen bleiben an jeder Maschine
  erlaubt, an der Mitglieder stehen (0.21 §4/§5), z. B. Laminieren eines am RIP gebildeten Bogens. Abwählen des Schalters
  wirkt nur auf neue Sammelformen.
- Ordo, Ereignisse, Laufzettel: unverändert.

### 3. Umsetzung (nach Freigabe)
- Kern: Migration, Entity-Feld, `StationService` (lesen/speichern, Prüfung mit `shipping`), `GangService` (Kandidaten leer,
  Anlegen/Hinzufügen 422), Tests (`GangShopTest`, Stationen-Test).
- Arbeitsplatz: Schalter in der Stations-Einrichtung, Knopf in `lu-station-view` an `station.gangs`.

## 0.27 (Entwurf 16.12.2026, Hauptsitzung; Entscheidung des Benutzers 16.12.): Weiterverarbeitung nur als Hinweis

Grundlage: Der Benutzer am 16.12.: RIP, Druck und Laminieren laufen oft gemeinsam, beim Schneiden trennt sich die Sammelform
u. U. wieder (z. B. ein Teil auf der Rolle geschnitten, ein Teil nicht); der Versand ist ohnehin gemeinsam, geteilt oder getrennt
möglich. Das verlangt Aufmerksamkeit vom Mitarbeiter, Laufzettel werden zusammengeheftet. Die Bedingung aus 0.24 war dafür zu
streng.
- **0.24 entfällt als Bedingung.** Vorschläge gruppieren nach **Material + Laminat** (`suggestions[].key` = Material|Laminat),
  `openGangs[].addableJobIds` ohne Vergleich der Weiterverarbeitung. Anlegen und Hinzufügen werden deswegen nicht mehr abgelehnt.
- **Hinweis** in `warnings[]` beim Anlegen und Hinzufügen, je abweichendem Job, z. B. „10050 - 1 wird anders weiterverarbeitet
  (Summa → Verpackung statt Verpackung) – die Sammelform trennt sich danach, bitte Laufzettel beachten.“
- Das Trennen selbst bleibt wie 0.21 §4: Einzelaktionen sind erlaubt, wer einzeln weitermacht, geht ab dort allein weiter und
  bleibt Mitglied; am selben Plotter gilt die Sammelaktion wieder.
- `GangReader::finishing()` bleibt (Hinweistext). Ordo, Ereignisse, Felder: unverändert.

## 0.28 (Entwurf 20.12.2026, Hauptsitzung; Testtag T20-O1): Einstellungen auf der Karte

Grundlage: Testtag 20.12. (T20-O1): Die Plotter-Karte zeigte die Schnittart („Anschnitt nach Kontur“) nicht, nur die
Prüfliste der Verpackung. Für den Plotter ist sie die wichtigste Angabe.
- Neu `queueItem.settings` (`admin-queue.schema.json`): die Einstellungen **dieses Schritts** in derselben Form wie
  `job.steps[].settings` (0.7, `admin-setting.schema.json#/$defs/stepSetting`), nach `position` der Einstellungsart; leer, wenn
  der Schritt keine hat. Gilt für Warteschlange, Versand-Ansicht und Suche, überall wo `queueItem` vorkommt.
- Die Karte zeigt sie als eine Zeile „Schnittart: Anschnitt nach Kontur · …“. Das Material steht schon in der Kopfzeile (aus der
  Bestellung) und wird dort nicht wiederholt, wenn der Wert gleich ist.
- Keine Ereignisse, kein Lesedienst für andere Plugins betroffen.

## 0.29 (Entwurf 20.12.2026, Hauptsitzung; W2 und W3, Entscheidung des Benutzers 20.12.): Scannen und Restzeit

Grundlage: `fragenkatalog/VORSCHLAEGE-SHOP-ARBEITSPLATZ.md`, W2 (Opus führt: Laufzettel mit Barcode/QR, Scannen öffnet die
Akte bzw. schließt an der Station den Arbeitsgang ab; Handscanner tippt wie eine Tastatur) und W3 (Ordo führt: Ampel für den
Liefertermin; Opus liefert die noch fehlenden Arbeitsgänge und ihre Dauer). Proba setzt den Code auf das Auftragsblatt, Ordos
Suche (W1) nimmt ihn an. **Nur erweitert.**

### 1. Codes auf dem Laufzettel (W2)
- **QR-Code** wie bisher (U4): Inhalt = Job-ID (32 Hex-Zeichen).
- **Neu: Strichcode Code 128** darunter, Inhalt = Jobnummer genau wie gedruckt (z. B. `ND2_270001 - 1`), für 1D-Handscanner,
  die keinen QR lesen. Opus erzeugt ihn selbst als SVG (keine neue Bibliothek); Klartext darunter.
- Beide Codes enden beim Scanner mit Enter; Opus wertet beide gleich aus.

### 2. Scannen in Opus
- **An einer Station** (Feld „Laufzettel scannen“ und neu: Scannereingabe ohne Fokus, erkannt an schnellem Tippen + Enter):
  Scan = **Arbeitsgang abschließen**. Wartet der Job hier und ist dran → fertig melden (Start und Fertig in einem, wie
  `finish` aus `waiting`, 0.1). Läuft er hier → fertig. Pflicht-Prüfliste (0.11) → der Dialog „Fertig“ öffnet sich.
  Sammelform: jeder Laufzettel schließt seinen Job ab; „Alle fertig“ bleibt der Knopf der Sammelform-Karte. Steht der Job woanders
  oder ist er angehalten → Meldung wie bisher (U4), nichts wird geändert. **Änderung zu U4:** bisher startete der erste Scan
  nur; jetzt schließt er ab (Benutzer 20.12.).
- **Außerhalb einer Station** (Suchfeld „Job suchen“ in Opus): ein Treffer bzw. genau eine passende Jobnummer → Akte öffnet
  sich direkt (wie Ü1).

### 3. Lesedienst für Ordos Suche (W1)
- `JobStatusProvider::findByCode(string $code, Context): list<entry>`: Job-ID, Jobnummer (genau), Grundnummer („270001 - 1“,
  auch ohne Leerzeichen) oder Bestellnummer; höchstens 20 Einträge. **Reihenfolge (Ordo 20.12.):** 1. Job-ID (QR, dann nur
  dieser eine Eintrag), 2. genaue Jobnummer (Strichcode), 3. Grundnummer, 4. Bestellnummer; innerhalb einer Stufe der neueste
  Job zuerst. Ein eindeutiger Scan steht damit immer vorn; Ersatz-Jobs zählen hier **mit**
  (ein gescannter ND-Laufzettel soll seinen Job finden). Ordo öffnet damit seine Akte der Position bzw. springt zu Opus
  (Sprung wie Ü1). Leere Liste = kein Opus-Code.

### 4. Restzeit je Position (W3)
- `entry.remaining` (`job-status.schema.json#/$defs/remaining`), in `forLineItem`, `forOrder`, `forLineItems`, `findByCode`:
  offene Schritte ab dem aktuellen in Reihenfolge mit `workSeconds` (Bearbeitung) und `throughSeconds` (Durchlauf an der
  Station mit Warten), Summen dazu. `null` bei fertigem oder abgebrochenem Job.
- Schätzung aus Opus' eigenen Kennzahlen (wie `admin-metrics`): Median der letzten 30 Tage **an der Station** (mindestens 5
  Werte), sonst **des Prozesses** über alle Maschinen, sonst Vorgabe (1 h Bearbeitung, 4 h Durchlauf). `basis` und `samples`
  sagen, worauf die Zahl beruht. Läuft ein Schritt schon, zählt bei `workSeconds` nur der Rest (mindestens 0).
- **Zeitbasis (Ordo 20.12.):** Opus kennt keine Arbeitszeiten oder Schichten. `throughSeconds` ist **Kalenderzeit** (dran bis
  fertig, mit Nächten und Wochenenden, wie in den Kennzahlen); der Median enthält damit die üblichen Nächte und Wochenenden
  schon. Ordo zieht davon **keine** Wochenenden mehr ab, sondern rechnet „fertig ≈ jetzt + throughSeconds“ und rundet dann
  auf den nächsten Arbeitstag seines Kalenders. `workSeconds` ist reine Bearbeitungszeit (Start bis Fertig) und nur Info.
  Bekommt Opus später Arbeitszeiten je Station, kommt ein eigenes Feld dazu; die Bedeutung von `throughSeconds` bleibt.
- Opus rechnet **keine** Arbeitstage und keine Ampel: Kalender, Feiertage und Grenzen grün/gelb/rot macht Ordo (W3). Die
  Kennzahlen werden je Anfrage höchstens einmal gelesen und kurz zwischengespeichert (Kosten: eine Abfrage je Aufruf).

### 5. Umsetzung (nach Freigabe)
- Kern: `Code128` (SVG), Laufzettel-Vorlage, `JobStatusProvider::findByCode` und `remaining` (Schätzung aus
  `MetricsReader` o. Ä.), Shop-Tests.
- Arbeitsplatz: Scan schließt ab, Scannereingabe ohne Fokus an der Station, ein Treffer in „Job suchen“ öffnet die Akte.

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
8. **Welche Stationen ein Mitarbeiter sieht** („nur seine Stationen“): in 0.1 alle aktiven; die Zuordnung
   Benutzer ↔ Station regelt 0.5 (Planer pflegt, entschieden 03.12.2026).
