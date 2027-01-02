<?php

// The checks of stage 6: each provider's key right, wrong, missing, for tests and unreachable; that nothing but reading is asked of them;
// what "Ready to sell" makes of it; and putting something off for one person.
use App\Models\Gateway;
use App\Models\Setting;
use App\Models\User;
use App\Providers\SettingsProvider;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Paymenter\Extensions\Others\PaywarrConsole\Prefs;
use Paymenter\Extensions\Others\PaywarrConsole\Queue;
use Paymenter\Extensions\Servers\Paywarr\Admin\Probes;
use Paymenter\Extensions\Servers\Paywarr\Admin\Standing;
use Paymenter\Extensions\Servers\Paywarr\Connections;
use Paymenter\Extensions\Servers\Paywarr\Paywarr;

$check = function (bool $right, string $what): void {
    if (!$right) {
        throw new RuntimeException($what);
    }
};
$fresh = function (): void {
    SettingsProvider::flushCache();
    SettingsProvider::getSettings();
    Standing::forget();
    foreach (['paywarr.console.queue', 'paywarr.console.prefs'] as $kept) {
        request()->attributes->remove($kept);
    }
};
$row = function (string $id) use ($fresh): ?array {
    $fresh();

    return Standing::find($id);
};
Mail::fake();
$asked = [];
$say = 200;
Http::swap(new Illuminate\Http\Client\Factory);
Http::fake(function (Request $request) use (&$asked, &$say) {
    $asked[] = $request->method() . ' ' . strtok($request->url(), '?');

    return $say === 0 ? throw new ConnectionException('down') : Http::response(['error' => 'secret-key is wrong'], $say);
});
$owner = User::whereRelation('role', 'permissions', 'like', '%"*"%')->firstOrFail();
Auth::login($owner);
DB::beginTransaction();
try {
    Paywarr::storePut('connection-health', []);
    Gateway::query()->get()->each->update(['enabled' => false]);
    $gateway = function (string $extension, array $settings): Gateway {
        $gateway = Gateway::forceCreate(['name' => $extension, 'extension' => $extension, 'type' => 'gateway', 'enabled' => true]);
        foreach ($settings as $key => $value) {
            $gateway->settings()->create(['key' => $key, 'value' => $value]);
        }

        return $gateway->load('settings');
    };
    $step = function (string $name) use ($fresh): ?array {
        $fresh();

        return array_column(Standing::ready(), null, 'name')[$name] ?? null;
    };
    $check($step('Customers can pay')['state'] === 'look', 'no payment method');

    foreach ([['Stripe', ['stripe_secret_key' => 'rk_live_x', 'stripe_publishable_key' => 'pk_live_x'], ['stripe_secret_key' => 'rk_test_x', 'stripe_publishable_key' => 'pk_test_x']],
        ['PayPal', ['client_id' => 'a', 'client_secret' => 'b'], ['client_id' => 'a', 'client_secret' => 'b', 'test_mode' => '1']], ['Mollie', ['api_key' => 'live_x'], ['api_key' => 'test_x']]] as [$name, $live, $trial]) {
        $one = $gateway($name, $live);
        $id = "gateway:$one->id";
        $check($row($id)['state'] === 'unknown', "$name before it is asked");
        foreach ([200 => 'good', 401 => 'error', 403 => 'unknown', 500 => 'unknown', 0 => 'error'] as $say => $is) {
            Probes::gateway($one);
            $found = $row($id);
            $check($found['state'] === $is && !str_contains($found['says'], 'secret-key'), "$name answers $say: " . json_encode($found));
        }
        $say = 200;
        Probes::gateway($one);
        $check($step('Customers can pay')['state'] === 'good', "$name takes payment");
        // The answer was about other settings.
        $one->settings()->first()->update(['value' => 'changed']);
        $check($row($id)['state'] === 'unknown', "$name after its settings changed");
        $one->update(['enabled' => false]);
        $test = $gateway($name, $trial);
        Probes::gateway($test);
        $check($row("gateway:$test->id")['state'] === 'look' && $step('Customers can pay')['state'] === 'look', "$name with a key for tests");
        $test->update(['enabled' => false]);
        $empty = $gateway($name, []);
        $before = count($asked);
        Probes::gateway($empty);
        $check($row("gateway:$empty->id")['state'] === 'error' && count($asked) === $before, "$name without a key asks nobody");
        $empty->update(['enabled' => false]);
    }
    $mixed = $gateway('Stripe', ['stripe_secret_key' => 'sk_live_x', 'stripe_publishable_key' => 'pk_test_x']);
    $check(Probes::gateway($mixed)['ok'] === false, 'keys that do not belong together');
    $check(array_diff($asked, ['GET https://api.stripe.com/v1/payment_intents', 'GET https://api.mollie.com/v2/methods', 'POST https://api-m.paypal.com/v1/oauth2/token', 'POST https://api-m.sandbox.paypal.com/v1/oauth2/token']) === [], 'something else was asked: ' . implode(', ', array_unique($asked)));

    // A method Paywarr does not know is not asked by the hour.
    $asked = [];
    $other = $gateway('PayPal_IPN', []);
    $mixed->update(['enabled' => false]);
    Setting::updateOrCreate(['key' => 'mail_disable', 'settingable_type' => null], ['value' => true, 'type' => 'boolean']);
    $fresh();
    Probes::run();
    $check($asked === [] && $row("gateway:$other->id")['state'] === 'unknown' && $step('Customers can pay')['state'] === 'unknown', 'a method that cannot be tested is unknown, and not ready');

    // The staff webhook: asked about, never posted to.
    $hook = 'https://discord.com/api/webhooks/1/abc';
    foreach ([200 => [true, false], 404 => [false, false], 500 => [true, true]] as $say => [$ok, $unsure]) {
        $answer = Connections::test('alerts', ['alert_webhook' => $hook]);
        $check([$answer['ok'], !empty($answer['unsure'])] === [$ok, $unsure], "the webhook answers $say");
    }
    $check(!empty(Connections::test('alerts', ['alert_webhook' => 'https://example.com/hook'])['unsure']) && array_unique($asked) === ["GET $hook"], 'another webhook is unknown and not touched');

    // The heartbeat's answer is kept, good and bad.
    $paywarr = new class([]) extends Paywarr
    {
        public function config($key)
        {
            return $key === 'heartbeat_url' ? 'https://example.com/beat' : null;
        }

        public function healthProblems(array $retry, ?iterable $active = null, ?int $now = null): array
        {
            return [];
        }
    };
    foreach ([true, false] as $up) {
        $paywarr->reportHealth([], [], fn () => $up ?: throw new RuntimeException('HTTP 500'));
        $check(Connections::health()['heartbeat']['ok'] === $up, 'the heartbeat');
    }

    // The shop's own settings.
    $put = fn (string $key, mixed $value) => Setting::updateOrCreate(['key' => $key, 'settingable_type' => null], ['value' => $value, 'type' => is_bool($value) ? 'boolean' : 'string']);
    $check($row('mail')['state'] === 'look', 'mail that is off');
    $put('mail_disable', false);
    $put('mail_host', '127.0.0.1');
    $put('mail_port', '1');
    $check($row('mail')['state'] === 'unknown', 'mail nobody has tried');
    Probes::mail();
    $check($row('mail')['state'] === 'error', 'a mail server that is away');
    $put('mail_host', 'mail.example.com');
    $check($row('mail')['state'] === 'unknown' && $row('mail:arrives')['state'] === 'unknown', 'mail with a new server');
    foreach (['' => 'look', 'terms' => 'look', 'https://example.com/terms' => 'good'] as $terms => $is) {
        $put('tos', $terms);
        $check($row('terms')['state'] === $is, "terms: $terms");
    }
    $put('registration_disabled', true);
    $check($row('door')['state'] === 'look' && $step('New customers can come in')['state'] === 'look', 'a closed door');
    User::whereNotNull('role_id')->get()->each->update(['tfa_secret' => 'x']);
    $check($row('staff:two-step')['state'] === 'good', 'staff with two steps');
    User::findOrFail($owner->id)->update(['tfa_secret' => null]);
    $check($row('staff:two-step')['state'] === 'look' && !str_contains($row('staff:two-step')['says'], 'passkey'), 'one without');
    // A passkey is said, but it is no second step: Paymenter still lets the password in alone.
    DB::table('passkeys')->insert(['user_id' => $owner->id, 'name' => 'Phone', 'credential_id' => 'x', 'credential' => '{}', 'created_at' => now(), 'updated_at' => now()]);
    $check($row('staff:two-step')['state'] === 'look' && str_contains($row('staff:two-step')['says'], 'One of them has a passkey'), 'one with a passkey: ' . $row('staff:two-step')['says']);
    foreach ([[null, 'unknown'], [time() - 60, 'good'], [time() - 31 * 86400, 'look']] as [$at, $is]) {
        $at === null || Paywarr::storePut('backup-made', ['at' => $at]);
        $check($row('backup')['state'] === $is, "backup: $is");
    }
    $check($row('backup:database')['state'] === 'unknown' && !isset(Paywarr::backupData()['data']['backup-made']), 'the database is unknown');

    // Put off: for one person, until tomorrow, and back at once when it changes.
    $find = function (string $title) use ($fresh): ?array {
        $fresh();

        return array_column(Queue::items(), null, 'title')[$title] ?? null;
    };
    $put('tos', '');
    $item = $find('Terms');
    $count = Queue::count();
    $check(Queue::putOff($item['key']) && $find('Terms') === null && Queue::count() === $count - 1, 'it is put off');
    $check($row('terms')['state'] === 'look', 'Health still has it');
    $put('timezone', 'Europe/Copenhagen');
    $fresh();
    Queue::takeBack($item['key']);
    Queue::putOff($item['key']);
    $fresh();
    $check(preg_match('/Comes back \w+ 06:00/', Livewire\Livewire::test(Paymenter\Extensions\Others\PaywarrConsole\Admin\Pages\Waiting::class)->html()) === 1, 'it says when, in the shop\'s own time');
    $put('timezone', 'UTC');
    $fresh();
    $check(!Queue::putOff(str_repeat('a', 32)), 'something that is not there');
    $second = User::forceCreate(['first_name' => 'Second', 'last_name' => 'Owner', 'email' => 'second-owner@example.com', 'password' => 'x', 'role_id' => $owner->role_id]);
    Auth::login($second);
    $check($find('Terms') !== null, 'a colleague still has it');
    Auth::login($owner);
    $put('tos', 'not a link');
    $check($find('Terms') !== null, 'it comes back when it changes');
    $put('tos', '');
    $check($find('Terms') === null, 'the first is still put off');
    $fresh();
    Queue::takeBack($item['key']);
    $check($find('Terms') !== null, 'it is taken back');
    Queue::putOff($item['key']);
    DB::table('properties')->where('model_type', Prefs::TYPE)->where('model_id', $owner->id)->update(['value' => json_encode(['later' => [$item['key'] => time() - 1]])]);
    $check($find('Terms') !== null, 'tomorrow it is back');

    // Hidden for good: only advice, for one person, and back when it says something else.
    $check(Queue::hide($item['key']) && $find('Terms') === null, 'it is hidden');
    $check($row('terms')['state'] === 'look', 'Health still has what is hidden');
    Carbon\Carbon::setTestNow(now()->addYear());
    $check($find('Terms') === null, 'and a year later');
    Carbon\Carbon::setTestNow();
    $check(str_contains(Livewire\Livewire::test(Paymenter\Extensions\Others\PaywarrConsole\Admin\Pages\Waiting::class)->html(), 'Hidden until you take it back'), 'the page says so');
    Auth::login($second);
    $check($find('Terms') !== null, 'a colleague still sees what is hidden');
    Auth::login($owner);
    $put('tos', 'not a link');
    $check($find('Terms') !== null, 'another advice is shown');
    $put('tos', '');
    $fresh();
    Queue::takeBack($item['key']);
    $check($find('Terms') !== null, 'what was hidden is taken back');
    DB::table('failed_jobs')->insert(['uuid' => 'hide', 'connection' => 'x', 'queue' => 'x', 'payload' => '{}', 'exception' => 'x', 'failed_at' => now()]);
    $fresh();
    $wrong = array_values(array_filter(Queue::items(), fn ($one) => $one['order'] === 1));
    $check($wrong !== [] && !Queue::hide($wrong[0]['key']) && in_array($wrong[0]['key'], array_column(Queue::items(), 'key'), true), 'what is wrong cannot be hidden');

    // The waiting list says what opens it: each server's maximum, one without, and one that cannot be counted.
    $server = App\Models\Server::where('extension', 'Paywarr')->firstOrFail();
    $seats = fn (int $users, int $id, string $name) => ['id' => $id, 'name' => $name, 'type' => 'plex', 'users' => $users];
    Illuminate\Support\Facades\Cache::put('paywarr:admin:inventory', [['ok' => true, 'key' => 'own|a', 'host' => 'http://a.test', 'kind' => 'wizarr', 'server_id' => $server->id, 'paymenter' => [$server->id => $server->name],
        'servers' => [$seats(20, 1, 'Living room'), $seats(14, 2, 'Basement'), $seats(3, 3, 'Attic')], 'invitations' => [], 'users' => []]], 3600);
    Paymenter\Extensions\Servers\Paywarr\Paywarr::storePut('capacity', ['own|a|1' => 20, 'own|a|2' => 20, 'gone|x|9' => 20]);
    $page = html_entity_decode(strip_tags(Livewire\Livewire::test(Paymenter\Extensions\Servers\Paywarr\Admin\Pages\PaywarrWaitlist::class)->html()));
    foreach (['Full: 20 of 20', '14 of 20 in use, 6 free', 'No maximum', 'One media server with a maximum cannot be counted'] as $says) {
        $check(str_contains($page, $says), "the waiting list says: $says");
    }
    Illuminate\Support\Facades\Cache::forget('paywarr:admin:inventory');

    // The button on a product's card: only while its page takes names.
    $plan = App\Models\Product::whereHas('server', fn ($q) => $q->where('extension', 'Paywarr'))->with('category')->firstOrFail();
    $card = fn () => (require base_path('themes/paywarr/data/product.php'))($plan, $plan->category)['waitlist'];
    Paywarr::storePut('capacity_managed', [$plan->id]);
    $plan->stock = 3;
    $check($card() === null, 'nothing to wait for while there are seats');
    $plan->stock = 0;
    $check($card() === 'Join the waiting list', 'a full server: the way to the list');
    Paywarr::storePut('capacity_managed', []);
    $check($card() === 'Join the waiting list', 'its own stock is 0: the same way');
    // Its own number, without any maximum: nobody is mailed while it is 0, one for one seat, nobody while it is kept out of the shop.
    Paywarr::storePut('capacity', []);
    Paywarr::storePut('waitlist', []);
    Mail::fake();
    Setting::updateOrCreate(['key' => 'mail_disable', 'settingable_type' => null], ['value' => false, 'type' => 'boolean']);
    $fresh();
    Paywarr::joinWaitlist($plan->id, 'first@example.com');
    Paywarr::joinWaitlist($plan->id, 'second@example.com', null, time() + 5);
    $mailed = function (?int $stock, bool $hidden = false) use ($plan): int {
        $plan->forceFill(['stock' => $stock, 'hidden' => $hidden])->save();
        (new Paywarr([]))->runCapacity();

        return count(array_filter(Paywarr::waitlist(), fn (array $one) => $one['mailed'] !== null));
    };
    $check($mailed(0) === 0, 'still sold out');
    $check($mailed(5, true) === 0, 'not in the shop');
    $check($mailed(1) === 1 && $mailed(1) === 1, 'one seat: one person, once');
    $check($mailed(null) === 2, 'no limit: everyone');
    $check($plan->fresh()->stock === null, 'the shop\'s own number is never changed');
    // The form is refused unless the product is sold out and in the shop: nobody can have the shop mail an address of their choice.
    $join = function (?int $stock, bool $hidden) use ($plan): int {
        Paywarr::storePut('waitlist', []);
        $plan->forceFill(['stock' => $stock, 'hidden' => $hidden])->save();
        Illuminate\Support\Facades\RateLimiter::clear('wizarr-waitlist:' . request()->ip());
        request()->merge(['product' => $plan->id]);
        (new Paywarr([]))->waitlistJoin();

        return count(Paywarr::waitlist());
    };
    $check($join(null, false) === 0 && $join(4, false) === 0 && $join(0, true) === 0, 'nothing to wait for: not on the list');
    $check($join(0, false) === 1, 'sold out: on the list');
    // A media server that stops answering: sold out stays sold out, and nobody is mailed. Without a maximum any more, it opens.
    $backend = (new Paywarr(App\Helpers\ExtensionHelper::settingsToArray($plan->server->settings)))->backendKey();
    Paywarr::storePut('capacity', ["$backend|1" => 20]);
    Paywarr::storePut('capacity_managed', [$plan->id]);
    (new Paywarr([]))->runCapacity([]);
    $check($plan->fresh()->stock === 0 && Paywarr::stockIsManaged($plan->id) && array_column(Paywarr::waitlist(), 'mailed') === [null], 'no answer is not a free seat');
    Paywarr::storePut('capacity', []);
    (new Paywarr([]))->runCapacity([]);
    $check($plan->fresh()->stock === null && !Paywarr::stockIsManaged($plan->id), 'the maximum is taken away');
    // The product's page says who fills the number in.
    $edit = fn () => html_entity_decode(Livewire\Livewire::test(Paymenter\Extensions\Others\PaywarrConsole\Guided\EditProduct::class, ['record' => $plan->getRouteKey()])->html());
    $check(str_contains($edit(), 'How many more can be sold.') && !str_contains($edit(), 'Filled in by Paywarr'), 'its own number');
    Paywarr::storePut('capacity_managed', [$plan->id]);
    $check(str_contains($edit(), 'Filled in by Paywarr'), 'the maximum of its media server');
    Paywarr::storePut('capacity_managed', []);

    // Only what a person may open.
    Auth::login(User::where('email', 'desk@example.com')->firstOrFail());
    $fresh();
    $check(Standing::ready() === [], 'the ticket desk is shown no steps');
} finally {
    DB::rollBack();
    SettingsProvider::flushCache();
}
echo 'only-asked-and-read';
