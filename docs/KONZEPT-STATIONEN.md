# Opus – Stations-Editor und Routing (Konzeptentwurf)

Stand: 2026-12-03 · Status: **Grundsatz entschieden 2026-12-03** (§0), Stufe 1 in Arbeit, gebaut ist noch nichts · Fragen: `../../fragenkatalog/Opus-Entwicklung.md`
Grundlage:
- Nachtrag des Benutzers vom 03.12. (Maschinenliste, Vorbelegung in RIP, Stations-Editor)
- `KONZEPT.md` §2 (Routing)
- `sw6-ordo/docs/SOM-AUSWERTUNG.md` (SOM, der heutige Leitstand)
- die Marktrecherche in §8

## 0. Entscheidungen (Benutzer, 2026-12-03, 4. Runde)

| Frage | Entscheidung |
|---|---|
| Wo sitzt der Editor? | **In Opus**, als Ausbau der Stationspflege und Routing-Regeln; kein neues Repo |
| Mimaki D | **Eine Station „Mimaki D“**; Druckmodi 4C, 4C+WS, WS+4C und Lack sind Einstellung bzw. Fähigkeit |
| Wer entscheidet die Maschine? | **Opus schlägt vor, der Mitarbeiter in RIP bestätigt oder ändert** (protokolliert) |
| Einstellungen in RIP | **Drucker, Druckmodus, Laminat, Plotter/Handschnitt, Schnittart, RIP-Vorlage/Profil (Text)**; weitere legt der Planer im Editor an |
| SOM-Regeln | **Erst auslesen, dann gemeinsam durchgehen** (Startregeln: `STATIONEN-START.md`) |
| Schema der Arbeitsplätze | **Gemeinsam anhand des Konzepts** (Arbeitsblatt: `STATIONEN-START.md`) |

## 1. Ziel in einem Satz

Opus schlägt für jeden Job aus der Mensura-Konfiguration automatisch den Weg durch die Produktion vor,
**einschließlich Maschine und Einstellung** (welcher Drucker, welcher Druckmodus, welcher Plotter oder Handschnitt).
In der Station **RIP** bestätigt oder ändert ein Mitarbeiter diesen Vorschlag.
Neue Maschinen, Veredelungen und Einstellungen legt der Planer selbst im Admin an, ohne Programmierung.

## 2. Was Opus heute schon kann (Stand `main` c03d60f)

| Baustein | Heute | Bleibt / wird erweitert |
|---|---|---|
| Stationen | Frei anlegbar: Name, Kürzel, Farbe, Symbol, Reihenfolge, Kapazität, „im Standardweg“, „Datenprüfung“ | **Erweitert** um Prozess, Fähigkeiten und Einstellungen (§4) |
| Routing-Regeln | Bedingungen auf den Mensura-Schlüsseln: Kalkulation, Material, Option Gruppe = Wert, Format, Menge, Express. Aktionen: Station hinzufügen, entfernen oder ersetzen, Hinweis setzen, Priorität setzen. Mit Simulator und Protokoll | **Erweitert** um Aktionen auf Prozesse und Einstellungen (§5) |
| Route am Job | Wird beim Anlegen als Schnappschuss gespeichert. Spätere Regeländerungen ändern laufende Jobs nicht | Bleibt. Neu: Vorbelegung und Bestätigung in RIP (§6) |
| Zuordnung Mitarbeiter ↔ Station | Vom Planer gepflegt, Sichtbarkeit nach c | Seit 0.30 nur noch aus den Arbeitsplätzen in Ordo |
| Flow Builder | Ereignisse `opus.*`, inaktive Vorlage „Problem gemeldet“ | Bleibt. Neu: `opus.step.ready`, Statusschlüssel je Station (mit Ordo abgestimmt) |
| Kennzahlen | Durchlauf, Warten und Bearbeiten je Station | Werden **je Maschine** aussagekräftig, weil Mimaki A–D eigene Stationen sind |

Das heißt: Der „Stations-Editor“ ist **kein neues System**. Er ist der nächste Ausbau der vorhandenen
Stationspflege und Routing-Regeln in Opus.

## 3. Begriffe (neu)

| Begriff | Bedeutung | Beispiel |
|---|---|---|
| **Prozess** | *Was* mit dem Job passieren muss, unabhängig von der Maschine | Vorstufe (RIP), Druck, Laminieren, Schneiden, Verpacken, Versand |
| **Station** | *Wo* es passiert: eine Maschine oder ein Handarbeitsplatz, gehört zu genau einem Prozess | Mimaki A, Mimaki B, Mimaki D, Plot CG, Plot Summa, Plot Wild, Schneiden von Hand |
| **Fähigkeit** | Was eine Station kann, als Filter für die Auswahl | Mimaki D: Druckmodi 4C, 4C+WS, WS+4C, Lack; max. Breite 1600 mm; Materialien Folie, Banner |
| **Einstellung** | Wert, der für diesen Job an einer Station gilt und auf dem Laufzettel steht | Druckmodus = WS+4C; Schnitt = Kontur; Laminat = glänzend |
| **Vorlage** | Benannter Satz Einstellungen an einer Station, wie „Quick Set“ im RIP | „Mimaki D – WS+4C – Folie transparent“ |
| **Einstellungsart** | Im Editor definierte Felder für Einstellungen und Fähigkeiten (Auswahl, Zahl, Ja/Nein, Text) | „Druckmodus“ (Auswahl), „Max. Breite mm“ (Zahl) |

Das ist das bewährte Muster aus JDF und den Print-MIS (§8): **Absicht** (Prozess und Einstellung aus der Bestellung)
getrennt von der **Ressource** (konkrete Maschine). Regeln entscheiden die Absicht, die Auswahl der Maschine kommt
aus den Fähigkeiten, und der Mensch an der RIP-Station hat das letzte Wort.

## 4. Stations-Editor (Admin › Opus › Einrichtung)

### 4.1 Prozesse
Kurze, feste Liste, vom Planer erweiterbar. Je Prozess:
- Name, Reihenfolge im Standardweg
- „Pflicht“ oder „nur bei Regel“
- die Standardstation des Prozesses

Vorschlag zum Start:

| Pos. | Prozess | Stationen (aus dem Nachtrag) | Im Standardweg |
|---|---|---|---|
| 10 | Vorstufe | RIP | ja |
| 20 | Druck | Mimaki A, Mimaki B, Mimaki C, Mimaki D (Druckmodi 4C, 4C+WS, WS+4C, Lack als Einstellung) | ja |
| 30 | Laminieren | Laminieren | nur bei Regel |
| 40 | Schneiden | Plot CG, Plot Summa, Plot Wild, Schneiden von Hand | nur bei Regel |
| 50 | Verpacken | Verpacken | ja |
| 60 | Versand | Versand (Paketschein über Vectura) | ja |

„etc.“ aus dem Nachtrag: Weitere Veredelungen, z. B. Kaschieren, Ösen, Säumen oder Fräsen, sind einfach weitere
Prozesse oder Stationen. Dafür braucht es keine Programmierung.

### 4.2 Stationen
Die heutige Stationspflege bekommt drei neue Bereiche:
- **Prozess:** zu welchem Prozess die Station gehört.
- **Fähigkeiten:** z. B. Druckmodi, max. Breite, Materialien, Schnittarten. Die Werte kommen aus den Einstellungsarten.
- **Vorgaben:** Standardwerte der Einstellungen für diese Station, z. B. bei Plot Summa die Schnittart „Kontur“.

Eine neue Maschine anlegen heißt: Station anlegen, Prozess wählen, Fähigkeiten ankreuzen, Mitarbeiter zuordnen.
Eine Maschine abschalten (Wartung) heißt: auf inaktiv setzen. Neue Jobs gehen dann an die nächste passende
Maschine. Laufende Jobs bekommen einen Hinweis in RIP.

### 4.3 Einstellungsarten
Eine eigene Liste im Editor: Schlüssel, Name de/en, Typ, Auswahlwerte, Hilfetext mit Beispiel.
- Startliste: Druckmodus, Drucker-Preset bzw. Profil (optional), Schnittart, Laminat, max. Breite, Material.
- Der Schlüssel ist technisch und bleibt stabil, der Name darf sich ändern. So verfahren Opus-Regeln heute schon.

## 5. Regeln (Ausbau der Routing-Regeln)

Die Bedingungen bleiben wie heute: Mensura-Schlüssel, UND/ODER, Simulator, Protokoll.
Neu sind drei Aktionen:

| Aktion | Wirkung | Beispiel |
|---|---|---|
| **Prozess hinzufügen / entfernen** | wie heute bei Stationen, nur eine Ebene höher | Option `laminat` ≠ `ohne` → Prozess Laminieren |
| **Einstellung setzen** | legt die Einstellung für einen Prozess fest | Option `weiss` = `unterlegt` → Druck: Druckmodus = WS+4C |
| **Station bevorzugen / ausschließen** | lenkt die Maschinenwahl, ohne sie festzunageln | Material `pvc-frei` → Druck: Mimaki C bevorzugen; Format > 1600 mm → Mimaki A ausschließen |

**Maschinenwahl je Prozess**, automatisch und nachvollziehbar:
1. Die Kandidaten sind die aktiven Stationen des Prozesses.
2. Es bleiben nur die, deren Fähigkeiten zu den Einstellungen passen. Beispiel: Druckmodus WS+4C → nur Mimaki D.
3. „Bevorzugen“ und „ausschließen“ aus den Regeln werden angewandt.
4. Bleiben mehrere übrig, gewinnt die Standardstation. Später (Stufe 3) die mit der kürzeren Warteschlange.
5. Bleibt keine übrig, wird der Schritt **ohne Maschine** angelegt, mit dem Hinweis „Bitte in RIP wählen“.
   Ein stiller Fehler entsteht so nicht.

Der Simulator zeigt das ganze Ergebnis: „Diese Konfiguration läuft: RIP → Druck auf Mimaki D (WS+4C) →
Laminieren (glänzend) → Plot Summa (Kontur) → Verpacken → Versand“, je Zeile mit der Regel, die das bewirkt hat.

**Lose Kopplung zu Mensura:** Opus liest nur den Konfigurations-Schnappschuss am Job, also Optionen als
Gruppe und Wert, Material, Format und Menge. Fremdschlüssel gibt es keine. Die Auswahlwerte im Regel-Editor kommen wie
heute aus den vorhandenen Jobs. Wenn Mensura installiert ist, kann Opus zusätzlich einen lesenden Dienst für die
Optionsliste nutzen, ohne harte Abhängigkeit.

## 6. Station RIP: Vorbelegung bestätigen

RIP ist die einzige Station mit einer eigenen **Planungsansicht** je Job:
- **Kopf:** Auftrag und Position, Vorschau, Material, Format, Menge, Termin.
- **Weg:** jede folgende Station als Zeile mit Maschine (Auswahl aus den passenden Stationen) und Einstellungen
  (vorbelegt aus Regeln und Stationsvorgaben). Zeilen lassen sich hinzufügen, entfernen und verschieben.
- **Woher kommt der Vorschlag:** Hinweis je Zeile, z. B. „Regel ‚Weiß unterlegt' → WS+4C“.
- **Fertig in RIP** speichert die bestätigte Route mit den Einstellungen. Jede Änderung gegenüber dem Vorschlag
  wird protokolliert: wer, wann, alt und neu, Grund optional.
- Danach sieht jede Station am Job ihre Einstellungen, z. B. Druckmodus und Profil, und sie stehen auf dem Laufzettel.
- Auch nach RIP darf der Planer die Route noch ändern, z. B. Maschine defekt → von Mimaki B auf Mimaki C. Auch das wird protokolliert.

Das entspricht dem heutigen Ablauf in SOM, nur strukturiert: In SOM entscheidet der „Rip“-Arbeitsplatz, welcher
Mimaki-Arbeitsplatz folgt, über Regeln auf Freitextfeldern. In Opus sind es Prozess, Fähigkeit und Einstellung auf
den Mensura-Schlüsseln.

## 7. Abgrenzung und Architektur

| Thema | Gehört zu | Begründung |
|---|---|---|
| Stationen, Prozesse, Einstellungen, Maschinenwahl | **Opus** | Nur die interne Produktion braucht Maschinen und Druckmodi |
| Ziel einer Position (INTERN oder Lieferant) | Ordo / LieferLotse | Unverändert |
| Prüfprofile je Produktart | Proba | Unverändert, Proba hat sie schon (B9a, B9b) |
| Status je Position für Kunde und Chefansicht | Ordo, aus den `opus.*`-Ereignissen und den Statusschlüsseln | Abgestimmt am 03.12. |
| Benachrichtigungen, Mails | Shopware Flow Builder | Bordmittel, Opus liefert die Ereignisse |
| Kunden- und Bestellbedingungen (z. B. Kundengruppe) | Shopware Rule Builder, optional als Bedingung in Opus-Regeln | Bordmittel, steht so schon in KONZEPT §2 |
| Regel-Editor-Oberfläche | gemeinsame Muster über `ld-admin-design` | Gleiches Aussehen in Ordo, Proba und Opus, ohne gemeinsames Plugin |

Warum nicht nur Bordmittel: Rule Builder und Flow Builder kennen keine Mensura-Optionen je Position, keine
Maschinen mit Fähigkeiten, keine Warteschlangen und keine Bestätigung durch einen Mitarbeiter. Sie sind für
„wenn Bestellung …, dann Mail“ gebaut, nicht für Fertigungswege (§8).

## 8. Marktrecherche – was andere machen und was wir übernehmen

Kurzrecherche vom 03.12.2026, nur öffentliche Herstellerdoku. Quellen am Ende dieses Abschnitts.

| System | Wie es das löst | Für Opus |
|---|---|---|
| **ONYX Thrive** (RIP) | „Quick Set“ = gespeicherte Vorlage aus Drucker, Medium, Druckmodus, Farbe, Schnitt; je Quick Set ein Hotfolder; Bediener darf vor dem RIP ändern | Vorlagen je Station, Vorschlag + Bedienerentscheid |
| **Mimaki RasterLink7** | „Print Condition“ je Job; Weiß/Primer/Lack als Ebenen (Mehrschichtdruck); Jobs nur gemeinsam anordnen, wenn gleicher Mehrschicht-Typ | Druckmodus als Einstellung; Sammeln nur bei gleichem Modus |
| **EFI Fiery XF / Hot Folders** | feste Job-Eigenschaften je Hotfolder, JDF-Ticket hat Vorrang | Hotfolder je Vorlage (Stufe 4) |
| **Caldera PrimeCenter / Flow+** | „Recipes“ (Preflight, Nesting, Schnitt, Ausgabeziel) laufen über Hotfolder | wie Quick Set |
| **Zünd Cut Center** | Cut Queue mit Filtern; Barcode auf dem Druck holt den Schneidjob; Materialdatenbank schlägt Werkzeuge vor | Warteschlange je Maschine, Barcode/Jobname |
| **Summa GoSign** | OPOS-Barcode: RIP setzt Marken und Code, Plotter liest und schneidet | Jobnummer im Dateinamen bzw. Code |
| **„Wild“** | Zünd hat 1994 Produktion und Service von Wild übernommen | „Plot Wild“ verhält sich wie eine Zünd-Station |
| **JDF/JMF (CIP4)** | trennt **Intent** (was der Kunde will) von **Process** (wie gefertigt wird); Geräte-Fähigkeiten (DevCaps); „Combined“ = mehrere Schritte auf einem Gerät | Prozess/Station/Fähigkeit/Einstellung wie in §3; kombinierte Schritte |
| **Enfocus Switch** | routet Jobs nach Metadaten, reichert sie per Bedingung an | Regeln setzen Schritte **und** Parameter |
| **Print-MIS** (EFI Pace, OnPrintShop u. a.) | Produkt-Vorlage beschreibt die Fertigung einmal, daraus Weg und Laufzettel je Arbeitsplatz; Barcode schaltet Status weiter | Simulator, Laufzettel mit Einstellungen |
| **Shopware Rule/Flow Builder** | Regeln liefern ja/nein für die ganze Bestellung, keine Schleife über Positionen, keine Reihenfolge, keine Parameter, keine Kapazität; eigene Aktionen und Auslöser sind möglich | nur als Klammer: Ereignisse, Mails, optional Vorbedingung |

**Was wir übernehmen:**
1. **Stationen sind Daten mit Fähigkeiten**, nicht Code. Eine neue Maschine oder Veredelung wird angelegt, nicht programmiert.
2. **Vorlagen je Station** (wie Quick Set oder Recipe): ein benannter Satz Einstellungen, z. B. „Mimaki D – WS+4C – Folie transparent“, optional mit dem Namen der RIP-Vorlage oder dem Hotfolder als Text. Regeln können eine Vorlage statt einzelner Einstellungen setzen.
3. **Intent und Process trennen:** Die Mensura-Option ist die Absicht, Regeln machen daraus Prozesse, Einstellungen und Maschinen.
4. **Vorschlag in der Vorstufe, der Mensch entscheidet:** Die Planungsansicht in RIP (§6) mit Protokoll.
5. **Warteschlange je Maschine**, nach Termin und Priorität sortiert. Sammeln nur bei gleichem Material und Modus, sonst eine Warnung.
6. **Kombinierte Schritte:** Drucken und Schneiden auf einer Maschine ist ein Schritt mit zwei Fähigkeiten.
7. **Jobnummer als Barcode bzw. im Dateinamen**, passend zu den Barcode-Workflows von Zünd und Summa (Stufe 4). Rückfall ist die Eingabe von Hand.
8. **Shopware-Bordmittel nur als Klammer:** Flow Builder für Ereignisse und Mails. Die Fertigungslogik bleibt im Opus-Regelwerk.

„SOM“ ist kein Marktprodukt, sondern euer heutiger Leitstand. Ordo hat ihn ausgewertet
(`sw6-ordo/docs/SOM-AUSWERTUNG.md`, 81 Arbeitsplätze, 107 Regeln). Das Muster daraus („Regeln entscheiden den
nächsten Arbeitsplatz“) steckt bereits in den Opus-Routing-Regeln. Neu kommen Maschine und Einstellung dazu.

Quellen:
- ONYX: help.onyxgfx.com (Quick Set Job Ticket, Hot Folders, JDF)
- Mimaki: mimaki.com/manual/raster-link7 (Print Condition)
- EFI Fiery: help.fiery.com (Fiery Hot Folders, Fiery XF)
- Caldera: caldera.com/primecenter-faq
- Zünd: zund.com/en/cut-queue, zund.com/en/software/zuend-cut-center
- Summa: summa.com (Barcode-Workflow)
- CIP4: cip4.org/print-automation/jdf
- Enfocus: enfocus.com (Switch, External Metadata)
- Print-MIS: whattheythink.com (EFI Pace), onprintshop.com (Job-Board)
- Shopware: developer.shopware.com (Rule Evaluation, Flow Concept), docs.shopware.com (Rules)

Noch zu prüfen, bevor es in den Code geht: Die Grenzen des Flow-Scopes (nur ganze Bestellung) sind aus der Doku
abgeleitet, nicht ausdrücklich belegt; vor dem Bau im Code nachsehen (`FlowRuleScopeBuilder`).

## 9. Stufen

| Stufe | Inhalt | Bereich |
|---|---|---|
| 1 | Prozesse, Stationen mit Prozess und Fähigkeiten, Einstellungsarten (Editor), Regeln „Prozess hinzufügen/entfernen“ und „Einstellung setzen“, automatische Maschinenwahl ohne Auslastung, Simulator | Vertrag 0.6 → Kern + Arbeitsplatz |
| 2 | RIP-Planungsansicht mit Vorbelegung, Bestätigung, Protokoll; Einstellungen an der Station und auf dem Laufzettel; Statusschlüssel je Station für Ordo | Vertrag 0.7 → Kern + Arbeitsplatz |
| 3 | Auslastung: Warteschlange je Maschine als Kriterium und Anzeige „Mimaki B: 6 Jobs, ca. 9 h“ | später |
| 4 | Übergabe an RIP-Software und Schneidsoftware: Hotfolder je Maschine und Druckmodus, Jobname bzw. Barcode für Summa/Zünd/CG | später, nach Rücksprache |

Die Workflow-Probe mit einer Testbestellung (Proba → Opus → Versand) kann nach Stufe 1 laufen, mit den
echten Stationen aus dem Nachtrag.
