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


# Publication must be bound to the repository, exact current develop tip and
# explicit authorization; ordinary pushes, PRs, forks, main and stale runs may not publish.
trigger() { bash "$ROOT/tools/channel-trigger.sh" "$@"; }
expected="$(run dev-0123456789ab "$sha" 3.0.0-beta.1)"
test "$(trigger workflow_dispatch paywarr/Paywarr refs/heads/develop "$sha" "$sha" 3.0.0-beta.1)" = "$expected"
test "$(trigger push paywarr/Paywarr refs/tags/dev-0123456789ab "$sha" "$sha" 3.0.0-beta.1)" = "$expected"
test "$(trigger push paywarr/Paywarr refs/tags/beta-v3.0.0-beta.1 "$sha" "$sha" 3.0.0-beta.1)" = "$(run beta-v3.0.0-beta.1 "$sha" 3.0.0-beta.1)"
reject() {
  if trigger "$@" >/dev/null 2>&1; then echo "Unsafe publication accepted: $*" >&2; exit 1; fi
}
reject pull_request paywarr/Paywarr refs/heads/develop "$sha" "$sha" 3.0.0-beta.1
reject push paywarr/Paywarr refs/heads/develop "$sha" "$sha" 3.0.0-beta.1
reject workflow_dispatch paywarr/Paywarr refs/heads/main "$sha" "$sha" 3.0.0-beta.1
reject workflow_dispatch paywarr/Paywarr refs/tags/beta-v3.0.0-beta.1 "$sha" "$sha" 3.0.0-beta.1
reject workflow_dispatch paywarr/Paywarr refs/tags/dev-0123456789ab "$sha" "$sha" 3.0.0-beta.1
reject workflow_dispatch fork/Paywarr refs/heads/develop "$sha" "$sha" 3.0.0-beta.1
reject workflow_dispatch paywarr/Paywarr refs/heads/develop "$sha" ffffffffffffffffffffffffffffffffffffffff 3.0.0-beta.1
reject workflow_dispatch paywarr/Paywarr refs/heads/develop "$sha" "$sha" invalid
reject push fork/Paywarr refs/heads/develop "$sha" "$sha" 3.0.0-beta.1
reject push paywarr/Paywarr refs/heads/main "$sha" "$sha" 3.0.0-beta.1
reject push paywarr/Paywarr refs/heads/develop "$sha" ffffffffffffffffffffffffffffffffffffffff 3.0.0-beta.1
reject push paywarr/Paywarr refs/tags/beta-v3.0.0-beta.1 "$sha" ffffffffffffffffffffffffffffffffffffffff 3.0.0-beta.1
reject push paywarr/Paywarr refs/tags/v3.0.0 "$sha" "$sha" 3.0.0
reject push paywarr/Paywarr refs/tags/beta-v3.0.0-beta.2 "$sha" "$sha" 3.0.0-beta.1
reject push paywarr/Paywarr refs/heads/develop "$sha" "$sha" invalid
echo 'Explicit dev trigger and beta isolation checks passed'
