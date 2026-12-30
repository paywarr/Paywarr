#!/usr/bin/env bash
# The gates of a built image, as a JSON list. Each entry is what tools/image-gate.sh gets after the image; image.yml
# runs each on a runner of its own.
#   tools/image-gates.sh                        every gate and every design: what a published image has passed
#   tools/image-gates.sh '["paywarr-crimson"]'   the same with those designs: a pull request that changes no other
set -euo pipefail
cd "$(dirname "$0")/.."
chosen="${1-}"
gates=(core 'auth sqlite' 'auth mariadb' 'upgrade sqlite' 'upgrade mariadb' scan)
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
