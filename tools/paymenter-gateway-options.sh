#!/bin/sh
# Preserve historical reconciliation but do not offer retired gateways for new records.
set -eu
[ "$#" -eq 1 ] || { echo 'Paymenter directory required' >&2; exit 1; }
resource="$1/app/Admin/Resources/GatewayResource.php"
[ -f "$resource" ] || { echo 'Paywarr: GatewayResource.php not found.' >&2; exit 1; }

marker='/* Paywarr retired gateway options */'
if grep -Fq "$marker" "$resource"; then
    # An earlier Paywarr hid BTCPay here too; it is a supported gateway again.
    sed -i "s/in_array(\$name, \['PaywarrCrypto', 'PaywarrBTCPay'\], true)/\$name === 'PaywarrCrypto'/" "$resource"
    exit 0
fi
tmp=$(mktemp "$resource.paywarr.XXXXXX")
trap 'rm -f "$tmp"' EXIT
cp -p "$resource" "$tmp"

if awk '
    /^[[:space:]]*->options\(array_combine\([[:space:]]*$/ {
        if (getline keys != 1 || keys !~ /array_column\(\$gateways, \047name\047\),[[:space:]]*$/ ||
            getline labels != 1 || labels !~ /array_column\(\$gateways, \047name\047\)[[:space:]]*$/ ||
            getline closing != 1 || closing !~ /^[[:space:]]*\)\)[[:space:]]*$/) exit 1
        print "                    /* Paywarr retired gateway options */"
        print "                    ->options(static function (?Gateway $record = null) use ($gateways): array {"
        print "                        $options = [];"
        print "                        foreach ($gateways as $gateway) {"
        print "                            $name = $gateway[\047name\047];"
        print "                            if ($name === \047PaywarrCrypto\047 && $record?->extension !== $name) {"
        print "                                continue;"
        print "                            }"
        print "                            $options[$name] = $name;"
        print "                        }"
        print "                        return $options;"
        print "                    })"
        changed++
        next
    }
    { print }
    END { if (changed != 1) exit 1 }
' "$resource" > "$tmp"; then
    mv "$tmp" "$resource"
else
    echo 'Paywarr: unsupported GatewayResource form; retired gateways could not be hidden.' >&2
    exit 1
fi
