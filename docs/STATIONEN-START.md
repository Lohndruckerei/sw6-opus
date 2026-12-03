# Opus – Startstationen und Startregeln (Arbeitsblatt zum gemeinsamen Durchgehen)

Stand: 2026-12-03 · Grundlage: `KONZEPT-STATIONEN.md` §0 (Entscheidungen), Maschinenliste des Benutzers vom 03.12., SOM-Regeln (§3)
Zweck: Daraus werden nach dem gemeinsamen Durchgehen die echten Stationen, Regeln und Zuordnungen im Shop angelegt.
**Noch nichts davon ist angelegt.**

So ist das Blatt gedacht: Je Station sind die Spalten mit „?“ von dir zu ergänzen. Alles andere ist ein Vorschlag, den
du änderst oder bestätigst. Einträge in *kursiv* stammen aus SOM.

## 1. Prozesse

| Pos. | Prozess | Im Standardweg | Standardstation |
|---|---|---|---|
| 10 | Vorstufe | ja | RIP |
| 20 | Druck | ja | ? (Vorschlag: Mimaki A) |
| 30 | Laminieren | nur bei Regel | Laminieren |
| 40 | Schneiden | nur bei Regel | ? (Vorschlag: Plot Summa) |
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
| Plot CG | Schneiden | Schnittarten: Kontur, Kiss-Cut ? | ? | `cutting_started` | – | ? |
| Plot Summa | Schneiden | Schnittarten: Kontur, Kiss-Cut, Durchschnitt ? | ? | `cutting_started` | – | ? |
| Plot Wild | Schneiden | Schnittarten: Durchschnitt, Fräsen ? (Wild = Zünd-Vorläufer) | ? | `cutting_started` | – | Platten ? |
| Schneiden von Hand | Schneiden | Schnittarten: gerade ? | ? | `cutting_started` | – | Rechteck ohne Kontur ? |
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
| S2 | Material 3-4 J (ablösbar, permanent, blasenfrei), Arlon DPF 8000 | Druck: Mimaki B bevorzugen | V | Praxis | ? |
| S3 | Material 7J Orafol 3551/3951, Lochfolie | Druck: Mimaki A bevorzugen | V | Praxis | ? |
| S4 | Material HM Folie, Papier, Backlite | Druck: Mimaki C bevorzugen | V | Praxis | ? |
| S5 | Material Transparent, Etched Glass | Druck: Mimaki D bevorzugen (sonst C) | V | Praxis | ? |
| S6 | Option Laminat ≠ kein Laminat | Prozess Laminieren; Einstellung Laminat = Wert der Option | R | SOM-Regel Laminieren | ? |
| S7 | Option Schneiden = Form mit Cut-Kontur bzw. Konturschnitt gesetzt | Prozess Schneiden; Schnittart Kontur; Plot (Mimaki-Cut-Profil bzw. Summa/CG) bevorzugen | V | Praxis | ? |
| S8 | Option Schneiden = Durchschneiden | Prozess Schneiden; Schnittart Durchschnitt; Plot Wild bevorzugen (Passpunkte drucken) | V | Praxis, etwa hälftig Wild/Mimaki-Cut | ? |
| S9 | Option Schneiden = Schneiden (gerade) | Prozess Schneiden; Station Schneiden von Hand | V | Praxis | ? |
| S10 | Option Schneiden = nicht schneiden auf Rolle | kein Prozess Schneiden | R | Praxis | ? |
| S11 | immer | Vorstufe (RIP) → … → Verpacken → Versand | R | SOM-Reihenfolge | ? |
| S12 | jederzeit | Maschine und Station in RIP bzw. durch den Planer änderbar, protokolliert | R | entschieden | ✓ |

Termine aus SOM (Ripdatum = Versand − 5 Werktage, Plottdatum = Versand − 1 Werktag) sind ein Thema für Stufe 3 (Auslastung).

### 3.3 Aus SOM zu klären
1. **Mimaki-Wahl:** Hängt sie an der Rollenbestückung (Material), an der Auslastung oder an beidem? Wenn die Rollen fest sind, werden
   S2–S5 zu Fähigkeiten der Maschinen (Material) statt zu Regeln.
2. **Durchschneiden:** Wild oder Mimaki-Cut – wonach wird entschieden (Format, Menge, Material)?
3. **Plott und Wild nacheinander:** In SOM ist das möglich (18 Fälle Plott → Wild). Soll es so bleiben? Schließen sich Hand und Plott aus?
4. **Laminieren → direkt Verwaltung** in 1.614 Fällen, ohne Verpackung und Versand: Sammelversand, Abholung oder Bedienfehler?
5. **COL-D:** Hand, Verpackung und Versand gelten in SOM auch für COL-D, Rip und Laminieren nicht. Was ist COL-D, und braucht Opus das?
6. **RIP-Häkchen aus SOM** (ohne Colormanagement, reine Farbe, Kundenprofil, Teilung, Skalierung %, Weiß Fläche/Datei/wo Farbe):
   als weitere Einstellungsarten übernehmen?
7. **Lack:** Wird er gebraucht (in SOM nie erfasst)?

## 4. Einstellungsarten (Startliste, entschieden)

| Schlüssel | Name | Typ | Werte (Vorschlag) |
|---|---|---|---|
| `printer` | Drucker | Station (Prozess Druck) | Mimaki A–D |
| `print_mode` | Druckmodus | Auswahl | 4C, 4C+WS, WS+4C, Lack |
| `laminate` | Laminat | Auswahl | aus Mensura-Option übernommen ? |
| `cutter` | Plotter / Handschnitt | Station (Prozess Schneiden) | Plot CG, Plot Summa, Plot Wild, Schneiden von Hand |
| `cut_type` | Schnittart | Auswahl | Kontur, Kiss-Cut, Durchschnitt, gerade ? |
| `rip_preset` | RIP-Vorlage / Profil | Text | frei, z. B. „Mimaki D – WS+4C – Folie transparent“ |

## 5. Offene Punkte zum gemeinsamen Durchgehen
1. Die echten Breiten und Materialien je Mimaki und je Plotter.
2. Wer an welcher Station arbeitet. Daraus wird die Zuordnung, gepflegt vom Planer.
3. Welche Standarddrucker und -plotter gelten, wenn keine Regel greift.
4. Die Regeln aus §3 einzeln: übernehmen, ändern oder streichen.
