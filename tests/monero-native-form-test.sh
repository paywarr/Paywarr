#!/usr/bin/env bash
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
WORK="$(mktemp -d)"
trap 'rm -rf "$WORK"' EXIT
RES="$WORK/app/Admin/Resources"
mkdir -p "$RES/GatewayResource/Pages"
cat > "$RES/GatewayResource.php" <<'PHP'
<?php
class GatewayResource {
    public function fields($get) {
        return [
            Grid::make()->schema(fn (Get $get) => ExtensionHelper::getConfigAsInputs('gateway', $get('extension'), $get('settings')))->key('settings'),
        ];
    }
}
PHP
cat > "$RES/GatewayResource/Pages/CreateGateway.php" <<'PHP'
<?php
class CreateGateway {
    protected function handleRecordCreation(array $data): Model
    {
        $data['enabled'] = true;
        return Model::create($data);
    }
}
PHP
cat > "$RES/GatewayResource/Pages/EditGateway.php" <<'PHP'
<?php
class EditGateway {
    protected function mutateFormDataBeforeFill(array $data): array
    {
        return $data;
    }
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        $record->update(Arr::except($data, ['settings']));
        return $record;
    }
}
PHP
php "$ROOT/tools/paymenter-monero-form.php" "$WORK"
grep -Fq "GatewayForm::components()" "$RES/GatewayResource.php"
grep -Fq 'PaywarrBTCPay\GatewayForm::components' "$RES/GatewayResource.php"
grep -Fq "default => ExtensionHelper::getConfigAsInputs" "$RES/GatewayResource.php"
grep -Fq 'GatewayForm::persist(null, $data)' "$RES/GatewayResource/Pages/CreateGateway.php"
grep -Fq 'GatewayForm::fill($data)' "$RES/GatewayResource/Pages/EditGateway.php"
grep -Fq 'GatewayForm::persist($record, $data)' "$RES/GatewayResource/Pages/EditGateway.php"
find "$RES" -name '*.php' -exec php -l {} \;
cp -r "$RES" "$WORK/first"
php "$ROOT/tools/paymenter-monero-form.php" "$WORK"
diff -r "$WORK/first" "$RES"
# Simulate a previous installation with the Monero-only patch already applied.
cat > "$RES/GatewayResource.php" <<'PHP'
<?php
class GatewayResource {
    public function fields($get) {
        return [
            /* Paywarr native MoneroPay form */
                        Grid::make()->schema(fn (Get $get) => $get('extension') === 'PaywarrMoneroPay' ? \Paymenter\Extensions\Gateways\PaywarrMoneroPay\GatewayForm::components() : ExtensionHelper::getConfigAsInputs('gateway', $get('extension'), $get('settings')))->key('settings'),
        ];
    }
}
PHP
php "$ROOT/tools/paymenter-monero-form.php" "$WORK"
diff -r "$WORK/first" "$RES"
echo 'Native crypto form integration contract passed'
