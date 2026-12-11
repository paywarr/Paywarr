#!/usr/bin/env bash
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
run() { bash "$ROOT/tools/channel-tag.sh" "$@"; }
sha=0123456789abcdef0123456789abcdef01234567
test "$(run dev-0123456789ab "$sha" 3.0.0-beta.1)" = $'channel=dev\nversion=3.0.0-dev.0123456789ab\nimage_tag=3.0.0-dev.0123456789ab'
test "$(run beta-v3.0.0-beta.1 "$sha" 3.0.0-beta.1)" = $'channel=beta\nversion=3.0.0-beta.1\nimage_tag=3.0.0-beta.1'
for tag in latest stable beta dev v3.0.0 v3.0.0-beta.1 beta-v3.0.0 beta-v3.0.0-beta.0 dev-ffffffffffff; do
  if run "$tag" "$sha" 3.0.0-beta.1 >/dev/null 2>&1; then echo "Unsafe tag accepted: $tag" >&2; exit 1; fi
done
if run beta-v3.0.0-beta.2 "$sha" 3.0.0-beta.1 >/dev/null 2>&1; then exit 1; fi
if run dev-0123456789ab invalid 3.0.0-beta.1 >/dev/null 2>&1; then exit 1; fi
echo 'Channel policy checks passed'

# Publication must stop if develop moves during the long validation run.
guard="$ROOT/tools/channel-current-head.sh"
git() {
  case "$1 $2" in
    "ls-remote --exit-code") printf '%s\trefs/heads/develop\n' "$REMOTE_HEAD" ;;
    *) return 99 ;;
  esac
}
export -f git
export REMOTE_HEAD="$sha"
bash "$guard" "$sha"
export REMOTE_HEAD=ffffffffffffffffffffffffffffffffffffffff
if bash "$guard" "$sha" >/dev/null 2>&1; then echo 'Stale publication allowed' >&2; exit 1; fi
export REMOTE_HEAD=''
if bash "$guard" "$sha" >/dev/null 2>&1; then echo 'Missing develop ref accepted' >&2; exit 1; fi
echo 'Current-head publication guard passed'
