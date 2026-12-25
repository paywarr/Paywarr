#!/usr/bin/env bash
# Real Paymenter properties table; this does not enable Access Control.
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/../../.." && pwd)"
IMAGE="${1:-ghcr.io/paywarr/paywarr:2.29.0}"
DB="${DB:-sqlite}"
NAME="admission-it-$$"
cleanup() {
  local rc=$?
  if (( rc != 0 )); then
    docker logs --tail 50 "$NAME" >&2 2>&1 || true
    # The application's own errors (disposable test data only), first lines of each entry.
    docker exec "$NAME" sh -c 'cat /app/storage/logs/*.log 2>/dev/null' 2>/dev/null | grep -E '^\[[0-9]{4}-|^#[0-9] ' | tail -n 40 | cut -c1-400 >&2 || true
  fi
  docker rm -f -v "$NAME" "$NAME-db" >/dev/null 2>&1 || true
  docker network rm "$NAME" >/dev/null 2>&1 || true
  [ -z "${WORK:-}" ] || rm -rf "$WORK"
}
trap cleanup EXIT
docker network create "$NAME" >/dev/null
WORK="$(mktemp -d)"
chmod -R a+rX "$WORK"
db=()
source "$ROOT/tools/ci-pull-image.sh"
ci_pull_image "$IMAGE"
if [ "$DB" = mariadb ]; then
  ci_pull_image mariadb:11.4
  docker run -d --name "$NAME-db" --network "$NAME" -e MARIADB_ROOT_PASSWORD=root-pass-it -e MARIADB_DATABASE=paymenter \
    -e MARIADB_USER=paymenter -e MARIADB_PASSWORD=paymenter-pass-it mariadb:11.4 >/dev/null
  for _ in $(seq 1 60); do
    docker exec "$NAME-db" healthcheck.sh --connect --innodb_initialized >/dev/null 2>&1 && break
    sleep 2
  done
  docker exec "$NAME-db" healthcheck.sh --connect --innodb_initialized
  db=(-e DB_HOST="$NAME-db" -e DB_DATABASE=paymenter -e DB_USERNAME=paymenter -e DB_PASSWORD=paymenter-pass-it)
elif [ "$DB" != sqlite ]; then
  echo 'Unknown database fixture' >&2
  exit 2
fi
base="https://admission.example"
ports=()
if [[ "${PORTAL_BROWSER:-0}" == 1 ]]; then
  base="http://127.0.0.1:8898"
  ports=(-p "127.0.0.1:8898:80")
fi
docker run -d --entrypoint /bin/ash -e PAYWARR_IDENTITY_FIXTURE=1 -v "$ROOT:/pw-source:ro" --name "$NAME" --network "$NAME" "${ports[@]}" -e APP_URL="$base" "${db[@]}" \
  -v "$ROOT/themes/paywarr:/app/themes/paywarr:ro" \
  -v "$ROOT/extensions/Gateways/PaywarrCrypto:/app/extensions/Gateways/PaywarrCrypto:ro" \
  -v "$ROOT/extensions/Gateways/PaywarrBTCPay:/app/extensions/Gateways/PaywarrBTCPay:ro" \
  -v "$ROOT/extensions/Gateways/PaywarrMoneroPay:/app/extensions/Gateways/PaywarrMoneroPay:ro" \
  -v "$ROOT/tests/access-control/integration:/it:ro" "$IMAGE" /pw-source/tests/identity-fixture-entrypoint.sh >/dev/null
for _ in $(seq 1 90); do
  docker exec "$NAME" paywarr-healthcheck >/dev/null 2>&1 && break
  sleep 2
done
docker exec "$NAME" paywarr-healthcheck >/dev/null
# Quiesce unrelated writers for this sequential stale-snapshot fixture.
docker exec "$NAME" supervisorctl -c /etc/supervisord.conf stop scheduler queue-worker
# This checkout's additive seat tables (the pinned image predates them; its entrypoint runs them from now on).
docker exec -w /app "$NAME" sh -ec '. /usr/local/bin/paywarr-env; exec su-exec nginx php artisan migrate --path=extensions/Servers/Paywarr/migrations --force'
for gateway in PaywarrCrypto PaywarrBTCPay PaywarrMoneroPay; do
  docker exec -w /app "$NAME" sh -ec ". /usr/local/bin/paywarr-env; exec su-exec nginx php artisan migrate --path=extensions/Gateways/$gateway/migrations --force"
done
out="$(docker exec -w /app "$NAME" sh -ec '. /usr/local/bin/paywarr-env; exec su-exec nginx php artisan tinker --execute="require \"/it/sqlite-lock.php\";"' 2>&1)"
printf '%s\n' "$out"
grep -qx 'SQLITE-LOCK-INTEGRATION-OK' <<<"$out"
out="$(docker exec -w /app "$NAME" sh -ec '. /usr/local/bin/paywarr-env; exec su-exec nginx php artisan tinker --execute="require \"/it/check.php\"; require \"/it/onboarding.php\";"' 2>&1)"
printf '%s\n' "$out"
grep -qx 'ADMISSION-STORAGE-INTEGRATION-OK' <<<"$out"
grep -qx 'ADMISSION-ONBOARDING-INTEGRATION-OK' <<<"$out"
out="$(docker exec -w /app "$NAME" sh -ec '. /usr/local/bin/paywarr-env; exec su-exec nginx php artisan tinker --execute="require \"/it/enforce.php\";"' 2>&1)"
printf '%s\n' "$out"
grep -qx 'ADMISSION-ENFORCEMENT-INTEGRATION-OK' <<<"$out"
out="$(docker exec -w /app "$NAME" sh -ec '. /usr/local/bin/paywarr-env; exec su-exec nginx php artisan tinker --execute="require \"/it/seats.php\";"' 2>&1)"
printf '%s\n' "$out"
grep -qx 'ADMISSION-SEATS-INTEGRATION-OK' <<<"$out"
out="$(docker exec -w /app "$NAME" sh -ec '. /usr/local/bin/paywarr-env; exec su-exec nginx php artisan tinker --execute="require \"/it/payments.php\";"' 2>&1)"
printf '%s\n' "$out"
grep -qx 'ADMISSION-PAYMENTS-INTEGRATION-OK' <<<"$out"
# Real HTTP through nginx and PHP-FPM, with a configured Wizarr server (Paywarr's routes registered).
out="$(docker exec -w /app "$NAME" sh -ec '. /usr/local/bin/paywarr-env; exec su-exec nginx php artisan tinker --execute="require \"/it/http.php\";"' 2>&1)"
printf '%s\n' "$out"
grep -qx 'ADMISSION-HTTP-INTEGRATION-OK' <<<"$out"
grep -qx 'ADMISSION-PORTAL-INTEGRATION-OK' <<<"$out"
grep -qx 'ADMISSION-ONETIME-INTEGRATION-OK' <<<"$out"
if [[ "${PORTAL_BROWSER:-0}" == 1 ]]; then
  docker exec "$NAME" paywarr-admin Admin Test admin@example.com 'Portal-pass-12345' 1 >/dev/null
  codes="$(docker exec -w /app "$NAME" sh -ec '. /usr/local/bin/paywarr-env; exec su-exec nginx php artisan tinker --execute="require \"/it/browser-setup.php\";"' | tail -n1)"
  read -r code registrationCode <<<"$codes"
  [[ "$code" =~ ^[0-9a-f]{64}$ && "$registrationCode" =~ ^[0-9a-f]{64}$ ]] || { echo 'Browser fixture failed' >&2; exit 1; }
  [ -z "${SHOTS:-}" ] || mkdir -p "$SHOTS"
  IT_CONTAINER="$NAME" TEST_CODE="$code" TEST_REGISTRATION_CODE="$registrationCode" BASE="$base" node "$ROOT/tests/access-control/integration/browser.cjs"
fi
