#!/usr/bin/env bash
# Retry only image acquisition; never retry or skip a failed application test.
ci_pull_image() {
  local image="${1:?image required}" attempt
  for attempt in 1 2 3; do
    if docker pull "$image"; then return 0; fi
    printf 'Image pull failed (%s/3): %s\n' "$attempt" "$image" >&2
    if (( attempt < 3 )); then sleep "$((attempt * 10))"; fi
  done
  return 1
}
