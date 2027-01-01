# Sourced, not run: opens the customer designs in a started container. Needs NAME, PORT, artisan() and an
# installed Paywarr server with the accounts smoke@ and customer@example.com.
suite_dir="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
shop_access() {
  test "$(artisan tinker --execute='
    \Illuminate\Support\Facades\Auth::setUser(\App\Models\User::where("email", "smoke@example.com")->firstOrFail());
    $settings = \Paymenter\Extensions\Servers\Paywarr\AccessControl\AdmissionSettings::class;
    $settings::save("'"$1"'", true, "How did you hear about us?", $settings::read()["version"], "'"$1"'");
    echo $settings::read()["mode"];
  ')" = "$1"
}
dashboard_layout() {
  artisan tinker --execute='foreach (["dashboard_layout" => ["string", "'"$2"'"], "dashboard_blocks" => ["array", array_values(array_filter(explode(",", "'"$3"'")))]] as $k => [$type, $v]) {
    \App\Models\Setting::updateOrCreate(["key" => "theme_'"$1"'_$k", "settingable_type" => null], ["type" => $type, "value" => $v]); } \Illuminate\Support\Facades\Cache::forget("settings");' >/dev/null
}
# Products, checkout, a service, an invoice, a ticket, Seasons and Stats.
theme_content() {
  docker exec "$NAME" mkdir -p /app/extensions/Gateways/PaymentFeedbackFixture
  docker cp "$suite_dir/PaymentFeedbackFixture.php" "$NAME:/app/extensions/Gateways/PaymentFeedbackFixture/PaymentFeedbackFixture.php"
  docker cp "$suite_dir/theme-fixtures.php" "$NAME:/tmp/theme-fixtures.php" >/dev/null
  # One transaction that writes first: SQLite refuses one that has read and then writes after the queue or the scheduler
  # did ("database is locked"), as Paymenter's invoice numbers do.
  content="$(artisan tinker --execute='\Illuminate\Support\Facades\DB::transaction(function () {
    \Illuminate\Support\Facades\DB::table("settings")->where("key", "theme")->update(["updated_at" => now()]);
    require "/tmp/theme-fixtures.php"; });' || true)"
  case "$content" in *"theme-content-ready "*) content="theme-content-ready ${content##*theme-content-ready }" ;; *) echo "The design test content failed: $content"; exit 1 ;; esac
}
# Notices, the Seasons button and the navigation in WebKit, where that browser is installed (PAYWARR_WEBKIT=1: the
# design jobs of ci.yml). A service paid just now has the access notice, and the effect is one that needs no season.
phone_test() {
  [ "${PAYWARR_WEBKIT:-}" = 1 ] || return 0
  artisan tinker --execute='
    \App\Models\Service::where("status", "active")->get()->each->touch();
    $seasons = \App\Models\Extension::where("extension", "PaywarrSeasons")->firstOrFail();
    $seasons->settings()->updateOrCreate(["key" => "effect"], ["value" => "winter"]);
    \Illuminate\Support\Facades\Cache::flush();' >/dev/null
  BASE="http://127.0.0.1:$PORT" PAYWARR_PACK="$1" node "$suite_dir/mobile-test.cjs"
}
# The deferred dashboard response catches rendering errors. Compile the media
# views explicitly so a broken Blade directive fails this gate with its file.
theme_media_templates() {
  local result
  result="$(artisan tinker --execute='
    $directory = base_path("themes/" . config("settings.theme") . "/views/media");
    foreach (["more.blade.php", "started.blade.php"] as $name) {
      $file = "$directory/$name";
      if (!is_file($file)) continue;
      try {
        token_get_all(app("blade.compiler")->compileString(file_get_contents($file)), TOKEN_PARSE);
      } catch (ParseError $e) {
        throw new RuntimeException("$name: " . $e->getMessage(), previous: $e);
      }
    }
    echo "media templates validated";
  ')"
  if [[ "$result" != *"media templates validated"* ]]; then
    printf '%s\n' "$result" >&2
    return 1
  fi
}
# theme_suite <design>...: reports every problem, then fails once. Paymenter's own theme and the Paywarr
# theme get the payment test; a pack also gets every page, the dashboard layouts and the closed shop.
theme_suite() {
  # A shop is moved from a retired design once. Here it was, so that each of them can still be opened.
  artisan tinker --execute='\App\Models\Setting::updateOrCreate(["key" => "paywarr_retired_theme", "settingable_type" => null], ["value" => json_encode(["from" => "paywarr", "at" => time()])]);' >/dev/null
  local pack selected layout themes_failed=0
  for pack in "$@"; do
    if [[ "$pack" = default || "$pack" = paywarr ]]; then
      artisan app:settings:change theme "$pack"
      artisan paywarr:theme-check
      [ "$pack" = default ] || phone_test "$pack" || themes_failed=1
      BASE="http://127.0.0.1:$PORT" PAYWARR_PACK="$pack" PAYWARR_THEME_IDS="${content#* }" node "$suite_dir/payment-feedback-test.cjs" || themes_failed=1
      continue
    fi
    artisan app:settings:change theme "$pack"
    artisan paywarr:theme-check
    selected="$(artisan tinker --execute='
      $current = config("settings.theme");
      $options = \App\Classes\Settings::settings()["theme"][0]["options"];
      if (in_array($current, $options, true)) echo $current;
    ')"
    test "$selected" = "$pack"
    theme_media_templates || themes_failed=1
    BASE="http://127.0.0.1:$PORT" PAYWARR_PACK="$pack" PAYWARR_THEME_IDS="${content#* }" node "$suite_dir/theme-test.cjs" || themes_failed=1
    # A design that is both light and dark: every page again in dark.
    if artisan tinker --execute='exit(empty((require base_path("themes/" . config("settings.theme") . "/theme.php"))["modes"]) ? 1 : 0);' >/dev/null; then
      BASE="http://127.0.0.1:$PORT" PAYWARR_SCHEME=dark PAYWARR_PACK="$pack" PAYWARR_THEME_IDS="${content#* }" node "$suite_dir/theme-test.cjs" || themes_failed=1
    fi
    phone_test "$pack" || themes_failed=1
    BASE="http://127.0.0.1:$PORT" PAYWARR_PACK="$pack" PAYWARR_THEME_IDS="${content#* }" node "$suite_dir/payment-feedback-test.cjs" || themes_failed=1
    # It cancels a subscription and removes the saved card, which the next design has to be able to do too.
    artisan tinker --execute='\App\Models\ServiceCancellation::query()->delete();
      \App\Models\BillingAgreement::firstOrCreate(["external_reference" => "fixture-card"], ["ulid" => (string) \Illuminate\Support\Str::ulid(),
        "user_id" => \App\Models\User::where("email", "customer@example.com")->value("id"), "gateway_id" => \App\Models\Gateway::where("extension", "PaymentFeedbackFixture")->value("id"),
        "name" => "Visa **** 4242", "type" => "visa", "expiry" => now()->addYear()]);' >/dev/null
    BASE="http://127.0.0.1:$PORT" PAYWARR_PACK="$pack" PAYWARR_THEME_IDS="${content#* }" node "$suite_dir/customer-journey-test.cjs" || themes_failed=1
    # The dashboard in the layouts of the design's fields, with parts moved and left out.
    for layout in single: rail:invoices,summary board:membership,tickets,subscriptions,invoices; do
      dashboard_layout "$pack" "${layout%%:*}" "${layout#*:}"
      BASE="http://127.0.0.1:$PORT" PAYWARR_PACK="$pack" PAYWARR_LAYOUT="$layout" node "$suite_dir/theme-test.cjs" || themes_failed=1
    done
    dashboard_layout "$pack" design ""
    # Shop Access: the same design while the shop is closed to guests.
    shop_access application
    BASE="http://127.0.0.1:$PORT" PAYWARR_PACK="$pack" PAYWARR_LOCKED=1 node "$suite_dir/theme-test.cjs" || themes_failed=1
    shop_access public
  done
  [ "$themes_failed" = 0 ] || { echo "A customer design has problems (above)."; return 1; }
}
# studio_previews <design>...: Theme Studio's preview of each design, with its shape and look changed. Needs the extension on.
studio_previews() {
  BASE="http://127.0.0.1:$PORT" PAYWARR_STUDIO_PREVIEWS=1 PAYWARR_STUDIO_DESIGNS="$(IFS=,; echo "$*")" node "$suite_dir/theme-studio-test.cjs"
}
