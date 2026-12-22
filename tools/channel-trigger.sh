#!/usr/bin/env bash
# Resolve an explicit publication request for the exact current develop tip.
# A manual develop dispatch or matching dev/beta tag is eligible; no stable aliases.
set -euo pipefail
event="${1:?event required}"
repo="${2:?repository required}"
ref="${3:?ref required}"
sha="${4:?source SHA required}"
tip="${5:?develop tip required}"
version="${6:?extension version required}"
[[ "$repo" = paywarr/Paywarr && "$sha" =~ ^[0-9a-f]{40}$ && "$sha" = "$tip" ]] || exit 1
case "$event:$ref" in
  workflow_dispatch:refs/heads/develop) tag="dev-${sha:0:12}" ;;
  push:refs/tags/dev-*|push:refs/tags/beta-v*) tag="${ref#refs/tags/}" ;;
  *) exit 1 ;;
esac
exec bash "$(dirname "$0")/channel-tag.sh" "$tag" "$sha" "$version"
