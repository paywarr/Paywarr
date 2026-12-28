#!/usr/bin/env bash
# Starts a Paywarr image with SQLite, checks onboarding, adds a Paywarr
# server, then opens Paymenter's and Paywarr's pages. Exit 0 when all
# answer without errors.
#
#   bash docker/smoke-test.sh paywarr:test                          everything below
#   bash docker/smoke-test.sh paywarr:test core                     the shop, the admin, Theme Studio and Paywarr Console
#   bash docker/smoke-test.sh paywarr:test designs paywarr-crimson  those designs, with Theme Studio's preview of them
#
# CI runs the parts beside each other, each on its own runner (tools/image-gates.sh). Together they are everything.
set -euo pipefail
# With pipefail, never end a pipe early (grep -q, head) on a big input: the writer gets
# "Broken pipe" and the check fails by chance. Search a variable with <<< instead.
IMAGE="$1"
part="${2:-all}"
case "$part" in all|core|designs) ;; *) echo "Unknown part: $part" >&2; exit 2 ;; esac
packs=(); for source in "$(dirname "$0")"/../theme-packs/paywarr-*/; do packs+=("$(basename "$source")"); done
designs=(default paywarr "${packs[@]}")
if [ "$part" = designs ]; then
  designs=("${@:3}")
  [ "${#designs[@]}" -gt 0 ] || { echo "Which designs?" >&2; exit 2; }
  for design in "${designs[@]}"; do
    case " default paywarr ${packs[*]} " in *" $design "*) ;; *) echo "Unknown design: $design" >&2; exit 2 ;; esac
  done
fi
NAME="paywarr-smoke-$$"
PORT="${PORT:-8899}"
DATA="$(mktemp -d)"
cleanup() {
  local status=$?
  docker logs "$NAME" > "$DATA/container.log" 2>&1 || true
  if [ "$status" -ne 0 ]; then
    echo "Smoke container diagnostics (test data only):"
    tail -n 80 "$DATA/container.log" || true
    docker exec "$NAME" sh -c 'for f in /app/storage/logs/*.log; do [ -f "$f" ] && tail -n 100 "$f"; done' || true
  fi
  docker rm -f "$NAME" >/dev/null 2>&1 || true
}
trap cleanup EXIT
# Where it stopped: a command inside $(...) keeps its own message to itself.
set -E
trap 'echo "docker/smoke-test.sh stopped at line $LINENO: ${BASH_COMMAND:0:160}" >&2' ERR

docker run -d --name "$NAME" -p "127.0.0.1:$PORT:80" -e APP_URL="http://127.0.0.1:$PORT" -e SITE_NAME=Smoke \
  -e PAYWARR_BTCPAY_LIVE_ENABLED=0 -e PAYWARR_BTCPAY_SANDBOX_ENABLED=1 \
  -e PAYWARR_MONEROPAY_LIVE_ENABLED=0 -e PAYWARR_MONEROPAY_SANDBOX_ENABLED=1 \
  -v "$DATA/var:/app/var" -v "$DATA/logs:/app/storage/logs" "$IMAGE" >/dev/null

code=000
for _ in $(seq 1 60); do
  code="$(curl -s -m 5 -o /dev/null -w '%{http_code}' "http://127.0.0.1:$PORT/" || true)"
  [ "$code" = 200 ] && break
  sleep 3
done
if [ "$code" != 200 ]; then
  echo "The front page answered $code."; docker logs "$NAME" 2>&1 | tail -40; exit 1
fi

docker exec "$NAME" paywarr-admin Smoke Test smoke@example.com 'Smoke-pass-12345' 1 >/dev/null
BASE="http://127.0.0.1:$PORT" PAYWARR_FRESH=1 node "$(dirname "$0")/smoke-test.cjs"

test "$(docker exec -w /app "$NAME" sh -ec '. /usr/local/bin/paywarr-env; exec su-exec nginx php artisan "$@"' sh tinker --execute='
$readerRole = \App\Models\Role::create(["name" => "Subscription reader", "permissions" => ["admin.services.viewAny"]]);
$overviewRole = \App\Models\Role::create(["name" => "Overview reader", "permissions" => ["admin.widgets.overview", "admin.services.viewAny"]]);
foreach (["reader" => $readerRole->id, "overview" => $overviewRole->id, "customer" => null] as $account => $roleId) {
    \App\Models\User::create([
        "first_name" => ucfirst($account), "last_name" => "Smoke",
        "email" => $account . "@example.com", "password" => \Illuminate\Support\Facades\Hash::make("Smoke-pass-12345"),
        "role_id" => $roleId, "email_verified_at" => now(),
    ]);
}
echo "test-accounts-ready";
')" = test-accounts-ready

artisan() { docker exec -w /app "$NAME" sh -ec '. /usr/local/bin/paywarr-env; exec su-exec nginx php artisan "$@"' sh "$@"; }
source "$(dirname "$0")/theme-suite.sh"
since=0
took() { echo "-- $1: $((SECONDS - since))s"; since=$SECONDS; }
took 'start and first setup'

core_shop() {
BASE="http://127.0.0.1:$PORT" node "$(dirname "$0")/smoke-test.cjs"

# A theme that is chosen but not installed (e.g. WaffleHub after moving to this image): the container's start
# switches to the default theme and remembers the chosen one; never a 500.
artisan tinker --execute='\App\Models\Setting::updateOrCreate(["key" => "theme", "settingable_type" => null], ["value" => "not-installed"]); \Illuminate\Support\Facades\Cache::forget("settings");' >/dev/null
artisan paywarr:theme-check
code="$(curl -s --noproxy '*' -m 10 -o /dev/null -w '%{http_code}' "http://127.0.0.1:$PORT/")"
state="$(artisan tinker --execute='echo \App\Models\Setting::whereNull("settingable_type")->where("key", "theme")->value("value"), "/", \Paymenter\Extensions\Servers\Paywarr\Security\ThemeCheck::missing();')"
artisan tinker --execute='\App\Models\Setting::whereNull("settingable_type")->where("key", "paywarr_missing_theme")->delete(); \Illuminate\Support\Facades\Cache::forget("settings");' >/dev/null
if [ "$code" != 200 ]; then echo "With a theme that isn't installed the front page answered $code."; exit 1; fi
case "$state" in *"default/not-installed"*) ;; *) echo "The theme check left: $state"; exit 1 ;; esac

# A retired design becomes Paywarr Default, once, with its settings; chosen again, it stays.
docker cp "$(dirname "$0")/../tests/overlay/retired-designs.php" "$NAME:/tmp/retired-designs.php" >/dev/null
retired="$(artisan tinker --execute='require "/tmp/retired-designs.php";' | tail -n 1)"
[ "$retired" = retired-designs-moved ] || { echo "The retired designs: $retired"; exit 1; }

# The renamed theme: WaffleHub (chosen, or remembered while missing) becomes the Paywarr theme, with its settings.
artisan tinker --execute='foreach (["theme" => "default", "paywarr_missing_theme" => "wafflehub", "theme_wafflehub_hero_title" => "Moved headline"] as $k => $v) { \App\Models\Setting::updateOrCreate(["key" => $k, "settingable_type" => null], ["value" => $v]); } \Illuminate\Support\Facades\Cache::forget("settings");' >/dev/null
artisan paywarr:theme-check
state="$(artisan tinker --execute='echo \App\Models\Setting::whereNull("settingable_type")->where("key", "theme")->value("value"), "/", \App\Models\Setting::whereNull("settingable_type")->where("key", "theme_paywarr_hero_title")->value("value"), "/", \Paymenter\Extensions\Servers\Paywarr\Security\ThemeCheck::missing() ?? "none";')"
case "$state" in *"paywarr/Moved headline/none"*) ;; *) echo "WaffleHub did not become the Paywarr theme: $state"; exit 1 ;; esac
for path in / /login; do
  page="$(curl -s --noproxy '*' -m 10 -w '\n%{http_code}' "http://127.0.0.1:$PORT$path")"
  [ "${page##*$'\n'}" = 200 ] || { echo "With the Paywarr theme $path answered ${page##*$'\n'}."; exit 1; }
  grep -q '/paywarr/assets/app-' <<<"$page" || { echo "The Paywarr theme's stylesheet is not on $path."; exit 1; }
done
# Paymenter keeps every setting in one cache entry. Here (unlike at a real start, where the theme check
# runs before the web server, queue and scheduler) a scheduler run may boot during the check and put the
# settings it read before it back in the cache; the database above is right, so empty the cache and look again.
moved=no
for _ in 1 2 3 4 5; do
  artisan tinker --execute='\Illuminate\Support\Facades\Cache::forget("settings");' >/dev/null
  home="$(curl -s --noproxy '*' -m 10 "http://127.0.0.1:$PORT/" || true)"
  if grep -q 'Moved headline' <<<"$home"; then moved=yes; break; fi
  sleep 2
done
[ "$moved" = yes ] || { echo "The theme's settings did not move to the Paywarr theme."; exit 1; }

# An already configured Paywarr theme keeps its own values on a repeated migration.
artisan tinker --execute='foreach (["theme" => "default", "paywarr_missing_theme" => "wafflehub", "theme_wafflehub_hero_title" => "Old headline must not replace new"] as $k => $v) { \App\Models\Setting::updateOrCreate(["key" => $k, "settingable_type" => null], ["value" => $v]); } \Illuminate\Support\Facades\Cache::forget("settings");' >/dev/null
artisan paywarr:theme-check
state="$(artisan tinker --execute='echo \App\Models\Setting::whereNull("settingable_type")->where("key", "theme_paywarr_hero_title")->value("value");')"
[ "$state" = "Moved headline" ] || { echo "Repeated theme migration replaced the configured value."; exit 1; }

# Old default colours (violet and pink) stored by an earlier Save are removed; a colour someone chose stays.
artisan tinker --execute='foreach (["theme_paywarr_night-primary" => "hsl(266, 85%, 72%)", "theme_paywarr_night-secondary" => "hsl(325,80%,70%)", "theme_paywarr_night-muted" => "hsl(10, 20%, 50%)"] as $k => $v) { \App\Models\Setting::updateOrCreate(["key" => $k, "settingable_type" => null], ["value" => $v]); } \Illuminate\Support\Facades\Cache::forget("settings");' >/dev/null
artisan paywarr:theme-check
colours="$(artisan tinker --execute='echo json_encode(\App\Models\Setting::whereNull("settingable_type")->where("key", "like", "theme_paywarr_night-%")->pluck("value", "key"));')"
case "$colours" in *night-primary*|*night-secondary*) echo "Old default colours were kept: $colours"; exit 1 ;; esac
case "$colours" in *'"theme_paywarr_night-muted":"hsl(10, 20%, 50%)"'*) ;; *) echo "A chosen colour was removed: $colours"; exit 1 ;; esac
artisan tinker --execute='\App\Models\Setting::whereNull("settingable_type")->where("key", "theme_paywarr_night-muted")->delete(); \Illuminate\Support\Facades\Cache::forget("settings");' >/dev/null

# The customer's pages with Paywarr Theme V2 (no violet or pink left), its files loading.
BASE="http://127.0.0.1:$PORT" PAYWARR_THEMED=1 node "$(dirname "$0")/smoke-test.cjs"

# Paywarr Seasons is ready to install under Extensions.
seasons="$(artisan tinker --execute='foreach (\App\Helpers\ExtensionHelper::getInstallableExtensions() as $e) { if ($e["name"] === "PaywarrSeasons") { echo "seasons ", $e["meta"]?->version; } }')"
case "$seasons" in *"seasons "[0-9]*) ;; *) echo "Paywarr Seasons is not ready to install: $seasons"; exit 1 ;; esac
}

core_admin() {
pack="${packs[-1]}"
artisan app:settings:change theme "$pack"
artisan paywarr:theme-check
# Theme Studio, on the last design: who may use it, drafts, publishing.
# Saving while another process keeps writing to the database, as the queue and the scheduler do. Those two pause meanwhile:
# this writer never rests, and Laravel's queue cannot delete a finished job then ("database is locked"). They stop when idle.
for _ in $(seq 1 30); do
  [ "$(artisan tinker --execute='echo "jobs:", \Illuminate\Support\Facades\DB::table("jobs")->whereNotNull("reserved_at")->count();' | tail -n 1)" = jobs:0 ] && break
  sleep 1
done
docker exec "$NAME" supervisorctl -c /etc/supervisord.conf stop scheduler queue-worker >/dev/null
artisan tinker --execute='$end = microtime(true) + 15; while (microtime(true) < $end) { \Illuminate\Support\Facades\DB::table("settings")->where("key", "theme")->update(["updated_at" => now()]); usleep(2000); }' >/dev/null &
writer=$!
saved="$(artisan tinker --execute='$d = \Paymenter\Extensions\Others\PaywarrThemeStudio\Designs::class; sleep(2);
  for ($i = 0; $i < 40; $i++) { $rev = $d::saveDraft("paywarr", ["hero_title" => "Draft $i"], $d::snapshot("paywarr")["revision"]); if (!$rev || !$d::discardDraft("paywarr", $rev)) { throw new \RuntimeException("draft $i"); } } echo "drafts-saved";' | tail -n 1)"
wait "$writer"
docker exec "$NAME" supervisorctl -c /etc/supervisord.conf start queue-worker scheduler >/dev/null
case "$saved" in *drafts-saved) ;; *) echo "Theme Studio could not save while the database was in use: $saved"; exit 1 ;; esac
# A field and a part of an extension: listed, cleaned and published like the design's own.
own="$(artisan tinker --execute='$d = \Paymenter\Extensions\Others\PaywarrThemeStudio\Designs::class;
  \Illuminate\Support\Facades\Event::listen($d::EVENT, fn ($design) => [["name" => "x_tone", "label" => "Tone", "type" => "select", "default" => "quiet", "options" => ["quiet" => "Quiet", "bright" => "Bright"], "selector" => ".x"], ["name" => "hero_title", "type" => "color"], ["name" => "../x", "type" => "text"], "x"]);
  $all = $d::fields("paywarr"); $clean = fn ($v) => $d::clean("paywarr", ["x_tone" => $v])["x_tone"];
  $ok = isset($all["x_tone"]) && $all["hero_title"]["type"] === "text" && !isset($all["../x"]) && $clean("bright") === "bright" && $clean("<b>") === "quiet";
  $base = $d::snapshot("paywarr")["revision"];
  $ok = $ok && $d::publish("paywarr", ["x_tone" => "bright"], $base)
    && !$d::publish("paywarr", [], $base) && !$d::saveDraft("paywarr", [], $base)
    && !$d::publish("paywarr", [], null) && \App\Models\Setting::where("key", "theme_paywarr_x_tone")->value("value") === "bright";
  \App\Models\Setting::where("key", "like", "theme_paywarr_%")->delete(); \App\Models\Extension::where("extension", "PaywarrThemeStudio")->first()->settings()->delete();
  \Illuminate\Support\Facades\Cache::forget("settings"); echo $ok ? "own-field" : "refused";' | tail -n 1)"
case "$own" in *own-field) ;; *) echo "Theme Studio does not take an extension's own field: $own"; exit 1 ;; esac
# The preview never writes the session: it is often still loading when something is published, and would erase the message about it.
looks="$(artisan tinker --execute='$p = \Paymenter\Extensions\Others\PaywarrThemeStudio\Preview::class; auth()->setUser(\App\Models\User::where("email", "smoke@example.com")->first());
  $page = \Illuminate\Http\Request::create("/?theme-studio=" . $p::show("paywarr", [])); $page->setLaravelSession($session = session()->driver());
  (new $p)->handle($page, fn () => response("a page")); echo $session->getHandler() instanceof \Illuminate\Session\NullSessionHandler ? "only-looks" : "writes";' | tail -n 1)"
case "$looks" in *only-looks) ;; *) echo "Theme Studio's preview writes the session: $looks"; exit 1 ;; esac
BASE="http://127.0.0.1:$PORT" PAYWARR_PACK="$pack" PAYWARR_STUDIO_DESIGNS="$pack" node "$(dirname "$0")/theme-studio-test.cjs"
artisan tinker --execute='\App\Models\Setting::updateOrCreate(["key" => "theme", "settingable_type" => null], ["value" => "default"]); \Illuminate\Support\Facades\Cache::forget("settings");' >/dev/null

# Paywarr Console: in the image but off, on when it is installed, and the classic admin again when it is turned off.
console="$(artisan tinker --execute='echo \App\Models\Extension::where("extension", "PaywarrConsole")->count(), "/", collect(\App\Helpers\ExtensionHelper::getInstallableExtensions())->where("name", "PaywarrConsole")->count();' | tail -n 1)"
[ "$console" = 0/1 ] || { echo "Paywarr Console should be ready to install, and not installed: $console"; exit 1; }
BASE="http://127.0.0.1:$PORT" PAYWARR_SHELL=classic node "$(dirname "$0")/console-test.cjs"
artisan tinker --execute='\App\Models\Extension::create(["extension" => "PaywarrConsole", "type" => "other", "name" => "PaywarrConsole", "enabled" => true]); \Illuminate\Support\Facades\Cache::flush();' >/dev/null
BASE="http://127.0.0.1:$PORT" PAYWARR_SHELL=console node "$(dirname "$0")/console-test.cjs"
artisan tinker --execute='\App\Models\Extension::where("extension", "PaywarrConsole")->update(["enabled" => false]); \Illuminate\Support\Facades\Cache::flush();' >/dev/null
BASE="http://127.0.0.1:$PORT" PAYWARR_SHELL=classic node "$(dirname "$0")/console-test.cjs"
}

if [ "$part" != designs ]; then core_shop; took 'shop and admin'; fi
theme_content
# Every design with content; the same suite as tests/overlay/run.sh.
if [ "$part" != core ]; then theme_suite "${designs[@]}"; took "designs ${designs[*]}"; fi
artisan tinker --execute='\App\Models\Extension::create(["extension" => "PaywarrThemeStudio", "type" => "other", "name" => "PaywarrThemeStudio", "enabled" => true]);' >/dev/null
if [ "$part" != core ]; then studio_previews "${designs[@]}"; took 'Theme Studio previews'; fi
if [ "$part" != designs ]; then core_admin; took 'Theme Studio and Paywarr Console'; fi

if grep -h "production.ERROR" "$DATA"/logs/*.log 2>/dev/null | grep -v "Connection refused.*Wizarr\|could not be reached" | sed -n '1,5p' | grep .; then
  echo "Errors in Paymenter's log (above)."; exit 1
fi
echo "Smoke test passed: $(docker exec "$NAME" cat /app/paywarr-versions.txt | tr '\n' ' ')"
