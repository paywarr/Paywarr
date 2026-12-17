#!/usr/bin/env bash
# Resolve only opt-in non-stable tags. Prints channel, version, immutable tag.
set -euo pipefail
tag="${1:?tag required}"
sha="${2:?source SHA required}"
source_version="${3:?extension version required}"
[[ "$sha" =~ ^[0-9a-f]{40}$ ]] || exit 1
if [[ "$tag" =~ ^dev-([0-9a-f]{12})$ ]]; then
  [[ "${BASH_REMATCH[1]}" = "${sha:0:12}" ]] || exit 1
  [[ "$source_version" =~ ^([0-9]+\.[0-9]+\.[0-9]+)(-beta\.[1-9][0-9]*)?$ ]] || exit 1
  version="${BASH_REMATCH[1]}-dev.${sha:0:12}"
  printf 'channel=dev\nversion=%s\nimage_tag=%s\n' "$version" "$version"
elif [[ "$tag" =~ ^beta-v([0-9]+\.[0-9]+\.[0-9]+-beta\.[1-9][0-9]*)$ ]]; then
  version="${BASH_REMATCH[1]}"
  [[ "$version" = "$source_version" ]] || exit 1
  printf 'channel=beta\nversion=%s\nimage_tag=%s\n' "$version" "$version"
else
  echo 'Only dev-SHA and beta-vX.Y.Z-beta.N tags are accepted.' >&2
  exit 1
fi
