#!/usr/bin/env bash
# Public version epoch starts at 1.0.0 in the new registry, not the legacy one.
set -euo pipefail
version_pattern='^(0|[1-9][0-9]*)\.(0|[1-9][0-9]*)\.(0|[1-9][0-9]*)$'
valid() { [[ "$1" =~ $version_pattern ]] && [[ "$1" != 0.* ]]; }
case "${1-}" in
  tag)
    [[ $# = 7 ]] || exit 1
    [[ "$2" = push && "$3" = paywarr/Paywarr && "$5" =~ ^[0-9a-f]{40}$ && "$5" = "$6" ]] || exit 1
    valid "$7" || exit 1
    [[ "$4" = "refs/tags/v$7" ]] || exit 1
    printf '%s\n' "$7"
    ;;
  advance)
    [[ $# = 3 ]] || exit 1
    valid "$2" || exit 1
    if [[ "$3" = absent ]]; then
      [[ "$2" = 1.0.0 ]]
    else
      valid "$3" && [[ "$2" != "$3" && "$(printf '%s\n' "$2" "$3" | sort -V | tail -n1)" = "$2" ]]
    fi
    ;;
  *) exit 1 ;;
esac
