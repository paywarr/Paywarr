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
    if [ -f "$source/studio-variants.json" ]; then cp "$source/studio-variants.json" "$theme/"; fi
    cp "$source/theme.php" "$theme/theme.php"
    cat "$packs/common/common.css" "$base/data/studio/components.css" "$source/appearance.css" > "$theme/css/appearance.css"
    # Fonts of its own, next to the stylesheet: url(name.woff2).
    if [ -d "$source/fonts" ]; then cp "$source"/fonts/* "$assets/assets/"; fi
    # Pictures of its own, the same way.
    if [ -d "$source/art" ]; then cp "$source"/art/* "$assets/assets/"; fi

    # Plain, dependency-free pack CSS. Paymenter loads the real asset via Vite's manifest.
    digest=$(sha256sum "$theme/css/appearance.css")
    file="assets/appearance-${digest%% *}.css"
    cp "$theme/css/appearance.css" "$assets/$file"
    # A small script of its own, only for how the design looks and moves (docs/theme-contract.md).
    script=
    if [ -f "$source/script.js" ]; then
        mkdir "$theme/js"
        cp "$source/script.js" "$theme/js/script.js"
        digest=$(sha256sum "$theme/js/script.js")
        script="assets/script-${digest%% *}.js"
        cp "$theme/js/script.js" "$assets/$script"
        script=$(printf ',"themes/%s/js/script.js":{"file":"%s","src":"themes/%s/js/script.js","isEntry":true}' "$name" "$script" "$name")
    fi
    printf '{"themes/%s/css/appearance.css":{"file":"%s","src":"themes/%s/css/appearance.css","isEntry":true}%s}\n' "$name" "$file" "$name" "$script" > "$assets/manifest.json"
done
