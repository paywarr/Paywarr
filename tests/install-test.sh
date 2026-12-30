#!/usr/bin/env bash
# install.sh on a made-up Paymenter folder: it installs, installs again, and a
# copy that fails half-way leaves the installed extension as it was.
#
#   bash tests/install-test.sh
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
WORK="$(mktemp -d)"
trap 'rm -rf "$WORK"' EXIT
PM="$WORK/paymenter"
mkdir -p "$PM/extensions/Gateways/Stripe" "$PM/extensions/Others" "$PM/themes" "$PM/public"
fail() { echo "FAIL: $*" >&2; exit 1; }
leftovers() { find "$PM" -name '.paywarr-*' | grep . && fail "staging folders left behind" || true; }

# The other tools patch Paymenter's own files, which this folder does not have: their complaints are fine here.
bash "$ROOT/install.sh" "$PM" >/dev/null 2>&1 || true
[ -f "$PM/extensions/Servers/Paywarr/Paywarr.php" ] && [ ! -e "$PM/extensions/Servers/Wizarr" ] || fail "Canonical Paywarr not installed"
[ -f "$PM/extensions/Gateways/PaywarrCrypto/PaywarrCrypto.php" ] && diff -rq "$ROOT/extensions/Gateways/PaywarrCrypto" "$PM/extensions/Gateways/PaywarrCrypto" >/dev/null || fail "Crypto gateway not installed"
[ -f "$PM/extensions/Gateways/PaywarrBTCPay/PaywarrBTCPay.php" ] && diff -rq "$ROOT/extensions/Gateways/PaywarrBTCPay" "$PM/extensions/Gateways/PaywarrBTCPay" >/dev/null || fail "BTCPay gateway not installed"
[ -f "$PM/extensions/Gateways/PaywarrMoneroPay/PaywarrMoneroPay.php" ] && diff -rq "$ROOT/extensions/Gateways/PaywarrMoneroPay" "$PM/extensions/Gateways/PaywarrMoneroPay" >/dev/null || fail "MoneroPay gateway not installed"
[ -f "$PM/extensions/Others/PaywarrSeasons/seasons.js" ] || fail "Seasons not installed"
[ -f "$PM/extensions/Others/PaywarrThemeStudio/PaywarrThemeStudio.php" ] || fail "Theme Studio not installed"
[ -f "$PM/extensions/Others/PaywarrConsole/PaywarrConsole.php" ] && [ -f "$PM/public/paywarr-console/console.css" ] || fail "Paywarr Console not installed"
[ -f "$PM/extensions/Others/PaywarrStats/PaywarrStats.php" ] && diff -rq "$ROOT/extensions/Others/PaywarrStats" "$PM/extensions/Others/PaywarrStats" >/dev/null || fail "Stats not installed"
[ "$(stat -c %a "$PM/extensions/Others/PaywarrSeasons/seasons.js")" = 644 ] || fail "files should be 644"
for source in "$ROOT"/theme-packs/paywarr-*/; do
  name="$(basename "$source")"
  pack="$PM/themes/$name"
  public="$PM/public/$name"
  (cd "$ROOT/theme-packs/$name/views" && find . -type f) | while read -r view; do cmp "$ROOT/theme-packs/$name/views/$view" "$pack/views/$view"; done
  cmp "$ROOT/themes/paywarr/views/parts/checkout/submit.blade.php" "$pack/views/parts/checkout/submit.blade.php"
  cmp "$ROOT/themes/paywarr/views/layouts/app.blade.php" "$pack/views/layouts/app.blade.php"
  cat "$ROOT/theme-packs/common/common.css" "$ROOT/themes/paywarr/data/studio/components.css" "$ROOT/theme-packs/$name/appearance.css" | cmp - "$pack/css/appearance.css"
  for font in "$ROOT/theme-packs/$name"/fonts/*; do [ ! -e "$font" ] || cmp "$font" "$public/assets/$(basename "$font")"; done
  file="$(php -r '$m = json_decode(file_get_contents($argv[1]), true, flags: JSON_THROW_ON_ERROR); echo $m["themes/".$argv[2]."/css/appearance.css"]["file"];' "$public/manifest.json" "$name")"
  cmp "$pack/css/appearance.css" "$public/$file"
  grep -Fq '"src":"themes/'"$name"'/css/appearance.css"' "$public/manifest.json" || fail "$name: Vite needs src in the manifest"
  php -r '$theme = require $argv[1]; if (empty($theme["name"]) || !in_array("night-primary", array_column($theme["settings"], "name"), true)) exit(1);' "$pack/theme.php"
done
leftovers
echo "  ok    installs"

echo mine > "$PM/extensions/Others/PaywarrSeasons/marker"
echo mine > "$PM/extensions/Others/PaywarrStats/marker"
mkdir -p "$PM/themes/paywarr-cinema/views" "$PM/public/paywarr-cinema" "$PM/themes/paywarr-own/views"
bash "$ROOT/install.sh" "$PM" >/dev/null 2>&1 || true
[ ! -e "$PM/themes/paywarr-cinema" ] && [ ! -e "$PM/public/paywarr-cinema" ] && [ -d "$PM/themes/paywarr-own/views" ] || fail "a removed design should go, and a shop's own theme stay"
[ ! -e "$PM/extensions/Others/PaywarrSeasons/marker" ] && [ -f "$PM/extensions/Others/PaywarrSeasons/seasons.js" ] || fail "installing again should replace the folder"
[ ! -e "$PM/extensions/Others/PaywarrStats/marker" ] && [ -f "$PM/extensions/Others/PaywarrStats/PaywarrStats.php" ] || fail "installing again should replace Stats"
leftovers
echo "  ok    installs again, replacing the folder"

echo mine > "$PM/extensions/Others/PaywarrSeasons/marker"
mkdir "$WORK/bin"
cat > "$WORK/bin/cp" <<'SH'
#!/bin/sh
case "$*" in *Others/PaywarrSeasons*) /bin/cp "$@"; echo "cp: no space left (made up)" >&2; exit 1;; esac
exec /bin/cp "$@"
SH
chmod +x "$WORK/bin/cp"
PATH="$WORK/bin:$PATH" bash "$ROOT/install.sh" "$PM" >/dev/null 2>&1 && fail "a failed copy should stop the install"
[ "$(cat "$PM/extensions/Others/PaywarrSeasons/marker" 2>/dev/null)" = mine ] || fail "a failed copy should leave the installed Seasons as it was"
leftovers
echo "  ok    a copy that fails half-way leaves the installed extension as it was"

# Existing legacy install must refuse until the owner explicitly authorizes
# a stopped/backup cutover. No canonical source may be staged in that case.
LEGACY_PM="$WORK/legacy"
mkdir -p "$LEGACY_PM/extensions/Gateways/Stripe" "$LEGACY_PM/extensions/Servers/Wizarr"
printf 'legacy-source\n' > "$LEGACY_PM/extensions/Servers/Wizarr/Wizarr.php"
PAYWARR_SERVER_IDENTITY_CUTOVER=0 bash "$ROOT/install.sh" "$LEGACY_PM" >/dev/null 2>&1 && fail "legacy install changed without cutover consent"
[ ! -e "$LEGACY_PM/extensions/Servers/Paywarr" ] && grep -Fxq 'legacy-source' "$LEGACY_PM/extensions/Servers/Wizarr/Wizarr.php" || fail "legacy refusal modified source"
echo "  ok    refuses an unapproved legacy cutover"
