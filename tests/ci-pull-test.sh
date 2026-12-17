#!/usr/bin/env bash
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
source "$ROOT/tools/ci-pull-image.sh"
work=$(mktemp -d)
trap 'rm -rf "$work"' EXIT
export CALLS="$work/calls"
docker() {
  [[ "$#" = 2 && "$1" = pull && "$2" = mariadb:11.4 ]] || return 99
  echo pull >> "$CALLS"
  [[ $(wc -l < "$CALLS") -ge "$SUCCEED_AT" ]]
}
sleep() { :; }
export SUCCEED_AT=2
ci_pull_image mariadb:11.4
[[ $(wc -l < "$CALLS") = 2 ]]
: > "$CALLS"
export SUCCEED_AT=1
ci_pull_image mariadb:11.4
[[ $(wc -l < "$CALLS") = 1 ]]
: > "$CALLS"
export SUCCEED_AT=99
if ci_pull_image mariadb:11.4; then
  echo 'Exhausted retries must fail' >&2; exit 1
fi
[[ $(wc -l < "$CALLS") = 3 ]]
echo 'Image pull retry tests passed'
