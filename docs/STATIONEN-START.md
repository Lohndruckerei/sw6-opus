# Opus – Startstationen und Startregeln (Arbeitsblatt zum gemeinsamen Durchgehen)

Stand: 2026-12-03 (Antworten 5. Runde eingearbeitet) · Grundlage: `KONZEPT-STATIONEN.md` §0 (Entscheidungen), Maschinenliste des Benutzers vom 03.12., SOM-Regeln (§3)
Zweck: Daraus werden nach dem gemeinsamen Durchgehen die echten Stationen, Regeln und Zuordnungen im Shop angelegt.
**Noch nichts davon ist angelegt.**

So ist das Blatt gedacht: Je Station sind die Spalten mit „?“ von dir zu ergänzen. Alles andere ist ein Vorschlag, den
du änderst oder bestätigst. Einträge in *kursiv* stammen aus SOM.

## 0. Ablauf beim Durchgehen (in der Opus-Sitzung)
Opus fragt Station für Station, in dieser Reihenfolge:
1. **RIP:** Wer arbeitet dort? Welche RIP-Einstellungen stehen als Vorgabe?
2. **Mimaki A–D:** je Maschine die fest bestückten Materialien (Rollen), die maximale Druckbreite und die Druckmodi. Wer druckt? Welche Maschine ist Standard, wenn kein Material passt?
3. **Laminieren:** Welche Laminate gibt es? Wer laminiert?
4. **Schneiden:** Mimaki CG, Summa T160, Wild und Hand. Breiten und Schnittarten bestätigen („1300 cm“ bei der CG = 1.300 mm?). Welche Maschine ist Standard?
5. **Verpacken und Versand:** Wer arbeitet dort?
6. **Weitere Veredelungen:** z. B. Kaschieren, Ösen, Säumen.
7. **Regeln S1–S13:** einzeln übernehmen, ändern oder streichen.
8. **Offen aus SOM:** Laminieren → Verwaltung, COL-D, Lack, Plott und Wild nacheinander.

Danach legt Opus die Stationen, Prozesse, Einstellungsarten und Regeln im Entwicklungs-Shop an und spielt die Workflow-Probe durch.

## Entschieden in der 5. Runde (03.12.)
- **Mimaki-Wahl:** Die Maschinen sind fest mit bestimmten Rollen bestückt. Jede Mimaki trägt ihre Materialien als Fähigkeit, Opus wählt automatisch, RIP bestätigt. S2–S5 werden damit zu Fähigkeiten statt Regeln.
- **Schneiden:** Opus schlägt die Standardmaschine vor, RIP entscheidet. Die Grenzen der Maschinen werden Fähigkeiten der Stationen (Tabelle in §2):
  - Wild: bis ca. 1.000 × 1.000 mm, nur Durchschnitt, kein Anschnitt.
  - Mimaki CG: bis 1.300 mm Breite (beim Durchgehen bestätigen), An- und Durchschnitt.
  - Summa T160: bis 1.600 mm Breite, An- und Durchschnitt.
  - Hand: nur Durchschnitt auf Endformat, ohne Kontur und ohne Anschnitt. Rückfall, wenn die Breite für die Maschinen zu groß ist (z. B. Canvas, Papier, Folie über der Plotterbreite).
  - Ein Kriterium nach Format oder Material (Option a) ist eine gute Idee für später.
- **RIP-Häkchen aus SOM:** werden weitere Einstellungsarten am Prozess Vorstufe (§4).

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
| Mimaki CG | Schneiden | Schnittarten: Kontur (Anschnitt), Durchschnitt · max. Breite 1.300 mm (bestätigen) | ? | `cutting_started` | – | Konturschnitt auf Rolle ? |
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
1. Die echten Breiten und Materialien je Mimaki; Breite der CG bestätigen.
2. Wer an welcher Station arbeitet. Daraus wird die Zuordnung, gepflegt vom Planer.
3. Welche Standarddrucker und -plotter gelten, wenn keine Regel greift.
4. Die Regeln aus §3 einzeln: übernehmen, ändern oder streichen.
