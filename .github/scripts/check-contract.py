"""Prüft den Vertrag in docs/contract: Schemas, Beispielfälle, Preisfreiheit, Verweise in admin-api.yaml.

Aufruf aus dem Plugin-Verzeichnis: python3 .github/scripts/check-contract.py [docs/contract]
Braucht jsonschema (mit referencing) und PyYAML.
Welcher Beispielfall gegen welches Schema geprüft wird, steht in docs/contract/fixtures/checks.json;
ein Beispielfall ohne Eintrag dort gilt als Fehler.
"""
import json
import os
import sys

import yaml
from jsonschema import Draft202012Validator, FormatChecker
from referencing import Registry, Resource

C = sys.argv[1] if len(sys.argv) > 1 else os.path.join("docs", "contract")
S = os.path.join(C, "schema")
F = os.path.join(C, "fixtures")
CHECKS = os.path.join(F, "checks.json")
PRICE_WORDS = ("price", "preis", "purchase", "margin", "marge")

bad = 0


def fail(msg):
    global bad
    bad += 1
    print("FEHLER", msg)


def load(path):
    with open(path, encoding="utf-8") as h:
        return json.load(h)


# Schemas
schemas = {}
for f in sorted(os.listdir(S)):
    s = load(os.path.join(S, f))
    Draft202012Validator.check_schema(s)
    schemas[f] = s
reg = Registry().with_resources([(s["$id"], Resource.from_contents(s)) for s in schemas.values()])
base = os.path.commonprefix([s["$id"] for s in schemas.values()])
base = base[: base.rfind("/") + 1]

# Beispielfälle
checks = load(CHECKS)
found = set()
for root, _, files in os.walk(F):
    for f in files:
        rel = os.path.relpath(os.path.join(root, f), F).replace(os.sep, "/")
        if rel != "checks.json":
            found.add(rel)

for name, ref in checks.items():
    path = os.path.join(F, name)
    if not os.path.exists(path):
        fail(f"{name}: in checks.json, Datei fehlt")
        continue
    data = load(path)
    v = Draft202012Validator({"$ref": base + ref}, registry=reg, format_checker=FormatChecker())
    errs = sorted(v.iter_errors(data), key=lambda e: list(e.path))
    for e in errs:
        fail(f"{name} {'/'.join(map(str, e.path))}: {e.message[:200]}")
    if not errs:
        print(f"ok     {name}")
    txt = json.dumps(data).lower()
    for word in PRICE_WORDS:
        if f'"{word}' in txt:
            fail(f"{name}: Preisfeld „{word}…“")

for extra in sorted(found - set(checks)):
    fail(f"{extra}: nicht in checks.json eingetragen")

# admin-api.yaml: alle Verweise auf Beispielfälle vorhanden
with open(os.path.join(C, "admin-api.yaml"), encoding="utf-8") as h:
    api = yaml.safe_load(h)


def examples(content):
    return ((content or {}).get("application/json", {}).get("examples") or {}).values()


refs = []
for ops in api.get("paths", {}).values():
    for op in ops.values():
        if not isinstance(op, dict):
            continue
        for r in op.get("responses", {}).values():
            refs += [ex.get("externalValue") for ex in examples(r.get("content"))]
        refs += [ex.get("externalValue") for ex in examples(op.get("requestBody", {}).get("content"))]
for r in api.get("components", {}).get("responses", {}).values():
    refs += [ex.get("externalValue") for ex in examples(r.get("content"))]
for ref in filter(None, refs):
    if not os.path.exists(os.path.join(C, ref)):
        fail(f"admin-api.yaml verweist auf fehlende Datei {ref}")
print(f"yaml   ok, {len(api.get('paths', {}))} Pfade, {len(refs)} Verweise")

if bad:
    print(f"{bad} Fehler im Vertrag.")
sys.exit(1 if bad else 0)
