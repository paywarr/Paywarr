<?php

declare(strict_types=1);

use App\Models\Category;
use App\Models\Product;
use App\Models\Server;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Paymenter\Extensions\Servers\Paywarr\AccessControl\AdmissionActions;
use Paymenter\Extensions\Servers\Paywarr\AccessControl\AdmissionPayments;
use Paymenter\Extensions\Servers\Paywarr\AccessControl\AdmissionSeats;

// The HTTP fixture deliberately exercises Paymenter's default theme. The
// Chromium fixture also verifies the Paywarr theme's private navigation.
Setting::updateOrCreate(['key' => 'theme', 'settingable_type' => null], ['value' => 'paywarr']);
// Mail on (delivery stays queued: the worker is stopped), so registration writes Paymenter's verification mail to its email log.
Setting::updateOrCreate(['key' => 'mail_disable', 'settingable_type' => null], ['value' => '0']);
Cache::forget('settings');
Server::firstOrCreate(['extension' => 'Paywarr'], ['name' => 'Access preview', 'type' => 'server', 'enabled' => true]);
$admin = User::where('email', 'admin@example.com')->firstOrFail();
Auth::setUser($admin);
$user = User::forceCreate(['first_name' => 'Shop', 'last_name' => 'Customer', 'email' => 'recipient@example.com',
    'password' => bcrypt('Portal-pass-12345'), 'email_verified_at' => now()]);
// This disposable code stays in the test process and out of screenshots and logs.
$invite = AdmissionActions::review()->issue($user->email, null, 2);
$registration = AdmissionActions::review()->issue('new-registration@example.com', null, 2);
// Premium Access V2: two services (Paymenter servers) with one product each, one shared place,
// Paymenter’s PayPal IPN gateway in test mode. Playwright intercepts the outbound redirect.
User::forceCreate(['first_name' => 'Shop', 'last_name' => 'Buyer', 'email' => 'buyer@example.com',
    'password' => bcrypt('Portal-pass-12345'), 'email_verified_at' => now()]);
User::forceCreate(['first_name' => 'Fee', 'last_name' => 'Buyer', 'email' => 'fee-buyer@example.com',
    'password' => bcrypt('Portal-pass-12345'), 'email_verified_at' => now()]);
$currency = DB::table('currencies')->value('code');
if ($currency === null) {
    DB::table('currencies')->insert(['code' => 'XTS', 'name' => 'Test currency', 'prefix' => '', 'suffix' => ' XTS', 'format' => '1,000.00']);
    $currency = 'XTS';
}
$gateway = DB::table('extensions')->insertGetId(['name' => 'Browser sandbox', 'extension' => 'PayPal_IPN', 'type' => 'gateway',
    'enabled' => 1, 'created_at' => now(), 'updated_at' => now()]);
$sandbox = App\Models\Gateway::findOrFail($gateway);
$sandbox->settings()->create(['key' => 'email', 'value' => 'sandbox@example.com']);
$sandbox->settings()->create(['key' => 'test_mode', 'value' => '1']);
$category = Category::create(['name' => 'Media access', 'slug' => 'media-access']);
$offered = [];
foreach (['Plex' => 'plex-access', 'Jellyfin' => 'jellyfin-access'] as $name => $slug) {
    $server = Server::create(['name' => $name, 'extension' => 'BrowserMedia', 'type' => 'server', 'enabled' => true]);
    $product = Product::create(['name' => "$name access", 'slug' => $slug, 'category_id' => $category->id, 'server_id' => $server->id]);
    $plan = $product->plans()->create(['name' => 'Monthly', 'type' => 'recurring', 'billing_period' => 1, 'billing_unit' => 'month']);
    $plan->prices()->create(['currency_code' => $currency, 'price' => 9.00]);
    $offered[] = (int) $product->id;
}
AdmissionPayments::save(['mode' => 'on', 'products' => $offered, 'capacity' => 'shared', 'limits' => [], 'multiple' => false,
    'terms' => 'Access follows the service you buy.', 'hold_minutes' => 60, 'settle_hours' => 24, 'gateways' => [$gateway]],
    1, AdmissionPayments::read()['version'], (new AdmissionSeats)->pools()['premium']['version']);
// More places than one page of the admin list (25), for search, filters and paging.
$hash = bcrypt('Portal-pass-12345');
for ($i = 1; $i <= 45; $i++) {
    $member = User::forceCreate(['first_name' => 'Bulk', 'last_name' => "Member $i", 'email' => "bulk-$i@example.com", 'password' => $hash, 'email_verified_at' => now()]);
    $identity = \Paymenter\Extensions\Servers\Paywarr\AccessControl\AdmissionStore::key($member->email);
    DB::table('paywarr_admission_seats')->insert(['identity' => $identity, 'live_identity' => $identity, 'user_id' => $member->id, 'pool' => 'ordinary',
        'state' => 'active', 'source' => 'retained', 'granted_at' => time() - $i * 3600, 'created_at' => now(), 'updated_at' => now()]);
}
// Disposable account for the native admin user-deletion browser scenario.
User::forceCreate(['first_name' => 'Delete', 'last_name' => 'Check', 'email' => 'delete-check@example.com', 'password' => $hash, 'email_verified_at' => now()]);
echo $invite['token'], ' ', $registration['token'], "\n";
