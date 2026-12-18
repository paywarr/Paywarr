<?php

// Disposable shop content for docker/theme-test.cjs: products, a running service, an unpaid
// invoice, a ticket, a test gateway, and Paywarr Seasons and Stats switched on.
use App\Models\Category;
use App\Models\Extension;
use App\Models\Gateway;
use App\Models\Invoice;
use App\Models\Product;
use App\Models\Server;
use App\Models\Service;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Paymenter\Extensions\Others\PaywarrSeasons\Events;
use Paymenter\Extensions\Others\PaywarrSeasons\EventStore;

$server = Server::firstOrFail();
$user = User::where('email', 'customer@example.com')->firstOrFail();
Auth::setUser($user);
$currency = DB::table('currencies')->value('code');
foreach (['PaywarrSeasons' => ['calendar' => '1'], 'PaywarrStats' => []] as $name => $settings) {
    $extension = Extension::updateOrCreate(['extension' => $name, 'type' => 'other'], ['enabled' => true, 'name' => $name]);
    foreach ($settings as $key => $value) {
        $extension->settings()->updateOrCreate(['key' => $key], ['value' => $value]);
    }
}
$gateway = Gateway::findOrFail(DB::table('extensions')->insertGetId(['name' => 'Test gateway', 'extension' => 'PayPal_IPN', 'type' => 'gateway',
    'enabled' => 1, 'created_at' => now(), 'updated_at' => now()]));
$gateway->settings()->create(['key' => 'email', 'value' => 'sandbox@example.com']);
$gateway->settings()->create(['key' => 'test_mode', 'value' => '1']);

$category = Category::create(['name' => 'Streaming', 'slug' => 'streaming', 'description' => 'Choose how many screens you need.']);
foreach (['Basic' => 9, 'Standard' => 14, 'Family with every library' => 19] as $name => $price) {
    $product = Product::create(['name' => $name, 'slug' => Illuminate\Support\Str::slug($name), 'category_id' => $category->id, 'server_id' => $server->id,
        'description' => '<p>Movies and series for the household.</p><ul><li>Watch on TV and phone</li><li>Requests included</li></ul>']);
    $plan = $product->plans()->create(['name' => 'Monthly', 'type' => 'recurring', 'billing_period' => 1, 'billing_unit' => 'month']);
    $plan->prices()->create(['currency_code' => $currency, 'price' => $price]);
}
$service = Service::create(['user_id' => $user->id, 'product_id' => $product->id, 'plan_id' => $plan->id, 'status' => 'active',
    'price' => 19, 'quantity' => 1, 'currency_code' => $currency, 'expires_at' => now()->addDays(20)]);
$invoice = Invoice::create(['user_id' => $user->id, 'currency_code' => $currency, 'status' => 'pending', 'due_at' => now()->addDays(7)]);
$invoice->items()->create(['reference_type' => Service::class, 'reference_id' => $service->id, 'price' => 19, 'quantity' => 1, 'description' => $product->name]);
$ticket = Ticket::create(['user_id' => $user->id, 'subject' => 'Playback stops on the living room TV', 'status' => 'open', 'priority' => 'medium']);
$ticket->messages()->create(['user_id' => $user->id, 'message' => 'It stops after ten minutes.']);

EventStore::put('card', Events::clean('card', ['title' => 'Movie week', 'text' => 'A new film every evening.', 'emoji' => '🎬', 'button' => 'See more',
    'link' => '/dashboard', 'where' => 'both', 'starts' => time() - 3600, 'ends' => time() + 86400]));
EventStore::put('vote', Events::clean('vote', ['question' => 'Which series comes next?', 'options' => ['Drama', 'Comedy'], 'subscribers' => false,
    'starts' => time() - 3600, 'ends' => time() + 86400]));
echo 'theme-content-ready ', $service->getRouteKey(), ' ', $invoice->getRouteKey(), ' ', $ticket->getRouteKey();
