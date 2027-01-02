<?php

// The access on a customer's page is that customer's, changed only by who may; the staff list says who signs in with a password only.
use App\Models\Plan;
use App\Models\Role;
use App\Models\Service;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Livewire;
use Paymenter\Extensions\Others\PaywarrConsole\Admin\Pages\Customer;
use Paymenter\Extensions\Others\PaywarrConsole\Admin\Pages\Staff;
use Paymenter\Extensions\Others\PaywarrConsole\Person;
use Paymenter\Extensions\Servers\Paywarr\AccessControl\AdmissionActions;
use Paymenter\Extensions\Servers\Paywarr\AccessControl\AdmissionSeats;
use Paymenter\Extensions\Servers\Paywarr\AccessControl\AdmissionSettings;
use Paymenter\Extensions\Servers\Paywarr\AccessControl\AdmissionStore;
use Paymenter\Extensions\Servers\Paywarr\AccessControl\AdmissionWorkflow;
use Paymenter\Extensions\Servers\Paywarr\Admin\Pages\PaywarrShopAccess;
use Paymenter\Extensions\Servers\Paywarr\Paywarr;

$check = fn (bool $true, string $what) => $true ?: throw new RuntimeException("$what.");
$shows = function ($page, array $has, array $not) use ($check): void {
    foreach ($has as $text) {
        $check(str_contains($page->html(), $text), "the page does not show $text");
    }
    foreach ($not as $text) {
        $check(!str_contains($page->html(), $text), "the page shows $text");
    }
};
Filament::setCurrentPanel(Filament::getPanel('admin'));
app()->setLocale('en');
Mail::fake();
DB::beginTransaction();
try {
    $owner = User::where('email', 'smoke@example.com')->firstOrFail();
    $as = fn (array $may) => Auth::setUser((clone $owner)->setRelation('role', new Role(['name' => 'One', 'permissions' => $may])));
    $plan = Plan::where('priceable_type', (new App\Models\Product)->getMorphClass())->get()->first(fn ($plan) => $plan->priceable?->server?->extension === 'Paywarr');
    $check($plan !== null, 'the test shop has no product for a media server');
    [$one, $two] = array_map(fn (string $name) => User::create(['first_name' => $name, 'last_name' => 'Test', 'email' => strtolower($name) . '@example.com', 'password' => 'x']), ['Mia', 'Bo']);
    $services = Service::withoutEvents(fn () => array_map(fn (User $user) => Service::create(['user_id' => $user->id, 'product_id' => $plan->priceable_id, 'plan_id' => $plan->id, 'status' => 'active',
        'price' => 9, 'quantity' => 1, 'currency_code' => App\Models\Currency::value('code'), 'expires_at' => now()->addMonth()]), [$one, $two]));
    $set = fn (Service $service, string $key, string $value) => $service->properties()->updateOrCreate(['key' => $key], ['name' => $key, 'value' => $value]);

    $as(['*']);
    $check(Person::media($one)[0]['word'] === 'No invitation yet' && Person::media($one)[0]['can'] === 'invite', 'nothing yet: ' . json_encode(Person::media($one)));
    $set($services[0], 'wizarr_invite_url', 'https://media.example.com/j/ABC');
    $set($services[0], 'wizarr_invite_expires', now()->addDay()->toIso8601String());
    $check(Person::media($one)[0]['word'] === 'Invited, no user yet', 'invited');
    $set($services[0], 'wizarr_invite_expires', now()->subDay()->toIso8601String());
    $check(Person::media($one)[0]['word'] === 'The invitation has expired', 'expired');
    $set($services[0], Paywarr::PROP_USERS, '7:mia:jellyfin');
    $line = Person::media($one)[0];
    $check($line['word'] === 'Has access' && $line['user'] === 'mia' && $line['can'] === 'password', 'has access: ' . json_encode($line['user']));
    $shows(Livewire::test(Customer::class, ['person' => $one->id]), ['Media access', 'User: mia', 'Send a password link'], []);
    $services[0]->forceFill(['status' => 'suspended'])->saveQuietly();
    $check(Person::media($one)[0]['can'] === null, 'a suspended one can be changed');

    $one->forceFill(['created_at' => now()->subYear()])->saveQuietly();
    // What was paid is the payments: credit once, a part of an open invoice too, refunds off, in the month of the payment, and every invoice.
    $code = Paymenter\Extensions\Others\PaywarrConsole\Figures::currency();
    $bill = function (string $status, array $payments, int $ago = 0) use ($one, $code): App\Models\Invoice {
        $invoice = App\Models\Invoice::withoutEvents(fn () => App\Models\Invoice::create(['user_id' => $one->id, 'currency_code' => $code, 'status' => $status, 'due_at' => now()->addDay()]));
        $invoice->forceFill(['created_at' => now()->subMonthsNoOverflow($ago)])->saveQuietly();
        $invoice->items()->create(['price' => 10, 'quantity' => 1, 'description' => 'Plan']);
        foreach ($payments as $payment) {
            App\Models\InvoiceTransaction::withoutEvents(fn () => App\Models\InvoiceTransaction::forceCreate($payment + ['invoice_id' => $invoice->id, 'amount' => 10, 'status' => 'succeeded', 'is_credit_transaction' => false]));
        }

        return $invoice;
    };
    $bill('paid', [[]], 2); // Written two months ago, paid today: the account is topped up.
    $bill('paid', [['is_credit_transaction' => true]]); // And the credit is spent.
    $bill('pending', [['amount' => 4], ['amount' => 3, 'status' => 'failed'], ['amount' => 2, 'status' => 'processing']]);
    $bill('paid', [['refunded_amount' => 2.5]]);
    $sums = Person::of($one);
    $month = now()->format('Y-m');
    $check(abs($sums['paid'][$code] - 21.5) < .001 && abs($sums['rhythm'][$month] - 21.5) < .001 && abs(array_sum($sums['rhythm']) - 21.5) < .001, 'paid so far: ' . json_encode([$sums['paid'], $sums['rhythm']]));
    $check(abs($sums['owes'][$code] - 6) < .001, 'owes: ' . json_encode($sums['owes']));
    for ($i = 0; $i < 60; $i++) {
        $bill('paid', [['amount' => 1]]);
    }
    $check(abs(Person::of($one)['paid'][$code] - 81.5) < .001 && Person::of($one)['events'] === [], 'more than fifty invoices');

    // The story: each source for who may see it, and nothing left out without saying so.
    config(['audit.console' => true]);
    $services[0]->update(['status' => 'active']);
    Auth::setUser($one);
    $one->update(['last_name' => 'Self']);
    $as(['*']);
    $one->update(['first_name' => 'Maria']);
    config(['audit.console' => false]);
    App\Models\ServiceCancellation::withoutEvents(fn () => App\Models\ServiceCancellation::create(['service_id' => $services[0]->id, 'reason' => 'x', 'type' => 'end_of_period']));
    Paywarr::logAdmin($one, $services[0]->id, 'New invitation', 'desk@example.com');
    $told = fn (int $story = 500) => array_column(Person::of($one->fresh(), $story)['events'], 2);
    $has = function (array $may, array $yes, array $no) use ($as, $told, $check): void {
        $as($may);
        $all = implode("\n", $told());
        foreach ([...array_fill_keys($yes, true), ...array_fill_keys($no, false)] as $text => $there) {
            $check(str_contains($all, $text) === $there, "the story, $text for " . implode(' and ', $may) . ": $all");
        }
    };
    $sources = ['A payment of', 'Used ', 'of it refunded since', 'Cancellation of', 'changed User', 'Suspended to Active', 'New invitation (desk@example.com)', 'Invoice ', 'Started '];
    $has(['*'], [...$sources, 'failed', 'on its way', 'first name'], ['last name', 'Maria', 'Self']);
    $has(['admin.users.viewAny', 'admin.users.view'], ['Created an account'], $sources);
    $has(['admin.users.viewAny', 'admin.users.view', 'admin.invoices.viewAny'], ['Invoice '], ['A payment of', 'changed User', 'Started ']);
    $has(['admin.users.viewAny', 'admin.users.view', 'admin.audits.viewAny'], ['changed User'], ['Suspended to Active']);
    $as(['*']);
    $check(count($told(30)) === 30 && Person::of($one, 30)['older'] && !Person::of($one, 500)['older'] && $told(30) === array_slice($told(), 0, 30), 'the newest thirty, and that there are more');
    $page = Livewire::test(Customer::class, ['person' => $one->id]);
    $shows($page, ['Show older'], ['Created an account']);
    $shows($page->call('older')->call('older')->call('older')->call('older')->call('older')->call('older'), ['Created an account'], ['Show older']);

    // Another customer's subscription, sent by the browser.
    $refused = function (callable $do) {
        try {
            $do();
        } catch (Illuminate\Database\Eloquent\ModelNotFoundException|Symfony\Component\HttpKernel\Exception\HttpException) {
            return true;
        }

        return false;
    };
    $page = new Customer;
    $page->mount($one->id);
    $check($refused(fn () => $page->invite($services[1]->id)), 'another customer\'s access can be changed');
    $page->mount($two->id);
    $as(['admin.users.viewAny', 'admin.users.view', 'admin.services.view']);
    $check($refused(fn () => $page->invite($services[1]->id)) && $refused(fn () => $page->password($services[1]->id)), 'who may only look can change it');
    $shows(Livewire::test(Customer::class, ['person' => $two->id]), ['Media access'], ['Send a new invitation']);
    $as(['admin.users.viewAny', 'admin.users.view']);
    $check(Person::media($two) === null, 'who may not see subscriptions sees the access');

    foreach ([[['admin.roles.viewAny'], false], [['admin.users.viewAny'], false], [['admin.roles.viewAny', 'admin.users.viewAny'], true]] as [$may, $open]) {
        $as($may);
        $check(Staff::canAccess() === $open, 'the staff list for ' . implode(' and ', $may));
    }
    $as(['*']);
    User::where('email', 'desk@example.com')->firstOrFail()->forceFill(['tfa_secret' => 'JBSWY3DPEHPK3PXP'])->saveQuietly();
    $shows(Livewire::test(Staff::class), ['desk@example.com', 'Two-step sign-in', 'Password only'], ['mia@example.com', 'JBSWY3DPEHPK3PXP', 'Passkey']);
    DB::table('passkeys')->insert(['user_id' => $owner->id, 'name' => 'Phone', 'credential_id' => 'x', 'credential' => '{}', 'created_at' => now(), 'updated_at' => now()]);
    $shows(Livewire::test(Staff::class), ['Passkey, or password only'], []);

    // Discord in a private shop, without an account: what to do next, and no account is made.
    DB::table('properties')->updateOrInsert(['key' => AdmissionStore::MODE_KEY, 'model_type' => 'paywarr', 'model_id' => 0], ['name' => 'Shop admission mode', 'value' => '"application"']);
    $who = new class { public array $user = ['verified' => true, 'global_name' => 'New Person'];
        public function getId() { return '424242'; } public function getEmail() { return 'new-person@example.com'; } public function getNickname() { return 'new'; } };
    $went = (new ReflectionMethod(Paywarr::class, 'finishDiscordSignIn'))->invoke(new Paywarr([]), $who);
    $check(str_ends_with($went->getTargetUrl(), '/shop-access') && str_contains((string) session('shop_access_error'), 'Apply for access')
        && !User::where('email', 'new-person@example.com')->exists(), 'Discord without an account says what to do: ' . session('shop_access_error'));
    // Applications open: to the form with the address Discord verified, then what the decision is, and in without a code once approved.
    request()->setLaravelSession(app('session')->driver());
    auth()->logout();
    session()->forget(['shop_access_error', 'shop_access_notice']);
    $signIn = fn ($person) => (new ReflectionMethod(Paywarr::class, 'finishDiscordSignIn'))->invoke(new Paywarr([]), $person);
    $form = json_decode((string) DB::table('properties')->where('key', AdmissionSettings::FORM)->value('value'), true);
    DB::table('properties')->updateOrInsert(['key' => AdmissionSettings::FORM, 'model_type' => 'paywarr', 'model_id' => 0], ['name' => 'Shop application form', 'value' => json_encode(['open' => true, 'questions' => [], 'version' => ($form['version'] ?? 0) + 1])]);
    $went = $signIn($who);
    $check(str_ends_with($went->getTargetUrl(), '/shop-access?view=apply') && session('shop_access_discord') === 'new-person@example.com', 'not sent to the application: ' . $went->getTargetUrl());
    $check(Livewire::test(Paymenter\Extensions\Servers\Paywarr\AccessControl\ShopApplication::class)->get('email') === 'new-person@example.com', 'the address is not filled in');
    request()->setLaravelSession(app('session')->driver()); // Livewire's test puts another request in place.
    $apply = AdmissionWorkflow::apply('application', true, 'new-person@example.com', [], time());
    (new AdmissionStore)->create($apply);
    // Staff are told once, with how many and never who.
    $ours = Paywarr::globalSettings() ?? [];
    Paywarr::saveGlobalSettings(['alert_webhook' => 'https://discord.com/api/webhooks/1/abc'] + $ours);
    $sent = [];
    $tell = function (int $at, bool $down = false) use (&$sent) { return (new Paywarr([]))->reportApplications(function ($method, $url, $body) use (&$sent, $down) { $down ? throw new RuntimeException('down') : $sent[] = $body['content']; }, $at); };
    $check($tell(time() + 5, true) === null && $sent === [], 'a post that failed counts as sent');
    $tell(time() + 5);
    $tell(time() + 1200);
    $check(count($sent) === 1 && str_contains($sent[0], '/admin/paywarr-shop-access') && !str_contains($sent[0], '@'), 'staff are told of an application: ' . json_encode($sent));
    Paywarr::saveGlobalSettings(['alert_webhook' => ''] + $ours);
    $signIn($who);
    $check(str_contains((string) session('shop_access_notice'), 'awaiting review') && !User::where('email', 'new-person@example.com')->exists(), 'an application that waits lets somebody in');
    $invite = AdmissionWorkflow::invite('application', $apply, 'new-person@example.com', (int) $owner->id, bin2hex(random_bytes(32)), time(), time() + 3600);
    $check((new AdmissionStore)->replace($apply, $invite), 'not invited');
    // As staff's own invitation does. Without it the place came from the one-time upgrade, which the container's scheduler may have done already.
    (new AdmissionSeats)->reserveInvitation(AdmissionStore::key('new-person@example.com'), $invite['expires_at'], time());
    $someone = new class { public array $user = ['verified' => true, 'global_name' => 'Someone Else'];
        public function getId() { return '434343'; } public function getEmail() { return 'someone-else@example.com'; } public function getNickname() { return 'else'; } };
    $signIn($someone);
    $check(!User::where('email', 'someone-else@example.com')->exists(), 'the invitation of one lets another in');
    $signIn($who);
    $made = User::where('email', 'new-person@example.com')->first();
    $check($made !== null && $made->hasVerifiedEmail() && auth()->id() === $made->id && (new AdmissionStore)->forUser((int) $made->id, $made->email) === 'approved', 'an approved person does not get in with Discord');
    auth()->login($owner);

    // Several applications decided at once: each as by hand, and whoever is not reached stays ticked.
    $limit = 'paywarr-admission-mail:' . $owner->id;
    RateLimiter::clear($limit);
    config(['settings.mail_disable' => false, 'mail.default' => 'smtp', 'app.url' => 'https://shop.example.com']);
    $post = new class { public array $to = []; public string $fails = '';
        public function raw($text, $write) { $mail = new Illuminate\Mail\Message(new Symfony\Component\Mime\Email); $write($mail); $to = $mail->getSymfonyMessage()->getTo()[0]->getAddress();
            return $to === $this->fails ? throw new RuntimeException('down') : $this->to[] = $to; } };
    Mail::swap($post);
    $store = new AdmissionStore;
    $asks = function (int $from, int $to) use ($store): void {
        for ($i = $from; $i <= $to; $i++) {
            $store->create(AdmissionWorkflow::apply('application', true, "ask$i@example.com", [], time()));
        }
    };
    $is = fn (int $i) => $store->find("ask$i@example.com")['state'];
    $asks(1, 4);
    $page = Livewire::test(PaywarrShopAccess::class)->call('inspectAddress', 'ask1@example.com');
    $check(str_contains(json_encode($page->effects), 'scrollIntoView'), 'the details come into view');
    $page->call('pickAll');
    $check(count($page->get('picked')) === 4, 'every application on the page');
    $store->replace($two = $store->find('ask2@example.com'), AdmissionWorkflow::decline($two, $owner->id, time()));
    $post->fails = 'ask3@example.com';
    $page->call('decidePicked', 'approve');
    $check([$is(4), $is(3), $is(2), $is(1)] === ['invited', 'invited', 'declined', 'pending'] && $post->to === ['ask4@example.com'] && $page->get('picked') === ['1:ask2@example.com', '1:ask1@example.com'], 'a mail that fails stops the rest');
    $post->fails = '';
    $page->call('decidePicked', 'approve');
    $check($is(1) === 'invited' && $page->get('picked') === [], 'the rest, pressed again');
    $asks(8, 9);
    $page->call('inspectAddress', 'ask8@example.com')->call('reviewDecision', 'approve');
    $check($is(8) === 'invited' && $page->get('selected') === null, 'who is approved is out of the way');
    $post->fails = 'ask9@example.com';
    $page->call('inspectAddress', 'ask9@example.com')->call('reviewDecision', 'approve');
    $check($is(9) === 'invited' && $page->get('selected') === 'ask9@example.com', 'without a mail the person stays, for a new code');
    // The applicant writes the address, and a notification shows HTML.
    $odd = '"<b>x</b>"@example.com';
    $store->create(AdmissionWorkflow::apply('application', true, $odd, [], time()));
    $page->call('inspectAddress', $odd)->call('reviewDecision', 'decline');
    app(\Filament\Notifications\NotificationMailbox::class)->flush();
    ($box = new \Filament\Notifications\Livewire\Notifications)->mount();
    $box->pullNotifications();
    $said = $box->notifications->map(fn ($note) => $note->getBody())->implode(' ');
    $check(str_contains($said, '&lt;b&gt;') && !str_contains($said, '<b>'), 'an address is shown as text: ' . $said);
    // Who was let in and has not used it gets one mail, in the last two days; an address that fails keeps nobody else from it.
    $post->fails = 'ask4@example.com';
    $post->to = [];
    $late = time() + 6 * 86400;
    $check(AdmissionActions::remindInvited() === 0 && $post->to === [], 'reminded at once');
    AdmissionActions::remindInvited($late);
    AdmissionActions::remindInvited($late + 3600);
    $got = array_count_values($post->to);
    $check(($got['ask1@example.com'] ?? 0) === 1 && ($got['ask8@example.com'] ?? 0) === 1 && !isset($got['ask4@example.com'], $got['ask2@example.com'], $got['new-person@example.com']), 'the reminders: ' . json_encode($got));
    $check(AdmissionActions::remindInvited(time() + 8 * 86400) === 0, 'an expired invitation is reminded');
    $post->to = [];
    $post->fails = '';
    $asks(5, 7);
    $page->set('picked', ['1:ask5@example.com', '1:ask2@example.com', '1:ask6@example.com'])->call('decidePicked', 'decline');
    $check([$is(5), $is(6), $is(7), $is(2)] === ['declined', 'declined', 'pending', 'declined'] && end($post->to) === 'ask6@example.com', 'only the ticked, and not one that changed');
    DB::table('paywarr_admission_pools')->where('pool', 'ordinary')->update(['capacity' => 1]);
    $page->call('pickAll')->call('decidePicked', 'approve');
    $check($is(7) === 'pending' && $page->get('picked') === ['1:ask7@example.com'], 'no place is free');
    DB::table('paywarr_admission_pools')->where('pool', 'ordinary')->update(['capacity' => null]);
    RateLimiter::clear($limit);
    foreach (range(1, 30) as $ignored) {
        RateLimiter::hit($limit, 60);
    }
    $page->call('decidePicked', 'approve');
    $check($is(7) === 'pending' && count($page->get('picked')) === 1, 'not more than 30 a minute');
    RateLimiter::clear($limit);
    $as(['admin.users.viewAny']);
    $page = Livewire::test(PaywarrShopAccess::class)->set('picked', ['1:ask7@example.com'])->call('decidePicked', 'approve');
    $check($is(7) === 'pending' && !str_contains($page->html(), 'type="checkbox" value='), 'who may only look decides nothing');
} finally {
    DB::rollBack();
}
echo 'their-own-access';
