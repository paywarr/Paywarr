#!/bin/sh
# Assemble repository-owned designs as native Paymenter themes in a new staging folder.
# Arguments: pack sources, installed Paywarr theme, empty output directory.
set -eu
packs=${1:?pack source directory}
base=${2:?Paywarr theme directory}
out=${3:?empty output directory}
mkdir -p "$out/themes" "$out/public"
set -- "$packs"/paywarr-*
[ -d "$1" ] || { echo "No customer theme packs in $packs" >&2; exit 1; }
for source do
    name=$(basename "$source")
    theme="$out/themes/$name"
    assets="$out/public/$name"
    # Fail on a partially populated or reused output directory.
    mkdir "$theme" "$assets"
    mkdir "$assets/assets" "$theme/css"
    cp -R "$base/views" "$theme/views"
    cp "$source/theme.php" "$theme/theme.php"
    cp "$source/appearance.css" "$theme/css/appearance.css"
    cp "$source/content.blade.php" "$theme/views/dashboard/content.blade.php"
    cp "$packs/pack-styles.blade.php" "$theme/views/layouts/pack-styles.blade.php"

    # Plain, dependency-free pack CSS. Paymenter loads the real asset via Vite's manifest.
    digest=$(sha256sum "$source/appearance.css")
    file="assets/appearance-${digest%% *}.css"
    cp "$source/appearance.css" "$assets/$file"
    printf '{"themes/%s/css/appearance.css":{"file":"%s","src":"themes/%s/css/appearance.css","isEntry":true}}\n' "$name" "$file" "$name" > "$assets/manifest.json"
done
