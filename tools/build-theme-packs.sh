#!/bin/sh
# Assemble repository-owned designs as native Paymenter themes in a new staging folder.
# Arguments: pack sources, installed Paywarr theme, empty output directory.
# A design's views are laid over common/views, and those over the Paywarr theme's.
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
    cp -R "$packs/common/views/." "$theme/views/"
    cp -R "$source/views/." "$theme/views/"
    cp "$source/theme.php" "$theme/theme.php"
    cat "$packs/common/common.css" "$source/appearance.css" > "$theme/css/appearance.css"
    # Fonts of its own, next to the stylesheet: url(name.woff2).
    if [ -d "$source/fonts" ]; then cp "$source"/fonts/* "$assets/assets/"; fi

    # Plain, dependency-free pack CSS. Paymenter loads the real asset via Vite's manifest.
    digest=$(sha256sum "$theme/css/appearance.css")
    file="assets/appearance-${digest%% *}.css"
    cp "$theme/css/appearance.css" "$assets/$file"
    printf '{"themes/%s/css/appearance.css":{"file":"%s","src":"themes/%s/css/appearance.css","isEntry":true}}\n' "$name" "$file" "$name" > "$assets/manifest.json"
done
