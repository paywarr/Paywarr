#!/usr/bin/env bash
set -euo pipefail
root="$(cd "$(dirname "$0")/.." && pwd)"
sha=0123456789abcdef0123456789abcdef01234567
other=ffffffffffffffffffffffffffffffffffffffff
run() { bash "$root/tools/public-stable-policy.sh" "$@"; }
reject() { if run "$@" >/dev/null 2>&1; then echo "Unsafe stable publication accepted: $*" >&2; exit 1; fi; }
test "$(run tag push paywarr/Paywarr refs/tags/v1.0.0 "$sha" "$sha" 1.0.0)" = 1.0.0
test "$(run tag push paywarr/Paywarr refs/tags/v1.0.1 "$sha" "$sha" 1.0.1)" = 1.0.1
reject tag push paywarr/Paywarr refs/tags/v1.0.0 "$sha" "$other" 1.0.0
reject tag pull_request paywarr/Paywarr refs/tags/v1.0.0 "$sha" "$sha" 1.0.0
reject tag push fork/Paywarr refs/tags/v1.0.0 "$sha" "$sha" 1.0.0
reject tag push paywarr/Paywarr refs/tags/v1.0.0-beta.1 "$sha" "$sha" 1.0.0-beta.1
reject tag push paywarr/Paywarr refs/tags/v1.0.1 "$sha" "$sha" 1.0.0
reject tag push paywarr/Paywarr refs/tags/v0.9.9 "$sha" "$sha" 0.9.9
run advance 1.0.0 absent
run advance 1.0.1 1.0.0
# Version continuity after the one-off published 1.0.0 numbering reset.
run advance 2.29.0 1.0.0
run advance 2.29.0 2.28.0
run advance 2.29.1 2.29.0
run advance 2.30.0 2.29.0
reject advance 2.29.0 2.30.0
reject advance 2.28.0 2.29.0
reject advance 2.29.0 2.29.0
reject advance 2.29.0 absent
reject advance 1.0.1 absent
reject advance 1.0.0 2.28.0
reject advance 1.0.0 1.0.0
reject advance 1.0.0 unknown
echo 'Public stable version and epoch gates passed.'
