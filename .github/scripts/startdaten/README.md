# Startdaten Stationen (Entwicklungs-Shop LD-DEV)

Legen die Startstationen aus `docs/STATIONEN-START.md` (8. Runde) über die Admin-API an. Die Skripte sind idempotent:
Was schon da ist (gleicher Schlüssel, Kurzname bzw. Regelname), wird übersprungen.
Die Anmeldung kommt aus `../docker/zugaenge.md`; die Skripte sind nur für LD-DEV gedacht.

1. `startstationen.py`: Einstellungsarten, Prozesse, Stationen, Standardstationen; 0.11: Prüfliste für Verpacken (Stückzahl und Material → Umleiten
   nach Druck, Laminat „kein Laminat“, Schnittart „kein Schnitt (auf Rolle)“), nur wenn Verpacken noch keine hat
   0.12: „Versand“ (VERS) wird Versand-Station (`shipping`, Sammelversand), nur wenn noch keine Station `shipping` ist;
   offene Jobs mit Schritt an „Versand“ werden dabei sofort in Sendungsgruppen eingeordnet
2. `regeln.py`: Startregeln S1–S17; 0.10 ergänzt eine bestehende S6 um „Laminat aus der Bestellung“ (Option `laminat`
   bzw. `veredelung`, PATCH nur, wenn noch keine `setSettingFromOrder`-Aktion da ist) und legt S17 „Material übernehmen“ an
   o27-1 c: ergänzt S1a–S1c um den Zweig „Druckangabe“ (Weiß + Lage), nur wenn noch keine Druck-Bedingung darin ist;
   `--nur-druckangabe` entfernt nach der Übergangszeit die Options-Zweige und löscht S1d (o29-1 b, o28-1 a); neue Anlagen
   legen S1a–S1c nur noch mit der Druckangabe und ohne S1d an (docs/STATIONEN-START.md)
3. `zuordnung.py`: Testbenutzer zu Stationen
4. `sim.py`: Prüffälle im Simulator, seit 0.10 mit Laminat und Material aus der Bestellung (nicht abgebildete Werte mit „!“); o27-1 c: W1–W8 Weiß über die Druckangabe (Option allein greift seit o29-1 b nicht mehr); W9–W15 gemeinsamer Test mit Mensura (Platten 4-0w, 5-0-dn, 5-5, Folie weissdruck, Gegenproben none und null)
