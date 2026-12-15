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
cat > "$WORK/check.php" <<'PHP'
<?php
require $argv[1];
$field=gatewayField(array_map(fn($name)=>['name'=>$name],['Stripe','Paypal','PaywarrCrypto','PaywarrBTCPay','PaywarrMoneroPay','Custom']));
$expected=['Stripe'=>'Stripe','Paypal'=>'Paypal','PaywarrMoneroPay'=>'PaywarrMoneroPay','Custom'=>'Custom'];
if ($field->getOptions()!==$expected) throw new RuntimeException('Creation selector offers retired gateways or removed a supported gateway');
foreach (['PaywarrCrypto','PaywarrBTCPay'] as $name) {
    $options=$field->getOptions(new Gateway($name));
    if (($options[$name]??null)!==$name || array_key_exists($name==='PaywarrCrypto'?'PaywarrBTCPay':'PaywarrCrypto',$options)) {
        throw new RuntimeException('Existing retired record cannot be edited safely');
    }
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
