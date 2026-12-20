exec(open(__import__('os').path.join(__import__('os').path.dirname(__file__), 'startstationen.py')).read().split("SETTINGS = [")[0])
P = {p['name']['de-DE']: p['id'] for p in api('GET', '/processes?inactive=1')['processes']}
S = {s['shortName']: s['id'] for s in api('GET', '/stations?inactive=1')['stations']}
have = {r['name'] for r in api('GET', '/routing-rules').get('rules', [])}
def opt(g, *v, op='in'): return {'type': 'option', 'group': g, 'operator': op, 'values': list(v)}
def fmt(d, op, v): return {'type': 'format', 'dimension': d, 'operator': op, 'value': v}
def all_(*c): return {'type': 'all', 'conditions': list(c)}
def any_(*c): return {'type': 'any', 'conditions': list(c)}
def pr(field, *v, op='in'): return {'type': 'print', 'field': field, 'operator': op, 'values': list(v)}  # 0.15 Druckangaben
# o27-1 c: Weiß-Regeln greifen über die Druckangabe (Mensura ldMensura.print). Die Übergangszeit mit Option ODER
# Druckangabe ist seit o29-1 b (07.12.2026) beendet: neue Anlagen nur noch mit der Druckangabe, S1d fällt weg (o28-1 a).
# Leere Druckangabe (null) heißt „nicht angegeben“ und lässt jede print-Bedingung scheitern (PrintCondition), nie „kein Weiß“.
def white(order): return all_(pr('white', 'partial', 'full'), pr('whiteOrder', order))
WHITE = {'S1a ': white('under'), 'S1b ': white('over'), 'S1c ': white('only')}
ONLY_PRINT = __import__('sys').argv[1:] == ['--nur-druckangabe']
def setp(proc, k, v): return {'type': 'setSetting', 'processId': P[proc], 'settingKey': k, 'value': v}
def from_order(proc, k, source, m=None):  # 0.10 (N11): Einstellung aus der Bestellung
    a = {'type': 'setSettingFromOrder', 'processId': P[proc], 'settingKey': k, 'source': source}
    if m: a['map'] = m
    return a
# Laminat: Mensura-Schlüssel = Optionen von laminate; nicht abgebildete Werte zeigt der Ablauf als „unmapped“ (Planer ergänzt Optionen)
LAM_MAP = {'5j-anti-grafiti-laminat-hochglanz-mit-uv': 'anti_graffiti', 'kein-laminat': None, 'uv-lack-1-seitig-glanz': None, 'uv-lack-1-seitig-matt': None, 'uv-lack-2-seitig-glanz': None, 'uv-lack-2-seitig-matt': None}
# Mensura 20.12.: Aluverbund mit den Veredelungen des Altshops (uv-1-glanz … lam-2-matt); uv-1/uv-2 bleiben an anderen Platten
UV_VER = ['uv-1', 'uv-2', 'uv-1-glanz', 'uv-1-matt', 'uv-2-glanz', 'uv-2-matt']
VER_MAP = {'keine': None, **{k: None for k in UV_VER}, 'lam-3j-matt': '3j-laminat-matt', 'lam-3j-seidenmatt': '3j-laminat-seidenmatt',
           'lam-3j-glanz': '3j-laminat-glanz', 'lam-uv-matt': '5-7j-laminat-matt-mit-uv-schutz', 'lam-antigraffiti': 'anti_graffiti',
           'lam-1-glanz': '3j-laminat-glanz', 'lam-2-glanz': '3j-laminat-glanz', 'lam-1-matt': '3j-laminat-matt', 'lam-2-matt': '3j-laminat-matt'}
S6_ACTIONS = [{'type': 'addProcess', 'processId': P['Laminieren']},
              from_order('Laminieren', 'laminate', {'type': 'option', 'group': 'laminat'}, LAM_MAP),
              from_order('Laminieren', 'laminate', {'type': 'option', 'group': 'veredelung'}, VER_MAP)]
LAM_FOLIE = ['kein-laminat', 'uv-lack-1-seitig-glanz', 'uv-lack-1-seitig-matt', 'uv-lack-2-seitig-glanz', 'uv-lack-2-seitig-matt']
R = [
 ('S1a Weiß unter 4C (Weiß + 4C)', 'Weißdruck zuerst, dann 4C (Druckangabe Weiß unter den Farben, auch Platten 4-0w und 5-5). Geht nur auf Mimaki D (Fähigkeit Druckmodus).', 50,
  any_(WHITE['S1a ']), [setp('Druck', 'print_mode', 'ws_4c')]),
 ('S1b 4C unter Weiß (4C + Weiß)', '4C zuerst, dann Weiß, z. B. Hinterglasdruck, Day & Night (5-0-dn). Nur Mimaki D.', 50,
  any_(WHITE['S1b ']), [setp('Druck', 'print_mode', '4c_ws')]),
 ('S1c Nur Weiß', 'Weiß ohne 4C. Nur Mimaki D.', 50,
  any_(WHITE['S1c ']), [setp('Druck', 'print_mode', 'ws_only')]),
 ('S2 Lack (UV-Lack)', 'UV-Lack geht nur auf Mimaki D, auf jedem Medium.', 30,
  any_(opt('veredelung', *UV_VER), opt('laminat', 'uv-lack-1-seitig-glanz', 'uv-lack-1-seitig-matt', 'uv-lack-2-seitig-glanz', 'uv-lack-2-seitig-matt')),
  [setp('Druck', 'print_mode', '4c_varnish')]),
 ('S6 Laminieren bei Laminat', 'Laminat gewählt (nicht „kein Laminat“, kein UV-Lack) → Prozess Laminieren, Laminat = gewählter Wert der Option laminat bzw. veredelung (Platten).', 20,
  any_(opt('laminat', *LAM_FOLIE, op='notIn'), opt('veredelung', 'keine', *UV_VER, op='notIn')), S6_ACTIONS),
 ('S7 Anschnitt nach Kontur', 'Option Schnitt = Kontur → Schneiden, Anschnitt nach Kontur. Standard Summa T160; Mimaki CG, C und D können es auch.', 20,
  any_(opt('schnitt', 'kontur')), [{'type': 'addProcess', 'processId': P['Schneiden']}, setp('Schneiden', 'cut_type', 'kiss_cut')]),
 ('S8 Durchschnitt nach Kontur', 'Schnitt = durchschneiden bzw. Platte mit Konturschnitt → Durchschnitt nach Kontur; RIP entscheidet zwischen Plotter und Wild.', 20,
  any_(opt('schnitt', 'durchschneiden'), opt('zuschnitt', 'konturschnitt')), [{'type': 'addProcess', 'processId': P['Schneiden']}, setp('Schneiden', 'cut_type', 'through_cut_contour')]),
 ('S8b Platten-Zuschnitt auf Wild', 'Platten (Zuschnitt) bevorzugt auf dem Flachbettplotter Wild TA41, solange das Format passt.', 10,
  any_(opt('zuschnitt', 'konturschnitt', 'rechteckig-abgerundet')), [{'type': 'preferStation', 'stationId': S['WILD']}]),
 ('S9 Gerade auf Endformat', 'Schnitt = recht bzw. rechteckig → Durchschnitt auf Endformat.', 20,
  any_(opt('schnitt', 'recht'), opt('zuschnitt', 'rechteckig-abgerundet')), [{'type': 'addProcess', 'processId': P['Schneiden']}, setp('Schneiden', 'cut_type', 'through_cut')]),
 ('S12a Zu breit für Mimaki CG', 'Kurze Seite über 1.300 mm → Mimaki CG ausschließen.', 5,
  all_(fmt('shortSide', 'gt', 1300)), [{'type': 'excludeStation', 'stationId': S['CG']}]),
 ('S12b Zu groß für Wild TA41', 'Lange Seite über 1.100 mm → Wild TA41 ausschließen.', 5,
  all_(fmt('longSide', 'gt', 1100)), [{'type': 'excludeStation', 'stationId': S['WILD']}]),
 ('S13 Überbreite: nur Handschnitt', 'Kurze Seite über 1.600 mm → kein Plotter möglich, nur Schneiden von Hand (Durchschnitt auf Endformat).', 5,
  all_(fmt('shortSide', 'gt', 1600)), [{'type': 'excludeStation', 'stationId': S[x]} for x in ('SUMMA', 'CG', 'C-PLOT', 'D-PLOT', 'WILD')]),
 ('S14 Entgittern', 'Option Entgittern = ja (Folien mit Konturschnitt, Mensura seit 04.12.) → Prozess Entgittern nach dem Schneiden.', 15,
  any_(opt('entgittern', 'ja')), [{'type': 'addProcess', 'processId': P['Entgittern']}]),
 ('S15 Plottfolie ohne Druck', 'Kalkulation Plottfolie (Farbfolie, nur geplottet) → kein Druckschritt; RIP bereitet die Plotdaten vor.', 15,
  {'type': 'all', 'conditions': [{'type': 'calculation', 'operator': 'in', 'values': ['folie-plott']}]}, [{'type': 'removeProcess', 'processId': P['Druck']}]),
 ('S16 Übertragungspapier bei Plottfolie mit Entgittern', 'Plottfolie mit Entgittern = ja → immer Übertragungspapier (Entscheidung 10. Runde).', 15,
  all_({'type': 'calculation', 'operator': 'in', 'values': ['folie-plott']}, opt('entgittern', 'ja')), [{'type': 'addProcess', 'processId': P['Übertragungspapier']}]),
 ('S17 Material übernehmen', 'Material der Bestellung an RIP, Druck und Laminieren sichtbar machen (N11). Gilt immer; ohne Material bleibt die Einstellung leer.', 5,
  None, [from_order(p, 'material', {'type': 'material'}) for p in ('RIP', 'Druck', 'Laminieren')]),
]
# Mensura 20.12.: bestehende S2/S6 um die neuen Veredelungs-Schlüssel ergänzen (nur wenn uv-1-glanz noch fehlt)
for r in api('GET', '/routing-rules').get('rules', []):
    if (r['name'].startswith('S2 ') or r['name'].startswith('S6 ')) and 'uv-1-glanz' not in json.dumps(r['conditions']):
        new = next(x for x in R if x[0][:3] == r['name'][:3])
        body = {'conditions': new[3], 'expectedUpdatedAt': r['updatedAt']}
        if r['name'].startswith('S6 '):
            body['actions'] = new[4]
        api('PATCH', '/routing-rule/' + r['id'], body)
        print('Regel', r['name'], '+ Veredelungen Aluverbund (Mensura 20.12.)')
# 0.10: bestehende S6 um die Übernahme des Laminats ergänzen (nur wenn noch nicht vorhanden)
for r in api('GET', '/routing-rules').get('rules', []):
    if r['name'].startswith('S6 ') and not any(a.get('type') == 'setSettingFromOrder' for a in r['actions']):
        s6 = next(x for x in R if x[0].startswith('S6 '))
        api('PATCH', '/routing-rule/' + r['id'], {'description': s6[1], 'actions': s6[4], 'expectedUpdatedAt': r['updatedAt']})
        print('Regel', r['name'], '+ Laminat aus der Bestellung')
    elif r['name'].startswith('S6 '):
        # Runde 14: fehlende Zuordnungen von LAM_MAP bzw. VER_MAP in die Aktion der Gruppe laminat bzw. veredelung
        # ergänzen (vorhandene bleiben unverändert)
        actions, added = [], []
        for a in r['actions']:
            group = (a.get('source') or {}).get('group')
            want = {'laminat': LAM_MAP, 'veredelung': VER_MAP}.get(group)
            if a.get('type') == 'setSettingFromOrder' and a.get('settingKey') == 'laminate' and want is not None:
                m = dict(a.get('map') or {})
                new = [k for k in want if k not in m]
                m.update({k: want[k] for k in new})
                added += [f'{group}:{k}' for k in new]
                a = dict(a, map=m)
            actions.append(a)
        if added:
            api('PATCH', '/routing-rule/' + r['id'], {'actions': actions, 'expectedUpdatedAt': r['updatedAt']})
            print('Regel', r['name'], '+ Zuordnung', ', '.join(added))
# o27-1 c: vorhandene S1a–S1c um den Zweig „Druckangabe“ ergänzen (nur wenn noch keine print-Bedingung darin ist).
# Mit --nur-druckangabe (Ende der Übergangszeit, o29-1 b) die Options-Zweige entfernen und S1d löschen (o28-1 a).
def has_print(c): return c.get('type') == 'print' or any(has_print(x) for x in c.get('conditions', []))
for r in api('GET', '/routing-rules').get('rules', []):
    key = next((k for k in WHITE if r['name'].startswith(k)), None)
    cond = r.get('conditions') or {}
    if key is None or cond.get('type') != 'any':
        continue
    if ONLY_PRINT:
        rest = [x for x in cond['conditions'] if x.get('type') != 'option']
        if rest != cond['conditions'] and rest:
            api('PATCH', '/routing-rule/' + r['id'], {'conditions': any_(*rest), 'expectedUpdatedAt': r['updatedAt']})
            print('Regel', r['name'], '– Option entfernt, nur noch Druckangabe')
    elif not has_print(cond):
        api('PATCH', '/routing-rule/' + r['id'], {'conditions': any_(*cond['conditions'], WHITE[key]), 'expectedUpdatedAt': r['updatedAt']})
        print('Regel', r['name'], '+ Druckangabe (Weiß', WHITE[key]['conditions'][1]['values'][0] + ')')
if ONLY_PRINT:
    for r in api('GET', '/routing-rules').get('rules', []):
        if r['name'].startswith('S1d '):
            api('DELETE', '/routing-rule/' + r['id'])
            print('Regel', r['name'], 'gelöscht (o28-1 a: S1a/S1b greifen über die Druckangabe)')
for name, desc, prio, cond, actions in R:
    if name in have or ONLY_PRINT: continue
    api('POST', '/routing-rule', {'name': name, 'description': desc, 'priority': prio, 'active': True, 'conditions': cond, 'actions': actions})
    print('Regel', name)
