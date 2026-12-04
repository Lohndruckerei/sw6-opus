import json, subprocess, sys
exec(open(__import__('os').path.join(__import__('os').path.dirname(__file__), 'startstationen.py')).read().split("SETTINGS = [")[0])  # Login und api()
stations = {s['shortName']: s['id'] for s in api('GET', '/stations?inactive=1')['stations']}
def uid(name):
    out = subprocess.check_output(['docker','exec','shopware','mysql','-uroot','-proot','shopware','-N','-e',f"SELECT LOWER(HEX(id)) FROM user WHERE username='{name}'"], stderr=subprocess.DEVNULL).decode().strip()
    return out
PLAN = {
  'test-produktion': ['RIP','MIM-A','MIM-B','MIM-C','MIM-D','LAM','SUMMA','CG','C-PLOT','D-PLOT','WILD','HAND','ENTG','UEBTR','SORT'],
  'test-versand': ['PACK','VERS','ENTG','UEBTR','SORT','HAND','WILD'],
  'test-datencheck': ['RIP'],
}
for user, shorts in PLAN.items():
    u = uid(user)
    r = api('PUT', f'/user/{u}/stations', {'stationIds': [stations[s] for s in shorts], 'expectedStationIds': []})
    print(user, '→', len(shorts), 'Stationen')
