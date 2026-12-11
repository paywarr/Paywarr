#!/usr/bin/env bash
# Refuse promotion if a newer commit is now on develop. A failed network
# lookup is not permission to publish a stale candidate.
set -euo pipefail
expected="${1:?expected source SHA required}"
[[ "$expected" =~ ^[0-9a-f]{40}$ ]]
remote="$(git ls-remote --exit-code origin refs/heads/develop)"
[[ "$remote" = "$expected"$'\trefs/heads/develop' ]] || {
  echo "develop moved or could not be verified; refusing channel publication." >&2
  exit 1
}
