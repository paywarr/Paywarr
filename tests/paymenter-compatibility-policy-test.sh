#!/usr/bin/env bash
# Compatibility discovery is deliberately not release approval.
set -euo pipefail
cd "$(dirname "$0")/.."
policy=tools/paymenter-compatibility-policy.sh
fail() { echo "FAIL: $*" >&2; exit 1; }
expect() {
  local expected=$1 event=$2 pinned=$3 requested=$4 tags=$5 actual
  actual="$(printf '%s\n' "$tags" | bash "$policy" "$event" "$pinned" "$requested")"
  [[ "$actual" == "$expected" ]] || fail "expected $expected, got $actual"
}
tags=$'111\trefs/tags/v1.5.9\n222\trefs/tags/v1.6.1\n333\trefs/tags/v1.10.0\n444\trefs/tags/v2.0.0-rc.1\n555\trefs/tags/v9.0.0^{}'
expect $'version=v1.10.0\nskip=false' schedule v1.5.9 '' "$tags"
expect $'version=v1.5.9\nskip=true' schedule v1.5.9 '' $'111\trefs/tags/v1.5.9'
expect $'version=v1.5.9\nskip=false' pull_request v1.5.9 '' "$tags"
expect $'version=v1.6.1\nskip=false' workflow_dispatch v1.5.9 v1.6.1 "$tags"
for input in 'v2.0.0-rc.1' 'latest' 'v1.4.0' 'v1.99.0'; do
  if printf '%s\n' "$tags" | bash "$policy" workflow_dispatch v1.5.9 "$input" >/dev/null 2>&1; then
    fail "accepted invalid, older or unavailable version: $input"
  fi
done
if printf '\n' | bash "$policy" schedule v1.5.9 '' >/dev/null 2>&1; then
  fail 'empty upstream tag list must fail closed'
fi
# The build reference for an unapproved version must be immutable and match
# the candidate record. Stable additionally needs an explicit release approval.
tmp="$(mktemp -d)"
trap 'rm -rf "$tmp"' EXIT
printf '{"tested":["1.5.9"],"broken":[]}\n' > "$tmp/compat.json"
digest="sha256:$(printf 'a%.0s' {1..64})"
jq -n --arg d "$digest" '{version:"v1.6.1",digest:$d,revision:"0123456789012345678901234567890123456789",run_id:"123"}' > "$tmp/candidate.json"
build=tools/paymenter-build-ref.sh
[[ "$(bash "$build" v1.5.9 "$tmp/compat.json" "$tmp/missing.json" dev)" == 'ghcr.io/paymenter/paymenter:v1.5.9' ]] || fail 'legacy pin'
[[ "$(bash "$build" v1.6.1 "$tmp/compat.json" "$tmp/candidate.json" dev)" == "ghcr.io/paymenter/paymenter:v1.6.1@$digest" ]] || fail 'immutable candidate'
if bash "$build" v1.6.1 "$tmp/compat.json" "$tmp/candidate.json" stable; then fail 'candidate promoted to stable'; fi
jq '.tested += ["1.6.1"]' "$tmp/compat.json" > "$tmp/approved.json"
[[ "$(bash "$build" v1.6.1 "$tmp/approved.json" "$tmp/candidate.json" stable)" == "ghcr.io/paymenter/paymenter:v1.6.1@$digest" ]] || fail 'explicit stable approval'
if bash "$build" v1.6.1 "$tmp/approved.json" "$tmp/missing.json" dev; then fail 'missing immutable evidence'; fi
jq '.broken += ["1.6.1"]' "$tmp/approved.json" > "$tmp/blocked.json"
if bash "$build" v1.6.1 "$tmp/blocked.json" "$tmp/candidate.json" dev; then fail 'blocked candidate'; fi
jq '.digest = "latest"' "$tmp/candidate.json" > "$tmp/bad.json"
if bash "$build" v1.6.1 "$tmp/approved.json" "$tmp/bad.json" stable; then fail 'malformed digest'; fi
echo 'Paymenter compatibility discovery tests passed.'
