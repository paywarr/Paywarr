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
use Illuminate\Cookie\CookieValuePrefix;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Paymenter\Extensions\Servers\Paywarr\AccessControl\AdmissionStore as Store;
use Paymenter\Extensions\Servers\Paywarr\AccessControl\AdmissionWorkflow as Flow;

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
/** A browser signed in as $user: its Cookie header, with Paymenter's remembered session as its Login action sets it. */
$browser = function (?User $user): string {
    if ($user === null) {
        return '';
    }
    $session = UserSession::create(['user_id' => $user->id, 'last_activity' => now(), 'expires_at' => now()->addDays(2)]);

    // URL-encoded, as setcookie() sends it: PHP decodes cookie values on the way in.
    $remember = 'paymenter_remember=' . rawurlencode(Crypt::encrypt(CookieValuePrefix::create('paymenter_remember', Crypt::getKey()) . $session->ulid, false));
    // Like a returning browser: the first page (no "auth" middleware, which Laravel would order before
    // Paymenter's ResolveUserSession) signs in from the cookie and starts the session used from then on.
    return $GLOBALS['itWithCookies']($remember, $GLOBALS['itGet']($remember, '/'));
};
/** $cookie with the cookies $response sets, one value per name. */
$GLOBALS['itWithCookies'] = function (string $cookie, $response): string {
    $jar = [];
    foreach (array_filter(array_merge(explode('; ', $cookie), array_map(fn (string $line) => (string) strtok($line, ';'), (array) ($response->headers()['Set-Cookie'] ?? [])))) as $pair) {
        $jar[strtok($pair, '=')] = $pair;
    }

    return implode('; ', $jar);
};
$get = $GLOBALS['itGet'] = fn (string $cookie, string $path) => Http::withHeaders($cookie === '' ? [] : ['Cookie' => $cookie])->withoutRedirecting()->get($base . $path);
/** A form post with the session and CSRF token a page view gives (a stale form, a script). */
$post = function (string $cookie, string $path, array $form) use ($get, $base) {
    $page = $get($cookie, '/dashboard');
    preg_match('/name="csrf-token" content="([^"]+)"/', (string) $page->body(), $m);
    return Http::withHeaders(['Cookie' => $GLOBALS['itWithCookies']($cookie, $page)])->withoutRedirecting()->asForm()->post($base . $path, $form + ['_token' => $m[1] ?? '']);
};
$to = static function ($response): string {
    $location = (string) $response->header('Location');
    // Laravel generates the home URL without a trailing slash.
    if ($location === '' || !in_array(parse_url($location, PHP_URL_HOST), [null, '127.0.0.1', 'admission.example'], true)) {
        return '';
    }

    return (string) parse_url($location, PHP_URL_PATH) ?: '/';
};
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
    $server = Server::where('extension', 'Paywarr')->first() ?? Server::create(['name' => "HTTP $tag", 'extension' => 'Paywarr', 'type' => 'server', 'enabled' => true]);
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
    $jars = array_map($browser, $users);
    // The cookie as the app reads it: through its own EncryptCookies middleware.
    $raw = rawurldecode(substr(strtok($jars['approved'], ';'), strlen('paymenter_remember=')));
    $read = app(\Illuminate\Cookie\Middleware\EncryptCookies::class)->handle(\Illuminate\Http\Request::create('/', 'GET', [], ['paymenter_remember' => $raw]),
        fn ($request) => response((string) $request->cookie('paymenter_remember')))->getContent();
    served($read !== '' && UserSession::where('ulid', $read)->exists(), 'the remember cookie decrypts to a valid user session');

    // Public (no mode row): the shop is listed and open, as today.
    $setMode(null);
    served(str_contains($get('', '/')->body(), $category->name), 'Public: the home page lists the shop (control for the checks below)');
    served($get('', '/cart')->status() === 200, 'Public: a guest gets the cart');
    served($get('', '/register')->status() === 200, 'Public: native registration is unchanged');
    $probe = $get($jars['revoked'], '/paywarr/friend-pass');
    served($passes($probe), 'Public: the friend pass page is not gated');

    foreach (['"application"' => 'Application Only', '"invite"' => 'Invite Only'] as $value => $name) {
        $setMode($value);
        // Product exposure: Paymenter's home page and shop menu, whatever the theme renders them with.
        served($refused($get('', '/'), '/shop-access'), "$name: home takes a guest to the private landing");
        $landing = $get('', '/shop-access');
        served($landing->status() === 200 && str_contains($landing->body(), 'data-shop-access') && !str_contains($landing->body(), $category->name), "$name: private landing has no products");
        foreach (['/register', '/status', '/coming-soon', '/paywarr/guide/plex', '/wizarr/guide/plex', '/paywarr/poster/0123456789abcdef'] as $path) {
            served($refused($get('', $path), '/shop-access'), "$name: direct $path is locked");
        }
        foreach (['/login', '/password/request'] as $path) {
            served($get('', $path)->status() === 200, "$name: $path stays reachable");
        }
        served($refused($get($jars['revoked'], '/'), '/shop-access'), "$name: a revoked customer goes to the private landing");
        served(str_contains($get($jars['approved'], '/')->body(), $category->name), "$name: an approved customer's home page lists the shop");
        served(str_contains($get($jars['staff'], '/')->body(), $category->name), "$name: staff who sell see the shop");

        foreach (['/products/admission-' . $tag => 'category', '/cart' => 'cart', '/catalog' => 'catalog', '/paywarr/invitations/ABCDEFGH' . strtoupper($tag) => 'shared invitation',
            '/paywarr/friend-pass' => 'friend pass', '/wizarr/friend-pass' => 'friend pass (old address)'] as $path => $page) {
            $guestResponse = $note($get('', $path));
            served($guestResponse->status() === 302 && in_array($to($guestResponse), ['/login', '/shop-access'], true), "$name: $page - guest cannot access it");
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

    require __DIR__ . '/portal.php';
    // In its own scope: it makes its own products, users and forms with this file's browser helpers.
    (function (array $http) use (&$users): void {
        extract($http, EXTR_SKIP);
        require __DIR__ . '/onetime.php';
    })(get_defined_vars());

    // Email verification behind a TLS-terminating reverse proxy (Cloudflare Tunnel, nginx): APP_URL is
    // https, the request reaches the app as plain http from the proxy, and Trusted Proxies is empty.
    // The link is Paymenter's own (NotificationHelper::emailVerificationNotification).
    $setMode('"application"');
    $verifyLink = function (User $user, int $minutes = 60): string {
        if ($minutes === 60) {
            // The link exactly as mailed: Paymenter's notification, read back from its email log.
            $mailOff = config('settings.mail_disable');
            config(['settings.mail_disable' => false]);
            try {
                \App\Models\NotificationTemplate::where('key', 'email_verification')->where('enabled', true)->exists() || throw new RuntimeException('no enabled email_verification template');
                \App\Helpers\NotificationHelper::emailVerificationNotification($user);
            } catch (RuntimeException $e) {
                throw $e;
            } catch (Throwable) {
                // Delivery is not under test; the log entry is written before the mail is queued.
            } finally {
                config(['settings.mail_disable' => $mailOff]);
            }
            preg_match('~https?://[^"\'\s<>]+/email/verify/[^"\'\s<>]+~', html_entity_decode((string) \App\Models\EmailLog::where('to', $user->email)->where('body', 'like', '%/email/verify/%')->latest('id')->value('body')), $m);
            $url = $m[0] ?? '';
        } else {
            $url = \Illuminate\Support\Facades\URL::temporarySignedRoute('verification.verify', now()->addMinutes($minutes), ['id' => $user->getKey(), 'hash' => sha1($user->email)]);
        }
        str_starts_with($url, rtrim(url('/'), '/') . '/') || throw new RuntimeException("verification link not on APP_URL: $url");

        return (string) parse_url($url, PHP_URL_PATH) . '?' . parse_url($url, PHP_URL_QUERY);
    };
    // The address links are made with (Paymenter forces APP_URL as the root).
    $site = rtrim(url('/'), '/');
    $appUrl = config('app.url');
    // End to end through nginx. With an https APP_URL (the MariaDB run) the request arrives as plain
    // http from the proxy, as with Cloudflare Tunnel; the browser run has an http APP_URL.
    $proxied = fn (string $cookie, string $path) => $note(Http::withHeaders(array_filter(['Cookie' => $cookie, 'Host' => (string) parse_url($site, PHP_URL_HOST),
        'X-Forwarded-Proto' => (string) parse_url($site, PHP_URL_SCHEME), 'X-Forwarded-For' => '203.0.113.9']))->withoutRedirecting()->get($base . $path));
    $users['buyer'] = $person('buyer');
    $users['buyer']->forceFill(['email_verified_at' => null])->save();
    $jars['buyer'] = $browser($users['buyer']);
    $link = $verifyLink($users['buyer']);
    $guest = $proxied('', $link);
    served($guest->status() === 302 && $to($guest) === '/login', 'verification link in another browser: sign in first (not the shop landing)');
    $other = $proxied($jars['none'], $link);
    served($other->status() === 403 && str_contains($other->body(), 'data-verify-link="account"') && !$users['buyer']->fresh()->hasVerifiedEmail(),
        'verification link opened while signed in as another account: explained, nothing verified [' . (preg_match('/data-verify-link="(\w+)"/', $other->body(), $v) ? $v[1] : substr(strip_tags($other->body()), 0, 200)) . ']');
    $bad = $proxied($jars['buyer'], preg_replace('/signature=[0-9a-f]{4}/', 'signature=0000', $link));
    served($bad->status() === 403 && str_contains($bad->body(), 'data-verify-link="invalid"') && !$users['buyer']->fresh()->hasVerifiedEmail(),
        'a changed verification link is refused with a page to request a new one');
    $old = $proxied($jars['buyer'], $verifyLink($users['buyer'], -5));
    served($old->status() === 403 && str_contains($old->body(), 'data-verify-link="expired"') && !$users['buyer']->fresh()->hasVerifiedEmail(),
        'an expired verification link says so and offers a new one');
    $ok = $proxied($jars['buyer'], $link);
    served($ok->status() === 302 && $users['buyer']->fresh()->hasVerifiedEmail(),
        'the mailed verification link verifies (' . parse_url($site, PHP_URL_SCHEME) . ' APP_URL through the proxy, no Trusted Proxies, private shop, not yet admitted)');
    served($proxied($jars['buyer'], $link)->status() === 302, 'opening the link again after verification is harmless');
    $setMode(null);
    // The cause, in process: a link signed for https://APP_URL, arriving as http:// from an untrusted proxy.
    \Illuminate\Support\Facades\URL::forceRootUrl('https://admission.example');
    \Illuminate\Support\Facades\URL::forceScheme('https');
    $signed = \Illuminate\Support\Facades\URL::temporarySignedRoute('verification.verify', now()->addHour(), ['id' => 1, 'hash' => sha1('x')]);
    config(['app.url' => 'https://admission.example']);
    $arrived = \Illuminate\Http\Request::create(str_replace('https://', 'http://', $signed), 'GET', [], [], [], ['REMOTE_ADDR' => '192.168.1.235', 'HTTP_X_FORWARDED_PROTO' => 'https']);
    served(!\Illuminate\Support\Facades\URL::hasValidSignature($arrived) && \Illuminate\Support\Facades\URL::alternateHasValidSignature($arrived),
        "cause: Laravel's own check refuses the proxied link that Paymenter's APP_URL check accepts");
    served($arrived->hasValidSignatureWhileIgnoring(), 'the "signed" middleware check now accepts it');
    $tampered = \Illuminate\Http\Request::create(preg_replace('/signature=[0-9a-f]{4}/', 'signature=0000', str_replace('https://', 'http://', $signed)));
    served(!$tampered->hasValidSignatureWhileIgnoring(), 'a changed signature is still refused');
    config(['app.url' => $appUrl]);
    \Illuminate\Support\Facades\URL::forceRootUrl($site);
    \Illuminate\Support\Facades\URL::forceScheme(str_starts_with($site, 'https://') ? 'https' : null);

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
        \App\Models\EmailLog::where('user_id', $user->id)->delete();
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
