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
use Paymenter\Extensions\Servers\Paywarr\AccessControl\AdmissionGuard;
use Paymenter\Extensions\Servers\Paywarr\AccessControl\AdmissionStore as Store;
use Paymenter\Extensions\Servers\Paywarr\AccessControl\AdmissionWorkflow as Flow;
use Paymenter\Extensions\Servers\Paywarr\ShopGate;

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
// This fixture installs the middleware without provisioning the extension.
// The actual portal and all of its routes are tested by http.php with a server.
if (!\Illuminate\Support\Facades\Route::has('extensions.wizarr.shop-access')) {
    \Illuminate\Support\Facades\Route::get('/shop-access', fn () => response('private landing'))->name('extensions.wizarr.shop-access');
    app('router')->getRoutes()->refreshNameLookups();
}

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
/** Paymenter's ImpersonateMiddleware with $admin signed in and impersonating $target; returns 'bought' or the refusal. */
$impersonate = function (User $admin, User $target, callable $purchase): string {
    $request = Request::create('/cart', 'GET');
    $session = app('session')->driver();
    $session->start();
    $session->put('impersonating', $target->id);
    $request->setLaravelSession($session);
    Auth::forgetUser();
    Auth::setUser($admin);
    $result = (new \App\Http\Middleware\ImpersonateMiddleware)->handle($request, fn () => response(purchase($purchase) ?? 'bought'))->getContent();
    $session->forget('impersonating');
    Auth::forgetUser();

    return $result;
};
$order = fn (User $owner) => fn () => Order::create(['user_id' => $owner->id, 'currency_code' => $GLOBALS['itCurrency']]);

$users = [];
$roles = [];
$catalog = [];
$before = $modeRow()->first();
try {
    $GLOBALS['itCurrency'] = DB::table('currencies')->value('code') ?? 'USD';
    if (!DB::table('currencies')->where('code', $GLOBALS['itCurrency'])->exists()) {
        DB::table('currencies')->insert(['code' => 'USD']);
    }
    // Paymenter roles, each with only the permissions named (the admin's '*' role among them).
    foreach (['all' => ['*'], 'orders' => ['admin.orders.create'], 'services' => ['admin.services.update'], 'support' => ['admin.tickets.view'],
        'impersonator' => ['admin.users.impersonate']] as $name => $permissions) {
        $roles[$name] = DB::table('roles')->insertGetId(['name' => "IT $name $tag", 'permissions' => json_encode($permissions), 'created_at' => now(), 'updated_at' => now()]);
    }
    $users = ['approved' => $person('approved'), 'revoked' => $person('revoked'), 'none' => $person('none'),
        'unverified' => $person('unverified', null, false), 'staff' => $person('staff', $roles['all']), 'seller' => $person('seller', $roles['orders']),
        'provisioner' => $person('provisioner', $roles['services']), 'support' => $person('support', $roles['support']),
        'impersonator' => $person('impersonator', $roles['impersonator']), 'race' => $person('race')];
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
        enforced($response->getStatusCode() === 302 && str_ends_with((string) $response->headers->get('Location'), '/shop-access'), "$name: a guest asking for the cart is sent to the private entry");
        if (\Illuminate\Support\Facades\Route::has('extensions.wizarr.catalog')) {
            $response = $http('/catalog');
            enforced($response->getStatusCode() === 302, "$name: Paywarr's catalog is closed to guests");
        } else {
            echo "  -     $name: no Wizarr server in this process; Paywarr's catalog, invitations and friend pass are checked over HTTP (http.php)\n";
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

        // Impersonation, through Paymenter's own middleware: with admin.users.impersonate the request runs as the customer.
        enforced($impersonate($users['staff'], $users['revoked'], $order($users['revoked'])) !== 'bought', "$name: an admin impersonating a revoked customer gets the customer's rights, not staff's");
        enforced($impersonate($users['impersonator'], $users['approved'], $order($users['approved'])) === 'bought', "$name: impersonating an approved customer, the customer can buy");
        enforced($impersonate($users['impersonator'], $users['revoked'], $order($users['revoked'])) !== 'bought', "$name: an impersonator without selling permissions cannot buy for a revoked customer");
        enforced($impersonate($users['seller'], $users['revoked'], $order($users['revoked'])) === 'bought', "$name: without admin.users.impersonate the session is dropped and the seller acts as staff");

        // Staff exceptions are per permission; any other role is a customer.
        Auth::setUser($users['seller']);
        enforced(purchase($order($users['revoked'])) === null, "$name: admin.orders.create may create an order for any customer");
        enforced(purchase($service($users['revoked'])) !== null, "$name: admin.orders.create alone may not create a service for a revoked customer");
        enforced(purchase($service($users['seller'])) !== null, "$name: order-only staff cannot bypass admission to create its own service");
        enforced(purchase($service($users['approved'])) !== null, "$name: order-only staff cannot bypass admission with an approved service owner");
        Auth::setUser($users['provisioner']);
        enforced(purchase($service($users['revoked'])) === null, "$name: admin.services.update may give a service to any customer (Paywarr's admin pages)");
        enforced(purchase($order($users['revoked'])) !== null, "$name: admin.services.update alone may not create an order for a revoked customer");
        enforced(purchase($order($users['provisioner'])) !== null, "$name: service-only staff cannot bypass admission to place its own order");
        enforced(purchase($order($users['approved'])) !== null, "$name: service-only staff cannot bypass admission with an approved order owner");
        Auth::setUser($users['support']);
        enforced(purchase($order($users['support'])) !== null, "$name: a support role without admission cannot buy for itself");
        enforced(purchase($order($users['revoked'])) !== null, "$name: a support role cannot buy for a revoked customer");
        enforced($gate('cart')->getStatusCode() === 302, "$name: a support role without admission is kept out of the cart page");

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

    // Revocation racing a purchase: the checkout reads the account binding locked, so the two serialize.
    // A second connection revokes while the checkout transaction is between its check and its insert.
    $setMode('"application"');
    $admit($users['race']);
    $driver = DB::connection()->getDriverName();
    config(['database.connections.it_race' => config('database.connections.' . config('database.default'))]);
    $other = DB::connection('it_race');
    if ($driver === 'sqlite') {
        $other->getPdo()->exec('PRAGMA busy_timeout = 300');
    } else {
        $other->statement('SET SESSION innodb_lock_wait_timeout = 1');
    }
    Auth::setUser($users['race']);
    $bought = $revoked = false;
    $why = [];
    DB::beginTransaction();
    try {
        AdmissionGuard::check($users['race']->id, AdmissionGuard::ORDER);
        try {
            $other->transaction(function () use ($other, $users): void {
                $row = $other->table('properties')->where('model_type', 'paywarr')->where('model_id', 0)->where('key', Store::userKey((int) $users['race']->id))->lockForUpdate()->first();
                $binding = json_decode((string) $row->value, true);
                $binding['state'] = 'revoked';
                $other->table('properties')->where('id', $row->id)->update(['value' => json_encode($binding)]);
            });
            $revoked = true;
        } catch (Throwable $e) {
            $why[] = 'revoke: ' . substr($e->getMessage(), 0, 160);
            // A failed commit can leave SQLite's write lock with that connection: close it, as a crashed worker would.
            DB::disconnect('it_race');
        }
        Order::create(['user_id' => $users['race']->id, 'currency_code' => $GLOBALS['itCurrency']]);
        DB::commit();
        $bought = true;
    } catch (Throwable $e) {
        DB::rollBack();
        $why[] = 'purchase: ' . substr($e->getMessage(), 0, 160);
    }
    DB::disconnect('it_race');
    echo '        (' . $driver . ': ' . ($bought ? 'purchase committed' : 'purchase refused') . ', ' . ($revoked ? 'revocation committed' : 'revocation waited') . ")\n";
    enforced(!($bought && $revoked), 'a purchase and a revocation of the same account never both commit across the check');
    enforced($bought || $revoked, 'one of them goes through (' . implode('; ', $why) . ')');
    if ($revoked) {
        enforced(purchase($order($users['race'])) !== null, 'after the revocation commits, the next purchase is refused');
    }

    // Yearly billing (Paywarr's "Save with yearly") is a new commitment; going back to monthly is not.
    Auth::forgetUser();
    $productModel = \App\Models\Product::findOrFail($product);
    foreach ([[1, 'month', 10], [1, 'year', 100]] as [$period, $unit, $price]) {
        $productModel->plans()->create(['name' => "$period $unit", 'type' => 'recurring', 'billing_period' => $period, 'billing_unit' => $unit])
            ->prices()->create(['price' => $price, 'currency_code' => $GLOBALS['itCurrency']]);
    }
    $monthly = $productModel->plans()->where('billing_unit', 'month')->firstOrFail();
    $subscription = fn (User $owner) => Service::create(['user_id' => $owner->id, 'product_id' => $product, 'plan_id' => $monthly->id, 'status' => 'active',
        'currency_code' => $GLOBALS['itCurrency'], 'price' => 10, 'quantity' => 1, 'expires_at' => now()->addDays(10)]);
    $paywarr = new \Paymenter\Extensions\Servers\Paywarr\Paywarr([]);
    $revokedService = $subscription($users['revoked']);
    $approvedService = $subscription($users['approved']);
    $setMode(null);
    Auth::setUser($users['revoked']);
    enforced($paywarr->yearlyOffer($revokedService->fresh()) !== null, 'Public: the yearly offer is there (control)');
    $setMode('"application"');
    enforced($paywarr->yearlyOffer($revokedService->fresh()) === null, 'a revoked customer is not offered yearly billing');
    try {
        $paywarr->switchToYearly($revokedService->fresh(), ['plan' => $productModel->plans()->where('billing_unit', 'year')->first(), 'yearly' => 100.0]);
        enforced(false, 'a revoked customer cannot switch to yearly');
    } catch (DisplayException) {
        enforced((int) $revokedService->fresh()->plan_id === (int) $monthly->id, 'a revoked customer cannot switch to yearly, even posting directly');
    }
    Auth::setUser($users['approved']);
    enforced($paywarr->yearlyOffer($approvedService->fresh()) !== null, 'an approved customer is still offered yearly billing');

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
    DB::table('roles')->whereIn('id', array_values($roles))->delete();
    if ($catalog) {
        foreach (\App\Models\Plan::where('priceable_type', \App\Models\Product::class)->where('priceable_id', $catalog[1])->get() as $plan) {
            $plan->prices()->delete();
            $plan->delete();
        }
        DB::table('products')->where('id', $catalog[1])->delete();
        DB::table('categories')->where('id', $catalog[0])->delete();
    }
}
echo "ADMISSION-ENFORCEMENT-INTEGRATION-OK\n";
