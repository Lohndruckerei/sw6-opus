#!/usr/bin/env python3
"""Shop-Test Vertrag 0.17 mit echter Bestellung (R-OD-1 a): Druckposition (Mensura ALU, Daten über Proba) plus
Zubehör SW10501, Vorkasse.

Ablauf: Gastbestellung → Zahlung „bezahlt“ (Ordo gibt das Zubehör frei, Opus legt dessen Job an) → Sendung muss
`collecting` sein und auf die Druckposition ohne Job warten → Proba gibt die Daten frei und übergibt an Opus (Druckjob)
→ Durchlauf (Schritte vor der Verpackung überspringen) → Sendung `ready`.

Läuft auf LD-DEV gegen http://localhost, nur im Testfenster der Hauptsitzung (Hauptordner auf dem Test-Stand, Dump
vorher). Nutzt Probas Test-Bibliothek nur lesend (Gast, Mensura-Position, Upload, Proba-Dienste über kernel.php).
Die Bestellung bleibt als Beleg im Testsystem (Kunde „Proba Shoptest“, @example.com).

    python3 -B tests/Backend/Produktion/pending_print_order.py
"""
import json, os, sys, time

ROOT = os.path.expanduser('~/projekte/sw6-entwicklung-lohndruckerei')
sys.path.insert(0, os.path.join(ROOT, 'sw6-proba/tests/Backend/Pruefung/Shop'))
from lib import ALU, Admin, Report, Store, access_key, kernel, pdf, sh  # noqa: E402

R = Report()


def sql(query):
    r = sh('mysql', '-uroot', '-proot', 'shopware', '-N', '-e', query)
    return [line.split('\t') for line in r.stdout.strip().splitlines() if line]


def group_of(order_id):
    rows = sql(f"SELECT LOWER(HEX(g.id)), g.status, g.origin, IFNULL(g.pending_line_items, '[]') FROM ld_opus_shipment_group g "
               f"WHERE g.order_id = UNHEX('{order_id}') AND g.status <> 'done' ORDER BY g.created_at")
    return [{'id': r[0], 'status': r[1], 'origin': r[2], 'pending': json.loads(r[3])} for r in rows]


def jobs_of(order_id):
    rows = sql(f"SELECT LOWER(HEX(id)), LOWER(HEX(order_line_item_id)), job_number, status, LOWER(HEX(shipment_group_id)) FROM ld_opus_job "
               f"WHERE order_id = UNHEX('{order_id}') AND kind IS NULL ORDER BY job_number")
    return [{'id': r[0], 'lineItemId': r[1], 'jobNumber': r[2], 'status': r[3], 'groupId': r[4]} for r in rows]


def main():
    admin = Admin()
    s = Store(access_key())
    s.guest(admin)
    st, pm = admin('POST', '/search/payment-method', {'limit': 1, 'filter': [{'type': 'contains', 'field': 'handlerIdentifier', 'value': 'PrePayment'}]})
    R.check('Zahlart Vorkasse vorhanden', st == 200 and pm['data'], pm)
    st, _ = s('PATCH', '/context', {'paymentMethodId': pm['data'][0]['id']})
    li = s.mensura(ALU, 1000, 700, per=5)
    st, up = s.upload('opus-017.pdf', pdf(bleed=5), {'lineItemId': li})
    acks = [{'uploadId': up['id'], 'key': x['key']} for x in up.get('quickCheck', {}).get('results', []) if x.get('customerApproval')]
    st, _ = s('PATCH', f'/ld-proba/cart/line-item/{li}/artwork', {'uploadIds': [up['id']], 'acknowledgements': acks})
    st, prod = admin('POST', '/search/product', {'limit': 1, 'filter': [{'type': 'equals', 'field': 'productNumber', 'value': 'SW10501'}]})
    R.check('Artikel SW10501 vorhanden', st == 200 and prod['data'], prod)
    st, cart = s('POST', '/checkout/cart/line-item', {'items': [{'type': 'product', 'referencedId': prod['data'][0]['id'], 'quantity': 2}]})
    st, o = s('POST', '/checkout/order', {})
    R.check('Bestellung angelegt', st == 200, o)
    if st != 200:
        return
    order_id, number = o['id'], o['orderNumber']
    print(f'Bestellung {number} ({order_id})')
    items = {r[0]: r[1] for r in sql(f"SELECT LOWER(HEX(id)), IF(JSON_EXTRACT(payload, '$.ldMensura.configuration') IS NOT NULL, 'print', 'plain') "
                                     f"FROM order_line_item WHERE order_id = UNHEX('{order_id}') AND parent_id IS NULL AND type = 'product'")}
    print_li = next(k for k, v in items.items() if v == 'print')
    plain_li = next(k for k, v in items.items() if v == 'plain')
    R.check('vor der Zahlung: kein Opus-Job', jobs_of(order_id) == [], jobs_of(order_id))

    # Zahlung: Vorkasse → bezahlt (Ordo gibt das Zubehör frei)
    st, tr = admin('POST', '/search/order-transaction', {'filter': [{'type': 'equals', 'field': 'orderId', 'value': order_id}]})
    st, res = admin('POST', f"/_action/order_transaction/{tr['data'][0]['id']}/state/paid", {})
    R.check('Zahlung auf bezahlt', st == 200, res)
    time.sleep(1)
    jobs = jobs_of(order_id)
    plain_job = next((j for j in jobs if j['lineItemId'] == plain_li), None)
    R.check('nach der Zahlung: Job nur fürs Zubehör', plain_job is not None and all(j['lineItemId'] != print_li for j in jobs), jobs)
    groups = group_of(order_id)
    g = next((x for x in groups if plain_job and x['id'] == plain_job['groupId']), None)
    R.check('Sendung collecting, wartet auf die Druckposition ohne Job',
            g is not None and g['status'] == 'collecting' and [p['lineItemId'] for p in g['pending']] == [print_li], groups)
    st, view = admin('GET', f'/_action/ld-opus/shipping/order/{order_id}')
    vg = next((x for x in (view or {}).get('groups', []) if g and x['id'] == g['id']), {})
    R.check('Versand-Ansicht: pendingPositions, kein „Versand fertig“', vg.get('pendingPositions') and 'finish' not in vg.get('allowedActions', []),
            {k: vg.get(k) for k in ('status', 'arrived', 'total', 'pendingPositions', 'allowedActions')})
    print('Sendung nach Zahlung:', json.dumps({k: vg.get(k) for k in ('label', 'status', 'arrived', 'total', 'pendingPositions')}, ensure_ascii=False))

    # Proba: Daten freigeben und an Opus übergeben
    arts = kernel({'action': 'artworks', 'orderId': order_id})['result']
    art = next((a for a in arts if a['lineItemId'] == print_li), None)
    R.check('Proba-Akte der Druckposition', art is not None, arts)
    if art['status'] != 'approved':
        r = kernel({'action': 'approve', 'artworkId': art['id'], 'versionId': art['versionId'], 'note': 'Opus 0.17 Test'})
        R.check('Proba: freigegeben', r.get('ok'), r.get('message') or r.get('error'))
    r = kernel({'action': 'release', 'artworkId': art['id'], 'versionId': art['versionId'], 'note': 'Opus 0.17 Test'})
    R.check('Proba: an Opus übergeben', r.get('ok'), r.get('message') or r.get('error'))
    time.sleep(1)
    jobs = jobs_of(order_id)
    print_job = next((j for j in jobs if j['lineItemId'] == print_li), None)
    R.check('Druckjob angelegt, in derselben Sendung', print_job is not None and plain_job and print_job['groupId'] == plain_job['groupId'], jobs)
    g = next((x for x in group_of(order_id) if x['id'] == plain_job['groupId']), None)
    R.check('Sendung weiter collecting (Druck läuft), pending leer', g and g['status'] == 'collecting' and g['pending'] == [], g)

    # Durchlauf: Schritte vor der Verpackung überspringen
    shipping = sql("SELECT LOWER(HEX(id)) FROM ld_opus_station WHERE code = 'shipping'")[0][0]
    st, job = admin('GET', f"/_action/ld-opus/job/{print_job['id']}")
    for step in job.get('steps', []):
        if step['status'] == 'waiting' and (step.get('station') or {}).get('id') != shipping:
            st, res = admin('POST', f"/_action/ld-opus/step/{step['id']}/skip", {'expectedStatus': 'waiting', 'reason': 'Opus 0.17 Test: Durchlauf'})
            if st != 200:
                R.check(f"Schritt {(step.get('station') or {}).get('name')} übersprungen", False, res)
    g = next((x for x in group_of(order_id) if x['id'] == plain_job['groupId']), None)
    R.check('nach Durchlauf: Sendung ready', g and g['status'] == 'ready', g)
    st, view = admin('GET', f'/_action/ld-opus/shipping/order/{order_id}')
    vg = next((x for x in view.get('groups', []) if x['id'] == plain_job['groupId']), {})
    R.check('Versand-Ansicht: 2 von 2, „Versand fertig“ möglich', vg.get('arrived') == 2 and vg.get('total') == 2 and 'finish' in vg.get('allowedActions', []),
            {k: vg.get(k) for k in ('status', 'arrived', 'total', 'allowedActions')})
    logs = sql(f"SELECT action, IFNULL(reason, '') FROM ld_opus_log WHERE job_id = UNHEX('{plain_job['id']}') AND action LIKE 'shipment.%' ORDER BY created_at")
    print('Protokoll Zubehör-Job:', logs)
    R.check('Protokoll: shipment.pending_changed', any(a == 'shipment.pending_changed' for a, _ in logs), logs)
    print(f'Bestellung {number} bleibt als Beleg im Testsystem.')


try:
    main()
except Exception as e:  # noqa: BLE001
    R.check('Abbruch', False, repr(e))
print(f'--- {R.passed} ok, {R.failed} Fehler')
sys.exit(1 if R.failed else 0)
