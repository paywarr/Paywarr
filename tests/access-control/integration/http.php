<?php

declare(strict_types=1);

// Real HTTP through the container's nginx and PHP-FPM, with a configured
// Wizarr server so Paywarr boots and registers its routes (catalog, shared
// invitations, friend pass). Customers sign in the way Paymenter remembers
// them (a user session and its encrypted "paymenter_remember" cookie).
// Writes the protected mode row only for this fixture and removes it again.

use App\Models\ApiKey;
use App\Models\Category;
use App\Models\Order;
use App\Models\Product;
use App\Models\Server;
use App\Models\User;
use App\Models\UserSession;
use GuzzleHttp\Cookie\CookieJar;
use Illuminate\Cookie\CookieValuePrefix;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Paymenter\Extensions\Servers\Wizarr\AccessControl\AdmissionStore as Store;
use Paymenter\Extensions\Servers\Wizarr\AccessControl\AdmissionWorkflow as Flow;

function served(bool $condition, string $what): void
{
    if (!$condition) {
        $seen = $GLOBALS['itSeen'] ?? [];
        $logs = glob(storage_path('logs/*.log')) ?: [];
        foreach (array_slice(file((string) end($logs)) ?: [], -15) as $line) {
            echo '        log: ' . substr(trim($line), 0, 300) . "\n";
        }
        throw new RuntimeException($what . ' (got ' . (end($seen) ?: 'nothing') . ')');
    }
    echo "  ok    $what\n";
}

$base = 'http://127.0.0.1';
$tag = bin2hex(random_bytes(4));
$store = new Store;
$modeRow = fn () => DB::table('properties')->where('model_type', 'paywarr')->where('model_id', 0)->where('key', Store::MODE_KEY);
$setMode = function (?string $value) use ($modeRow): void {
    $modeRow()->delete();
    if ($value !== null) {
        DB::table('properties')->insert(['key' => Store::MODE_KEY, 'model_type' => 'paywarr', 'model_id' => 0, 'name' => 'Shop admission mode',
            'value' => $value, 'created_at' => now(), 'updated_at' => now()]);
    }
};
$person = fn (string $name) => User::forceCreate(['first_name' => 'HTTP', 'last_name' => $name, 'email' => "http-$name-$tag@example.com",
    'password' => bcrypt(bin2hex(random_bytes(16))), 'email_verified_at' => now()]);
$admit = function (User $user, bool $revoke = false) use ($store): void {
    $token = bin2hex(random_bytes(32));
    $at = time();
    $invited = Flow::invite('application', null, $user->email, 1, $token, $at, $at + 3600);
    $store->create($invited) || throw new RuntimeException('invite');
    $approved = Flow::redeem($invited, $user->email, (int) $user->id, true, $token, $at);
    $store->replace($invited, $approved) || throw new RuntimeException('redeem');
    if ($revoke) {
        $store->replace($approved, Flow::revoke($approved, 1, $at)) || throw new RuntimeException('revoke');
    }
};
/** A browser signed in as $user: Paymenter's remembered session, as its Login action sets it. */
$browser = function (?User $user) use ($base): CookieJar {
    $cookies = [];
    if ($user !== null) {
        $session = UserSession::create(['user_id' => $user->id, 'last_activity' => now(), 'expires_at' => now()->addDays(2)]);
        // URL-encoded, as setcookie() sends it: PHP decodes cookie values on the way in.
        $cookies['paymenter_remember'] = rawurlencode(Crypt::encrypt(CookieValuePrefix::create('paymenter_remember', Crypt::getKey()) . $session->ulid, false));
    }

    return CookieJar::fromArray($cookies, parse_url($base, PHP_URL_HOST));
};
$get = fn (CookieJar $jar, string $path) => Http::withOptions(['cookies' => $jar, 'allow_redirects' => false])->get($base . $path);
$post = function (CookieJar $jar, string $path, array $form) use ($get) {
    preg_match('/name="csrf-token" content="([^"]+)"/', (string) $get($jar, '/dashboard')->body(), $m);

    return Http::withOptions(['cookies' => $jar, 'allow_redirects' => false])->asForm()->post('http://127.0.0.1' . $path, $form + ['_token' => $m[1] ?? '']);
};
$to = fn ($response) => (string) parse_url((string) $response->header('Location'), PHP_URL_PATH);
$GLOBALS['itSeen'] = [];
$note = function ($response) use ($to) {
    $GLOBALS['itSeen'][] = $response->status() . ($response->status() === 302 ? ' -> ' . $to($response) : '');

    return $response;
};
$refused = fn ($response, string $where) => $note($response)->status() === 302 && $to($response) === $where;
$passes = fn ($response) => !($note($response)->status() === 302 && in_array($to($response), ['/login', '/dashboard', '/email/verify', '/'], true));

$users = [];
$made = [];
$before = $modeRow()->first();
try {
    $server = Server::where('extension', 'Wizarr')->first() ?? Server::create(['name' => "HTTP $tag", 'extension' => 'Wizarr', 'type' => 'server', 'enabled' => true]);
    $made['server'] = $server->wasRecentlyCreated ? $server : null;
    $category = Category::create(['name' => "Admission Shop $tag", 'slug' => "admission-$tag"]);
    $product = Product::create(['name' => "Admission Plan $tag", 'slug' => "plan-$tag", 'category_id' => $category->id, 'server_id' => $server->id]);
    $made += ['category' => $category, 'product' => $product];
    $users = ['approved' => $person('approved'), 'revoked' => $person('revoked'), 'none' => $person('none'),
        'staff' => $person('staff')];
    $admit($users['approved']);
    $admit($users['revoked'], true);
    $role = DB::table('roles')->insertGetId(['name' => "HTTP sellers $tag", 'permissions' => json_encode(['admin.orders.create']), 'created_at' => now(), 'updated_at' => now()]);
    $made['role'] = $role;
    $users['staff']->forceFill(['role_id' => $role])->save();
    $guest = $browser(null);
    $jars = array_map($browser, $users);
    // The cookie as the app reads it: through its own EncryptCookies middleware.
    $raw = rawurldecode((string) $jars['approved']->getCookieByName('paymenter_remember')?->getValue());
    $read = app(\Illuminate\Cookie\Middleware\EncryptCookies::class)->handle(\Illuminate\Http\Request::create('/', 'GET', [], ['paymenter_remember' => $raw]),
        fn ($request) => response((string) $request->cookie('paymenter_remember')))->getContent();
    served($read !== '' && UserSession::where('ulid', $read)->exists(), 'the remember cookie decrypts to a valid user session');

    // Public (no mode row): the shop is listed and open, as today.
    $setMode(null);
    served(str_contains($get($browser(null), '/')->body(), $category->name), 'Public: the home page lists the shop (control for the checks below)');
    served($get($browser(null), '/cart')->status() === 200, 'Public: a guest gets the cart');
    $probe = $get($jars['revoked'], '/paywarr/friend-pass');
    $row = UserSession::where('user_id', $users['revoked']->id)->first();
    echo '        sign-in probe: ' . $probe->status() . ' ' . $probe->header('Location') . ' | session ip=' . var_export($row?->ip_address, true)
        . ' | set-cookie=' . implode(',', array_map(fn ($c) => strtok($c, '='), (array) $probe->headers()['Set-Cookie'] ?? [])) . ' | sent=' . substr((string) $probe->transferStats?->getRequest()->getHeaderLine('Cookie'), 0, 40) . "\n";
    $raw = rawurldecode((string) $jars['revoked']->getCookieByName('paymenter_remember')?->getValue());
    $inProcess = app(\Illuminate\Contracts\Http\Kernel::class)->handle(\Illuminate\Http\Request::create('http://127.0.0.1/paywarr/friend-pass', 'GET', [], ['paymenter_remember' => $raw]));
    echo '        in-process probe: ' . $inProcess->getStatusCode() . ' ' . $inProcess->headers->get('Location') . ' | session ip=' . var_export(UserSession::where('user_id', $users['revoked']->id)->value('ip_address'), true)
        . ' | header has %: ' . var_export(str_contains((string) $probe->transferStats?->getRequest()->getHeaderLine('Cookie'), '%'), true) . "\n";
    \Illuminate\Support\Facades\Auth::forgetUser();
    served($passes($probe), 'Public: the friend pass page is not gated');

    foreach (['"application"' => 'Application Only', '"invite"' => 'Invite Only'] as $value => $name) {
        $setMode($value);
        // Product exposure: Paymenter's home page and shop menu, whatever the theme renders them with.
        served(!str_contains($get($browser(null), '/')->body(), $category->name), "$name: a guest's home page lists no products");
        served(!str_contains($get($jars['revoked'], '/')->body(), $category->name), "$name: a revoked customer's home page lists no products");
        served(str_contains($get($jars['approved'], '/')->body(), $category->name), "$name: an approved customer's home page lists the shop");
        served(str_contains($get($jars['staff'], '/')->body(), $category->name), "$name: staff who sell see the shop");

        foreach (['/products/admission-' . $tag => 'category', '/cart' => 'cart', '/catalog' => 'catalog', '/paywarr/invitations/ABCDEFGH' . strtoupper($tag) => 'shared invitation',
            '/paywarr/friend-pass' => 'friend pass', '/wizarr/friend-pass' => 'friend pass (old address)'] as $path => $page) {
            served($refused($get($browser(null), $path), '/login'), "$name: $page - a guest is sent to sign in");
            served($refused($get($jars['revoked'], $path), '/dashboard'), "$name: $page - a revoked customer is refused");
            served($refused($get($jars['none'], $path), '/dashboard'), "$name: $page - an account without admission is refused");
            served($passes($get($jars['approved'], $path)), "$name: $page - an approved customer gets through");
            served($passes($get($jars['staff'], $path)), "$name: $page - staff get through");
        }
        // Posting directly (a stale form, a script) is refused the same way, before Paywarr handles it.
        served($refused($post($jars['revoked'], '/paywarr/friend-pass', ['email' => "friend-$tag@example.com", 'name' => 'Friend']), '/dashboard'), "$name: a revoked customer cannot post the friend pass");
        served($refused($post($jars['revoked'], '/paywarr/invitations/ABCDEFGH' . strtoupper($tag), []), '/dashboard'), "$name: a revoked customer cannot claim a shared invitation");
        // What stays: the customer area for existing obligations.
        foreach (['/dashboard', '/services', '/invoices', '/tickets'] as $path) {
            served($get($jars['revoked'], $path)->status() === 200, "$name: a revoked customer keeps $path");
        }
    }

    // Paymenter's admin API: a key with orders.create may still create an order for a revoked customer; a web request may not.
    $plain = bin2hex(random_bytes(24));
    $key = ApiKey::forceCreate(['name' => "HTTP $tag", 'permissions' => ['admin.orders.create'], 'token' => hash('sha256', $plain), 'type' => 'admin', 'user_id' => $users['staff']->id, 'enabled' => true]);
    $made['key'] = $key;
    $currency = DB::table('currencies')->value('code') ?? 'USD';
    $api = Http::withToken($plain)->acceptJson()->post("$base/api/v1/admin/orders", ['user_id' => $users['revoked']->id, 'currency_code' => $currency]);
    served($api->successful() && Order::where('user_id', $users['revoked']->id)->exists(), 'the admin API (key with orders.create) still creates orders: ' . $api->status());
    Order::where('user_id', $users['revoked']->id)->delete();
} finally {
    $modeRow()->delete();
    if ($before !== null) {
        DB::table('properties')->insert((array) $before);
    }
    foreach ($users as $user) {
        foreach ([Store::key($user->email), Store::userKey((int) $user->id)] as $key) {
            DB::table('properties')->where('model_type', 'paywarr')->where('model_id', 0)->where('key', $key)->delete();
        }
        UserSession::where('user_id', $user->id)->delete();
        Order::where('user_id', $user->id)->delete();
        $user->forceFill(['role_id' => null])->save();
        $user->delete();
    }
    isset($made['key']) && $made['key']->delete();
    isset($made['product']) && $made['product']->delete();
    isset($made['category']) && $made['category']->delete();
    isset($made['role']) && DB::table('roles')->where('id', $made['role'])->delete();
    !empty($made['server']) && $made['server']->delete();
}
echo "ADMISSION-HTTP-INTEGRATION-OK\n";
