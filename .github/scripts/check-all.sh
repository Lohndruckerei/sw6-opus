#!/bin/bash
# Alle Prüfungen lokal (gleiche Schritte wie .github/workflows/ci.yml). Aus dem Plugin-Verzeichnis aufrufen.
set -euo pipefail
echo "== PHP-Syntax"
LINT=$(find src -name '*.php' -print0 | xargs -0 -n1 php -l 2>&1 | grep -v '^No syntax errors' || true)
[ -z "$LINT" ] || echo "$LINT"
if grep -q 'Parse error' <<< "$LINT"; then echo "PHP-Syntaxfehler"; exit 1; fi
echo "== Snippets"
node .github/scripts/check-snippets.mjs
echo "== Vertrag (docs/contract)"
if python3 -c 'import jsonschema, referencing, yaml' 2>/dev/null; then
  python3 .github/scripts/check-contract.py docs/contract
else
  # Im Shopware-Container fehlen jsonschema/PyYAML; die CI prüft den Vertrag immer.
  echo "⚠ Vertrag NICHT geprüft: python3 mit jsonschema und PyYAML fehlt."
  echo "  In WSL im Plugin-Ordner: python3 .github/scripts/check-contract.py"
fi
echo "✓ Alle Prüfungen bestanden."
