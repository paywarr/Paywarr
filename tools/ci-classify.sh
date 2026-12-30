#!/usr/bin/env bash
# Which checks a pull request needs, from the files it changes.
#   git diff --raw -z --no-renames --no-abbrev BASE HEAD | tools/ci-classify.sh <base branch> <labels, comma separated> <theme packs, space separated> [draft|ready]
# Prints tier=fast|integration|full, themes=<JSON list>, pages, btcpay, silo and designs=<JSON list> for $GITHUB_OUTPUT.
# themes: designs opened in a published image with this checkout over it. designs: designs opened in the built image
# of full CI. A published image always has every design opened (channel-build.yml).
# A draft gets at most integration: it cannot be merged, and the built image is checked when it is ready for review.
# Every rule names what is safe. A path no rule names, or input that cannot be read, gets everything.
# CI runs the base branch's copy, so a pull request cannot relax its own checks. See docs/ci-cd.md.
set -euo pipefail
base="${1-}" labels="${2-}" packs="${3-}" stage="${4-ready}"
tier=0 all=0 asked=0 files=0 btcpay=false silo=false reason='' ; declare -A themes=()
at_least() { if (( $1 > tier )); then tier=$1; reason="$2"; fi; }
everything() { all=1; at_least 2 "$1"; }
every_theme() { local p; themes[paywarr]=1; for p in $packs; do themes[$p]=1; done; }

[[ "$base" = develop ]] || everything "target branch is '${base:-unknown}', not develop"
case ",$labels," in *,full-ci,*|*,release-candidate,*) asked=1; everything 'label asks for full CI' ;; esac
[[ -n "$packs" ]] || everything 'theme packs unknown'

while IFS= read -r -d '' meta; do
  IFS= read -r -d '' file || { everything 'incomplete file list'; break; }
  files=$((files + 1))
  # ":oldmode newmode oldsha newsha status". Links, submodules and programs are never "only a style".
  if [[ ! "$meta" =~ ^:([0-7]{6})\ ([0-7]{6})\ [0-9a-f]+\ [0-9a-f]+\ [A-Z][0-9]*$ ]]; then everything "unreadable entry for $file"; continue; fi
  case "${BASH_REMATCH[1]}/${BASH_REMATCH[2]}" in 100644/100644|100644/000000|000000/100644) plain=1 ;; *) plain=0 ;; esac
  case "$file" in *..*|*$'\n'*) everything 'unusual file name'; continue ;; esac

  case "$file" in extensions/Gateways/PaywarrBTCPay/*|extensions/Gateways/PaywarrCrypto/*|tests/crypto/btcpay-server/*) btcpay=true ;; esac
  case "$file" in extensions/Servers/Paywarr/*|tests/silo-real/*) silo=true ;; esac
  case "$file" in themes/paywarr/*|theme-packs/common/*|public/paywarr/*) every_theme ;;
    theme-packs/paywarr-*/*) p="${file#theme-packs/}"; themes[${p%%/*}]=1 ;; esac

  case "$file" in
    # Money, access, sign-in, data changes, the image and the checks themselves.
    extensions/Gateways/*|*/migrations/*|*/AccessControl/*|*/Security/*|*/ServiceEngine/*|*/Jobs/*) at_least 2 "critical: $file" ;;
    extensions/Servers/Paywarr/ShopGate.php|extensions/Servers/Paywarr/SignedLink.php|extensions/Servers/Paywarr/MaintenanceGate.php|extensions/Servers/Paywarr/PlexServerCredential.php) at_least 2 "critical: $file" ;;
    extensions/Servers/Paywarr/Concerns/Backup.php|extensions/Servers/Paywarr/Concerns/Commands.php|extensions/Servers/Paywarr/Concerns/RequestRefunds.php|extensions/Servers/Paywarr/Concerns/Updates.php) at_least 2 "critical: $file" ;;
    public/paywarr/btcpay*|public/paywarr/monero*|tests/crypto/*|tests/*.sh) at_least 2 "critical: $file" ;;
    # Checks of the admin, sign-in and upgrades, and the classic admin's look: in the image, but no design uses them.
    docker/console-test.cjs|docker/theme-studio-test.cjs|docker/auth-test.sh|docker/auth-test.cjs|docker/upgrade-test.sh|docker/upgrade-test.cjs|docker/moneropay-test.cjs|\
    admin-theme/*|public/paywarr-admin/*|tools/paywarr-admin-theme.sh) at_least 2 "image: $file" ;;
    # A pack replacing a shared form or payment part, and views no contract test reads.
    theme-packs/*/views/parts/*|theme-packs/common/views/*) at_least 1 "code: $file"; if (( ! plain )); then everything "file type of $file"; fi ;;
    # Texts and pictures nothing executes.
    docs/*.md|docs/*.png|screenshots/*|README.md|CHANGELOG.md|CLAUDE.md|SECURITY.md|LICENSE)
      if (( ! plain )); then everything "file type of $file"; fi ;;
    # Appearance: styles, fonts, and a pack's views, whose contract test refuses queries, scripts and Livewire calls.
    themes/paywarr/*.css|themes/paywarr/*.woff2|public/paywarr/assets/*.css|public/paywarr/assets/*.woff2|\
    theme-packs/*.css|theme-packs/*.woff2|theme-packs/*/OFL.txt|theme-packs/*-OFL.txt|theme-packs/paywarr-*/views/*.blade.php)
      if (( ! plain )); then everything "file type of $file"; fi ;;
    # Code with its own unit and integration tests.
    extensions/Servers/Paywarr/*|extensions/Others/PaywarrStats/*|extensions/Others/PaywarrSeasons/*|extensions/Others/PaywarrThemeStudio/*|extensions/Others/PaywarrConsole/*|public/paywarr-console/*|\
    themes/paywarr/*|theme-packs/*|public/paywarr/*|tests/*)
      at_least 1 "code: $file"; if (( ! plain )); then everything "file type of $file"; fi ;;
    *) everything "no rule for $file" ;;
  esac
done
(( files > 0 )) || everything 'no changed files found'

pages=false
if (( all )); then btcpay=true silo=true; fi
if [[ "$stage" = draft ]] && (( tier == 2 && ! asked )); then tier=1; reason="draft, full CI when it is ready for review: $reason"; fi
list() { # the designs that exist, as JSON; a removed or misnamed pack has nothing to open
  local p json=''
  for p in $(printf '%s\n' "$@" | sort -u); do
    if [[ "$p" = paywarr || " $packs " = *" $p "* ]]; then json+="${json:+,}\"$p\""; fi
  done
  printf '[%s]' "$json"
}
designs='[]'
if (( tier == 2 )); then
  # Changed designs, and always the Paywarr theme and one pack: sign-in, orders and payments show in a design too.
  if (( all )); then every_theme; fi
  designs="$(list paywarr "${packs%% *}" "${!themes[@]}")"
  # The built image opens them.
  themes=()
fi
# The admin in a real Paymenter, with Paywarr Console on both supported versions and databases.
if (( tier > 0 )); then pages=true; fi
names=(fast integration full)
printf 'tier=%s\nthemes=%s\npages=%s\nbtcpay=%s\nsilo=%s\ndesigns=%s\n' "${names[$tier]}" "$(list "${!themes[@]}")" "$pages" "$btcpay" "$silo" "$designs"
printf 'reason=%s\n' "$(tr -cd '[:alnum:] ./:_,'"'"'-' <<<"${reason:-only texts, pictures and styles}" | cut -c1-200)"
