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
use Livewire\Livewire;
use Paymenter\Extensions\Others\PaywarrConsole\Admin\Pages\Customer;
use Paymenter\Extensions\Others\PaywarrConsole\Admin\Pages\Staff;
use Paymenter\Extensions\Others\PaywarrConsole\Person;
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
    $shows(Livewire::test(Staff::class), ['desk@example.com', 'Two-step sign-in', 'Password only'], ['mia@example.com', 'JBSWY3DPEHPK3PXP']);
} finally {
    DB::rollBack();
}
echo 'their-own-access';
