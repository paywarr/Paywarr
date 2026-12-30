#!/usr/bin/env bash
# Loads the image that image.yml saved as paywarr:candidate, and refuses it unless it has the ID its build recorded.
set -euo pipefail
file="${1:?saved image}" id="${2:?image ID}"
[[ "$id" =~ ^sha256:[0-9a-f]{64}$ ]] || { echo "Not an image ID: $id" >&2; exit 1; }
zstd -dcq "$file" | docker load
loaded="$(docker image inspect paywarr:candidate --format '{{.Id}}')"
[[ "$loaded" = "$id" ]] || { echo "This is another image: $loaded, not $id" >&2; exit 1; }
