#!/usr/bin/env bash
set -euo pipefail
for file in README.md CHANGELOG.md; do
  test -s "$file" || { echo "Missing or empty $file" >&2; exit 1; }
done
python3 - <<'PY'
import pathlib, re, sys
from urllib.parse import unquote
for name in ('README.md', 'CHANGELOG.md'):
    for target in re.findall(r'\]\(([^\s)]+)\)', pathlib.Path(name).read_text()):
        if re.match(r'^[a-zA-Z][a-zA-Z0-9+.-]*:', target) or target.startswith(('#', '//')):
            continue
        path = unquote(target.split('#', 1)[0])
        if path and not pathlib.Path(path).exists():
            sys.exit(f'{name}: missing local link {target}')
PY
if [[ $# -gt 0 ]]; then
  version="$1"
  [[ "$version" =~ ^[0-9]+\.[0-9]+\.[0-9]+$ ]]
  awk -v version="$version" '/^## / { if (found) exit; found = ($2 == version); next } found && /[^[:space:]]/ { body=1 } END { exit !body }' CHANGELOG.md || { echo "Missing release notes for $version" >&2; exit 1; }
fi
