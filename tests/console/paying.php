<?php

// The payment guide: a key is tried before it is saved, a key for tests is never open to customers, and a payment method for staff only is in
// neither of Paymenter's lists for anybody else, from the moment it exists until it is opened.
use App\Helpers\ExtensionHelper;
use App\Models\BillingAgreement;
use App\Models\Gateway;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Paymenter\Extensions\Others\PaywarrConsole\Guided\CreateGateway;
use Paymenter\Extensions\Others\PaywarrConsole\Guided\EditGateway;
use Paymenter\Extensions\Servers\Paywarr\Admin\Standing;
use Paymenter\Extensions\Servers\Paywarr\Paywarr;
use Paymenter\Extensions\Servers\Paywarr\StaffGateways;

$check = function (bool $right, string $what): void {
    if (!$right) {
        throw new RuntimeException($what);
    }
};
$say = 200;
Http::swap(new Illuminate\Http\Client\Factory);
Http::fake(function (Request $request) use (&$say) {
    return Http::response(str_contains($request->url(), 'webhook_endpoints') ? ['data' => [], 'secret' => 'whsec_x', 'id' => 'we_x', 'url' => ''] : ['id' => 'x'], $say);
});
Filament::setCurrentPanel(Filament::getPanel('admin'));
$owner = User::whereRelation('role', 'permissions', 'like', '%"*"%')->firstOrFail();
$desk = User::where('email', 'desk@example.com')->firstOrFail();
$customer = User::whereNull('role_id')->firstOrFail();
/** Who sees it, in both of Paymenter's lists. */
$seen = function (string $extension) use ($owner, $desk, $customer): array {
    $by = [];
    foreach (['nobody' => null, 'customer' => $customer, 'desk' => $desk, 'owner' => $owner] as $who => $user) {
        $user === null ? Auth::forgetUser() : Auth::setUser($user);
        $user === null && Auth::guard('web')->logout();
        if (in_array($extension, array_map(fn ($gateway) => $gateway->extension, ExtensionHelper::getCheckoutGateways(9, 'USD', 'invoice')), true)) {
            $by[] = $who;
        }
        $agreements = in_array($extension, array_map(fn ($gateway) => $gateway->extension, ExtensionHelper::getBillingAgreementGateways()), true);
        if ($agreements && !in_array($who, $by, true)) {
            throw new RuntimeException("$who is offered to save a card with $extension");
        }
    }
    Auth::setUser($owner);

    return $by;
};
$everybody = ['nobody', 'customer', 'desk', 'owner'];
$check(StaffGateways::works(), 'Paymenter asks');
DB::beginTransaction();
try {
    Auth::setUser($owner);
    Gateway::query()->get()->each->delete();
    // Which gateway it may not be made for, and why, is said when one is missing.
    $made = function ($page, string $extension) use ($check): void {
        $check(Gateway::where('extension', $extension)->exists(), "$extension was not made: " . json_encode($page->errors()) . json_encode($page->get('answer')));
    };
    $guide = fn (string $extension, array $settings, string $who = 'customers') => Livewire::test(CreateGateway::class)
        ->set('data.extension', $extension)->set('data.name', "Pay with $extension")->set('data.settings', $settings)->set('data.who', $who);

    // The usual: as before, at once for everybody.
    $live = ['stripe_secret_key' => 'sk_live_x', 'stripe_publishable_key' => 'pk_live_x'];
    $made($guide('Stripe', $live)->call('create'), 'Stripe');
    $check($seen('Stripe') === $everybody, 'a new method is for everybody, as in Paymenter: ' . json_encode($seen('Stripe')));

    // A method nobody here has heard of has the same choice.
    $made($guide('PayPal_IPN', ['email' => 'pay@example.com'], 'staff')->call('create'), 'PayPal_IPN');
    $check($seen('PayPal_IPN') === ['owner'], 'only who may set it up: ' . json_encode($seen('PayPal_IPN')));
    $check(Standing::find('gateway:' . Gateway::where('extension', 'PayPal_IPN')->value('id'))['state'] === 'look', 'it is told in the list');

    // A key for tests: also when the browser says something else.
    foreach (['Mollie' => ['api_key' => 'test_x'], 'PayPal' => ['client_id' => 'a', 'client_secret' => 'b', 'webhook_id' => 'c', 'test_mode' => true]] as $extension => $settings) {
        $guide($extension, $settings)->call('create');
        $check(!in_array('customer', $seen($extension), true) && !in_array('nobody', $seen($extension), true), "$extension for tests is not for customers");
        if (!Gateway::where('extension', $extension)->exists()) {
            $check(!StaffGateways::has($extension), "$extension was refused and nothing is left");
            $made($guide($extension, $settings, 'staff')->call('create'), $extension);
        }
        $check($seen($extension) === ['owner'], "$extension for staff");
        $gateway = Gateway::where('extension', $extension)->firstOrFail();
        $check(StaffGateways::open($gateway) !== null && $seen($extension) === ['owner'], "$extension is not opened with a key for tests");
    }

    // Opened with the real key, once it answers.
    $mollie = Gateway::where('extension', 'Mollie')->firstOrFail();
    $mollie->settings()->where('key', 'api_key')->first()->update(['value' => 'live_x']);
    $say = 401;
    Livewire::test(EditGateway::class, ['record' => $mollie->id])->call('mountAction', 'openToCustomers')->call('callMountedAction');
    $check($seen('Mollie') === ['owner'], 'a key that is refused is not opened');
    $say = 200;
    Livewire::test(EditGateway::class, ['record' => $mollie->id])->call('mountAction', 'openToCustomers')->call('callMountedAction');
    $check($seen('Mollie') === $everybody, 'opened');

    // Back to staff only, unless customers renew with it.
    $stripe = Gateway::where('extension', 'Stripe')->firstOrFail();
    $agreement = BillingAgreement::create(['user_id' => $customer->id, 'gateway_id' => $stripe->id, 'name' => 'Visa', 'external_reference' => 'x', 'type' => 'card']);
    $check(StaffGateways::close($stripe) !== null && $seen('Stripe') === $everybody, 'customers renew with it');
    $agreement->delete();
    $check(StaffGateways::close($stripe) === null && $seen('Stripe') === ['owner'], 'closed');

    // Not in a backup, and gone with the method.
    $check(!isset(Paywarr::backupData()['data'][StaffGateways::KEY]), 'a backup does not say who may pay');
    Paywarr::restoreBackup(['paywarr' => 'x', 'data' => [StaffGateways::KEY => []]]);
    $check($seen('Stripe') === ['owner'], 'a backup opens nothing');
    $stop = true;
    Gateway::updating(function () use (&$stop) { return $stop ? false : null; });
    $stripe->update(['extension' => 'PaywarrCrypto']);
    $check(StaffGateways::has('Stripe'), 'a change that was not kept opens nothing');
    $stop = false;
    $stripe->refresh();
    $stripe->update(['extension' => 'PaywarrCrypto']);
    $check(StaffGateways::has('PaywarrCrypto') && !StaffGateways::has('Stripe'), 'another provider is still for staff');
    $stripe->update(['extension' => 'Stripe']);
    $stripe->delete();
    $check(!StaffGateways::has('Stripe'), 'made anew it starts as any other');

    // Broken off and taken up again: no key is kept.
    $page = Livewire::test(CreateGateway::class)->set('data.extension', 'Stripe')->set('data.name', 'Cards')->set('data.settings', $live)->call('keepDraft');
    $kept = DB::table('properties')->where('key', 'draft:' . $page->get('draft'))->value('value');
    $check(str_contains($kept, 'Cards') && !str_contains($kept, 'live_x'), 'a draft without keys');

    // Who may not set it up opens nothing.
    Auth::setUser($desk);
    $check(!StaffGateways::may($desk), 'the desk');
    $check(!App\Admin\Resources\GatewayResource::canCreate(), 'the desk may make one');
} finally {
    DB::rollBack();
}
echo 'never-a-test-for-customers';
