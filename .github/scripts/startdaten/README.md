# Startdaten Stationen (Entwicklungs-Shop LD-DEV)

Legen die Startstationen aus `docs/STATIONEN-START.md` (8. Runde) über die Admin-API an. Die Skripte sind idempotent:
Was schon da ist (gleicher Schlüssel, Kurzname bzw. Regelname), wird übersprungen.
Die Anmeldung kommt aus `../docker/zugaenge.md`; die Skripte sind nur für LD-DEV gedacht.

1. `startstationen.py`: Einstellungsarten, Prozesse, Stationen, Standardstationen
2. `regeln.py`: Startregeln S1–S13
3. `zuordnung.py`: Testbenutzer zu Stationen
4. `sim.py`: fünf Prüffälle im Simulator
