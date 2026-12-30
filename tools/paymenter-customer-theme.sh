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

    # Icon-only controls get a name for screen readers; the texts are Paymenter's own.
    patch_view "$views/services/partials/label.blade.php" '<button wire:click="$set('"'"'editLabel'"'"', true)" class="cursor-pointer">' \
        '        <button type="button" wire:click="$set('"'"'editLabel'"'"', true)" class="cursor-pointer" aria-label="{{ __('"'"'services.label_modal_title'"'"') }}">' \
        "aria-label=\"{{ __('services.label_modal_title') }}\""
    for channel in mail:email in_app:in_app; do
        patch_view "$views/client/account/notifications.blade.php" 'wire:model.defer="preferences.{{ $notification->key }}.'"${channel%%:*}"'_enabled" />' \
            '                                    :aria-label="__('"'account.${channel#*:}_notifications'"') . '"': '"' . $notification->name"
                                    wire:model.defer="preferences.{{ $notification->key }}.'"${channel%%:*}"'_enabled" />' \
            ":aria-label=\"__('account.${channel#*:}_notifications')"
    done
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

# Separate markers allow upgrades from the first feedback patch.
patch_view "$component" 'public function processPayment()' \
    '    /* Paywarr payment selection reset */
    public function updatedSelectedMethod()
    {
        $this->resetValidation("selectedMethod");
    }

    public function processPayment()' 'Paywarr payment selection reset'
patch_view "$component" '$this->addError("selectedMethod", $messages["selectedMethod"][0]);' \
    '            $this->addError("selectedMethod", $messages["selectedMethod"][0]);
            /* Paywarr payment error focus */
            $this->dispatch("paywarr-payment-error");' 'Paywarr payment error focus'
grep -Fq 'Paywarr payment selection reset' "$component" || exit 1
grep -Fq 'Paywarr payment error focus' "$component" || exit 1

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
    # Network/mode comes from the gateway policy, never from the configurable display name.
    # These anchors are identical on the two supported Paymenter versions.
    if grep -Fq '@foreach($this->gateways as $method)' "$view"; then
        patch_view "$view" '@foreach($this->gateways as $method)' \
            '            @foreach($this->gateways as $method)
            {{-- Paywarr gateway network identity --}}
            @php($pwGatewayMode = class_exists(\Paymenter\Extensions\Gateways\PaywarrCrypto\GatewayMode::class) ? \Paymenter\Extensions\Gateways\PaywarrCrypto\GatewayMode::describe($method) : null)' \
            'Paywarr gateway network identity'
        patch_view "$view" '@if($method->meta?->icon)' \
            '                        {{-- Paywarr gateway currency icon --}}
                        @if(($pwGatewayMode["coin"] ?? null) === "BTC")
                        <x-ri-bit-coin-fill class="size-5 text-primary" aria-hidden="true" />
                        @elseif(($pwGatewayMode["coin"] ?? null) === "XMR")
                        <span class="text-xs font-semibold text-primary" aria-hidden="true">XMR</span>
                        @elseif($method->meta?->icon)' 'Paywarr gateway currency icon'
        patch_view "$view" '<p class="font-medium">{{ $method->name }}</p>' \
            '                        @if($pwGatewayMode)
                            <p data-paywarr-gateway-mode="{{ $pwGatewayMode["mode"] }}" data-paywarr-gateway-coin="{{ $pwGatewayMode["coin"] }}" class="font-medium break-words">{{ $pwGatewayMode["label"] }}</p>
                            @if($method->name !== $pwGatewayMode["label"])
                                <p class="text-sm break-words">{{ __("Gateway name: :name", ["name" => $method->name]) }}</p>
                            @endif
                        @else
                            <p class="font-medium">{{ $method->name }}</p>
                        @endif' 'data-paywarr-gateway-mode'
        patch_view "$view" '<p class="text-sm text-base/50">{{ __('"'"'invoices.one_time_payment'"'"') }}</p>' \
            '                        {{-- Paywarr gateway payment effect --}}
                        <p class="text-sm {{ $pwGatewayMode ? "text-base" : "text-base/50" }}">{{ $pwGatewayMode["effect"] ?? __("invoices.one_time_payment") }}</p>' 'Paywarr gateway payment effect'
        # Known crypto entries get an explicit network/effect; ordinary methods retain their name.
        grep -Fq 'data-paywarr-gateway-mode' "$view" || exit 1
        grep -Fq 'Paywarr gateway payment effect' "$view" || exit 1
    fi
    # Upgrade existing installed views as well as clean builds.
    patch_view "$view" '<p role="alert" class="mb-3 text-sm text-error">{{ $message }}</p>' \
        '            <div data-paywarr-payment-error role="alert" tabindex="-1"
                x-data x-init="$nextTick(() => $el.focus())"
                x-on:paywarr-payment-error.window="$nextTick(() => $el.focus())"
                class="mb-3 rounded-lg border border-neutral bg-background-secondary p-3 text-sm text-base break-words">
                <p class="font-medium">{{ $message }}</p>
                <p class="mt-2">{{ __("If you have already sent a payment, do not send another. Contact support with the reference below.") }}</p>
                <p class="mt-2 font-medium">{{ __("Support reference: Invoice :invoice", ["invoice" => $invoice->getRouteKey()]) }}</p>
            </div>' 'data-paywarr-payment-error'
    # Native radio controls share the existing Livewire selection property. Replace
    # only the known Paymenter card structure, atomically, on fresh or patched views.
    if grep -Fq 'wire:click="$set('"'"'selectedMethod'"'"',' "$view" && ! grep -Fq 'data-paywarr-payment-choice' "$view"; then
        tmp=$(mktemp "$view.paywarr.XXXXXX")
        cp -p "$view" "$tmp"
        if awk '
            { lines[NR]=$0 }
            END {
                for (i=1;i<=NR;i++) {
                    line=lines[i]
                    if (index(line,"<div wire:click=") && index(line,"selectedMethod")) {
                        if (active) exit 1
                        match(line,/^[[:space:]]*/); indent=substr(line,1,RLENGTH)
                        if (index(line,"gateway-")) {
                            value="gateway-{{ $method->id }}"
                            checked="$selectedMethod === \"gateway-\" . $method->id"
                        } else if (index(line,"$method->ulid")) {
                            value="{{ $method->ulid }}"
                            checked="$selectedMethod === $method->ulid"
                        } else if (index(line,"credit")) {
                            value="credit"
                            checked="$selectedMethod === \"credit\""
                        } else exit 1
                        print indent "<label data-paywarr-payment-choice"
                        active=1; indicator=0; changed++; continue
                    }
                    if (active && line==indent "</div>") {
                        if (!indicator) exit 1
                        print indent "</label>"; active=0; continue
                    }
                    if (active && line==indent "    <div" && index(lines[i+1],"size-5 rounded-full")) {
                        print indent "    <input type=\"radio\" name=\"paywarr-payment-method\""
                        print indent "        value=\"" value "\" wire:model.live=\"selectedMethod\""
                        print indent "        @checked(" checked ") wire:loading.attr=\"disabled\" wire:target=\"processPayment\""
                        print indent "        class=\"size-5 shrink-0 text-primary\" />"
                        while (++i<=NR && lines[i]!=indent "    </div>") {}
                        if (i>NR) exit 1
                        indicator=1; continue
                    }
                    print line
                }
                if (active || !changed) exit 1
            }
        ' "$view" > "$tmp"; then
            mv "$tmp" "$view"
        else
            rm -f "$tmp"
            echo "Paywarr: unsupported native payment choice structure in $view." >&2
            exit 1
        fi
    fi

done
