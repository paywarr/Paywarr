#!/usr/bin/env bash
# Playwright Chromium needs Ubuntu libraries, not Microsoft's unrelated APT feed.
# Temporarily disable only the dedicated Microsoft product source on ephemeral CI.
set -euo pipefail
if [[ "${GITHUB_ACTIONS:-}" != true ]]; then
  echo "This helper is only for GitHub Actions runners." >&2
  exit 1
fi
saved=()
restore() {
  for path in "${saved[@]}"; do
    sudo mv -- "$path.paywarr-disabled" "$path"
  done
}
trap restore EXIT
for path in /etc/apt/sources.list.d/microsoft-prod.list /etc/apt/sources.list.d/microsoft-prod.sources /etc/apt/sources.list.d/packages-microsoft-prod.list /etc/apt/sources.list.d/packages-microsoft-prod.sources; do
  if [[ -f "$path" ]] && grep -q 'packages.microsoft.com/ubuntu/' "$path"; then
    sudo mv -- "$path" "$path.paywarr-disabled"
    saved+=("$path")
  fi
done
# PAYWARR_WEBKIT=1: also WebKit, for docker/mobile-test.cjs.
"$@" install --with-deps chromium ${PAYWARR_WEBKIT:+webkit}
