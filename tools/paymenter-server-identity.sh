#!/bin/sh
# Install the two explicit old-class aliases before any DB-dependent providers.
# Fresh upstream files and previously patched Paywarr files both work.
set -eu
app="${1:?Paymenter directory required}"
root="$(cd "$(dirname "$0")" && pwd)"
boot="$app/bootstrap/app.php"
[ -f "$boot" ] || { echo "Paywarr: missing application bootstrap." >&2; exit 1; }
marker="require_once __DIR__ . '/paywarr-server-identity-aliases.php';"
cp "$root/server-identity-aliases.php" "$app/bootstrap/paywarr-server-identity-aliases.php"
cp "$root/server-identity-migrate.php" "$app/bootstrap/paywarr-server-identity-migrate.php"
if ! grep -Fxq "$marker" "$boot"; then
    tmp="$(mktemp "$boot.paywarr.XXXXXX")"
    trap 'rm -f "$tmp"' EXIT
    cp -p "$boot" "$tmp"
    PAYWARR_MARKER="$marker" awk '
        /^return Application::configure\(/ { print ENVIRON["PAYWARR_MARKER"]; found++ }
        { print }
        END { if (found != 1) exit 1 }
    ' "$boot" > "$tmp"
    php -l "$tmp" >/dev/null
    mv "$tmp" "$boot"
fi

# Previous Paywarr patches are idempotent and already marked; refresh only
# those known native hook files, not arbitrary application/customer data.
for relative in bootstrap/providers.php app/Admin/Resources/ProductResource.php \
    app/Admin/Resources/ServerResource.php app/Admin/Resources/ConfigOptionResource.php \
    app/Providers/Filament/AdminPanelProvider.php app/Providers/Filament/CustomerPanelProvider.php \
    app/Providers/Filament/AppPanelProvider.php app/Providers/Filament/PanelProvider.php; do
    file="$app/$relative"
    [ -f "$file" ] || continue
    if grep -Fq 'Paymenter\Extensions\Servers\Wizarr\' "$file" || grep -Fq "\$isPaywarr = \$name === 'Wizarr'" "$file"; then
        tmp="$(mktemp "$file.paywarr.XXXXXX")"
        trap 'rm -f "$tmp"' EXIT
        cp -p "$file" "$tmp"
        php -r '
            $source = file_get_contents($argv[1]);
            $source = str_replace("Paymenter\\Extensions\\Servers\\Wizarr\\", "Paymenter\\Extensions\\Servers\\Paywarr\\", $source);
            $source = str_replace(["\$isPaywarr = \$name === ".chr(39)."Wizarr".chr(39), "\$serverRecord->extension ?? null) === ".chr(39)."Wizarr".chr(39)],
                ["\$isPaywarr = \$name === ".chr(39)."Paywarr".chr(39), "\$serverRecord->extension ?? null) === ".chr(39)."Paywarr".chr(39)], $source);
            echo $source;
        ' "$file" > "$tmp"
        php -l "$tmp" >/dev/null
        mv "$tmp" "$file"
    fi
done
