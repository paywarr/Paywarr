#!/usr/bin/env bash
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
WORK="$(mktemp -d)"
trap 'rm -rf "$WORK"' EXIT
RESOURCE="$WORK/app/Admin/Resources/GatewayResource.php"
mkdir -p "$(dirname "$RESOURCE")"
cat > "$RESOURCE" <<'PHP'
<?php
class Gateway {
    public function __construct(public string $extension) {}
}
class Select {
    public mixed $options;
    public function options($options): self { $this->options=$options; return $this; }
    public function getOptions(?Gateway $record=null): array {
        return is_callable($this->options)?($this->options)($record):$this->options;
    }
}
function gatewayField(array $gateways): Select {
    return (new Select())
                    ->options(array_combine(
                        array_column($gateways, 'name'),
                        array_column($gateways, 'name')
                    ))
    ;
}
PHP
HELPER="$WORK/app/Helpers/ExtensionHelper.php"
mkdir -p "$(dirname "$HELPER")"
cat > "$HELPER" <<'PHP'
<?php
class ExtensionHelper {
    public static function getCheckoutGateways() {
        $gateways = [];
        foreach (Gateway::with('settings')->get() as $gateway) {
            $gateways[] = $gateway;
        }
        return $gateways;
    }
    public static function getBillingAgreementGateways() {
        $gateways = [];
        foreach (Gateway::with('settings')->get() as $gateway) {
            $gateways[] = $gateway;
        }
        return $gateways;
    }
}
PHP
cat > "$WORK/check.php" <<'PHP'
<?php
require $argv[1];
$field=gatewayField(array_map(fn($name)=>['name'=>$name],['Stripe','Paypal','PaywarrCrypto','PaywarrBTCPay','PaywarrMoneroPay','Custom']));
$expected=['Stripe'=>'Stripe','Paypal'=>'Paypal','PaywarrBTCPay'=>'PaywarrBTCPay','PaywarrMoneroPay'=>'PaywarrMoneroPay','Custom'=>'Custom'];
if ($field->getOptions()!==$expected) throw new RuntimeException('Creation selector offers retired gateways or removed a supported gateway');
if (($field->getOptions(new Gateway('PaywarrCrypto'))['PaywarrCrypto']??null)!=='PaywarrCrypto') {
    throw new RuntimeException('Existing retired record cannot be edited safely');
}
if ($field->getOptions(new Gateway('Stripe'))!==$expected) throw new RuntimeException('Ordinary edits expose retired gateways');
echo "Gateway selector policy passed\n";
PHP
sh "$ROOT/tools/paymenter-gateway-options.sh" "$WORK"
php -l "$RESOURCE"
php "$WORK/check.php" "$RESOURCE"
cp "$RESOURCE" "$WORK/first.php"
sh "$ROOT/tools/paymenter-gateway-options.sh" "$WORK"
cmp "$RESOURCE" "$WORK/first.php"
# An installation patched by an earlier Paywarr, which hid BTCPay as well, is brought up to date.
sed -i "s/\$name === 'PaywarrCrypto'/in_array(\$name, ['PaywarrCrypto', 'PaywarrBTCPay'], true)/" "$RESOURCE"
! cmp -s "$RESOURCE" "$WORK/first.php"
sh "$ROOT/tools/paymenter-gateway-options.sh" "$WORK"
cmp "$RESOURCE" "$WORK/first.php"
# Both lists leave out what is for staff only, once however often it is patched; an unknown Paymenter is refused.
php -l "$HELPER"
[ "$(grep -Fc 'StaffGateways::hides($gateway)' "$HELPER")" -eq 2 ]
sed -i '/Paywarr staff gateways/d; 0,/Gateway::with/s/Gateway::with/Gateway::query()->with/' "$HELPER"
! sh "$ROOT/tools/paymenter-gateway-options.sh" "$WORK" 2>/dev/null
