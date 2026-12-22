#!/usr/bin/env bash
# Real Paymenter and database, simulated Bitcart via Laravel's HTTP fake.
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/../../.." && pwd)"
HERE="$ROOT/tests/crypto/integration"
IMAGE="${1:-ghcr.io/lolles1911/paywarr:latest}"
DB="${DB:-sqlite}"
NAME="crypto-it-$$"
cleanup() {
  local rc=$?
  if (( rc != 0 )); then docker logs --tail 50 "$NAME" >&2 2>&1 || true; fi
  docker rm -f -v "$NAME" "$NAME-db" >/dev/null 2>&1 || true
  docker network rm "$NAME" >/dev/null 2>&1 || true
}
trap cleanup EXIT
docker network create "$NAME" >/dev/null
db=()
if [ "$DB" = mariadb ]; then
  source "$ROOT/tools/ci-pull-image.sh"
  ci_pull_image mariadb:11.4
  docker run -d --name "$NAME-db" --network "$NAME" -e MARIADB_ROOT_PASSWORD=root-pass-it -e MARIADB_DATABASE=paymenter \
    -e MARIADB_USER=paymenter -e MARIADB_PASSWORD=paymenter-pass-it mariadb:11.4 >/dev/null
  for _ in $(seq 1 60); do
    docker exec "$NAME-db" healthcheck.sh --connect --innodb_initialized >/dev/null 2>&1 && break
    sleep 2
  done
  db=(-e DB_HOST="$NAME-db" -e DB_DATABASE=paymenter -e DB_USERNAME=paymenter -e DB_PASSWORD=paymenter-pass-it)
fi
docker run -d --entrypoint /bin/ash -e PAYWARR_IDENTITY_FIXTURE=1 -v "$ROOT:/pw-source:ro" --name "$NAME" --network "$NAME" --network-alias wallet-digest-it -e APP_URL=https://paywarr.example "${db[@]}" \
  -v "$ROOT/extensions/Gateways/PaywarrCrypto:/app/extensions/Gateways/PaywarrCrypto:ro" \
  -v "$ROOT/extensions/Gateways/PaywarrBTCPay:/app/extensions/Gateways/PaywarrBTCPay:ro" \
  -v "$ROOT/extensions/Gateways/PaywarrMoneroPay:/app/extensions/Gateways/PaywarrMoneroPay:ro" \
  -v "$ROOT/tools/crypto-invoice-evidence.php:/crypto-invoice-evidence.php:ro" \
  -v "$HERE:/it:ro" "$IMAGE" /pw-source/tests/identity-fixture-entrypoint.sh >/dev/null
for _ in $(seq 1 90); do
  docker exec "$NAME" paywarr-healthcheck >/dev/null 2>&1 && break
  sleep 2
done
docker exec "$NAME" paywarr-healthcheck >/dev/null
# Verify the patch against the actual Paymenter source in this disposable image.
docker cp "$ROOT/tools/paymenter-monero-form.php" "$NAME:/tmp/paymenter-monero-form.php"
docker exec "$NAME" php /tmp/paymenter-monero-form.php /app
docker exec "$NAME" php -l /app/app/Admin/Resources/GatewayResource.php
docker exec "$NAME" php -l /app/app/Admin/Resources/GatewayResource/Pages/CreateGateway.php
docker exec "$NAME" php -l /app/app/Admin/Resources/GatewayResource/Pages/EditGateway.php
# Stop background workers; the reservation test uses two independent DB connections.
docker exec "$NAME" supervisorctl -c /etc/supervisord.conf stop scheduler queue-worker
artisan() { docker exec -w /app "$NAME" sh -ec '. /usr/local/bin/paywarr-env; exec su-exec nginx php artisan "$@"' artisan "$@"; }
artisan migrate --path=extensions/Gateways/PaywarrCrypto/migrations --force
artisan migrate --path=extensions/Gateways/PaywarrBTCPay/migrations --force
artisan migrate --path=extensions/Gateways/PaywarrMoneroPay/migrations --force
docker exec -d "$NAME" php -S 0.0.0.0:28081 /it/digest-fixture.php
for _ in $(seq 1 20); do
  if docker exec "$NAME" php -r '$s=@fsockopen("wallet-digest-it",28081); if (!$s) exit(1); fclose($s);' ; then break; fi
  sleep 1
done
out="$(artisan tinker --execute='require "/it/checkout.php"; require "/it/moneropay.php"; require "/it/moneropay-live.php"; require "/it/moneropay-sandbox.php"; require "/it/moneropay-config.php"; require "/it/moneropay-native-form.php"; require "/it/navigation.php"; require "/it/btcpay.php"; require "/it/btcpay-readiness.php"; require "/it/gateway-modes.php"; require "/it/moneropay-digest.php"; require "/it/moneropay-throttle.php";' 2>&1)"
printf '%s\n' "$out"
grep -qx 'CRYPTO-INTEGRATION-OK' <<<"$out"
grep -qx 'BTCPAY-INTEGRATION-OK' <<<"$out"
grep -qx 'BTCPAY-AUTOMATIC-INTEGRATION-OK' <<<"$out"
grep -qx 'BTCPAY-READINESS-INTEGRATION-OK' <<<"$out"
grep -qx 'CRYPTO-GATEWAY-MODES-INTEGRATION-OK' <<<"$out"

grep -qx 'MONEROPAY-STAGENET-INTEGRATION-OK' <<<"$out"

grep -qx 'MONEROPAY-NATIVE-CREDIT-INTEGRATION-OK' <<<"$out"

grep -qx 'MONEROPAY-CONFIG-INTEGRATION-OK' <<<"$out"

grep -qx 'MONEROPAY-NATIVE-FORM-INTEGRATION-OK' <<<"$out"

grep -qx 'CRYPTO-NAVIGATION-INTEGRATION-OK' <<<"$out"

grep -qx 'MONEROPAY-DIGEST-INTEGRATION-OK' <<<"$out"

grep -qx 'MONEROPAY-THROTTLE-INTEGRATION-OK' <<<"$out"

grep -qx 'MONEROPAY-SANDBOX-INTEGRATION-OK' <<<"$out"

grep -qx 'CRYPTO-RESERVATION-RACE-OK' <<<"$out"
