#!/usr/bin/env bash
# Resolve a publication request. Only an explicit dev/beta tag on the exact
# current develop commit is eligible; no stable aliases are returned.
set -euo pipefail
event="${1:?event required}"
repo="${2:?repository required}"
ref="${3:?ref required}"
sha="${4:?source SHA required}"
tip="${5:?develop tip required}"
version="${6:?extension version required}"
[[ "$event" = push && "$repo" = paywarr/Paywarr && "$sha" =~ ^[0-9a-f]{40}$ && "$sha" = "$tip" ]] || exit 1
case "$ref" in
  refs/tags/dev-*|refs/tags/beta-v*) tag="${ref#refs/tags/}" ;;
  *) exit 1 ;;
esac
exec bash "$(dirname "$0")/channel-tag.sh" "$tag" "$sha" "$version"
