#!/usr/bin/env bash
# The same Paywarr on a newer Paymenter: a shop's database and key opened by the next image (SQLite or MariaDB).
# From an older Paywarr, with rollback: docker/upgrade-test.sh.
set -euo pipefail
BASELINE="${1:?previous image required}"
CANDIDATE="${2:?candidate image required}"
DB="${3:-sqlite}"
[[ "$DB" = sqlite || "$DB" = mariadb ]] || { echo "Unknown database: $DB" >&2; exit 1; }
PORT="${PORT:-8897}"
BASE="http://127.0.0.1:$PORT"
NAME="paywarr-next-$$"
cleanup() {
  docker rm -f -v "$NAME" "$NAME-db" >/dev/null 2>&1 || true
  docker volume rm "$NAME-var" >/dev/null 2>&1 || true
  docker network rm "$NAME" >/dev/null 2>&1 || true
}
trap cleanup EXIT
trap 'echo "Failed at line $LINENO ($DB)." >&2; docker logs --tail 60 "$NAME" >&2 2>&1 || true' ERR

docker network create "$NAME" >/dev/null
docker volume create "$NAME-var" >/dev/null
db=()
if [[ "$DB" = mariadb ]]; then
  docker run -d --name "$NAME-db" --network "$NAME" -e MARIADB_ROOT_PASSWORD=next-root -e MARIADB_DATABASE=paymenter \
    -e MARIADB_USER=paymenter -e MARIADB_PASSWORD=next-db mariadb:11.4 >/dev/null
  for _ in $(seq 1 90); do docker exec "$NAME-db" healthcheck.sh --connect --innodb_initialized >/dev/null 2>&1 && break; sleep 2; done
  docker exec "$NAME-db" healthcheck.sh --connect --innodb_initialized
  db=(-e DB_HOST="$NAME-db" -e DB_DATABASE=paymenter -e DB_USERNAME=paymenter -e DB_PASSWORD=next-db)
fi

start() {
  docker rm -f -v "$NAME" >/dev/null 2>&1 || true
  docker run -d --name "$NAME" --network "$NAME" -p "127.0.0.1:$PORT:80" -e APP_URL="$BASE" -e SITE_NAME='Next test' -e PAYWARR_TEST_WHOAMI=1 \
    "${db[@]}" -v "$NAME-var:/app/var" "$1" >/dev/null
  local code=000
  for _ in $(seq 1 90); do
    code="$(curl -s --noproxy '*' -m 5 -o /dev/null -w '%{http_code}' "$BASE/" || true)"
    if [ "$code" = 200 ]; then return 0; fi
    sleep 2
  done
  echo "The front page answered $code on $1." >&2
  return 1
}
artisan() { docker exec -w /app "$NAME" sh -ec '. /usr/local/bin/paywarr-env; exec su-exec nginx php artisan "$@"' sh "$@"; }

start "$BASELINE"
docker exec "$NAME" paywarr-admin Smoke Test smoke@example.com 'Smoke-pass-12345' 1 >/dev/null
artisan tinker --execute='\App\Models\Setting::updateOrCreate(["key" => "next_fixture", "settingable_type" => null], ["value" => \Illuminate\Support\Facades\Crypt::encryptString("kept")]);' >/dev/null
start "$CANDIDATE"
test "$(artisan tinker --execute='echo \Illuminate\Support\Facades\Crypt::decryptString(\App\Models\Setting::whereNull("settingable_type")->where("key", "next_fixture")->value("value"));' | tail -n 1)" = kept
# Nothing left to migrate: "--pending=1" ends with an error when something is.
artisan migrate:status --pending=1 >/dev/null
BASE="$BASE" node "$(dirname "$0")/upgrade-test.cjs"
echo "$DB: the shop opens on the next Paymenter with its key, settings and admin sign-in."
