#!/usr/bin/env bash
# Characterize the native payment error patch on both supported view locations.
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
TMP="$(mktemp -d)"
trap 'rm -rf "$TMP"' EXIT
mkdir -p "$TMP/app/Livewire/Invoices" "$TMP/themes/default/views/invoices/partials" "$TMP/themes_default/default/views/invoices/partials"
cat > "$TMP/app/Livewire/Invoices/Show.php" <<'PHP'
<?php
class Show {
    public function processPayment()
    {
        $this->payWithMethod(1);
    }
    private function payWithMethod($methodId)
    {
        $this->pay = ExtensionHelper::pay(Gateway::where('id', $methodId)->first(), $this->invoice);
    }
}
PHP
for dir in "$TMP/themes/default" "$TMP/themes_default/default"; do
  cat > "$dir/views/invoices/partials/payment-options.blade.php" <<'BLADE'
@foreach($this->gateways as $method)
    @if($method->meta?->icon)
    @endif
    <p class="font-medium">{{ $method->name }}</p>
    <p class="text-sm text-base/50">{{ __('invoices.one_time_payment') }}</p>
@endforeach
<div class="mt-6">
        <x-button.primary class="w-full" wire:click="processPayment" wire:loading.attr="disabled"
            :disabled="!$selectedMethod">
        </x-button.primary>
</div>
BLADE
done
# Repeat on a previously patched installation too.
sh "$ROOT/tools/paymenter-customer-theme.sh" "$TMP"
sh "$ROOT/tools/paymenter-customer-theme.sh" "$TMP"
component="$TMP/app/Livewire/Invoices/Show.php"
test "$(grep -c 'function updatedSelectedMethod' "$component")" = 1
test "$(grep -c 'dispatch("paywarr-payment-error")' "$component")" = 1
for dir in "$TMP/themes/default" "$TMP/themes_default/default"; do
  view="$dir/views/invoices/partials/payment-options.blade.php"
  test "$(grep -c 'data-paywarr-payment-error' "$view")" = 1
  grep -Fq 'role="alert" tabindex="-1"' "$view"
  grep -Fq 'x-init="$nextTick(() => $el.focus())"' "$view"
  grep -Fq 'Support reference: Invoice :invoice' "$view"
  grep -Fq 'wire:loading.attr="disabled"' "$view"
  test "$(grep -c 'data-paywarr-gateway-mode' "$view")" = 1
  grep -Fq 'Paywarr gateway payment effect' "$view"
  grep -Fq 'Paywarr gateway currency icon' "$view"
done
echo 'Native payment feedback patch: focus, reference, selection reset, idempotency OK'
