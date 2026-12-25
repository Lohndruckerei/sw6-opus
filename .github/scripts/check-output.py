"""Prüft Ausgaben eines Shop-Tests gegen den Vertrag.

Dateien heißen <Definition>--<Name>.json; die Definition steht unten in REFS. Aufruf: check-output.py <Ordner> [docs/contract]
"""
import json
import os
import sys

from jsonschema import Draft202012Validator, FormatChecker
from referencing import Registry, Resource

OUT = sys.argv[1]
S = os.path.join(sys.argv[2] if len(sys.argv) > 2 else os.path.join("docs", "contract"), "schema")
REFS = {
    "routeResponse": "admin-route.schema.json",
    "relocatePreview": "admin-route.schema.json#/$defs/relocatePreview",
    "relocateResponse": "admin-route.schema.json#/$defs/relocateResponse",
    "event": "events.schema.json",
    "job": "admin-job.schema.json",
    "queueItem": "admin-queue.schema.json#/$defs/queueItem",
}
schemas = [json.load(open(os.path.join(S, f), encoding="utf-8")) for f in sorted(os.listdir(S))]
reg = Registry().with_resources([(s["$id"], Resource.from_contents(s)) for s in schemas])
base = schemas[0]["$id"].rsplit("/", 1)[0] + "/"
files = sorted(f for f in os.listdir(OUT) if f.endswith(".json"))
bad = 0
for f in files:
    data = json.load(open(os.path.join(OUT, f), encoding="utf-8"))
    v = Draft202012Validator({"$ref": base + REFS[f.split("--")[0]]}, registry=reg, format_checker=FormatChecker())
    for e in sorted(v.iter_errors(data), key=lambda e: list(map(str, e.path)))[:5]:
        bad += 1
        print("FEHLER", f, "/".join(map(str, e.path)), e.message[:300])
print(f"{len(files)} Ausgaben gegen den Vertrag geprüft, {bad} Fehler")
sys.exit(1 if bad or not files else 0)
