<?php

// Disposable shop for tests/console/browser.cjs: a few customers with a known history, a role that may only
// answer tickets, another module with a page of its own, and the console switched on.
use App\Models\Extension;
use App\Models\Invoice;
use App\Models\Plan;
use App\Models\Role;
use App\Models\Service;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;

$plan = Plan::where('type', 'recurring')->with('prices')->firstOrFail();
$price = $plan->prices->first();
Service::withoutEvents(fn () => Invoice::withoutEvents(function () use ($plan, $price) {
    foreach (['Mira Sato' => 12, 'Elias Novak' => 0, 'Freja Dahl' => 40] as $name => $late) {
        [$first, $last] = explode(' ', $name);
        $user = User::create(['first_name' => $first, 'last_name' => $last, 'email' => strtolower("$first.$last@example.com"), 'password' => 'x', 'email_verified_at' => now()]);
        $service = Service::create(['user_id' => $user->id, 'product_id' => $plan->priceable_id, 'plan_id' => $plan->id, 'status' => 'active', 'price' => $price->price, 'quantity' => 1,
            'currency_code' => $price->currency_code, 'expires_at' => now()->addDays(5)]);
        foreach (['paid' => 25, 'pending' => $late] as $status => $days) {
            if ($days) {
                $invoice = Invoice::create(['user_id' => $user->id, 'currency_code' => $price->currency_code, 'status' => $status, 'due_at' => now()->subDays($days)]);
                $invoice->items()->create(['reference_type' => Service::class, 'reference_id' => $service->id, 'price' => $price->price, 'quantity' => 1, 'description' => 'Plan']);
                if ($status === 'paid') {
                    $invoice->transactions()->create(['amount' => $price->price, 'status' => 'succeeded', 'transaction_id' => "console-$user->id"]);
                }
            }
        }
    }
}));
$role = Role::create(['name' => 'Ticket desk', 'permissions' => ['admin.tickets.viewAny', 'admin.tickets.view', 'admin.users.viewAny', 'admin.users.view']]);
User::create(['first_name' => 'Dag', 'last_name' => 'Desk', 'email' => 'desk@example.com', 'password' => Hash::make('Smoke-pass-12345'), 'email_verified_at' => now()])->forceFill(['role_id' => $role->id])->save();
foreach (['PaywarrConsole', 'PaywarrThemeStudio', 'PaywarrSeasons'] as $name) {
    Extension::updateOrCreate(['extension' => $name, 'type' => 'other'], ['name' => $name, 'enabled' => true]);
}
Cache::flush();
echo 'console-ready';
