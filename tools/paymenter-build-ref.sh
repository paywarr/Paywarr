#!/usr/bin/env bash
# Resolve the exact allowed upstream reference for a channel. Every version needs immutable evidence.
set -euo pipefail
version="${1:?version required}"
compat="${2:?approval list required}"
candidate="${3:?candidate record required}"
channel="${4:?channel required}"
[[ "$version" =~ ^v[0-9]+\.[0-9]+\.[0-9]+$ ]]
[[ "$channel" = dev || "$channel" = beta || "$channel" = stable ]]
jq -e '(.tested|type=="array") and (.broken|type=="array")' "$compat" >/dev/null
if jq -e --arg v "${version#v}" '.broken | index($v) != null' "$compat" >/dev/null; then
  echo "Blocked Paymenter $version" >&2; exit 1
fi
if [[ "$channel" = stable ]]; then
  jq -e --arg v "${version#v}" '.tested | index($v) != null' "$compat" >/dev/null || { echo "Stable approval missing for $version" >&2; exit 1; }
fi
jq -e --arg v "$version" '.version == $v and (.digest | type == "string" and test("^sha256:[0-9a-f]{64}$")) and (.revision | type == "string" and test("^[0-9a-f]{40}$")) and (.run_id | type == "string" and test("^[0-9]+$"))' "$candidate" >/dev/null
digest="$(jq -r '.digest' "$candidate")"
printf 'ghcr.io/paymenter/paymenter:%s@%s\n' "$version" "$digest"
