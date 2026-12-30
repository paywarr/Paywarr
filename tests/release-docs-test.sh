#!/usr/bin/env bash
set -euo pipefail
root="$(cd "$(dirname "$0")/.." && pwd)"
tmp="$(mktemp -d)"
trap 'rm -rf "$tmp"' EXIT
cd "$tmp"
printf '# Project\n[Guide](guide.md)\n' > README.md
printf '# Changelog\n\n## Unreleased\n\n## 2.30.0\n\n- Feature\n' > CHANGELOG.md
touch guide.md
run() { bash "$root/tools/release-docs.sh" "$@"; }
reject() { if run "$@" >/dev/null 2>&1; then echo "Invalid documentation accepted" >&2; exit 1; fi; }
run
run 2.30.0
reject 2.31.0
rm guide.md
reject
touch guide.md
printf '# Changelog\n\n## 2.30.0\n' > CHANGELOG.md
reject 2.30.0
rm README.md
reject
echo 'Release documentation checks passed.'
