#!/bin/sh
# Integrate Paywarr's customer dashboard shortcut and mobile navigation with Paymenter's default theme.
set -eu

patch_view() {
    view=$1
    anchor=$2
    replacement=$3
    marker=${4:-'Paywarr customer theme'}
    [ -f "$view" ] || return 0
    grep -Fq -- "$marker" "$view" && return 0

    tmp=$(mktemp "$view.paywarr.XXXXXX")
    cp -p "$view" "$tmp"
    if PAYWARR_THEME_REPLACEMENT="$replacement" awk -v anchor="$anchor" '
        index($0, anchor) { print ENVIRON["PAYWARR_THEME_REPLACEMENT"]; changed++; next }
        { print }
        END { if (changed != 1) exit 1 }
    ' "$view" > "$tmp"; then
        mv "$tmp" "$view"
    else
        rm -f "$tmp"
        echo "Paywarr: could not update the customer theme in $view." >&2
    fi
}

for theme in "${1:?Paymenter directory required}"/themes/default "$1"/themes_default/default; do
    views="$theme/views"
    patch_view "$views/dashboard.blade.php" 'grid grid-cols-1 md:grid-cols-2 gap-12 mt-8 items-start' \
        '    {{-- Paywarr customer theme --}}
    {!! hook("pages.dashboard.requests") !!}
    <div class="grid grid-cols-1 md:grid-cols-2 gap-12 mt-8 items-start">'

    patch_view "$views/components/navigation/index.blade.php" '<x-navigation.sidebar-links />' \
        '                            {{-- Paywarr customer theme --}}
                            <x-navigation.sidebar-links :mobile="true" />'

    patch_view "$views/components/navigation/sidebar-links.blade.php" 'lg:px-4 lg:py-6 flex flex-col gap-2' \
        '{{-- Paywarr customer theme --}}
@props(["mobile" => false])
@php($mainUrls = $mobile ? array_column(\App\Classes\Navigation::getLinks(), "url") : [])
<div class="lg:px-4 lg:py-6 flex flex-col gap-2">'
    patch_view "$views/components/navigation/sidebar-links.blade.php" 'Navigation::getDashboardLinks() as $nav)' \
        '        @foreach (\App\Classes\Navigation::getDashboardLinks() as $nav)
        {{-- Paywarr customer theme: repeated destinations --}}
        @continue(empty($nav["children"]) && isset($nav["url"]) && in_array($nav["url"], $mainUrls, true))' \
        'Paywarr customer theme: repeated destinations'
done

# Native invoice checkout: a gateway validation failure must be visible even for
# themes that do not render Livewire's validation bag. Keep other exceptions native.
component="$1/app/Livewire/Invoices/Show.php"
[ -f "$component" ] || { echo 'Paywarr: native invoice component not found.' >&2; exit 1; }
patch_view "$component" '$this->pay = ExtensionHelper::pay(Gateway::where(' \
    '        /* Paywarr gateway validation feedback */
        $this->resetValidation("selectedMethod");
        try {
            $this->pay = ExtensionHelper::pay(Gateway::where("id", $methodId)->first(), $this->invoice);
        } catch (\Illuminate\Validation\ValidationException $e) {
            $messages = $e->errors();
            if (!isset($messages["selectedMethod"][0])) {
                throw $e;
            }
            $this->addError("selectedMethod", $messages["selectedMethod"][0]);

            return $this->notify($messages["selectedMethod"][0], "error");
        }' 'Paywarr gateway validation feedback'
grep -Fq 'Paywarr gateway validation feedback' "$component" || exit 1

for theme in "$1"/themes/* "$1"/themes_default/*; do
    view="$theme/views/invoices/partials/payment-options.blade.php"
    [ -f "$view" ] || continue
    patch_view "$view" '<x-button.primary class="w-full" wire:click="processPayment" wire:loading.attr="disabled"' \
        '        {{-- Paywarr gateway validation feedback --}}
        @error("selectedMethod")
            <p role="alert" class="mb-3 text-sm text-error">{{ $message }}</p>
        @enderror
        <x-button.primary class="w-full" wire:click="processPayment" wire:loading.attr="disabled"' \
        'Paywarr gateway validation feedback'
done
