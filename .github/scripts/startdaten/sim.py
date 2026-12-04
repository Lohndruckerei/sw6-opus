exec(open(__import__('os').path.join(__import__('os').path.dirname(__file__), 'startstationen.py')).read().split("SETTINGS = [")[0])
def cfg(w, h, calc='folie', **o): return {'calculation': {'key': calc, 'label': calc}, 'material': {'key': 'x', 'label': 'x'}, 'format': {'widthMm': w, 'heightMm': h}, 'motifs': 1, 'options': [{'group': g, 'value': v} for g, v in o.items()]}
FAELLE = [
 ('Folie 500×300, matt laminiert, Kontur', cfg(500, 300, laminat='3j-laminat-matt', schnitt='kontur', weissdruck='kein-weissdruck')),
 ('Transparent Weiß unterlegt, kein Laminat, auf Rolle', cfg(800, 600, laminat='kein-laminat', schnitt='auf-rolle', weissdruck='weissdruck-flaechig-4c')),
 ('Folie 1400×2000, durchschneiden', cfg(1400, 2000, laminat='kein-laminat', schnitt='durchschneiden', weissdruck='kein-weissdruck')),
 ('Folie 1700×3000, recht (Überbreite)', cfg(1700, 3000, laminat='kein-laminat', schnitt='recht', weissdruck='kein-weissdruck')),
 ('Plottfolie Kontur mit Entgittern', cfg(600, 400, calc='folie-plott', schnitt='kontur', entgittern='ja', laminat='kein-laminat')),
 ('Platte 1000×700 Konturschnitt, UV-Lack', cfg(1000, 700, veredelung='uv-1', zuschnitt='konturschnitt', farbigkeit='4-0')),
]
for name, c in FAELLE:
    r = api('POST', '/routing/simulate', {'configuration': c, 'quantity': 10})
    out = []
    for s in r['steps']:
        st = (s.get('station') or {}).get('name') or '— ohne Maschine'
        sets = ','.join(f"{x['key']}={x.get('value')}" for x in s.get('settings', []))
        out.append(f"{(s.get('process') or {}).get('label','?')}:{st}" + (f"[{sets}]" if sets else ''))
    print(name, '\n   ', ' → '.join(out))
