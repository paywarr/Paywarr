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
  local dbargs=() cutover=()
  # SQLite needs no word from the owner: the image copies the database itself.
  if [[ "$image" == "$CANDIDATE" && "$DB" = mariadb ]]; then cutover=(-e PAYWARR_SERVER_IDENTITY_CUTOVER=1); fi
  if [[ "$DB" = mariadb ]]; then
    dbargs=(--network "$NET" -e DB_HOST="$NAME-db-$data" -e DB_DATABASE=paymenter -e DB_USERNAME=paymenter -e DB_PASSWORD=upgrade-db)
  fi
  docker run -d --name "$NAME" -p "127.0.0.1:$PORT:80" -e APP_URL="$BASE" -e SITE_NAME='Upgrade test' -e PAYWARR_TEST_WHOAMI=1 "${dbargs[@]}" "${cutover[@]}" \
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

# Verify populated business records, not only table counts. A synthetic account
# and a server with no provider credentials are used; no actual media access.
business_snapshot() {
  artisan tinker --execute='
$u = \App\Models\User::where("email", "upgrade-business@example.com")->firstOrFail();
$s = \App\Models\Service::where("user_id", $u->id)->sole();
$i = \App\Models\Invoice::where("user_id", $u->id)->sole();
$item = $i->items()->sole();
$p = $s->properties()->whereIn("key", ["wizarr_users:1", "wizarr_user_ids:1", "wizarr_servers"])->orderBy("key")->pluck("value", "key")->all();
if (count($p) !== 3 || (int) $item->reference_id !== (int) $s->id || $item->reference_type !== \App\Models\Service::class) { throw new RuntimeException("Incomplete business fixture"); }
echo json_encode(["user" => $u->id, "service" => $s->id, "status" => $s->status, "price" => (string) $s->price, "expires" => (string) $s->expires_at, "product" => $s->product_id, "plan" => $s->plan_id, "invoice" => $i->id, "invoice_status" => $i->status, "item" => $item->id, "item_price" => (string) $item->price, "item_reference" => $item->reference_id, "grants" => $p], JSON_THROW_ON_ERROR);'
}

# Preserve native extension discovery, server settings and actual serialized
# job payloads. Queue entries are fixture-only, never run or retried.
identity_snapshot() {
  artisan tinker --execute='
$server = \App\Models\Server::where("name", "Upgrade fixture (not connected)")->sole();
$product = \App\Models\Product::where("slug", "upgrade-monthly")->sole();
if ((int) $product->server_id !== (int) $server->id) { throw new RuntimeException("Server link changed"); }
$discovered = array_values(array_filter(\App\Helpers\ExtensionHelper::getExtensions("server"), fn ($ext) => ($ext["meta"]->name ?? null) === "Paywarr"));
if (count($discovered) !== 1 || $discovered[0]["name"] !== $server->extension) { throw new RuntimeException("Paywarr extension discovery inconsistent"); }
$instance = \App\Helpers\ExtensionHelper::getExtension("server", $server->extension, []);
$settings = $server->settings()->where("key", "upgrade_identity_fixture")->sole();
$raw = \Illuminate\Support\Facades\DB::table("settings")->where("id", $settings->id)->value("value");
if (\Illuminate\Support\Facades\Crypt::decryptString($raw) !== "identity-fixture-secret") { throw new RuntimeException("Server credential lost"); }
$queued = \Illuminate\Support\Facades\DB::table("jobs")->where("queue", "paywarr-identity-fixture")->sole();
$failed = \Illuminate\Support\Facades\DB::table("failed_jobs")->where("queue", "paywarr-identity-fixture")->sole();
$payload = json_decode($queued->payload, true, flags: JSON_THROW_ON_ERROR);
$legacy = \Paymenter\Extensions\Servers\Wizarr\Jobs\QueueHeartbeat::class;
$canonical = \Paymenter\Extensions\Servers\Paywarr\Jobs\QueueHeartbeat::class;
$job = unserialize($payload["data"]["command"], ["allowed_classes" => [$legacy, $canonical]]);
$expected = $server->extension === "Paywarr" ? $canonical : $legacy;
if (($payload["data"]["commandName"] ?? null) !== $legacy || !is_object($job) || get_class($job) !== $expected) { throw new RuntimeException("Legacy fixture job cannot be deserialized"); }
if ($failed->payload !== $queued->payload || !str_contains($failed->exception, "Servers/Wizarr/Jobs/QueueHeartbeat.php")) { throw new RuntimeException("Historical failed job changed"); }
echo json_encode(["server" => $server->id, "extension" => $server->extension, "class" => get_class($instance), "setting" => $settings->id, "setting_hash" => hash("sha256", $raw), "job" => $queued->id, "job_payload" => hash("sha256", $queued->payload), "failed" => $failed->id, "failed_payload" => hash("sha256", $failed->payload), "failed_exception" => hash("sha256", $failed->exception)], JSON_THROW_ON_ERROR);'
}

identity_inventory() {
  docker cp "$(dirname "$0")/../tools/server-identity-audit.php" "$NAME:/tmp/server-identity-audit.php"
  artisan tinker --execute='require "/tmp/server-identity-audit.php"; echo json_encode(paywarrServerIdentityAudit(\Illuminate\Support\Facades\DB::connection()->getPdo()), JSON_THROW_ON_ERROR);'
}

verify() {
  local phase=$1
  curl --noproxy '*' -fsS "$BASE/" > "$WORK/home.html"
  grep -Fq 'paywarr-upgrade-theme-marker' "$WORK/home.html"
  test "$(curl --noproxy '*' -fsS "$BASE/storage/upgrade-fixture.txt")" = 'paywarr-upload'
  test "$(artisan tinker --execute='echo \Illuminate\Support\Facades\Crypt::decryptString(\App\Models\Setting::whereNull("settingable_type")->where("key", "upgrade_fixture")->value("value"));')" = 'paywarr-secret'
  # An update never turns Paywarr Console on.
  test "$(artisan tinker --execute='echo \App\Models\Extension::where("extension", "PaywarrConsole")->count();' | tail -n 1)" = 0
  # Accounts that share an address apart from case (possible on SQLite before 2.11.1) stay exactly as they were.
  local expected='pair@example.com,Pair@Example.com'
  if [[ "$DB" = mariadb ]]; then expected='pair@example.com,pair2@example.com'; fi
  test "$(artisan tinker --execute='echo \App\Models\User::where("first_name", "Pair")->orderBy("id")->pluck("email")->implode(",");')" = "$expected"
  # Users, roles, orders, services and invoices: as many as before.
  test "$(counts)" = "$(cat "$WORK/counts")"
  test "$(business_snapshot)" = "$(cat "$WORK/business.json")"
  identity_snapshot > "$WORK/identity-snapshot-$phase.json"
  identity_inventory > "$WORK/identity-$phase.json"
  python3 - "$WORK/identity-$phase.json" "$WORK/identity.json" "$WORK/identity-snapshot-$phase.json" "$phase" <<'PY'
import json, sys
with open(sys.argv[1]) as f:
    data = json.load(f)
with open(sys.argv[2]) as f:
    expected = json.load(f)
with open(sys.argv[3]) as f:
    actual = json.load(f)
if sys.argv[4] in ("Upgrade", "Restart"):
    expected["extension"] = "Paywarr"
    expected["class"] = r"Paymenter\Extensions\Servers\Paywarr\Paywarr"
    assert data["legacy_servers"] == 0 and data["canonical_servers"] >= 1
else:
    assert data["legacy_servers"] >= 1 and data["canonical_servers"] == 0
assert expected == actual, "Identity or preserved bytes changed"
assert data["linked_products"] >= 1 and data["linked_services"] >= 1
assert data["legacy_property_keys"] >= 3 and data["linked_server_settings"] >= 1
assert data["jobs"]["legacy_class_reference"] >= 1
assert data["failed_jobs"]["legacy_class_reference"] >= 1
PY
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
# Use the same Paymenter model shape as the disposable Seasons fixtures.
# Suppress model events: this is a backup test, not a payment or provisioning test.
artisan tinker --execute='
\Illuminate\Database\Eloquent\Model::withoutEvents(function () {
    \Illuminate\Support\Facades\DB::transaction(function () {
        $u = \App\Models\User::create(["first_name" => "Upgrade", "last_name" => "Business", "email" => "upgrade-business@example.com", "password" => bcrypt("Upgrade-test-only-123"), "email_verified_at" => now()]);
        $server = \App\Models\Server::create(["name" => "Upgrade fixture (not connected)", "extension" => "Wizarr", "type" => "server", "enabled" => false]);
        $server->settings()->create(["key" => "upgrade_identity_fixture", "value" => \Illuminate\Support\Facades\Crypt::encryptString("identity-fixture-secret")]);
        $category = \App\Models\Category::create(["name" => "Upgrade fixture", "slug" => "upgrade-fixture"]);
        $product = \App\Models\Product::create(["name" => "Upgrade monthly", "slug" => "upgrade-monthly", "category_id" => $category->id, "server_id" => $server->id]);
        $plan = $product->plans()->create(["name" => "Monthly", "type" => "recurring", "billing_period" => 1, "billing_unit" => "month"]);
        $s = \App\Models\Service::create(["user_id" => $u->id, "product_id" => $product->id, "plan_id" => $plan->id, "status" => "active", "price" => 100, "quantity" => 1, "currency_code" => "USD", "expires_at" => now()->addDays(90)]);
        foreach (["wizarr_users:1" => "42:upgrade-fixture:jellyfin", "wizarr_user_ids:1" => "42:fixture-user-id", "wizarr_servers" => "1"] as $key => $value) {
            $s->properties()->updateOrCreate(["key" => $key], ["name" => "Upgrade fixture", "value" => $value]);
        }
        $i = \App\Models\Invoice::create(["user_id" => $u->id, "currency_code" => "USD", "status" => "paid", "due_at" => now()->subMonth()]);
        $i->items()->create(["reference_type" => \App\Models\Service::class, "reference_id" => $s->id, "price" => 100, "quantity" => 1, "description" => "Synthetic upgrade fixture"]);
    });
});
echo "business-fixture-ready";' > "$WORK/seed-result"
grep -Fxq 'business-fixture-ready' "$WORK/seed-result"
# A genuine queue payload for the legacy FQCN, delayed and on a private test
# queue; the historical failure stores its original bytes and diagnostic path.
artisan tinker --execute='
\Illuminate\Support\Facades\Queue::connection("database")->later(now()->addDays(30), new \Paymenter\Extensions\Servers\Wizarr\Jobs\QueueHeartbeat, "", "paywarr-identity-fixture");
$row = \Illuminate\Support\Facades\DB::table("jobs")->where("queue", "paywarr-identity-fixture")->sole();
\Illuminate\Support\Facades\DB::table("failed_jobs")->insert(["uuid" => (string) \Illuminate\Support\Str::uuid(), "connection" => "database", "queue" => "paywarr-identity-fixture", "payload" => $row->payload, "exception" => "Synthetic failure at /app/extensions/Servers/Wizarr/Jobs/QueueHeartbeat.php", "failed_at" => now()]);
echo "identity-fixture-ready";' > "$WORK/identity-seed"
grep -Fxq 'identity-fixture-ready' "$WORK/identity-seed"
identity_snapshot > "$WORK/identity.json"
business_snapshot > "$WORK/business.json"
python3 - "$WORK/business.json" <<'PY'
import json, sys
with open(sys.argv[1]) as f:
    data = json.load(f)
assert data["status"] == "active" and data["invoice_status"] == "paid"
assert len(data["grants"]) == 3
PY
counts > "$WORK/counts"
verify Baseline

# Assert the canonical installed namespace/path on the exact candidate in a fresh,
# networkless disposable container, with only the synthetic legacy job
# payload mounted. No database, persistent application mounts or workers.
# Run before the longer upgrade/restart/restore cycle so native discovery failures
# fail fast; later identity snapshots still prove the original bytes survived.
artisan tinker --execute='echo \Illuminate\Support\Facades\DB::table("jobs")->where("queue", "paywarr-identity-fixture")->sole()->payload;' > "$WORK/identity-payload.json"
stage="$(realpath "$(dirname "$0")/../tools/server-identity-runtime-stage.php")"
docker run --rm --network none --user 0:0 --entrypoint php \
  -e PAYWARR_IDENTITY_STAGE_FIXTURE=1 \
  -v "$stage:/tmp/server-identity-runtime-stage.php:ro" \
  -v "$WORK/identity-payload.json:/tmp/identity-payload.json:ro" \
  "$CANDIDATE" /tmp/server-identity-runtime-stage.php /tmp/identity-payload.json | tee "$WORK/identity-stage"
grep -Fxq 'canonical-runtime-stage-passed' "$WORK/identity-stage"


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

if [[ "$DB" = mariadb ]]; then
  # Without the owner's word the container stops by itself and leaves the database as it was.
  tables() { docker exec "$NAME-db-live" mariadb -uroot -pupgrade-root -N -e 'SELECT COUNT(*), (SELECT COUNT(*) FROM paymenter.migrations) FROM information_schema.tables WHERE table_schema = "paymenter"'; }
  before="$(tables)"
  docker run -d --name "$NAME" --network "$NET" -e DB_HOST="$NAME-db-live" -e DB_DATABASE=paymenter -e DB_USERNAME=paymenter -e DB_PASSWORD=upgrade-db \
    -v "$NAME-live-var:/app/var" "$CANDIDATE" >/dev/null
  test "$(timeout 120 docker wait "$NAME")" = 1
  docker logs "$NAME" 2>&1 | grep -F 'PAYWARR_SERVER_IDENTITY_CUTOVER=1' >/dev/null
  test "$(tables)" = "$before"
  docker rm -v "$NAME" >/dev/null
fi
start "$CANDIDATE" live
verify Upgrade
if [[ "$DB" = sqlite ]]; then
  # The copy the image took is the database from before: old server record, none of the new migrations.
  docker exec "$NAME" php -r '
    $old = new PDO("sqlite:/app/var/database-before-upgrade.sqlite"); $now = new PDO("sqlite:/app/var/database.sqlite");
    $n = fn ($db, $sql) => (int) $db->query($sql)->fetchColumn();
    $legacy = "SELECT COUNT(*) FROM extensions WHERE type = \"server\" AND LOWER(extension) = \"wizarr\"";
    exit($n($old, $legacy) > 0 && $n($now, $legacy) === 0 && $n($old, "SELECT COUNT(*) FROM migrations") < $n($now, "SELECT COUNT(*) FROM migrations") ? 0 : 1);'
  echo "The image copied the SQLite database by itself before the upgrade."
fi
# Run only a copy of the real synthetic old payload on a dedicated queue.
# The delayed original and historical failure remain unchanged.
docker exec "$NAME" supervisorctl -c /etc/supervisord.conf stop scheduler queue-worker
artisan tinker --execute='
$row = \Illuminate\Support\Facades\DB::table("jobs")->where("queue", "paywarr-identity-fixture")->sole();
\Illuminate\Support\Facades\DB::table("jobs")->insert(["queue" => "paywarr-identity-run", "payload" => $row->payload, "attempts" => 0, "available_at" => time(), "created_at" => time()]);
\Illuminate\Support\Facades\Cache::forget("paywarr:queue:ran");
echo "legacy-copy-ready";' > "$WORK/legacy-copy"
grep -Fxq 'legacy-copy-ready' "$WORK/legacy-copy"
artisan queue:work database --queue=paywarr-identity-run --once --tries=1 --timeout=10
artisan tinker --execute='
if (\Illuminate\Support\Facades\DB::table("jobs")->where("queue", "paywarr-identity-run")->exists() || \Illuminate\Support\Facades\DB::table("failed_jobs")->where("queue", "paywarr-identity-run")->exists() || !(int) \Illuminate\Support\Facades\Cache::get("paywarr:queue:ran")) { throw new RuntimeException("Old heartbeat was not executed by the real worker"); }
echo "canonical-worker-passed";' > "$WORK/canonical-worker"
grep -Fxq 'canonical-worker-passed' "$WORK/canonical-worker"
docker exec "$NAME" supervisorctl -c /etc/supervisord.conf start queue-worker scheduler
# A restart of the same container keeps everything too.
docker restart "$NAME" >/dev/null
for _ in $(seq 1 60); do
  [ "$(curl -s --noproxy '*' -m 5 -o /dev/null -w '%{http_code}' "$BASE/" || true)" = 200 ] && break
  sleep 2
done
verify Restart
# Deliberate post-backup change must not survive rollback.
artisan tinker --execute='\App\Models\Setting::updateOrCreate(["key" => "upgrade_fixture"], ["value" => \Illuminate\Support\Facades\Crypt::encryptString("post-backup-change")]); \App\Models\Service::where("user_id", \App\Models\User::where("email", "upgrade-business@example.com")->sole()->id)->sole()->properties()->where("key", "wizarr_users:1")->update(["value" => "post-backup-change"]);'
if test "$(business_snapshot)" = "$(cat "$WORK/business.json")"; then
  echo "Business mutation failed; rollback test would not prove restoration." >&2
  exit 1
fi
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
# Exercise the candidate's one-time discriminator migration only inside a
# transaction on the isolated restored database. The legacy runtime remains
# unchanged; no canonical identity is committed or exposed to workers.
for file in server-identity-migrate.php server-identity-rehearsal.php; do
  docker cp "$(dirname "$0")/../tools/$file" "$NAME:/tmp/$file"
done
artisan tinker --execute='require "/tmp/server-identity-migrate.php"; require "/tmp/server-identity-rehearsal.php"; paywarrRehearseServerIdentityMigration();' > "$WORK/identity-rehearsal"
grep -Fxq 'identity-discriminator-rehearsal-passed' "$WORK/identity-rehearsal"
test "$(identity_snapshot)" = "$(cat "$WORK/identity.json")"
test "$(business_snapshot)" = "$(cat "$WORK/business.json")"
# Upgraded once more, from the design that is retired and with connected services: on the restored copy.
design_step() {
  docker cp "$(dirname "$0")/upgrade-design.php" "$NAME:/tmp/upgrade-design.php" >/dev/null
  test "$(artisan tinker --execute='$step = "'"$1"'"; require "/tmp/upgrade-design.php";' | tee "$WORK/design-$1" | tail -n 1)" = "$2" || { cat "$WORK/design-$1" >&2; return 1; }
}
design_step seed upgrade-design-seeded
curl --noproxy '*' -fsS "$BASE/" > "$WORK/home.html"
grep -Fq 'Words from 2.28.0' "$WORK/home.html"
docker stop "$NAME" >/dev/null
docker rm -v "$NAME" >/dev/null
start "$CANDIDATE" restore
design_step check upgrade-design-checked
test "$(business_snapshot)" = "$(cat "$WORK/business.json")"
BASE="$BASE" UPGRADE_HEADLINE='Words from 2\.28\.0' UPGRADE_EMAIL=upgrade-business@example.com UPGRADE_PASSWORD=Upgrade-test-only-123 \
  UPGRADE_PRODUCT='Upgrade monthly' UPGRADE_ORDER=/products/upgrade-fixture/upgrade-order/checkout node "$(dirname "$0")/upgrade-customer.cjs"
# The old design chosen again stays, also over a restart, with its words.
artisan app:settings:change theme paywarr
docker restart "$NAME" >/dev/null
for _ in $(seq 1 60); do
  [ "$(curl -s --noproxy '*' -m 5 -o /dev/null -w '%{http_code}' "$BASE/" || true)" = 200 ] && break
  sleep 2
done
test "$(artisan tinker --execute='echo \App\Models\Setting::whereNull("settingable_type")->where("key", "theme")->value("value");' | tail -n 1)" = paywarr
curl --noproxy '*' -fsS "$BASE/" > "$WORK/home.html"
grep -Fq 'Words from 2.28.0' "$WORK/home.html"
echo "$DB upgrade from the retired design: the design, connections, customer, order and the old design again passed."
echo "$DB upgrade, isolated rollback, discriminator and canonical runtime rehearsal passed."
