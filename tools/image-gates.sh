#!/usr/bin/env bash
# The gates of a built image, as a JSON list. Each entry is what tools/image-gate.sh gets after the image; image.yml
# runs each on a runner of its own.
#   tools/image-gates.sh all                        every gate and every design: what a published image has passed
#   tools/image-gates.sh all '["paywarr-cinema"]'   the same with those designs: a pull request that changes no other
#   tools/image-gates.sh older                      an older Paymenter that is still supported
set -euo pipefail
cd "$(dirname "$0")/.."
set="${1:?all or older}" chosen="${2-}"
gates=(core 'auth sqlite' 'auth mariadb')
case "$set" in
  all) gates+=('upgrade sqlite' 'upgrade mariadb' scan) ;;
  # Upgrades start from a release, and the fixes a scan asks for are the same: the pinned Paymenter's image has both.
  older) ;;
  *) echo "Unknown set: $set" >&2; exit 2 ;;
esac
every=(paywarr); for folder in theme-packs/paywarr-*/; do every+=("$(basename "$folder")"); done
if [[ -n "$chosen" ]]; then
  jq -e 'type == "array" and length > 0 and all(type == "string")' >/dev/null <<<"$chosen" || { echo "Not a list of designs: $chosen" >&2; exit 2; }
  mapfile -t designs < <(jq -r '.[]' <<<"$chosen")
else
  designs=("${every[@]}")
fi
for design in "${designs[@]}"; do
  [[ " ${every[*]} " = *" $design "* ]] || { echo "Unknown design: $design" >&2; exit 2; }
  # Paymenter's own theme has only the payment check, beside the Paywarr theme's.
  if [[ "$design" = paywarr ]]; then gates+=('designs default paywarr'); else gates+=("designs $design"); fi
done
jq -cn '$ARGS.positional' --args "${gates[@]}"
