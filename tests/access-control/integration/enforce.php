<?php

declare(strict_types=1);

// Storefront and purchase enforcement on the real Paymenter database (SQLite
// or MariaDB), with this checkout's Paywarr. Writes the protected mode row only
// for this fixture and removes it again; nothing else is switched on.

use App\Exceptions\DisplayException;
use App\Models\Order;
use App\Models\Service;
use App\Models\ServiceUpgrade;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Paymenter\Extensions\Servers\Wizarr\AccessControl\AdmissionGuard;
use Paymenter\Extensions\Servers\Wizarr\AccessControl\AdmissionStore as Store;
use Paymenter\Extensions\Servers\Wizarr\AccessControl\AdmissionWorkflow as Flow;
use Paymenter\Extensions\Servers\Wizarr\ShopGate;

function enforced(bool $condition, string $what): void
{
    if (!$condition) {
        throw new RuntimeException($what);
    }
    echo "  ok    $what\n";
}

/** Runs $fn in a transaction like Paymenter's checkout; returns the refusal message or null. */
function purchase(callable $fn): ?string
{
    try {
        DB::transaction($fn);

        return null;
    } catch (DisplayException $e) {
        return $e->getMessage();
    }
}

AdmissionGuard::register();
app('router')->pushMiddlewareToGroup('web', ShopGate::class);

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
$person = fn (string $name, ?int $role = null, bool $verified = true) => User::forceCreate(['first_name' => 'IT', 'last_name' => $name,
    'email' => "$name-$tag@example.com", 'password' => bcrypt(bin2hex(random_bytes(16))), 'role_id' => $role, 'email_verified_at' => $verified ? now() : null]);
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
$http = function (string $path): \Symfony\Component\HttpFoundation\Response {
    return app(\Illuminate\Contracts\Http\Kernel::class)->handle(Request::create($path, 'GET'));
};
$gate = function (string $routeName): \Symfony\Component\HttpFoundation\Response {
    $request = Request::create('/' . $routeName, 'GET');
    $route = new \Illuminate\Routing\Route('GET', '/' . $routeName, []);
    $route->name($routeName);
    $request->setRouteResolver(fn () => $route);

    return (new ShopGate)->handle($request, fn () => response('shop'));
};
$order = fn (User $owner) => fn () => Order::create(['user_id' => $owner->id, 'currency_code' => $GLOBALS['itCurrency']]);

$users = [];
$catalog = [];
$before = $modeRow()->first();
try {
    $GLOBALS['itCurrency'] = DB::table('currencies')->value('code') ?? 'USD';
    if (!DB::table('currencies')->where('code', $GLOBALS['itCurrency'])->exists()) {
        DB::table('currencies')->insert(['code' => 'USD']);
    }
    $role = DB::table('roles')->value('id') ?? DB::table('roles')->insertGetId(['name' => "IT staff $tag", 'permissions' => '["*"]', 'created_at' => now(), 'updated_at' => now()]);
    $users = ['approved' => $person('approved'), 'revoked' => $person('revoked'), 'none' => $person('none'),
        'unverified' => $person('unverified', null, false), 'staff' => $person('staff', (int) $role)];
    $admit($users['approved']);
    $admit($users['revoked'], true);
    $admit($users['unverified']);
    $category = DB::table('categories')->insertGetId(['name' => "IT $tag", 'slug' => "it-$tag", 'created_at' => now(), 'updated_at' => now()]);
    $product = DB::table('products')->insertGetId(['category_id' => $category, 'name' => "IT $tag", 'slug' => "it-$tag", 'created_at' => now(), 'updated_at' => now()]);
    $catalog = [$category, $product];
    $service = fn (User $owner) => fn () => Service::create(['user_id' => $owner->id, 'product_id' => $product, 'currency_code' => $GLOBALS['itCurrency'], 'price' => 5, 'quantity' => 1]);

    // Public (no mode row, as on every install today): nothing changes.
    $setMode(null);
    Auth::setUser($users['revoked']);
    enforced(purchase($order($users['revoked'])) === null, 'Public: any customer can check out, as before');
    Auth::forgetUser();
    enforced($http('/cart')->getStatusCode() !== 302 || !str_contains((string) $http('/cart')->headers->get('Location'), '/login'), 'Public: the cart is not sent to sign-in by the access gate');

    foreach (['"application"' => 'Application Only', '"invite"' => 'Invite Only'] as $value => $name) {
        $setMode($value);
        Auth::forgetUser();
        $response = $http('/cart');
        enforced($response->getStatusCode() === 302 && str_contains((string) $response->headers->get('Location'), '/login'), "$name: a guest asking for the cart is sent to sign in");
        if (\Illuminate\Support\Facades\Route::has('extensions.wizarr.catalog')) {
            $response = $http('/catalog');
            enforced($response->getStatusCode() === 302, "$name: Paywarr's catalog is closed to guests");
        } else {
            echo "  -     $name: Paywarr's routes are not registered in this fixture (no Wizarr server); the catalog is covered by ShopGate::ADMISSION_ROUTES\n";
        }

        // Signed in: ShopGate itself on the named shop route (a fixture request carries no session to sign in with).
        Auth::setUser($users['revoked']);
        $response = $gate('cart');
        enforced($response->getStatusCode() === 302 && str_ends_with((string) $response->headers->get('Location'), '/dashboard'), "$name: a revoked customer is kept out of the cart page");
        Auth::setUser($users['approved']);
        enforced($gate('cart')->getContent() === 'shop', "$name: an approved customer gets the cart page");
        Auth::setUser($users['unverified']);
        enforced(str_contains((string) $gate('products.checkout')->headers->get('Location'), 'verif'), "$name: an unverified customer is sent to verify their email");
        Auth::setUser($users['staff']);
        enforced($gate('cart')->getContent() === 'shop', "$name: staff get the cart page");
        Auth::setUser($users['revoked']);
        enforced($gate('dashboard')->getContent() === 'shop' && $gate('invoices.show')->getContent() === 'shop', "$name: a revoked customer keeps the dashboard and invoices");
        $orders = Order::where('user_id', $users['revoked']->id)->count();
        enforced(purchase($order($users['revoked'])) !== null, "$name: a revoked customer's checkout is refused in the transaction (direct or Livewire request, any theme)");
        enforced(purchase($service($users['revoked'])) !== null, "$name: a service for a revoked customer (Paywarr invitation or gift flow) is refused");
        enforced(Order::where('user_id', $users['revoked']->id)->count() === $orders, "$name: the refused order was rolled back");

        Auth::setUser($users['none']);
        enforced(purchase($order($users['none'])) !== null, "$name: an account without admission cannot buy");
        Auth::setUser($users['unverified']);
        enforced(purchase($order($users['unverified'])) === 'Verify your email address before you buy.', "$name: approved but unverified must verify first");

        Auth::setUser($users['approved']);
        enforced(purchase($order($users['approved'])) === null, "$name: an approved customer checks out");
        enforced(purchase($order($users['revoked'])) !== null, "$name: an approved customer cannot buy for a revoked one");

        // Impersonation (Paymenter's middleware: the admin's request runs as the customer).
        Auth::setUser($users['staff']);
        Auth::onceUsingId($users['revoked']->id);
        enforced(purchase($order($users['revoked'])) !== null, "$name: an admin impersonating a revoked customer gets the customer's rights, not staff's");

        Auth::setUser($users['staff']);
        enforced(purchase($order($users['revoked'])) === null, "$name: staff can still create an order for any customer");

        // Existing obligations: background work (renewals, jobs) is not an authenticated purchase.
        Auth::forgetUser();
        enforced(purchase($service($users['revoked'])) === null, "$name: console and queue work (renewals, admin commands) is not blocked");
        $existing = Service::where('user_id', $users['revoked']->id)->latest('id')->firstOrFail();
        Auth::setUser($users['revoked']);
        enforced(purchase(fn () => ServiceUpgrade::create(['service_id' => $existing->id, 'plan_id' => 0, 'product_id' => $product, 'invoice_id' => 0])) !== null,
            "$name: a revoked customer cannot upgrade (a new purchase)");
    }

    // Fail closed.
    $setMode('"bogus"');
    Auth::setUser($users['approved']);
    enforced(purchase($order($users['approved'])) === 'Purchases are paused right now. Please try again shortly.', 'an invalid mode refuses purchases (fail closed)');
    Auth::forgetUser();
    $response = $http('/cart');
    enforced($response->getStatusCode() === 302, 'an invalid mode closes the cart page (fail closed)');
} finally {
    Auth::forgetUser();
    $modeRow()->delete();
    if ($before !== null) {
        DB::table('properties')->insert((array) $before);
    }
    foreach ($users as $user) {
        foreach ([Store::key($user->email), Store::userKey((int) $user->id)] as $key) {
            DB::table('properties')->where('model_type', 'paywarr')->where('model_id', 0)->where('key', $key)->delete();
        }
        Service::where('user_id', $user->id)->delete();
        Order::where('user_id', $user->id)->delete();
        $user->delete();
    }
    if ($catalog) {
        DB::table('products')->where('id', $catalog[1])->delete();
        DB::table('categories')->where('id', $catalog[0])->delete();
    }
}
echo "ADMISSION-ENFORCEMENT-INTEGRATION-OK\n";
