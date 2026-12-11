#!/usr/bin/env bash
# Recreate an existing installation, then restore its pre-upgrade backup (SQLite or MariaDB).
set -euo pipefail
umask 077

BASELINE="${1:?previous image required}"
CANDIDATE="${2:?candidate image required}"
DB="${3:-sqlite}"
[[ "$DB" = sqlite || "$DB" = mariadb ]] || { echo "Unknown database: $DB" >&2; exit 1; }
PORT="${PORT:-8898}"
BASE="http://127.0.0.1:$PORT"
NAME="paywarr-upgrade-$$"
WORK="$(mktemp -d)"
VOLUMES=()
NET="$NAME-net"
DB_IMAGE=mariadb:11.4

cleanup() {
  docker rm -f -v "$NAME" "$NAME-db-live" "$NAME-db-restore" >/dev/null 2>&1 || true
  docker network rm "$NET" >/dev/null 2>&1 || true
  if ((${#VOLUMES[@]})); then docker volume rm "${VOLUMES[@]}" >/dev/null 2>&1 || true; fi
  rm -rf "$WORK"
}
trap cleanup EXIT

start_db() {
  local data=$1
  docker run -d --name "$NAME-db-$data" --network "$NET" \
    -e MARIADB_ROOT_PASSWORD=upgrade-root -e MARIADB_DATABASE=paymenter \
    -e MARIADB_USER=paymenter -e MARIADB_PASSWORD=upgrade-db "$DB_IMAGE" >/dev/null
  for _ in $(seq 1 90); do
    if docker exec "$NAME-db-$data" healthcheck.sh --connect --innodb_initialized >/dev/null 2>&1; then return 0; fi
    sleep 2
  done
  docker logs "$NAME-db-$data" >&2
  return 1
}

create_volumes() {
  for part in var uploads theme assets; do
    VOLUMES+=("$NAME-$1-$part")
    docker volume create "$NAME-$1-$part" >/dev/null
  done
}

start() {
  local image=$1 data=$2 code=000
  local dbargs=()
  if [[ "$DB" = mariadb ]]; then
    dbargs=(--network "$NET" -e DB_HOST="$NAME-db-$data" -e DB_DATABASE=paymenter -e DB_USERNAME=paymenter -e DB_PASSWORD=upgrade-db)
  fi
  docker run -d --name "$NAME" -p "127.0.0.1:$PORT:80" -e APP_URL="$BASE" -e SITE_NAME='Upgrade test' -e PAYWARR_TEST_WHOAMI=1 "${dbargs[@]}" \
    -v "$NAME-$data-var:/app/var" -v "$NAME-$data-uploads:/app/storage/app/public" \
    -v "$NAME-$data-theme:/app/themes/paywarr-upgrade" -v "$NAME-$data-assets:/app/public/paywarr-upgrade" "$image" >/dev/null
  for _ in $(seq 1 60); do
    code="$(curl -s --noproxy '*' -m 5 -o /dev/null -w '%{http_code}' "$BASE/" || true)"
    if [ "$code" = 200 ]; then return 0; fi
    sleep 2
  done
  docker logs "$NAME" 2>&1 | tail -40
  echo "The front page answered $code on $image." >&2
  return 1
}

artisan() {
  docker exec -w /app "$NAME" sh -ec '. /usr/local/bin/paywarr-env; exec su-exec nginx php artisan "$@"' sh "$@"
}

counts() {
  artisan tinker --execute='echo implode(",", [\App\Models\User::count(), \App\Models\Role::count(), \App\Models\Order::count(), \App\Models\Service::count(), \App\Models\Invoice::count()]);'
}

verify() {
  local phase=$1
  curl --noproxy '*' -fsS "$BASE/" > "$WORK/home.html"
  grep -Fq 'paywarr-upgrade-theme-marker' "$WORK/home.html"
  test "$(curl --noproxy '*' -fsS "$BASE/storage/upgrade-fixture.txt")" = 'paywarr-upload'
  test "$(artisan tinker --execute='echo \Illuminate\Support\Facades\Crypt::decryptString(\App\Models\Setting::whereNull("settingable_type")->where("key", "upgrade_fixture")->value("value"));')" = 'paywarr-secret'
  # Accounts that share an address apart from case (possible on SQLite before 2.11.1) stay exactly as they were.
  local expected='pair@example.com,Pair@Example.com'
  if [[ "$DB" = mariadb ]]; then expected='pair@example.com,pair2@example.com'; fi
  test "$(artisan tinker --execute='echo \App\Models\User::where("first_name", "Pair")->orderBy("id")->pluck("email")->implode(",");')" = "$expected"
  # Users, roles, orders, services and invoices: as many as before.
  test "$(counts)" = "$(cat "$WORK/counts")"
  BASE="$BASE" node "$(dirname "$0")/upgrade-test.cjs"
  echo "$phase: admin login (as the admin), decryption key, upload, custom theme and existing accounts verified."
}

if [[ "$DB" = mariadb ]]; then
  source "$(dirname "$0")/../tools/ci-pull-image.sh"
  ci_pull_image "$DB_IMAGE"
  docker network create "$NET" >/dev/null
  start_db live
fi
create_volumes live
create_volumes restore
start "$BASELINE" live
docker exec "$NAME" paywarr-admin Smoke Test smoke@example.com 'Smoke-pass-12345' 1 >/dev/null
docker exec "$NAME" sh -ec '
  cp -R /app/themes/default/. /app/themes/paywarr-upgrade/
  cp -R /app/public/default/. /app/public/paywarr-upgrade/
  sed -i "s|themes/default/|themes/paywarr-upgrade/|g" /app/public/paywarr-upgrade/manifest.json
  echo "<!-- paywarr-upgrade-theme-marker -->" >> /app/themes/paywarr-upgrade/views/home.blade.php
  echo paywarr-upload > /app/storage/app/public/upgrade-fixture.txt
'
artisan tinker --execute='
\App\Models\Setting::updateOrCreate(["key" => "theme", "settingable_type" => null], ["value" => "paywarr-upgrade"]);
\App\Models\Setting::updateOrCreate(["key" => "upgrade_fixture", "settingable_type" => null], ["value" => \Illuminate\Support\Facades\Crypt::encryptString("paywarr-secret")]);
foreach (["pair@example.com", config("database.default") === "sqlite" ? "Pair@Example.com" : "pair2@example.com"] as $e) { \Illuminate\Support\Facades\DB::table("users")->insert(["first_name" => "Pair", "last_name" => "X", "email" => $e, "password" => \Illuminate\Support\Facades\Hash::make("Pair-pass-12345"), "created_at" => now(), "updated_at" => now()]); }
\App\Models\Role::create(["name" => "Upgrade reader", "permissions" => ["admin.services.viewAny"]]);
\Illuminate\Support\Facades\Cache::forget("settings");'
counts > "$WORK/counts"
verify Baseline

# Stop the application before copying DB, key and persisted files together.
docker stop "$NAME" >/dev/null
docker rm -v "$NAME" >/dev/null
if [[ "$DB" = mariadb ]]; then
  docker exec "$NAME-db-live" mariadb-dump -uroot -pupgrade-root --single-transaction --routines --events --databases paymenter > "$WORK/before-upgrade.sql"
  test -s "$WORK/before-upgrade.sql"
fi
docker run --rm --entrypoint tar \
  -v "$NAME-live-var:/backup/var:ro" -v "$NAME-live-uploads:/backup/uploads:ro" \
  -v "$NAME-live-theme:/backup/theme:ro" -v "$NAME-live-assets:/backup/assets:ro" \
  "$BASELINE" -czf - -C /backup var uploads theme assets > "$WORK/before-upgrade.tar.gz"

start "$CANDIDATE" live
verify Upgrade
# A restart of the same container keeps everything too.
docker restart "$NAME" >/dev/null
for _ in $(seq 1 60); do
  [ "$(curl -s --noproxy '*' -m 5 -o /dev/null -w '%{http_code}' "$BASE/" || true)" = 200 ] && break
  sleep 2
done
verify Restart
# Deliberate post-backup change must not survive rollback.
artisan tinker --execute='\App\Models\Setting::updateOrCreate(["key" => "upgrade_fixture"], ["value" => \Illuminate\Support\Facades\Crypt::encryptString("post-backup-change")]);'
docker stop "$NAME" >/dev/null
docker rm -v "$NAME" >/dev/null

docker run --rm -i --entrypoint tar \
  -v "$NAME-restore-var:/backup/var" -v "$NAME-restore-uploads:/backup/uploads" \
  -v "$NAME-restore-theme:/backup/theme" -v "$NAME-restore-assets:/backup/assets" \
  "$BASELINE" -xzf - -C /backup < "$WORK/before-upgrade.tar.gz"
if [[ "$DB" = mariadb ]]; then
  start_db restore
  docker exec -i "$NAME-db-restore" mariadb -uroot -pupgrade-root < "$WORK/before-upgrade.sql"
fi
start "$BASELINE" restore
verify Restore
echo "$DB upgrade and isolated rollback passed."
