# Opus – Startstationen und Startregeln (Arbeitsblatt zum gemeinsamen Durchgehen)

Stand: 2026-12-03 (Antworten 5. Runde eingearbeitet) · Grundlage: `KONZEPT-STATIONEN.md` §0 (Entscheidungen), Maschinenliste des Benutzers vom 03.12., SOM-Regeln (§3)
Zweck: Daraus werden nach dem gemeinsamen Durchgehen die echten Stationen, Regeln und Zuordnungen im Shop angelegt.
**Stand 04.12.: Antworten der 8. Runde eingearbeitet; Anlage im Entwicklungs-Shop siehe Abschnitt „Angelegt“.**

So ist das Blatt gedacht: Je Station sind die Spalten mit „?“ von dir zu ergänzen. Alles andere ist ein Vorschlag, den
du änderst oder bestätigst. Einträge in *kursiv* stammen aus SOM.

## 0. Ablauf beim Durchgehen (in der Opus-Sitzung)
Opus fragt Station für Station, in dieser Reihenfolge:
1. **RIP:** Wer arbeitet dort? Welche RIP-Einstellungen stehen als Vorgabe?
2. **Mimaki A–D:** je Maschine die fest bestückten Materialien (Rollen), die maximale Druckbreite und die Druckmodi. Wer druckt? Welche Maschine ist Standard, wenn kein Material passt?
3. **Laminieren:** Welche Laminate gibt es? Wer laminiert?
4. **Schneiden:** Mimaki CG, Summa T160, Wild und Hand. Schnittarten bestätigen (CG-Breite 1.300 mm ist bestätigt). Welche Maschine ist Standard?
5. **Verpacken und Versand:** Wer arbeitet dort?
6. **Weitere Veredelungen:** z. B. Kaschieren, Ösen, Säumen.
7. **Regeln S1–S13:** einzeln übernehmen, ändern oder streichen.
8. **Offen aus SOM:** Laminieren → Verwaltung, COL-D, Lack, Plott und Wild nacheinander.

Danach legt Opus die Stationen, Prozesse, Einstellungsarten und Regeln im Entwicklungs-Shop an und spielt die Workflow-Probe durch.

## Entschieden in der 5. Runde (03.12.)
- **Mimaki-Wahl:** Die Maschinen sind fest mit bestimmten Rollen bestückt. Jede Mimaki trägt ihre Materialien als Fähigkeit, Opus wählt automatisch, RIP bestätigt. S2–S5 werden damit zu Fähigkeiten statt Regeln.
- **Schneiden:** Opus schlägt die Standardmaschine vor, RIP entscheidet. Die Grenzen der Maschinen werden Fähigkeiten der Stationen (Tabelle in §2):
  - Wild: bis ca. 1.000 × 1.000 mm, nur Durchschnitt, kein Anschnitt.
  - Mimaki CG: bis 1.300 mm Breite (bestätigt 04.12.), An- und Durchschnitt.
  - Summa T160: bis 1.600 mm Breite, An- und Durchschnitt.
  - Hand: nur Durchschnitt auf Endformat, ohne Kontur und ohne Anschnitt. Rückfall, wenn die Breite für die Maschinen zu groß ist (z. B. Canvas, Papier, Folie über der Plotterbreite).
  - Ein Kriterium nach Format oder Material (Option a) ist eine gute Idee für später.
- **RIP-Häkchen aus SOM:** werden weitere Einstellungsarten am Prozess Vorstufe (§4).

## Entschieden in der 8. Runde (04.12., Katalog Teil S)
**Ablauf (Standardweg, je Bestelloption übersprungen, wenn nicht gebraucht):**
(Datenprüfung in Proba) → RIP → Druck (Mimaki A/B/C/D) → Laminieren → Schneiden (Endformat / Durchschnitt nach Kontur / Anschnitt nach Kontur) → Entgittern → Übertragungspapier → Sortieren/Bündeln → Verpacken → Versand.
RIP bereitet die Daten vor und entscheidet über die tatsächliche Folienbreite, die Maschine und die Weiterverarbeitung. Opus schlägt vor (Regeln, später Statistik und Voraufträge).

**Druck:**
- Mimaki A, B, C: Tinte Solvent, 4C, ca. 2,5 m²/h. Folienbreite max. 1.600 mm, Rand je Seite 10 mm, netto 1.580 mm. Rollenbreiten 320, 520, 1.060, 1.370, 1.520, 1.600 mm.
- Mimaki D (Mimaki UCJV300): Tinte UV, 4C, Weiß, Lack, bis 5 Schichten. 4C ca. 2,5 m²/h, Weiß und Lack ca. 1,25 m²/h.
- Feste Materialzuordnung gibt es nicht. Jedes Medium geht auf jeder Maschine. Die Statistik (A: 7J/Lochfolie, B: 3-4 J, C: HM/Papier/Backlite) ist nur Empfehlung und jederzeit änderbar.
- **Fest ist nur:** Weiß und Lack gehen nur auf Mimaki D. Weiß kommt fast immer auf transparente oder transluzente Medien (Etched Glass). Lack geht auf jedes Medium.
- Transparent: Opus schlägt D vor, C ist möglich, RIP entscheidet.
- **Wichtig:** Folgeaufträge möglichst auf derselben Maschine wie der Vorauftrag drucken (Farbabweichung).
- Standarddrucker: Mimaki A. Es druckt der Produktionsmitarbeiter.
- Mimaki C und D können auch plotten (Anschnitt nach Kontur). Das läuft als eigene Station, nur als Backup oder bei hoher Auslastung.

**Laminieren:** Werte aus der Mensura-Option übernehmen (glänzend, matt, … wie im Shop).

**Schneiden:**
- Anschnitt nach Kontur: Summa T160 (Standard), Mimaki CG, Mimaki C und D (Backup).
- Durchschnitt und Durchschnitt nach Kontur: alle Plotter und der Flachbettplotter Wild TA41, nur bis ca. 1.100 × 1.100 mm.
- Plott und danach Wild sind erlaubt (Etiketten auf Bogen: Anschnitt der Etiketten, Durchschnitt des Bogens). Hand nur allein.

**Weitere Veredelungen:** Entgittern, Übertragungspapier (Entgittern + Übertragungspapier), Sortieren/Bündeln. Stationen müssen erweiterbar und editierbar bleiben.

**RIP:** Ein Produktionsmitarbeiter. Jobs kommen nach der Prüfung aus Proba. Später kann ggf. der Proba-Arbeitsplatz RIP übernehmen (je Auslastung). Aus der Bestellung kommen **alle** Optionswerte in den Job, z. B. Material, Format, Stückzahl, Druck (4C/WS/Lack), ein-/mehrseitig, Schnitt, Lieferung auf Rolle, Kunde, Bestellnummer. SOM ist nur Inspiration.

**Verpacken/Versand:** Ein Versandmitarbeiter, Benutzer z. B. „verpackung“.
- Er prüft Stückzahl, Material, Laminat und Schnitt auf Fehler, mit dem Laufzettel.
- Er verpackt, beantragt den Paketschein und klebt Label und Papiere auf.
- Er hilft auch in der Produktion (Entgittern, Schneiden). Deshalb sieht er Produktionsstationen und kann weiterleiten.

**Umleiten und Verschieben** (aus „Laminieren → Verwaltung“):
- Von jeder Station kann man auf jede Station im Ablauf umleiten oder verschieben, mit Häkchen und Bestätigung.
- Die Position ist dann sichtbar als „verlässt den geplanten Weg“ markiert.
- Beim nächsten Weiterleiten empfiehlt Opus eine Station nach den Regeln, sonst geht es auf der geplanten Route weiter.
- Fälle:
  - Laminieren oder Plotten schlägt fehl → neu drucken
  - Daten fehlerhaft → zurück zur Prüfung
  - andere Maschine nötig
  - Fehler beim Verpacken
  - Sammelversand
- **COL-D:** entfällt.

### Was Stufe 1 schon abbildet und was neu ist
| Nr. | Wunsch | Stufe 1 | Neu zu bauen |
|---|---|---|---|
| N1 | Tinte, Druckmodi, Breite, Schichten, Geschwindigkeit als Fähigkeiten | ja (Einstellungsarten + Fähigkeiten) | Geschwindigkeit wirkt erst mit Stufe 3 (Auslastung) |
| N2 | Weiß/Lack nur auf D, Rest Empfehlung | ja (Fähigkeit `print_mode`, Regel „bevorzugen“) | – |
| N3 | Folgeauftrag auf derselben Maschine wie der Vorauftrag | nein | Kern: Vorauftrag erkennen (Kunde + Artikel/Datei), Maschine bevorzugen; Stufe 2 |
| N4 | Material-Empfehlung aus Statistik | nein | Stufe 2 (RIP-Planung) |
| N5 | Umleiten/Verschieben auf jede Station, „verlässt Route“, Empfehlung beim Weiterleiten | teilweise (Planer: hinzufügen, überspringen, umordnen) | Kern + Arbeitsplatz + Abstimmung Ordo; neuer Vertrag |
| N6 | Sammelversand | nein | mit Ordo/Vectura klären |
| N7 | Alle Optionswerte der Bestellung im Job | prüfen (Akte zeigt Konfiguration) | mit Mensura abstimmen |
| N8 | Versandmitarbeiter sieht auch Produktionsstationen | ja (Zuordnung zu mehreren Stationen, 0.5) | – |
| N9 | Prüf-Checkliste beim Verpacken (Stückzahl, Material, Laminat, Schnitt) | Laufzettel ja, Checkliste nein | Arbeitsplatz, später |
| N10 | Mimaki C/D auch als Plotter | ja (eigene Stationen im Prozess Schneiden) | – |
| N11 | Einstellung aus einer Option übernehmen (z. B. Laminat = gewählter Wert) | nein, nur fester Wert je Regel | Kern: Zuordnungstabelle Optionswert → Einstellung (Vorschlag Mensura) |

## 1. Prozesse

| Pos. | Prozess | Im Standardweg | Standardstation |
|---|---|---|---|
| 10 | Vorstufe | ja | RIP |
| 20 | Druck | ja | ? (Vorschlag: Mimaki A) |
| 30 | Laminieren | nur bei Regel | Laminieren |
| 40 | Schneiden | nur bei Regel | ? (Vorschlag: Summa T160) |
| 50 | Verpacken | ja | Verpacken |
| 60 | Versand | ja | Versand |

## 2. Stationen

Die Spalten „Status bei Start“ und „Status bei Fertig“ sind der Statusschlüssel für Ordo. Die Schlüssel sind die, die Ordo im Statuskatalog schon vorbelegt hat (Ordo main 6251498). Kundentext und Sichtbarkeit stellst du in Ordo ein. Ein „Problem melden“ mit Grund Datenfehler kommt in Ordo als `data_error` an.

| Station | Prozess | Fähigkeiten (Vorschlag) | Wer arbeitet dort? | Status bei Start | Status bei Fertig | Was läuft dorthin? |
|---|---|---|---|---|---|---|
| RIP | Vorstufe | – | ? | `rip_started` | – | alles |
| Mimaki A | Druck | Druckmodi: 4C · max. Breite ? mm · Materialien ? | ? | `print_started` | – | ? |
| Mimaki B | Druck | Druckmodi: 4C · Breite ? · Materialien ? | ? | `print_started` | – | ? |
| Mimaki C | Druck | Druckmodi: 4C · Breite ? · Materialien ? | ? | `print_started` | – | ? |
| Mimaki D | Druck | Druckmodi: 4C, 4C+WS, WS+4C, Lack · Breite ? · Materialien ? | ? | `print_started` | – | Weiß, Lack, transparente Folien ? |
| Laminieren | Laminieren | Laminate: ? (glänzend, matt, …) | ? | `lamination_started` | – | Option Laminat ≠ ohne |
| Mimaki CG | Schneiden | Schnittarten: Kontur (Anschnitt), Durchschnitt · max. Breite 1.300 mm | ? | `cutting_started` | – | Konturschnitt auf Rolle ? |
| Summa T160 | Schneiden | Schnittarten: Kontur (Anschnitt), Durchschnitt · max. Breite 1.600 mm | ? | `cutting_started` | – | Konturschnitt auf Rolle ? |
| Wild | Schneiden | Schnittarten: nur Durchschnitt, kein Anschnitt · max. Format ca. 1.000 × 1.000 mm (Wild = Zünd-Vorläufer) | ? | `cutting_started` | – | Platten ? |
| Schneiden von Hand | Schneiden | Schnittarten: nur Durchschnitt auf Endformat, keine Kontur, kein Anschnitt · ohne Breitengrenze | ? | `cutting_started` | – | gerades Endformat, Rückfall bei Überbreite |
| Verpacken | Verpacken | – | ? | `packing_started` (nur intern) | `shipping_ready` | alles |
| Versand | Versand | – | ? | – | (Versendet + Sendungsnummer kommt von Vectura) | alles |

Weitere Veredelungen („etc.“): bitte nennen, z. B. Kaschieren, Ösen, Säumen.

## 3. Startregeln (Vorschlag, aus SOM und dem Konzept)

### 3.1 So entscheidet SOM heute
Ausgelesen am 03.12. aus der SOM-Kopie auf LD-DEV, nur lesend und ohne personenbezogene Daten. Ausgewertet sind die
Arbeitsplätze, Regeln und Felder sowie die Wechsel 2025/26.
- SOM hängt die Regeln an den **Ziel**-Arbeitsplatz. Vorgeschlagen wird der nächste aktive Arbeitsplatz in der Reihenfolge, dessen
  Regeln erfüllt sind. Ein Arbeitsplatz ohne Regel passt immer. Der Mitarbeiter darf den Vorschlag ändern.
- **Die Mimaki wird in SOM nicht per Regel gewählt.** Ein Mitarbeiter setzt das Feld „LD Druckmaschine“ von Hand, in der
  Datenprüfung oder später. Auch **Schnitt** (Plott, Wild, Hand) und die **RIP-Einstellungen** sind reine Handfelder der Datenprüfung.
- Tatsächliche Wechsel von Rip zum Drucker 2025/26: B 4.755 · A 2.554 · C 1.565 · D 1.081.
  Nach dem Laminieren: Verpackung 2.389 · Plott 552 · Wild 288 · Hand 48.
- Aus den Daten abgeleitet (also keine Regel, sondern gelebte Praxis; vermutlich fest bestückte Rollen):
  - Weißdruck → fast immer **D** (166 von 167).
  - 3-4 J glanz ablösbar/permanent/blasenfrei, Arlon DPF 8000 → **B**.
  - 7J Orafol 3551/3951, Lochfolie → **A**.
  - HM Folie, Papier, Backlite → **C**.
  - Transparent, Etched Glass → **D** oder **C**.
- **Lack** und einen **Druckmodus** gibt es in SOM nicht; Weiß steht dort im Feld „Weissdruck“ aus dem Shop.

### 3.2 Startregeln für Opus (zum Durchgehen)
Die Bedingungen sind in Klartext. Die genauen Mensura-Schlüssel (Gruppe/Wert) setzen wir beim Anlegen aus den vorhandenen
Jobs bzw. aus Mensura ein. Spalte „Typ“: **R** = feste Regel, **V** = Vorschlag (bevorzugen), der Mitarbeiter in RIP entscheidet.

| Nr. | Bedingung | Wirkung | Typ | Herkunft | Übernehmen? |
|---|---|---|---|---|---|
| S1 | Option Weißdruck ≠ kein | Druck: Druckmodus = 4C+WS bzw. WS+4C je Wert (partiell/flächig, „kein 4C“ = nur WS) → nur Mimaki D möglich | R | SOM-Feld Weissdruck, Praxis D | ? |
| S2 | Material 3-4 J (ablösbar, permanent, blasenfrei), Arlon DPF 8000 | Druck: Mimaki B | F | Praxis, Rollen fest (5. Runde) | als Fähigkeit |
| S3 | Material 7J Orafol 3551/3951, Lochfolie | Druck: Mimaki A | F | Praxis, Rollen fest | als Fähigkeit |
| S4 | Material HM Folie, Papier, Backlite | Druck: Mimaki C | F | Praxis, Rollen fest | als Fähigkeit |
| S5 | Material Transparent, Etched Glass | Druck: Mimaki D (C als zweite Maschine mit gleicher Fähigkeit?) | F | Praxis, Rollen fest | als Fähigkeit, D oder C klären |
| S6 | Option Laminat ≠ kein Laminat | Prozess Laminieren; Einstellung Laminat = Wert der Option | R | SOM-Regel Laminieren | ? |
| S7 | Option Schneiden = Form mit Cut-Kontur bzw. Konturschnitt gesetzt | Prozess Schneiden; Schnittart Kontur; Standard-Plotter (CG oder Summa) vorschlagen, Breite aus Fähigkeit | V | Praxis, 5. Runde b) | ✓ (Standard klären) |
| S8 | Option Schneiden = Durchschneiden | Prozess Schneiden; Schnittart Durchschnitt; Wild bis ca. 1.000 × 1.000 mm, sonst CG/Summa nach Breite; RIP entscheidet | V | Praxis, 5. Runde b) | ✓ |
| S9 | Option Schneiden = Schneiden (gerade) | Prozess Schneiden; Station Schneiden von Hand | V | Praxis | ? |
| S13 | Breite des Motivs > Breite aller Plotter | Schneiden: nur Hand möglich, nur Durchschnitt auf Endformat; Hinweis, wenn Kontur bestellt ist | R | 5. Runde | ✓ |
| S10 | Option Schneiden = nicht schneiden auf Rolle | kein Prozess Schneiden | R | Praxis | ? |
| S11 | immer | Vorstufe (RIP) → … → Verpacken → Versand | R | SOM-Reihenfolge | ? |
| S12 | jederzeit | Maschine und Station in RIP bzw. durch den Planer änderbar, protokolliert | R | entschieden | ✓ |

Typ **F** = Fähigkeit der Maschine (Material, Breite), keine eigene Regel.

Termine aus SOM (Ripdatum = Versand − 5 Werktage, Plottdatum = Versand − 1 Werktag) sind ein Thema für Stufe 3 (Auslastung).

### 3.3 Aus SOM zu klären
1. ~~**Mimaki-Wahl**~~ entschieden: Rollen fest, Materialien als Fähigkeit (5. Runde).
2. ~~**Durchschneiden**~~ entschieden: Grenzen als Fähigkeiten, Opus schlägt vor, RIP entscheidet (5. Runde).
3. **Plott und Wild nacheinander:** In SOM ist das möglich (18 Fälle Plott → Wild). Soll es so bleiben? Schließen sich Hand und Plott aus?
4. **Laminieren → direkt Verwaltung** in 1.614 Fällen, ohne Verpackung und Versand: Sammelversand, Abholung oder Bedienfehler?
5. **COL-D:** Hand, Verpackung und Versand gelten in SOM auch für COL-D, Rip und Laminieren nicht. Was ist COL-D, und braucht Opus das?
6. ~~**RIP-Häkchen aus SOM**~~ entschieden: werden Einstellungsarten (§4).
7. **Lack:** Wird er gebraucht (in SOM nie erfasst)?

## 4. Einstellungsarten (Startliste, entschieden)

| Schlüssel | Name | Typ | Werte (Vorschlag) |
|---|---|---|---|
| `printer` | Drucker | Station (Prozess Druck) | Mimaki A–D |
| `print_mode` | Druckmodus | Auswahl | 4C, 4C+WS, WS+4C, Lack |
| `laminate` | Laminat | Auswahl | aus Mensura-Option übernommen ? |
| `cutter` | Plotter / Handschnitt | Station (Prozess Schneiden) | Mimaki CG, Summa T160, Wild, Schneiden von Hand |
| `cut_type` | Schnittart | Auswahl | Kontur (Anschnitt), Durchschnitt, Durchschnitt auf Endformat (Hand) |
| `rip_preset` | RIP-Vorlage / Profil | Text | frei, z. B. „Mimaki D – WS+4C – Folie transparent“ |
| `rip_no_cm` | Ohne Colormanagement | Ja/Nein | aus SOM (5. Runde) |
| `rip_pure_color` | Reine Farbe | Ja/Nein | aus SOM |
| `rip_customer_profile` | Kundenprofil | Ja/Nein | aus SOM |
| `rip_tiling` | Teilung | Text | aus SOM, z. B. „2 Bahnen à 1.250 mm“ |
| `rip_scale` | Skalierung % | Zahl | aus SOM, z. B. 100 |
| `rip_white` | Weiß | Auswahl | Fläche, aus Datei, wo Farbe, wo keine Farbe (aus SOM) |

## 5. Offene Punkte zum gemeinsamen Durchgehen
1. Die echten Breiten und Materialien je Mimaki (CG 1.300 mm bestätigt).
2. Wer an welcher Station arbeitet. Daraus wird die Zuordnung, gepflegt vom Planer.
3. Welche Standarddrucker und -plotter gelten, wenn keine Regel greift.
4. Die Regeln aus §3 einzeln: übernehmen, ändern oder streichen.

## Angelegt im Entwicklungs-Shop (04.12.)
Skripte: `.github/scripts/startdaten/` (idempotent). DB-Dump vorher: `docker/backups/opus-vor-startstationen-20261204-1606.sql.gz`.

- **Einstellungsarten (15):**
  - für Druck und Schnitt: `ink`, `print_mode` (4C, 4C + Weiß, Weiß + 4C, nur Weiß, 4C + Lack, nur Lack), `layers`, `media_width_mm`, `media_length_mm`, `print_speed_m2h`, `laminate`, `cut_type` (Anschnitt nach Kontur, Durchschnitt nach Kontur, Durchschnitt auf Endformat)
  - für RIP: `rip_preset`, `rip_no_cm`, `rip_pure_color`, `rip_customer_profile`, `rip_tiling`, `rip_scale`, `rip_white`
- **Prozesse (9):** RIP, Druck, Verpacken, Versand (Pflicht); Laminieren, Schneiden, Entgittern, Übertragungspapier, Sortieren/Bündeln (nur per Regel).
- **Stationen (17):**
  - RIP
  - Mimaki A, B, C: Solvent, 4C, 1.600 mm
  - Mimaki D (UCJV300): UV, alle Druckmodi, 5 Schichten, 1.600 mm
  - Laminieren
  - Plotter:
    - Plot Summa T160 (Standard, 1.600 mm)
    - Plot Mimaki CG (1.300 mm)
    - Plot Mimaki C und D als Backup (1.600 mm)
    - Wild TA41: nur Durchschnitt, 1.100 × 1.100 mm
    - Schneiden von Hand: nur Endformat
  - Entgittern, Übertragungspapier, Sortieren/Bündeln, Verpacken (meldet `shipping_ready`), Versand
  - Standardstationen: RIP, Mimaki A, Laminieren, Summa T160, Verpacken, Versand. Für die neuen Veredelungsstationen sind neue Status-Schlüssel gesetzt: `weeding_started`, `application_tape_started`, `sorting_started`. Ordo kennt sie noch nicht und zeigt den Text.
- **Regeln (12, S1d entfallen o28-1 a), mit den Mensura-Schlüsseln:**

| Regel | Bedingung | Wirkung |
|---|---|---|
| S1a–c | Druckangabe Weiß partiell/vollflächig mit Lage unter / über / nur Weiß (seit o29-1 b nur noch die Druckangabe, Folien und Platten) | Druckmodus Weiß + 4C / 4C + Weiß / nur Weiß → nur Mimaki D |
| S2 | `veredelung` uv-1/uv-2 oder `laminat` uv-lack-* | Druckmodus 4C + Lack → nur Mimaki D |
| S6 | `laminat` ≠ kein-laminat/uv-lack-*, `veredelung` ≠ keine/uv-* | Prozess Laminieren |
| S7 | `schnitt` = kontur | Schneiden, Anschnitt nach Kontur (Summa) |
| S8 | `schnitt` = durchschneiden, `zuschnitt` = konturschnitt | Schneiden, Durchschnitt nach Kontur |
| S8b | `zuschnitt` gesetzt (Platten) | Wild TA41 bevorzugen |
| S9 | `schnitt` = recht, `zuschnitt` = rechteckig-abgerundet | Schneiden, Durchschnitt auf Endformat |
| S12a | kurze Seite > 1.300 mm | Mimaki CG ausschließen |
| S12b | lange Seite > 1.100 mm | Wild TA41 ausschließen |
| S13 | kurze Seite > 1.600 mm | alle Plotter ausschließen → Schneiden von Hand |

`schnitt` = auf-rolle ergibt keinen Schneide-Schritt.

### Weiß-Regeln auf die Druckangaben (o27-1 c, 07.12.2026)
Seit 0.15 liefert Mensura die Druckangaben `print` {sides, white, whiteOrder}. S1a–S1c griffen in einer Übergangszeit
über die Option `weissdruck` **oder** die Druckangabe (Gruppe „mindestens eine“). **Seit o29-1 b (07.12.2026) greifen sie
nur noch über die Druckangabe**, S1d ist entfallen (o28-1 a); Abschnitt „Ende der Übergangszeit“ unten.

| Regel | zusätzlicher Zweig (Druckangabe) |
|---|---|
| S1a Weiß + 4C | Weißdruck partiell oder vollflächig **und** Lage des Weiß „unter den Farben“ |
| S1b 4C + Weiß | Weißdruck partiell oder vollflächig **und** Lage „über den Farben (Konterdruck, Day & Night)“ |
| S1c nur Weiß | Weißdruck partiell oder vollflächig **und** Lage „nur Weiß ohne 4C“ |

- S1d (Platten, `farbigkeit`) ist mit dem Ende der Übergangszeit entfallen (o28-1 a): Platten laufen über die Druckangabe
  ihrer Farbigkeit, 4-0w-* und 5-5-* über S1a (Weiß + 4C), 5-0-dn (Day & Night) über S1b (4C + Weiß), jeweils auf Mimaki D.
- Fehlt die Lage (`whiteOrder` null), greift keine Weiß-Regel über die Druckangabe; der RIP entscheidet wie bisher.
- „Kein Weiß“ (`white` none) und „nicht angegeben“ (`white` null, z. B. Folie nur mit `druck`/1-motiv ohne Gruppe
  `weissdruck`) sind verschieden, führen aber beide zu keinem Weiß-Druckmodus: Eine Druck-Bedingung ist bei null immer
  falsch, auch bei „ist nicht“ (o26-9). Keine Regel darf null wie none behandeln. Weißes **Material** (z. B.
  `folie-weiss`, `kasch-whiteboard`) ist kein Weißdruck.
- Entwicklungs-Shop: `regeln.py` ergänzt vorhandene S1a–S1c per PATCH (mit Änderungsprotokoll der Regel), nur wenn noch
  keine Druck-Bedingung darin ist; neue Anlagen bekommen den Zweig gleich mit. Prüffälle W1–W8 in `sim.py`.
- Live-Shop: Der Planer ergänzt den Zweig im Regel-Editor: Bedingungsgruppe „mindestens eine“, darin eine Gruppe „alle“
  mit „Druck: Weißdruck ist partiell oder vollflächig“ und „Druck: Lage des Weiß ist …“.

**Ende der Übergangszeit** (Entscheidung des Benutzers): wenn beide Zahlen 0 sind, also keine offene Position ohne
Druckangabe mehr auf ihren Job wartet und kein offener Job ohne Druckangabe mehr läuft (Umleiten rechnet die Regeln neu).
Dann entfernt `python3 .github/scripts/startdaten/regeln.py --nur-druckangabe` die Options-Zweige aus S1a–S1c und löscht
S1d; neue Anlagen bekommen nur noch die Druckangabe.

**Entschieden (o29-1 b, 07.12.2026):** Die Übergangszeit endet nach dem gemeinsamen Test mit Mensura, nicht erst bei den
Zahlen unten. In LD-DEV hat jeder Weiß-Optionswert eine Druckangabe (Mensura): `farbigkeit` 4-0w-partiell/-voll →
partial/full unter, 5-0-dn → full über, 5-5-partiell/-voll → partial/full unter; `weissdruck` flächig/partiell 4C → unter,
4C-Weiß → über, kein-4C → nur Weiß; 4-0, 4-4, 0-0, kein-weissdruck → none. Geprüft mit `sim.py` (W9–W15) und an echten
Testbestellungen. Live-Shop: Der Planer entfernt im Regel-Editor die Options-Zweige aus S1a–S1c und löscht S1d, sobald
dort die Druckangaben gepflegt sind.

```sql
SELECT 'Positionen ohne Job, Bestellung offen, ohne Druckangabe' AS was, COUNT(*) AS anzahl
FROM order_line_item oli
JOIN `order` o ON o.id = oli.order_id AND o.version_id = oli.order_version_id
JOIN state_machine_state st ON st.id = o.state_id
WHERE oli.version_id = UNHEX('0FA91CE3E96A4BC2BE4BD9CE752C3425') AND oli.type = 'product' AND oli.parent_id IS NULL
  AND st.technical_name NOT IN ('completed', 'cancelled')
  AND JSON_EXTRACT(oli.payload, '$.ldMensura') IS NOT NULL
  AND COALESCE(JSON_TYPE(JSON_EXTRACT(oli.payload, '$.ldMensura.print')), 'NULL') <> 'OBJECT'
  AND NOT EXISTS (SELECT 1 FROM ld_opus_job j WHERE j.order_line_item_id = oli.id)
UNION ALL
SELECT 'Offene Jobs ohne Druckangabe', COUNT(*)
FROM ld_opus_job j
WHERE j.status IN ('waiting', 'in_progress', 'blocked')
  AND (CASE WHEN JSON_CONTAINS_PATH(j.configuration, 'one', '$.print')
            THEN COALESCE(JSON_TYPE(JSON_EXTRACT(j.configuration, '$.print')), 'NULL')
            ELSE COALESCE(JSON_TYPE(JSON_EXTRACT(j.configuration, '$.mensura.print')), 'NULL') END) <> 'OBJECT';
```

- **Zuordnung:**
  - test-produktion: RIP, Druck, Laminieren, alle Schneidestationen, Entgittern, Übertragungspapier, Sortieren
  - test-versand: Verpacken, Versand, Entgittern, Übertragungspapier, Sortieren, Hand, Wild
  - test-datencheck: RIP
  - test-service hat keine Station und sieht den Hinweis „ohne Station“
- **Simulator geprüft (5 Fälle, alle wie erwartet):**
  - Folie mit Laminat und Kontur → Mimaki A, Laminieren, Summa mit Anschnitt
  - Weiß unterlegt auf Rolle → Mimaki D, kein Schnitt
  - 1.400 mm durchschneiden → Summa
  - Überbreite 1.700 mm → Hand
  - Platte mit UV-Lack und Konturschnitt → Mimaki D, Wild
- **Noch nicht abgebildet:** Entgittern, Übertragungspapier und Sortieren kommen nur von Hand (Planer bzw. RIP) dazu, weil keine Regel bekannt ist. Folgeauftrag auf derselben Maschine (N3) fehlt noch, ebenso Umleiten (N5) und Laminat aus der Option (N11).

### Vorschlag Ordo zu N5 (Umleiten) und N6 (Sammelversand), 04.12. – noch nicht entschieden
- **Umleiten:**
  - Neues Ereignis `opus.step.rerouted` mit Position, Bestellung, Job, Schritt und Status-Schlüssel von/nach, Grund-Code und Grund, Akteur, Zeitpunkt und eventId.
  - Ordo protokolliert damit „Umgeleitet von … nach …: Grund (Mitarbeiter)“ und zeigt das Kennzeichen „verlässt den geplanten Weg“.
  - Den Stand setzt Ordo weiter aus `opus.step.started` der Zielstation, auch rückwärts.
- **Zurück zur Datenprüfung:**
  - Opus leitet mit `opus.step.rerouted` an Proba um (`toStatusKey` z. B. `prepress_check`).
  - Den sichtbaren Stand bestimmt danach Proba (`proba.artwork.status_changed`).
  - Der technische Positionsstatus in Ordo bleibt „In Produktion“. Ob ein Rücksprung gewollt ist, legt Ordo dem Benutzer vor.
- **Sammelversand:**
  - Vectura gruppiert die Sendung (`groupKey`).
  - Opus endet die Route vor dem Verpacken an einer Station „Verwaltung“ mit dem Status-Schlüssel `collect_ready`. Ordo zeigt dazu „Übergabe an Versand“.
- **Nächster Schritt:** Opus entwirft den Vertrag (`contract/umleiten`), sobald die Reihenfolge der neuen Funktionen feststeht. Ordo liest gegen.

## Entschieden in der 9. Runde (04.12.)
- **Annahmen beim Anlegen** sind alle richtig: 1.600 mm, Mimaki D mit UV, Weiß und Lack, Wild 1.100 mm, Zuordnung der Schnittwerte, Platten mit Weiß als Weiß + 4C.
- **Entgittern:** Bei Folienprodukten (Plottfolien/Farbfolien, bedruckte Folie mit Konturschnitt) kommt eine Option „Entgittern“ in den Konfigurator. Die Regel hängt dann an dieser Option. Sortieren und Bündeln sind vorerst nur Ideen.
- **Reihenfolge der neuen Funktionen:** N5 Umleiten → N3 → N11 → N9 → N6.
  - **N3, Einstellungen wie eine frühere Bestellung:**
    - Der Kunde wählt bei der Bestellung die Option „Einstellungen wie Best.-Nr. …“ aus einer Liste seiner früheren Bestellnummern.
    - Intern zeigen die Job-Tickets dieser Bestellung die früheren Druckprofile, Motive und Einstellungen.
    - Daraus wird die Maschine bevorzugt.
    - Betrifft Mensura (Option), ggf. Partnerportal (Nachbestellen), Opus (Vorauftrag finden und anzeigen).
  - **N11:** Laminat **und Material** werden als Einstellung aus der Bestellung übernommen.
  - **N9:** Prüfliste beim Verpacken.
  - **N6, Sammelversand bei interner Produktion:**
    - Hat der Kunde keine eigenen Lieferzeiten bzw. Adressen je Position gewählt, ist die Produktionsdauer für alle gleich. Dann wird die Bestellung erst zum Versand freigegeben, wenn alle internen Positionen fertig sind.
    - Externe Lieferanten dürfen Positionen zeitversetzt in eigenen Sendungen schicken.
    - Bei Mischbestellungen gehen die internen Positionen als eine oder mehrere eigene Sendungen raus, externe je Position.
- **Testbenutzer:** test-versand reicht, bis echte Mitarbeiter kommen.

### Antwort Mensura zu Entgittern und N3 (04.12., noch nicht entschieden)
- **Entgittern:**
  - Mensura schlägt eine eigene Optionsgruppe `entgittern` mit den Werten `nein`/`ja` vor; später ggf. `positiv`/`negativ`.
  - Die Opus-Regel wäre dann: `option entgittern in [ja]` → Prozess Entgittern.
  - Die Entscheidung liegt beim Benutzer (Mensura-Katalog). Danach kommt die Option über Sortiment und Import in den Shop.
- **N3:**
  - Feld `payload.ldMensura.repeatOf = { orderNumber, lineItemId }`, optional. Mensura prüft dabei, dass es derselbe Kunde ist.
  - Die Auswahlliste sieht Mensura beim Partnerportal (Bestellhistorie, „Nachbestellen“).

### Entschieden bei Mensura (04.12.)
- **Entgittern:** Gruppe `entgittern`, Werte `nein`/`ja`. Die Opus-Regel `entgittern = ja` → Prozess Entgittern wird angelegt, sobald die Option im Shop steht; Mensura meldet das.
- **N3:** beides.
  - a) „Nachbestellen“ im Partnerportal setzt `repeatOf`.
  - b) Im Konfigurator gibt es „gleiche Einstellungen wie Best.-Nr. …“, auch bei geändertem Motiv oder Material.
  - Opus übernimmt bei `repeatOf` vor allem das Druck- bzw. Farbprofil (`rip_preset`, Maschine) des Vorauftrags, für eine möglichst exakte Farbe.

### Angelegt 04.12. (nach der Mensura-Option)
- **S14 Entgittern:** `entgittern = ja` → Prozess Entgittern. Mensura erlaubt `ja` nur zusammen mit `schnitt = kontur`.
- **S15 Plottfolie ohne Druck:** Kalkulation `folie-plott` → kein Druckschritt. RIP bereitet die Plotdaten vor.
- **Simulator:** Plottfolie mit Kontur und Entgittern läuft RIP → Summa (Anschnitt) → Entgittern → Verpacken → Versand.
- ~~Offen: Übertragungspapier~~ entschieden, siehe S16.
- **S16 Übertragungspapier (10. Runde, 04.12.):** Plottfolie mit `entgittern = ja` → immer Übertragungspapier; keine eigene Option. Simulator: RIP → Summa (Anschnitt) → Entgittern → Übertragungspapier → Verpacken → Versand.

## Umstellung N6c: Verpackung und Versand an einer Station (Vertrag 0.13)
**Seit 0.30 entfallen** (Befehl und Sendungen gibt es nicht mehr; `startstationen.py` legt gleich „Verpackung“ an). Früher:
`startstationen.py` rief am Ende `docker/sw bin/console ld-opus:packing-station` auf (Kern, Akteur „Automatik“,
idempotent; `--dry-run` zeigt nur an):
1. Abbruch mit Liste, solange an VERS eine offene Sendung Ware hat (mindestens ein Job angekommen). Erst versenden bzw.
   auflösen. Gruppen ohne angekommene Ware lösen sich in Schritt 2 von selbst auf.
2. Wartende VERS-Schritte offener Jobs werden übersprungen (Grund „Versand jetzt an „Verpackung“ (N6c)“). Schritte in
   Arbeit oder angehalten werden nur gemeldet.
3. VERS ist nicht mehr Versand-Station und nicht mehr in der Standard-Route.
4. PACK wird Sammelstation (`shipping`) mit dem Namen „Verpackung“ (Prüfliste des Prozesses „Verpacken“ bleibt); offene
   Jobs dort werden in Sendungen eingeordnet.
