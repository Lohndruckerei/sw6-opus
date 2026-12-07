exec(open(__import__('os').path.join(__import__('os').path.dirname(__file__), 'startstationen.py')).read().split("SETTINGS = [")[0])
def cfg(w, h, calc='folie', mat=('x', 'x'), print_=None, **o):
    c = {'calculation': {'key': calc, 'label': calc}, 'material': {'key': mat[0], 'label': mat[1]}, 'format': {'widthMm': w, 'heightMm': h}, 'motifs': 1, 'options': [{'group': g, 'value': v} for g, v in o.items()]}
    if print_ is not None:  # 0.15: Druckangaben {sides, white, whiteOrder}
        c['print'] = dict(zip(('sides', 'white', 'whiteOrder'), print_))
    return c
ORAFOL = ('folie-7j-orafol-3551', 'Orafol 3551 7J weiß glänzend')
FAELLE = [
 ('Folie 500×300, matt laminiert, Kontur', cfg(500, 300, laminat='3j-laminat-matt', schnitt='kontur', weissdruck='kein-weissdruck')),
 ('Transparent Weiß unterlegt, kein Laminat, auf Rolle', cfg(800, 600, laminat='kein-laminat', schnitt='auf-rolle', weissdruck='weissdruck-flaechig-4c')),
 ('Folie 1400×2000, durchschneiden', cfg(1400, 2000, laminat='kein-laminat', schnitt='durchschneiden', weissdruck='kein-weissdruck')),
 ('Folie 1700×3000, recht (Überbreite)', cfg(1700, 3000, laminat='kein-laminat', schnitt='recht', weissdruck='kein-weissdruck')),
 ('Plottfolie Kontur mit Entgittern', cfg(600, 400, calc='folie-plott', schnitt='kontur', entgittern='ja', laminat='kein-laminat')),
 ('Platte 1000×700 Konturschnitt, UV-Lack', cfg(1000, 700, veredelung='uv-1', zuschnitt='konturschnitt', farbigkeit='4-0')),
 # 0.10 (N11): Laminat und Material aus der Bestellung
 ('N11 Orafol 7J, Laminat seidenmatt, Kontur', cfg(500, 300, mat=ORAFOL, laminat='3j-laminat-seidenmatt', schnitt='kontur', weissdruck='kein-weissdruck')),
 ('N11 Platte mit Veredelung lam-3j-glanz', cfg(1000, 700, calc='alu', mat=('alu-3mm', 'Aluverbundplatte 3 mm'), veredelung='lam-3j-glanz', zuschnitt='rechteckig-abgerundet', farbigkeit='4-0')),
 ('N11 Platte mit Veredelung lam-antigraffiti', cfg(1000, 700, calc='alu', mat=('alu-3mm', 'Aluverbundplatte 3 mm'), veredelung='lam-antigraffiti', zuschnitt='rechteckig-abgerundet', farbigkeit='4-0')),
 ('N11 Anti-Graffiti (Runde 14: laminate=anti_graffiti)', cfg(500, 300, mat=ORAFOL, laminat='5j-anti-grafiti-laminat-hochglanz-mit-uv', schnitt='kontur', weissdruck='kein-weissdruck')),
    # o27-1 c: Weiß-Regeln über Option ODER Druckangabe (Übergangszeit)
 ('W1 nur Druckangabe: Weiß partiell unter den Farben', cfg(800, 600, print_=(1, 'partial', 'under'), laminat='kein-laminat', schnitt='auf-rolle')),
 ('W2 nur Druckangabe: Weiß vollflächig über den Farben', cfg(800, 600, print_=(1, 'full', 'over'), laminat='kein-laminat', schnitt='auf-rolle')),
 ('W3 nur Druckangabe: nur Weiß', cfg(800, 600, print_=(1, 'full', 'only'), laminat='kein-laminat', schnitt='auf-rolle')),
 ('W4 nur Option: Weiß flächig + 4C (alte Bestellung)', cfg(800, 600, laminat='kein-laminat', schnitt='auf-rolle', weissdruck='weissdruck-flaechig-4c')),
 ('W5 Option und Druckangabe passen zusammen', cfg(800, 600, print_=(1, 'partial', 'under'), laminat='kein-laminat', schnitt='auf-rolle', weissdruck='weissdruck-partiell-4c')),
 ('W6 Druckangabe kein Weiß, ohne Option', cfg(800, 600, print_=(2, 'none', None), laminat='kein-laminat', schnitt='auf-rolle', weissdruck='kein-weissdruck')),
 ('W7 Druckangabe kein Weiß, Option Weiß (Übergang: Option greift)', cfg(800, 600, print_=(1, 'none', None), laminat='kein-laminat', schnitt='auf-rolle', weissdruck='weissdruck-flaechig-4c')),
 ('W8 Druckangabe Weiß ohne Lage', cfg(800, 600, print_=(1, 'partial', None), laminat='kein-laminat', schnitt='auf-rolle')),
]
EXPECT = {
          # o27-1 c (None = kein Druckmodus gesetzt)
          'W1 nur Druckangabe: Weiß partiell unter den Farben': [('Druck', 'print_mode', 'ws_4c')],
          'W2 nur Druckangabe: Weiß vollflächig über den Farben': [('Druck', 'print_mode', '4c_ws')],
          'W3 nur Druckangabe: nur Weiß': [('Druck', 'print_mode', 'ws_only')],
          'W4 nur Option: Weiß flächig + 4C (alte Bestellung)': [('Druck', 'print_mode', 'ws_4c')],
          'W5 Option und Druckangabe passen zusammen': [('Druck', 'print_mode', 'ws_4c')],
          'W6 Druckangabe kein Weiß, ohne Option': [('Druck', 'print_mode', None)],
          'W7 Druckangabe kein Weiß, Option Weiß (Übergang: Option greift)': [('Druck', 'print_mode', 'ws_4c')],
          'W8 Druckangabe Weiß ohne Lage': [('Druck', 'print_mode', None)],
          'N11 Anti-Graffiti (Runde 14: laminate=anti_graffiti)': [('Laminieren', 'laminate', 'anti_graffiti')],
          'N11 Platte mit Veredelung lam-antigraffiti': [('Laminieren', 'laminate', 'anti_graffiti')]}
for name, c in FAELLE:
    r = api('POST', '/routing/simulate', {'configuration': c, 'quantity': 10})
    out = []
    for s in r['steps']:
        st = (s.get('station') or {}).get('name') or '— ohne Maschine'
        sets = ','.join(f"{x['key']}={x.get('value')}" for x in s.get('settings', []))
        out.append(f"{(s.get('process') or {}).get('label','?')}:{st}" + (f"[{sets}]" if sets else ''))
    print(name, '\n   ', ' → '.join(out))
    # 0.10: nicht übernommene Bestellwerte (unmapped) sichtbar machen
    miss = [a['info'] for t in r['trace'] for a in t['actions'] if a['type'] == 'setSettingFromOrder' and a['reason'] == 'unmapped']
    if miss: print('    !', ' | '.join(miss))
    # Erwartung je Fall (Prozess, Schlüssel, Wert)
    for proc, key, val in EXPECT.get(name, []):
        got = [x.get('value') for s in r['steps'] if (s.get('process') or {}).get('label') == proc for x in s.get('settings', []) if x['key'] == key]
        want = [] if val is None else [val]
        print('    ' + ('ok ' if got == want else 'FEHLER ') + f'{proc}: {key}={val}' + ('' if got == want else f' (ist {got})'))
