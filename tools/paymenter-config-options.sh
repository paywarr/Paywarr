#!/bin/sh
# Paywarr's list of variables, and what each takes, in Paymenter's configurable option fields.
set -eu
resource="${1:?Paymenter directory required}/app/Admin/Resources/ConfigOptionResource.php"
[ -f "$resource" ] || exit 0

if grep -Fq '/* Paywarr option variables */' "$resource"; then
    exit 0
fi

tmp=$(mktemp "$resource.paywarr.XXXXXX")
trap 'rm -f "$tmp"' EXIT
cp -p "$resource" "$tmp"

if awk '
    # What this script added before 2.29.
    /\/\* Paywarr request package controls \*\// { older = 1; next }
    older && /->live\(onBlur: true\)/ { older = 0; next }
    /Paywarr\\Admin\\RequestOptionFields/ { next }
    /^[[:space:]]*TextInput::make\(\047env_variable\047\)[[:space:]]*$/ {
        helper = "\\Paymenter\\Extensions\\Servers\\Paywarr\\Admin\\OptionVariables"
        pending = 1
        if (!fields) {
            match($0, /^[[:space:]]*/)
            indent = substr($0, 1, RLENGTH)
            print indent "/* Paywarr option variables */"
            print indent "...(class_exists(" helper "::class) ? [" helper "::picker()] : []),"
        }
    }
    { print }
    pending && /->label\(\047Environment Variable\047\)/ {
        match($0, /^[[:space:]]*/)
        print substr($0, 1, RLENGTH) "->when(class_exists(" helper "::class), fn ($field) => " helper "::" (++fields == 1 ? "name" : "value") "($field))"
        pending = 0
    }
    END { if (fields != 2 || pending) exit 1 }
' "$resource" > "$tmp"; then
    mv "$tmp" "$resource"
else
    echo 'Paywarr: Paymenter uses a different Config Options form. Its fields were kept.' >&2
fi
