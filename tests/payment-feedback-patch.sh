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
<div wire:click="$set('selectedMethod', 'credit')"
    class="flex">
    <div>Credit</div>
    <div
        class="size-5 rounded-full border">
        @if($selectedMethod === 'credit') Selected @endif
    </div>
</div>
@foreach($this->savedPaymentMethods as $method)
<div wire:click="$set('selectedMethod', '{{ $method->ulid }}')"
    class="flex">
    <div>Saved method</div>
    <div
        class="size-5 rounded-full border">
        @if($selectedMethod === $method->ulid) Selected @endif
    </div>
</div>
@endforeach
@foreach($this->gateways as $method)
<div wire:click="$set('selectedMethod', 'gateway-{{ $method->id }}')"
    class="flex">
    <div>
        @if($method->meta?->icon)
        @endif
        <p class="font-medium">{{ $method->name }}</p>
        <p class="text-sm text-base/50">{{ __('invoices.one_time_payment') }}</p>
    </div>
    <div
        class="size-5 rounded-full border">
        @if($selectedMethod === 'gateway-' . $method->id) Selected @endif
    </div>
</div>
@endforeach
<div class="mt-6">
        <x-button.primary class="w-full" wire:click="processPayment" wire:loading.attr="disabled"
            :disabled="!$selectedMethod">
        </x-button.primary>
</div>
BLADE
  mkdir -p "$dir/views/services/partials" "$dir/views/client/account"
  cat > "$dir/views/services/partials/label.blade.php" <<'BLADE'
        <button wire:click="$set('editLabel', true)" class="cursor-pointer">
        </button>
BLADE
  cat > "$dir/views/client/account/notifications.blade.php" <<'BLADE'
                                <x-form.toggle :disabled="!$notification->mail_controllable"
                                    wire:model.defer="preferences.{{ $notification->key }}.mail_enabled" />
                                <x-form.toggle :disabled="!$notification->in_app_controllable"
                                    wire:model.defer="preferences.{{ $notification->key }}.in_app_enabled" />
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
  test "$(grep -c 'data-paywarr-payment-choice' "$view")" = 3
  test "$(grep -c 'type="radio" name="paywarr-payment-method"' "$view")" = 3
  test "$(grep -c 'wire:model.live="selectedMethod"' "$view")" = 3
  test "$(grep -c '</label>' "$view")" = 3
  ! grep -Fq 'wire:click="$set(' "$view"
  # Icon-only controls are named, once, and keep their Livewire binding.
  test "$(grep -c "aria-label=\"{{ __('services.label_modal_title') }}\"" "$dir/views/services/partials/label.blade.php")" = 1
  notifications="$dir/views/client/account/notifications.blade.php"
  test "$(grep -c "email_notifications') . ': ' . \$notification->name\"" "$notifications")" = 1
  test "$(grep -c "in_app_notifications') . ': ' . \$notification->name\"" "$notifications")" = 1
  test "$(grep -c 'wire:model.defer="preferences\.' "$notifications")" = 2
done
echo 'Native payment feedback patch: focus, reference, selection reset, control names, idempotency OK'
