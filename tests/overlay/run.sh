#!/usr/bin/env bash
# This checkout's pages in a real Paymenter, without building an image: a published Paywarr image of the
# wanted Paymenter version with the checkout's extensions and themes over its own.
#
#   PAYMENTER=v1.6.1 bash tests/overlay/run.sh pages            admin and customer pages open, a server is added
#   PAYMENTER=v1.6.1 bash tests/overlay/run.sh paywarr-cinema   that design's full browser suite
#
# Not a replacement for the image gates (docker/smoke-test.sh and others), which every published image passes.
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/../.." && pwd)"
what="${1:?pages or a design}"
PAYMENTER="${PAYMENTER:?Paymenter version}"
case "$PAYMENTER" in
  v1.5.9) IMAGE=ghcr.io/paywarr/paywarr:2.29.0 ;;
  *) IMAGE=ghcr.io/paywarr/paywarr:dev ;;
esac
[[ "$what" = pages || "$what" = paywarr || -d "$ROOT/theme-packs/$what" ]] || { echo "Unknown design: $what" >&2; exit 2; }
NAME="paywarr-overlay-$$"
PORT="${PORT:-8895}"
cleanup() {
  local status=$?
  if (( status != 0 )); then
    docker logs --tail 60 "$NAME" >&2 2>&1 || true
    docker exec "$NAME" sh -c 'tail -n 60 /app/storage/logs/*.log' >&2 2>/dev/null || true
  fi
  docker rm -f -v "$NAME" >/dev/null 2>&1 || true
}
trap cleanup EXIT
source "$ROOT/tools/ci-pull-image.sh"
ci_pull_image "$IMAGE"
versions="$(docker run --rm --entrypoint cat "$IMAGE" /app/paywarr-versions.txt)"
grep -Fxq "paymenter=$PAYMENTER" <<<"$versions" || { echo "$IMAGE does not contain Paymenter $PAYMENTER. Add the label full-ci to test in a built image, or publish a Dev image first." >&2; exit 1; }
docker run -d --name "$NAME" -p "127.0.0.1:$PORT:80" -v "$ROOT:/pw-source:ro" --entrypoint /bin/ash -e PAYWARR_OVERLAY=1 \
  -e APP_URL="http://127.0.0.1:$PORT" -e SITE_NAME=Smoke -e PAYWARR_MONEROPAY_LIVE_ENABLED=0 -e PAYWARR_MONEROPAY_SANDBOX_ENABLED=1 \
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
if [ "$what" = pages ]; then
  node "$ROOT/docker/smoke-test.cjs"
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
if docker exec "$NAME" sh -c 'cat /app/storage/logs/*.log 2>/dev/null' | grep "production.ERROR" | grep -v "Connection refused.*Wizarr\|could not be reached\|database is locked.*update \"jobs\" set \"reserved_at\"" | sed -n '1,5p' | grep .; then
  echo "Errors in Paymenter's log (above)." >&2; exit 1
fi
echo "Pages of this checkout passed in Paymenter $PAYMENTER: $what"
