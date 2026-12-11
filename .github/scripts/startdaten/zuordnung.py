import json, subprocess, sys
exec(open(__import__('os').path.join(__import__('os').path.dirname(__file__), 'startstationen.py')).read().split("SETTINGS = [")[0])  # Login und api()
stations = {s['shortName']: s['id'] for s in api('GET', '/stations?inactive=1')['stations']}
def uid(name):
    out = subprocess.check_output(['docker','exec','shopware','mysql','-uroot','-proot','shopware','-N','-e',f"SELECT LOWER(HEX(id)) FROM user WHERE username='{name}'"], stderr=subprocess.DEVNULL).decode().strip()
    return out
# Testphase ab 15.12. (Testplan Opus, „Reichen die Rollen?“): Sepp Produktion, Lisa Versand; test-hs/test-gb ohne Station.
# Benutzer, die es nicht gibt, werden übersprungen. Nur auf leere Zuordnung (expectedStationIds leer), also nach Neuinstallation.
PLAN = {
  'test-sp': ['RIP','MIM-A','MIM-B','MIM-C','MIM-D','LAM','SUMMA','CG','C-PLOT','D-PLOT','WILD','HAND','ENTG','UEBTR','SORT'],
  'test-lv': ['PACK','VERS'],
}
for user, shorts in PLAN.items():
    u = uid(user)
    if not u:
        print(user, '– Benutzer fehlt, übersprungen'); continue
    r = api('PUT', f'/user/{u}/stations', {'stationIds': [stations[s] for s in shorts], 'expectedStationIds': []})
    print(user, '→', len(shorts), 'Stationen')
