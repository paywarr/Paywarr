#!/usr/bin/env bash
# This checkout's pages in a real Paymenter, without building an image: the Dev image with the checkout's extensions and themes over its own.
#
#   bash tests/overlay/run.sh pages                admin and customer pages open, a server is added
#   bash tests/overlay/run.sh paywarr-crimson       that design's full browser suite
#   DB=mariadb bash tests/overlay/run.sh console   Paywarr Console: every place, role and flow
#   bash tests/overlay/run.sh setup                a shop set up in the console, from nothing to an ordered catalog
#
# Not a replacement for the image gates (docker/smoke-test.sh and others), which every published image passes.
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/../.." && pwd)"
what="${1:?pages or a design}"
PAYMENTER="$(sed -n 's/^ARG PAYMENTER_VERSION=//p' "$ROOT/docker/Dockerfile")"
IMAGE=ghcr.io/paywarr/paywarr:dev
[[ "$what" = pages || "$what" = console || "$what" = setup || "$what" = paywarr || -d "$ROOT/theme-packs/$what" ]] || { echo "Unknown design: $what" >&2; exit 2; }
NAME="paywarr-overlay-$$"
PORT="${PORT:-8895}"
stub=
cleanup() {
  local status=$?
  if [ -n "$stub" ]; then kill "$stub" 2>/dev/null || true; fi
  if (( status != 0 )); then
    docker logs --tail 60 "$NAME" >&2 2>&1 || true
    docker exec "$NAME" sh -c 'tail -n 60 /app/storage/logs/*.log' >&2 2>/dev/null || true
  fi
  docker rm -f -v "$NAME" "$NAME-db" >/dev/null 2>&1 || true
  docker network rm "$NAME" >/dev/null 2>&1 || true
}
trap cleanup EXIT
source "$ROOT/tools/ci-pull-image.sh"
ci_pull_image "$IMAGE"
versions="$(docker run --rm --entrypoint cat "$IMAGE" /app/paywarr-versions.txt)"
if ! grep -Fxq "paymenter=$PAYMENTER" <<<"$versions"; then
  # This checkout changes the Paymenter version, so no published image has it yet: build one.
  IMAGE=paywarr:overlay
  (cd "$ROOT" && docker buildx build --builder default --load --platform linux/amd64 --file docker/Dockerfile --tag "$IMAGE" --build-arg "PAYMENTER_VERSION=$PAYMENTER" \
    --build-arg "PAYMENTER_BASE=$(bash tools/paymenter-build-ref.sh "$PAYMENTER" paymenter-compat.json paymenter-candidate.json dev)" .)
fi
docker network create "$NAME" >/dev/null
db=()
case "${DB:-sqlite}" in
  sqlite) ;;
  mariadb)
    ci_pull_image mariadb:11.4
    docker run -d --name "$NAME-db" --network "$NAME" -e MARIADB_ROOT_PASSWORD=root-pass-it -e MARIADB_DATABASE=paymenter -e MARIADB_USER=paymenter -e MARIADB_PASSWORD=paymenter-pass-it mariadb:11.4 >/dev/null
    for _ in $(seq 1 60); do docker exec "$NAME-db" healthcheck.sh --connect --innodb_initialized >/dev/null 2>&1 && break; sleep 2; done
    docker exec "$NAME-db" healthcheck.sh --connect --innodb_initialized
    db=(-e DB_HOST="$NAME-db" -e DB_DATABASE=paymenter -e DB_USERNAME=paymenter -e DB_PASSWORD=paymenter-pass-it) ;;
  *) echo "Unknown database: $DB" >&2; exit 2 ;;
esac
docker run -d --name "$NAME" --network "$NAME" "${db[@]}" -p "127.0.0.1:$PORT:80" -v "$ROOT:/pw-source:ro" --entrypoint /bin/ash -e PAYWARR_OVERLAY=1 \
  -e APP_URL="http://127.0.0.1:$PORT" -e SITE_NAME=Smoke \
  "$IMAGE" /pw-source/tests/overlay/entrypoint.sh >/dev/null
code=000
for _ in $(seq 1 90); do
  code="$(curl -s --noproxy '*' -m 5 -o /dev/null -w '%{http_code}' "http://127.0.0.1:$PORT/" || true)"
  [ "$code" = 200 ] && break
  sleep 2
done
[ "$code" = 200 ] || { echo "The front page answered $code." >&2; exit 1; }
artisan() { docker exec -w /app "$NAME" sh -ec '. /usr/local/bin/paywarr-env; exec su-exec nginx php artisan "$@"' sh "$@"; }
docker exec "$NAME" paywarr-admin Smoke Test smoke@example.com 'Smoke-pass-12345' 1 >/dev/null
export BASE="http://127.0.0.1:$PORT"
# The Paywarr theme shows the media server, so it needs one set up in the admin, as a shop would.
if [ "$what" = pages ] || [ "$what" = paywarr ]; then PAYWARR_FRESH=1 node "$ROOT/docker/smoke-test.cjs"; fi
test "$(artisan tinker --execute='
  $readerRole = \App\Models\Role::create(["name" => "Subscription reader", "permissions" => ["admin.services.viewAny"]]);
  $overviewRole = \App\Models\Role::create(["name" => "Overview reader", "permissions" => ["admin.widgets.overview", "admin.services.viewAny"]]);
  foreach (["reader" => $readerRole->id, "overview" => $overviewRole->id, "customer" => null] as $account => $roleId) {
    \App\Models\User::create(["first_name" => ucfirst($account), "last_name" => "Smoke", "email" => $account . "@example.com",
      "password" => \Illuminate\Support\Facades\Hash::make("Smoke-pass-12345"), "role_id" => $roleId, "email_verified_at" => now()]);
  }
  if (!\App\Models\Server::exists()) \App\Models\Server::create(["name" => "Media", "extension" => "Paywarr", "type" => "server", "enabled" => true]);
  echo "test-accounts-ready";' | tail -n 1)" = test-accounts-ready
if [ "$what" = pages ] || [ "$what" = console ]; then
  # Moving a shop from a retired design, in this database; it leaves the settings as they were, and its note that it was done.
  docker cp "$ROOT/tests/overlay/retired-designs.php" "$NAME:/tmp/retired-designs.php" >/dev/null
  test "$(artisan tinker --execute='require "/tmp/retired-designs.php";' | tail -n 1)" = retired-designs-moved
  # The number at Tickets: once per answered ticket until the customer opens it.
  docker cp "$ROOT/tests/overlay/ticket-replies.php" "$NAME:/tmp/ticket-replies.php" >/dev/null
  test "$(artisan tinker --execute='require "/tmp/ticket-replies.php";' | tail -n 1)" = ticket-replies-ok
fi
if [ "$what" = pages ]; then
  node "$ROOT/docker/smoke-test.cjs"
elif [ "$what" = console ] || [ "$what" = setup ]; then
  source "$ROOT/docker/theme-suite.sh"
  theme_content
  docker cp "$ROOT/tests/console" "$NAME:/tmp/console" >/dev/null
  test "$(artisan tinker --execute='require "/tmp/console/fixtures.php";' | tail -n 1)" = console-ready
  if [ "$what" = console ]; then
    source "$ROOT/tests/studio/race.sh"
    artisan tinker --execute='require "/pw-source/tests/studio/access.php";' | grep -Fx studio-policy-ok
    artisan tinker --execute='require "/pw-source/tests/studio/isolation.php";' | grep -Fx studio-isolation-ok
    artisan tinker --execute='require "/pw-source/tests/studio/preview.php";' | grep -Fx studio-preview-ok
    artisan tinker --execute='require "/pw-source/tests/studio/lifecycle.php";' | tee /dev/stderr | grep -Fx studio-lifecycle-ok
    artisan tinker --execute='require "/pw-source/tests/studio/workspace.php";' | tee /dev/stderr | grep -Fx studio-workspace-ok
    artisan tinker --execute='require "/pw-source/tests/studio/views.php";' | tee /dev/stderr | grep -Fx studio-views-ok
  fi
  if [ "$what" = setup ]; then
    # The services it connects to: tests/stub_server.py on this container network's own address, which only it reaches.
    gateway="$(docker network inspect "$NAME" --format '{{(index .IPAM.Config 0).Gateway}}')"
    python3 "$ROOT/tests/stub_server.py" 8796 "$gateway" >/dev/null 2>&1 & stub=$!
    STUB="http://$gateway:8796" node "$ROOT/tests/console/setup.cjs"
  else
    test "$(artisan tinker --execute='require "/tmp/console/sums.php";' | tail -n 1)" = sums-agree
    test "$(artisan tinker --execute='require "/tmp/console/rights.php";' | tail -n 1)" = rights-agree
    test "$(artisan tinker --execute='require "/tmp/console/ways.php";' | tail -n 1)" = ways-agree
    test "$(artisan tinker --execute='require "/tmp/console/standing.php";' | tail -n 1)" = standing-agrees
    test "$(artisan tinker --execute='require "/tmp/console/reuse.php";' | tail -n 1)" = one-place-for-each
    test "$(artisan tinker --execute='require "/tmp/console/settings.php";' | tail -n 1)" = only-what-was-changed
    test "$(artisan tinker --execute='require "/tmp/console/guides.php";' | tail -n 1)" = from-nothing-to-ready
    test "$(artisan tinker --execute='require "/tmp/console/checks.php";' | tail -n 1)" = only-asked-and-read
    test "$(artisan tinker --execute='require "/tmp/console/paying.php";' | tail -n 1)" = never-a-test-for-customers
    test "$(artisan tinker --execute='require "/tmp/console/people.php";' | tail -n 1)" = their-own-access
    node "$ROOT/tests/console/browser.cjs"
  fi
else
  source "$ROOT/docker/theme-suite.sh"
  if [ "$what" = paywarr ]; then
    artisan app:settings:change theme paywarr
    # A headline of the shop's own, as in docker/smoke-test.sh. The built-in one has violet in its gradient (known).
    artisan tinker --execute='\App\Models\Setting::updateOrCreate(["key" => "theme_paywarr_hero_title", "settingable_type" => null], ["value" => "Moved headline"]); \Illuminate\Support\Facades\Cache::forget("settings");' >/dev/null
    PAYWARR_THEMED=1 node "$ROOT/docker/smoke-test.cjs"
    theme_content
    theme_suite default paywarr
  else
    theme_content
    theme_suite "$what"
  fi
fi
if docker exec "$NAME" sh -c 'cat /app/storage/logs/*.log 2>/dev/null' | grep "production.ERROR" | grep -v "Connection refused.*Wizarr\|could not be reached" | sed -n '1,5p' | grep .; then
  echo "Errors in Paymenter's log (above)." >&2; exit 1
fi
echo "Pages of this checkout passed in Paymenter $PAYMENTER: $what"
