# Vertrag Produktion ↔ Arbeitsplatz (Opus)

Die Produktion (Sitzung „Opus Produktion“) und der Arbeitsplatz (Sitzung „Opus Arbeitsplatz“, später auch die
Android-App) reden **nur** über die hier beschriebene Admin-API miteinander. Solange beide Seiten diesen Vertrag
erfüllen, können sie unabhängig entwickelt werden. Vertragsänderungen gehen zuerst auf einem Branch
`contract/<thema>` nach `main`, dann wird umgesetzt. Nur erweitern, nie brechen.

Stand: 2026-11-30 · Admin-API: **noch kein Entwurf**. Den ersten Entwurf (0.1, Fahrplan-Schritt 2: Stationen,
Jobs, Stationsansicht) schreibt der Arbeitsplatz auf `contract/admin-api` und stimmt ihn mit der Produktion ab.

## Admin-API (Produktion ↔ Arbeitsplatz)
Die Produktion liefert Dienste (Statuswechsel der Schritte mit Protokoll, Routing und Simulator, Laufzettel,
Ereignisse `opus.*`), der Arbeitsplatz stellt die Routen unter `/api/_action/ld-opus/…` bereit, prüft die Rechte
`ld_opus.*` und baut die Oberfläche. Preise, EK und Marge kommen in keiner Antwort für Stationen vor.

Geplanter Aufbau (wie bei Proba):

| Datei | Inhalt |
|---|---|
| `admin-api.yaml` | OpenAPI-Beschreibung der Routen |
| `schema/*.schema.json` | Stationen, Stationsliste, Job-Akte mit Schritten, Bodies der Aktionen, Routing-Regel, Simulator |
| `fixtures/` | Beispielfälle als **Sollergebnis**. Die Produktion muss sie liefern, der Arbeitsplatz nutzt sie als Testdaten, solange die Produktion fehlt |
