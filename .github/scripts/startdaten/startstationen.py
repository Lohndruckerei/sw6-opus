#!/usr/bin/env python3
"""Aufruf: python3 -I .github/scripts/startdaten/startstationen.py (danach regeln.py, zuordnung.py, sim.py).
Legt die Startstationen (Arbeitsblatt 8. Runde) im Entwicklungs-Shop LD-DEV an. Idempotent über key/shortName."""
import json, re, sys, urllib.request

BASE = 'http://localhost/api'
HOST = 'ld-dev.lan'
zug = open('/home/claude_ai/projekte/sw6-entwicklung-lohndruckerei/docker/zugaenge.md').read()
m = re.search(r'\| Administration \| http://ld-dev\.lan/admin \| `([^`]+)` / `([^`]+)`', zug)
USER, PW = m.group(1), m.group(2)

def call(method, path, body=None, token=None):
    req = urllib.request.Request(BASE + path, method=method, data=None if body is None else json.dumps(body).encode())
    req.add_header('Host', HOST); req.add_header('Content-Type', 'application/json'); req.add_header('Accept', 'application/json')
    if token: req.add_header('Authorization', 'Bearer ' + token)
    try:
        with urllib.request.urlopen(req) as r:
            t = r.read(); return r.status, (json.loads(t) if t else None)
    except urllib.error.HTTPError as e:
        t = e.read(); return e.code, (json.loads(t) if t else None)

s, tok = call('POST', '/oauth/token', {'grant_type': 'password', 'client_id': 'administration', 'username': USER, 'password': PW, 'scopes': 'write'})
assert s == 200, s
T = tok['access_token']
def api(method, path, body=None):
    s, d = call(method, '/_action/ld-opus' + path, body, T)
    if s >= 300: print('FEHLER', method, path, s, json.dumps(d, ensure_ascii=False)[:600]); sys.exit(1)
    return d

def tr(de, en): return {'de-DE': de, 'en-GB': en}
def opt(key, de, en): return {'key': key, 'name': tr(de, en)}

SETTINGS = [
    dict(key='ink', name=tr('Tinte', 'Ink'), kind='select', options=[opt('solvent', 'Solvent', 'Solvent'), opt('uv', 'UV', 'UV')],
         help=tr('Tintenart der Druckmaschine. Beispiel: Mimaki A–C drucken Solvent, Mimaki D (UCJV300) druckt UV.', 'Ink type of the printer. Example: Mimaki A–C print solvent, Mimaki D (UCJV300) prints UV.')),
    dict(key='print_mode', name=tr('Druckmodus', 'Print mode'), kind='select', options=[
        opt('4c', '4C', '4C'), opt('4c_ws', '4C + Weiß', '4C + white'), opt('ws_4c', 'Weiß + 4C', 'White + 4C'),
        opt('ws_only', 'nur Weiß', 'White only'), opt('4c_varnish', '4C + Lack', '4C + varnish'), opt('varnish', 'nur Lack', 'Varnish only')],
         help=tr('Farbaufbau des Drucks. Beispiel: Weiß unterlegt auf transparenter Folie = Weiß + 4C, geht nur auf Mimaki D.', 'Colour build-up. Example: white underlay on clear film = white + 4C, only on Mimaki D.')),
    dict(key='layers', name=tr('Schichten', 'Layers'), kind='number', unit=None,
         help=tr('Anzahl Druckschichten übereinander. Beispiel: Mimaki D kann bis zu 5 Schichten (z. B. 4C, Weiß, 4C, Lack).', 'Number of printed layers. Example: Mimaki D prints up to 5 layers.')),
    dict(key='media_width_mm', name=tr('Materialbreite', 'Media width'), kind='number', unit='mm',
         help=tr('Breite der Rolle bzw. des Materials. Beispiel: Mimaki A–D bis 1.600 mm (Rand je Seite 10 mm, netto 1.580 mm), Mimaki CG bis 1.300 mm, Wild TA41 bis ca. 1.100 mm.', 'Width of the roll or media. Example: Mimaki A–D up to 1,600 mm, Mimaki CG up to 1,300 mm, Wild TA41 up to approx. 1,100 mm.')),
    dict(key='media_length_mm', name=tr('Materiallänge', 'Media length'), kind='number', unit='mm',
         help=tr('Länge des Bogens bzw. der Platte. Beispiel: Der Flachbettplotter Wild TA41 schafft nur ca. 1.100 × 1.100 mm.', 'Length of the sheet or board. Example: the Wild TA41 flatbed handles approx. 1,100 × 1,100 mm only.')),
    dict(key='print_speed_m2h', name=tr('Druckleistung', 'Print speed'), kind='number', unit='m²/h',
         help=tr('Ungefähre Leistung, Grundlage für die spätere Auslastung (Stufe 3). Beispiel: 4C ca. 2,5 m²/h, Weiß und Lack ca. 1,25 m²/h.', 'Approximate output, basis for load planning (stage 3). Example: 4C approx. 2.5 m²/h, white and varnish approx. 1.25 m²/h.')),
    dict(key='laminate', name=tr('Laminat', 'Laminate'), kind='select', options=[
        opt('3j-laminat-glanz', '3J Laminat glänzend', '3y laminate gloss'), opt('3j-laminat-matt', '3J Laminat matt', '3y laminate matt'),
        opt('3j-laminat-seidenmatt', '3J Laminat seidenmatt', '3y laminate satin'), opt('5-7j-laminat-matt-mit-uv-schutz', '5-7J Laminat matt mit UV-Schutz', '5-7y laminate matt UV'),
        opt('anti_graffiti', 'Anti-Graffiti-Laminat', 'Anti-graffiti laminate')],  # Runde 14 (opus-antigraffiti a), S6 ordnet den Mensura-Wert zu
         help=tr('Laminat laut Bestellung (Mensura-Option „laminat“). Beispiel: 3J Laminat matt. Weitere Werte ergänzt der Planer, sobald Mensura die doppelten Schlüssel bereinigt hat.', 'Laminate from the order (Mensura option “laminat”). Example: 3y laminate matt.')),
    dict(key='cut_type', name=tr('Schnittart', 'Cut type'), kind='select', options=[
        opt('kiss_cut', 'Anschnitt nach Kontur', 'Kiss cut along contour'), opt('through_cut_contour', 'Durchschnitt nach Kontur', 'Through cut along contour'),
        opt('through_cut', 'Durchschnitt auf Endformat', 'Through cut to final size')],
         help=tr('Wie geschnitten wird. Beispiel: Etiketten auf Bogen = Anschnitt nach Kontur (Plotter), danach Durchschnitt des Bogens (Wild).', 'How it is cut. Example: labels on sheets = kiss cut (plotter), then through cut of the sheet (Wild).')),
    dict(key='rip_preset', name=tr('RIP-Vorlage / Profil', 'RIP preset / profile'), kind='text',
         help=tr('Name der Vorlage im RIP. Beispiel: „Mimaki D – WS+4C – Folie transparent“.', 'Preset name in the RIP. Example: “Mimaki D – W+4C – clear film”.')),
    dict(key='rip_no_cm', name=tr('Ohne Colormanagement', 'No colour management'), kind='bool',
         help=tr('Druck ohne Farbmanagement. Beispiel: Kunde liefert fertig separierte Daten.', 'Print without colour management. Example: customer supplies separated data.')),
    dict(key='rip_pure_color', name=tr('Reine Farbe', 'Pure colour'), kind='bool',
         help=tr('Volltöne nicht aus Mischfarben aufbauen. Beispiel: 100 % Cyan bleibt reines Cyan.', 'Keep solid colours pure. Example: 100 % cyan stays pure cyan.')),
    dict(key='rip_customer_profile', name=tr('Kundenprofil', 'Customer profile'), kind='bool',
         help=tr('Mit dem ICC-Profil des Kunden drucken. Beispiel: Folgeauftrag mit Farbvorgabe.', 'Print with the customer’s ICC profile. Example: repeat order with colour target.')),
    dict(key='rip_tiling', name=tr('Teilung', 'Tiling'), kind='text',
         help=tr('Aufteilung in Bahnen. Beispiel: „2 Bahnen à 1.250 mm, 20 mm Überlappung“.', 'Split into panels. Example: “2 panels of 1,250 mm, 20 mm overlap”.')),
    dict(key='rip_scale', name=tr('Skalierung', 'Scaling'), kind='number', unit='%',
         help=tr('Skalierung der Druckdaten. Beispiel: Daten im Maßstab 1:10 → 1000 %.', 'Scaling of print data. Example: data at 1:10 → 1000 %.')),
    dict(key='rip_white', name=tr('Weiß', 'White'), kind='select', options=[
        opt('area', 'Fläche', 'Full area'), opt('file', 'aus Datei', 'From file'), opt('where_color', 'wo Farbe', 'Where colour'), opt('where_no_color', 'wo keine Farbe', 'Where no colour')],
         help=tr('Wie das Weiß erzeugt wird. Beispiel: Weiß nur unter farbigen Flächen = „wo Farbe“.', 'How white is generated. Example: white only under coloured areas = “where colour”.')),
    # 0.10 (N11): Material aus der Bestellung, gesetzt von der Regel „S17 Material übernehmen“; kein repeat
    dict(key='material', name=tr('Material', 'Material'), kind='text',
         help=tr('Material laut Bestellung, übernommen von der Regel „S17 Material übernehmen“ (RIP, Druck, Laminieren). Beispiel: „Orafol 3551 7J weiß glänzend“.', 'Material from the order, set by the rule “S17 Material übernehmen” (RIP, print, lamination). Example: “Orafol 3551 7y white gloss”.')),
]
# 0.9: bei Folgeaufträgen vom Vorauftrag übernehmen (alles, was die Farbe bestimmt)
REPEAT = {'print_mode', 'rip_preset', 'rip_customer_profile', 'rip_no_cm', 'rip_pure_color', 'rip_white', 'layers'}
PROCESSES = [  # (Name de, en, mode, Standard-Station shortName)
    ('RIP', 'RIP', 'required', 'RIP'), ('Druck', 'Print', 'required', 'MIM-A'), ('Laminieren', 'Lamination', 'rule', 'LAM'),
    ('Schneiden', 'Cutting', 'rule', 'SUMMA'), ('Entgittern', 'Weeding', 'rule', 'ENTG'),
    ('Übertragungspapier', 'Application tape', 'rule', 'UEBTR'), ('Sortieren/Bündeln', 'Sorting/bundling', 'rule', 'SORT'),
    ('Verpacken', 'Packing', 'required', 'PACK'), ('Versand', 'Shipping', 'required', 'VERS'),
]
def mark(k, l): return {'key': k, 'label': l}
CUT_ALL = ['kiss_cut', 'through_cut_contour', 'through_cut']
STATIONS = [  # name, short, process, color, capabilities, defaults, statusOnStart, statusOnFinish
    ('RIP', 'RIP', 'RIP', 'c1', {}, {}, mark('rip_started', 'In Vorbereitung (RIP)'), None),
    ('Mimaki A', 'MIM-A', 'Druck', 'c2', {'ink': {'values': ['solvent']}, 'print_mode': {'values': ['4c']}, 'media_width_mm': {'max': 1600}, 'layers': {'max': 1}}, {}, mark('print_started', 'Im Druck'), None),
    ('Mimaki B', 'MIM-B', 'Druck', 'c2', {'ink': {'values': ['solvent']}, 'print_mode': {'values': ['4c']}, 'media_width_mm': {'max': 1600}, 'layers': {'max': 1}}, {}, mark('print_started', 'Im Druck'), None),
    ('Mimaki C', 'MIM-C', 'Druck', 'c2', {'ink': {'values': ['solvent']}, 'print_mode': {'values': ['4c']}, 'media_width_mm': {'max': 1600}, 'layers': {'max': 1}}, {}, mark('print_started', 'Im Druck'), None),
    ('Mimaki D (UCJV300)', 'MIM-D', 'Druck', 'c2', {'ink': {'values': ['uv']}, 'print_mode': {'values': ['4c', '4c_ws', 'ws_4c', 'ws_only', '4c_varnish', 'varnish']}, 'media_width_mm': {'max': 1600}, 'layers': {'max': 5}}, {}, mark('print_started', 'Im Druck'), None),
    ('Laminieren', 'LAM', 'Laminieren', 'c3', {}, {}, mark('lamination_started', 'Wird laminiert'), None),
    ('Plot Summa T160', 'SUMMA', 'Schneiden', 'c3', {'cut_type': {'values': CUT_ALL}, 'media_width_mm': {'max': 1600}}, {}, mark('cutting_started', 'Wird geschnitten'), None),
    ('Plot Mimaki CG', 'CG', 'Schneiden', 'c3', {'cut_type': {'values': CUT_ALL}, 'media_width_mm': {'max': 1300}}, {}, mark('cutting_started', 'Wird geschnitten'), None),
    ('Plot Mimaki C (Backup)', 'C-PLOT', 'Schneiden', 'c3', {'cut_type': {'values': CUT_ALL}, 'media_width_mm': {'max': 1600}}, {}, mark('cutting_started', 'Wird geschnitten'), None),
    ('Plot Mimaki D (Backup)', 'D-PLOT', 'Schneiden', 'c3', {'cut_type': {'values': CUT_ALL}, 'media_width_mm': {'max': 1600}}, {}, mark('cutting_started', 'Wird geschnitten'), None),
    ('Wild TA41 (Flachbett)', 'WILD', 'Schneiden', 'c3', {'cut_type': {'values': ['through_cut_contour', 'through_cut']}, 'media_width_mm': {'max': 1100}, 'media_length_mm': {'max': 1100}}, {}, mark('cutting_started', 'Wird geschnitten'), None),
    ('Schneiden von Hand', 'HAND', 'Schneiden', 'c3', {'cut_type': {'values': ['through_cut']}}, {}, mark('cutting_started', 'Wird geschnitten'), None),
    ('Entgittern', 'ENTG', 'Entgittern', 'c3', {}, {}, mark('weeding_started', 'Wird entgittert'), None),
    ('Übertragungspapier', 'UEBTR', 'Übertragungspapier', 'c3', {}, {}, mark('application_tape_started', 'Übertragungspapier wird aufgebracht'), None),
    ('Sortieren/Bündeln', 'SORT', 'Sortieren/Bündeln', 'c3', {}, {}, mark('sorting_started', 'Wird sortiert'), None),
    ('Verpacken', 'PACK', 'Verpacken', 'c4', {}, {}, mark('packing_started', 'Wird verpackt'), mark('shipping_ready', 'Versandbereit')),
    ('Versand', 'VERS', 'Versand', 'c4', {}, {}, None, None),
]

st = {x['key']: x for x in api('GET', '/setting-types?inactive=1')['settingTypes']}
for i, sdef in enumerate(SETTINGS):
    if sdef['key'] in st:
        # 0.9: repeat nachziehen (nur wenn der Kern es schon kennt und es abweicht)
        if 'repeat' in st[sdef['key']] and st[sdef['key']]['repeat'] != (sdef['key'] in REPEAT):
            api('PATCH', '/setting-type/' + st[sdef['key']]['id'], {'repeat': sdef['key'] in REPEAT}); print('Einstellungsart', sdef['key'], 'repeat')
        # Auswahlwerte nachziehen: fehlende anhängen, vorhandene (auch vom Planer ergänzte) unverändert lassen
        have_opts = st[sdef['key']].get('options') or []
        missing = [o for o in sdef.get('options', []) if o['key'] not in {x['key'] for x in have_opts}]
        if missing:
            keep = [{'key': x['key'], 'name': {k: v for k, v in x['name'].items() if v}, 'active': x.get('active', True)} for x in have_opts]
            api('PATCH', '/setting-type/' + st[sdef['key']]['id'], {'options': keep + missing})
            print('Einstellungsart', sdef['key'], '+ Optionen', ', '.join(o['key'] for o in missing))
        continue
    body = dict(sdef, position=(i + 1) * 10, repeat=sdef['key'] in REPEAT)
    if 'unit' in body and body['unit'] is None: del body['unit']
    api('POST', '/setting-type', body); print('Einstellungsart', sdef['key'])

procs = {p['name']['de-DE']: p for p in api('GET', '/processes?inactive=1')['processes']}
for i, (de, en, mode, _) in enumerate(PROCESSES):
    if de in procs: continue
    r = api('POST', '/process', {'name': tr(de, en), 'mode': mode, 'position': (i + 1) * 10})
    print('Prozess', de)
procs = {p['name']['de-DE']: p for p in api('GET', '/processes?inactive=1')['processes']}

stations = {s['shortName']: s for s in api('GET', '/stations?inactive=1')['stations']}
for i, (name, short, proc, color, caps, defs, son, sof) in enumerate(STATIONS):
    if short in stations: continue
    body = {'name': name, 'shortName': short, 'position': (i + 1) * 10, 'color': color, 'processId': procs[proc]['id'],
            'inDefaultRoute': short in ('RIP', 'MIM-A', 'PACK', 'VERS'), 'capabilities': caps, 'defaults': defs, 'statusOnStart': son, 'statusOnFinish': sof}
    api('POST', '/station', body); print('Station', short)
stations = {s['shortName']: s for s in api('GET', '/stations?inactive=1')['stations']}

for de, en, mode, default in PROCESSES:
    p = procs[de]
    if p.get('defaultStationId') != stations[default]['id']:
        api('PATCH', '/process/' + p['id'], {'defaultStationId': stations[default]['id']})
        print('Standardstation', de, '→', default)
for p in api('GET', '/processes?inactive=1')['processes']:
    want = dict((d, m) for d, e, m, _ in PROCESSES)[p['name']['de-DE']]
    if p['mode'] != want: api('PATCH', '/process/' + p['id'], {'mode': want})
# 0.11 (N9): Prüfliste für Verpacken (Pflicht), nur wenn der Prozess noch keine hat
procs = {p['name']['de-DE']: p for p in api('GET', '/processes?inactive=1')['processes']}
pack = procs['Verpacken']
if not pack.get('checklist'):
    druck = procs['Druck']['id']
    api('PATCH', '/process/' + pack['id'], {'checklistRequired': True, 'checklist': [
        {'key': 'quantity', 'type': 'quantity', 'rerouteProcessId': druck},
        {'key': 'material', 'type': 'setting', 'settingKey': 'material', 'rerouteProcessId': druck},
        {'key': 'laminate', 'type': 'setting', 'settingKey': 'laminate', 'emptyLabel': tr('kein Laminat', 'no laminate')},
        {'key': 'cut_type', 'type': 'setting', 'settingKey': 'cut_type', 'emptyLabel': tr('kein Schnitt (auf Rolle)', 'no cut (on roll)')},
    ]})
    print('Prüfliste Verpacken')
# G-8 (Gesamttest 21.12.): „entgittert“ aus der Bestellung (Optionsgruppe entgittern) in der Prüfliste, nur wenn gewählt
for p in api('GET', '/processes?inactive=1')['processes']:
    items = p.get('checklist') or []
    if p['name']['de-DE'] in ('Verpacken', 'Verpackung') and items and not any(i.get('key') == 'entgittern' for i in items):
        api('PATCH', '/process/' + p['id'], {'checklist': items + [
            {'key': 'entgittern', 'type': 'option', 'group': 'entgittern', 'hideIfEmpty': True},
        ]})
        print('Prüfliste', p['name']['de-DE'], '+ Entgittern')
# 0.12 (N6a): „Versand“ ist die Versand-Station (Sammelversand), nur wenn noch keine gesetzt ist
stations = {s['shortName']: s for s in api('GET', '/stations?inactive=1')['stations']}
if 'VERS' in stations and not any(s.get('shipping') for s in stations.values()):
    api('PATCH', '/station/' + stations['VERS']['id'], {'shipping': True})
    print('Versand-Station VERS')
# 0.13 (N6c): Verpackung und Versand an einer Station – PACK wird Sammelstation „Verpackung“, wartende VERS-Schritte
# offener Jobs werden übersprungen (Automatik, mit Grund), Abbruch mit Liste, solange an VERS Ware in offenen Sendungen liegt.
# Im Kern als Befehl, damit es als „Automatik“ protokolliert wird; idempotent.
import subprocess
SW = '/home/claude_ai/projekte/sw6-entwicklung-lohndruckerei/docker/sw'
r = subprocess.run([SW, 'bin/console ld-opus:packing-station'], capture_output=True, text=True)
print(r.stdout.strip())
if r.returncode != 0:
    print('FEHLER Umstellung Verpackung (N6c):', r.stderr.strip()[-600:]); sys.exit(1)
stations = {s['shortName']: s for s in api('GET', '/stations?inactive=1')['stations']}
print('fertig:', len(SETTINGS), 'Einstellungsarten,', len(PROCESSES), 'Prozesse,', len(stations), 'Stationen')
