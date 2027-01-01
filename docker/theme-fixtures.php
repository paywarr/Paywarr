<?php

// Disposable shop content for docker/theme-test.cjs: products (one with a picture), services, paid and unpaid
// invoices, a ticket with a conversation, a test gateway, and Paywarr Seasons and Stats switched on.
use App\Models\Category;
use App\Models\Extension;
use App\Models\Gateway;
use App\Models\Invoice;
use App\Models\Product;
use App\Models\Server;
use App\Models\Service;
use App\Models\Setting;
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
Gateway::create(['name' => 'Payment feedback fixture', 'extension' => 'PaymentFeedbackFixture', 'type' => 'gateway', 'enabled' => true]);

// A drawn picture, so designs are seen with and without artwork.
$picture = imagecreatetruecolor(960, 540);
for ($y = 0; $y < 540; $y++) {
    imageline($picture, 0, $y, 960, $y, imagecolorallocate($picture, 30 + intdiv($y, 5), 58 + intdiv($y, 9), 96 + intdiv($y, 12)));
}
foreach ([[700, 150, 120, [244, 190, 92]], [180, 560, 520, [18, 32, 52]], [620, 610, 640, [11, 21, 37]]] as [$x, $y, $size, $rgb]) {
    imagefilledellipse($picture, $x, $y, $size, $size, imagecolorallocate($picture, ...$rgb));
}
ob_start();
imagepng($picture);
Illuminate\Support\Facades\Storage::disk('public')->put('theme-fixture.png', ob_get_clean());

$category = Category::create(['name' => 'Streaming', 'slug' => 'streaming', 'description' => 'Choose how many screens you need.']);
foreach (['Basic' => 9, 'Standard' => 14, 'Family with every library' => 19] as $name => $price) {
    $product = Product::create(['name' => $name, 'slug' => Illuminate\Support\Str::slug($name), 'category_id' => $category->id, 'server_id' => $server->id,
        'image' => $name === 'Standard' ? 'theme-fixture.png' : null,
        'description' => '<p>Movies and series for the household.</p><ul><li>Watch on TV and phone</li><li>Requests included</li></ul>']);
    $plan = $product->plans()->create(['name' => 'Monthly', 'type' => 'recurring', 'billing_period' => 1, 'billing_unit' => 'month']);
    $plan->prices()->create(['currency_code' => $currency, 'price' => $price]);
    if ($name === 'Standard') { // A choice, so its checkout page has something to configure.
        $product->plans()->create(['name' => 'Yearly', 'type' => 'recurring', 'billing_period' => 1, 'billing_unit' => 'year'])->prices()->create(['currency_code' => $currency, 'price' => 140]);
    }
}
// A category with a single product: its shelf must not grow that product to the whole page.
$lone = Product::create(['name' => 'Kids', 'slug' => 'kids', 'category_id' => Category::create(['name' => 'Kids', 'slug' => 'kids'])->id, 'server_id' => $server->id, 'description' => '<p>Cartoons.</p>']);
$lone->plans()->create(['name' => 'Once', 'type' => 'one-time'])->prices()->create(['currency_code' => $currency, 'price' => 10]);
$product->upgrades()->attach(Product::where('name', 'Standard')->value('id'));
Setting::updateOrCreate(['key' => 'credits_enabled', 'settingable_type' => null], ['value' => '1', 'type' => 'boolean']);
Illuminate\Support\Facades\Cache::forget('settings');
$service = Service::create(['user_id' => $user->id, 'product_id' => $product->id, 'plan_id' => $plan->id, 'status' => 'active',
    'price' => 19, 'quantity' => 1, 'currency_code' => $currency, 'expires_at' => now()->addDays(20)]);
$invoice = Invoice::create(['user_id' => $user->id, 'currency_code' => $currency, 'status' => 'pending', 'due_at' => now()->addDays(7)]);
$invoice->items()->create(['reference_type' => Service::class, 'reference_id' => $service->id, 'price' => 19, 'quantity' => 1, 'description' => $product->name]);
// What a customer of some months has: earlier invoices, and subscriptions in other states.
foreach ([1, 2] as $month) {
    $paid = Invoice::create(['user_id' => $user->id, 'currency_code' => $currency, 'status' => 'paid', 'due_at' => now()->subMonths($month)]);
    $paid->items()->create(['reference_type' => Service::class, 'reference_id' => $service->id, 'price' => 19, 'quantity' => 1, 'description' => $product->name]);
}
// One of 19 with 5 given back: a credit note, and the payment it was refunded from.
$credited = Invoice::create(['user_id' => $user->id, 'currency_code' => $currency, 'status' => 'paid', 'due_at' => now()->subMonths(3)]);
$credited->items()->create(['reference_type' => Service::class, 'reference_id' => $service->id, 'price' => 19, 'quantity' => 1, 'description' => $product->name]);
$credited->adjustmentNotes()->create(['type' => App\Enums\AdjustmentNoteType::Credit->value, 'number' => 'CN-FIXTURE-1', 'amount' => -5, 'description' => 'Two days without service',
    'status' => App\Enums\AdjustmentNoteStatus::Active->value]);
$credited->transactions()->create(['gateway_id' => $gateway->id, 'amount' => 19, 'refunded_amount' => 5, 'fee' => 0, 'transaction_id' => 'FIXTURE-1', 'status' => App\Enums\InvoiceTransactionStatus::Succeeded]);
Illuminate\Database\Eloquent\Model::withoutEvents(function () use ($user, $currency) {
    foreach (['Basic' => 'cancelled', 'Standard' => 'suspended'] as $name => $status) {
        $product = Product::where('name', $name)->firstOrFail();
        Service::create(['user_id' => $user->id, 'product_id' => $product->id, 'plan_id' => $product->plans()->firstOrFail()->id, 'status' => $status,
            'price' => 9, 'quantity' => 1, 'currency_code' => $currency, 'expires_at' => now()->subDays(3)]);
    }
});
$ticket = Ticket::create(['user_id' => $user->id, 'subject' => 'Playback stops on the living room TV', 'status' => 'open', 'priority' => 'medium']);
$ticket->messages()->create(['user_id' => $user->id, 'message' => 'It stops after ten minutes.']);
$ticket->messages()->create(['user_id' => User::where('email', 'smoke@example.com')->value('id') ?? $user->id, 'message' => "Thanks, we see it. Please try:\n\n1. Restart the app\n2. Choose **Original** quality"]);
Ticket::create(['user_id' => $user->id, 'subject' => 'Change my email address', 'status' => 'closed', 'priority' => 'low'])
    ->messages()->create(['user_id' => $user->id, 'message' => 'Done, thank you.']);

EventStore::put('card', Events::clean('card', ['title' => 'Movie week', 'text' => 'A new film every evening.', 'emoji' => '🎬', 'button' => 'See more',
    'link' => '/dashboard', 'where' => 'both', 'starts' => time() - 3600, 'ends' => time() + 86400]));
EventStore::put('vote', Events::clean('vote', ['question' => 'Which series comes next?', 'options' => ['Drama', 'Comedy'], 'subscribers' => false,
    'starts' => time() - 3600, 'ends' => time() + 86400]));
// A staff-only Bitcoin Sandbox method with a misleading custom name: the actual network must win.
$btcGateway=Gateway::create(['name'=>'Bitcoin live label fixture','extension'=>'PaywarrBTCPay','type'=>'gateway','enabled'=>true]);
foreach (['checkout_mode'=>'sandbox','test_url'=>'https://btcpay.invalid','test_store'=>'fixture','test_api_key'=>'fixture-token'] as $key=>$value) {
    $btcGateway->settings()->create(['key'=>$key,'value'=>$value,'encrypted'=>$key==='test_api_key']);
}
$staff=User::where('email','smoke@example.com')->firstOrFail();
// Disposable screenshot fixture only: reserved .invalid endpoints and synthetic address.
// Never initiate checkout or contact a real provider in the browser suite.
$xmrGateway=Gateway::updateOrCreate(['extension'=>'PaywarrMoneroPay','type'=>'gateway'], ['name'=>'Monero live label fixture','enabled'=>true]);
$xmrGateway->settings()->updateOrCreate(['key'=>'checkout_mode'], ['value'=>'sandbox']);
\Paymenter\Extensions\Gateways\PaywarrMoneroPay\ConfigStore::save('stagenet',[
    'URL'=>'https://monero.invalid','USER'=>'fixture','PASSWORD'=>'fixture-only',
    'WALLET_RPC_URL'=>'https://wallet.invalid','DAEMON_RPC_URL'=>'https://daemon.invalid',
    'WALLET_AUTH'=>'basic','RPC_USER'=>'fixture','RPC_PASSWORD'=>'fixture-only','DAEMON_AUTH'=>'none',
    'WALLET_PRIMARY'=>'5'.str_repeat('1',94),
],(int)$staff->id);
$staffInvoice=new Invoice(['user_id'=>$staff->id,'currency_code'=>'USD','status'=>'pending','due_at'=>now()->addDays(7)]);
$staffInvoice->send_create_email=false;
$staffInvoice->save();
$staffInvoice->items()->create(['price'=>19,'quantity'=>1,'description'=>'Testnet fixture']);
echo 'theme-content-ready ', $service->getRouteKey(), ' ', $invoice->getRouteKey(), ' ', $ticket->getRouteKey(), ' ', Illuminate\Support\Facades\Password::createToken($user), ' ', $staffInvoice->getRouteKey(), ' ', $credited->getRouteKey(), ' ', Service::where('user_id', $user->id)->where('status', 'suspended')->firstOrFail()->getRouteKey();
