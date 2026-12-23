#!/usr/bin/env bash
# The one required check: every job the classification asked for succeeded, and nothing failed or was
# skipped by mistake. NEEDS is GitHub's toJSON(needs).
set -euo pipefail
: "${NEEDS:?}"
out() { jq -r --arg k "$1" '.classify.outputs[$k] // empty' <<<"$NEEDS"; }
bad=0
expect() { # job, required (true/false)
  local result; result="$(jq -r --arg j "$1" '.[$j].result // "missing"' <<<"$NEEDS")"
  if [[ "$2" = true && "$result" != success ]]; then echo "FAIL $1 is required and ended as: $result"; bad=1
  elif [[ "$2" = false && "$result" != skipped && "$result" != success ]]; then echo "FAIL $1 ended as: $result"; bad=1
  else echo "ok   $1: $result"; fi
}
flag() { case "$(out "$1")" in true) echo true ;; false) echo false ;; *) echo unknown ;; esac; }
tier="$(out tier)" themes="$(out themes)"
expect classify true
[[ "$tier" =~ ^(fast|integration|full)$ ]] || { echo "FAIL unknown tier: '$tier'"; exit 1; }
jq -e 'type == "array"' >/dev/null 2>&1 <<<"$themes" || { echo 'FAIL unknown theme list'; exit 1; }
for f in pages btcpay silo; do [[ "$(flag "$f")" != unknown ]] || { echo "FAIL unknown flag: $f"; exit 1; }; done
full=false; [[ "$tier" != full ]] || full=true
[[ "$tier" != integration || "$(flag pages)" = true ]] || { echo 'FAIL integration without the page check'; bad=1; }
expect tests true
expect themes "$([[ "$themes" = '[]' ]] && echo false || echo true)"
expect pages "$(flag pages)"
expect btcpay "$(flag btcpay)"
expect silo "$(flag silo)"
expect image "$full"
expect previous-paymenter "$full"
expect new-paymenter "$full"
(( bad == 0 )) || exit 1
echo "All checks of the $tier tier passed."
