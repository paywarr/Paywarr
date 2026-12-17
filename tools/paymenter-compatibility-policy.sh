#!/usr/bin/env bash
# Resolve a test candidate only. No output grants release approval.
set -euo pipefail
event="${1:?event required}"
pinned="${2:?pinned Paymenter required}"
requested="${3-}"
valid() { [[ "$1" =~ ^v(0|[1-9][0-9]*)\.(0|[1-9][0-9]*)\.(0|[1-9][0-9]*)$ ]]; }
valid "$pinned" || { echo 'Invalid pinned Paymenter version.' >&2; exit 1; }
case "$event" in
  push|pull_request)
    [[ -z "$requested" ]] || exit 1
    printf 'version=%s\nskip=false\n' "$pinned"
    exit 0 ;;
  schedule|workflow_dispatch) ;;
  *) exit 1 ;;
esac
tags="$(awk '$2 ~ /^refs\/tags\/v(0|[1-9][0-9]*)\.(0|[1-9][0-9]*)\.(0|[1-9][0-9]*)$/ { sub(/^refs\/tags\//, "", $2); print $2 }' | sort -Vu)"
[[ -n "$tags" ]] || { echo 'No stable upstream tags found.' >&2; exit 1; }
version="${requested:-$(tail -n1 <<<"$tags")}"
valid "$version" || exit 1
grep -Fxq "$version" <<<"$tags" || { echo 'Requested stable tag not found.' >&2; exit 1; }
[[ "$(printf '%s\n' "$pinned" "$version" | sort -V | tail -n1)" == "$version" ]] || { echo 'Refusing a downgrade.' >&2; exit 1; }
skip=false
if [[ "$event" == schedule && "$version" == "$pinned" ]]; then skip=true; fi
printf 'version=%s\nskip=%s\n' "$version" "$skip"
