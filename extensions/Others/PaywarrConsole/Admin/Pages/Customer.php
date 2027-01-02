<?php

namespace Paymenter\Extensions\Others\PaywarrConsole\Admin\Pages;

use App\Admin\Resources\UserResource;
use App\Models\Service;
use App\Models\User;
use Filament\Pages\Page;
use Livewire\Attributes\Locked;
use Paymenter\Extensions\Others\PaywarrConsole\InConsole;
use Paymenter\Extensions\Others\PaywarrConsole\Person;
use Paymenter\Extensions\Servers\Paywarr\Admin\Pages\PaywarrCustomers;
use Paymenter\Extensions\Servers\Paywarr\Paywarr;

/** Everything about one customer on one page. */
class Customer extends Page
{
    use InConsole;

    protected static ?string $slug = 'customers/{person}';

    protected static ?string $title = 'Customer';

    protected string $view = 'paywarr-console::customer';

    #[Locked]
    public int $id = 0;

    /** How much of the story is shown. */
    #[Locked]
    public int $story = 30;

    public static function shouldRegisterNavigation(): bool
    {
        return false;
    }

    public static function canAccess(): bool
    {
        return UserResource::canViewAny();
    }

    public function mount(int|string $person): void
    {
        $this->id = UserResource::getEloquentQuery()->findOrFail($person)->getKey();
    }

    protected function getViewData(): array
    {
        $user = Person::counted(User::whereKey($this->id))->firstOrFail();

        return Person::of($user, $this->story) + ['media' => Person::media($user)];
    }

    public function older(): void
    {
        $this->story += 30;
    }

    /** A new invitation where there is no user yet; the old link stops working. */
    public function invite(int $service): void
    {
        $this->access($service, function (Paywarr $paywarr, Service $service) {
            $links = $paywarr->adminNewInvitation($service, true);

            return __('A new invitation was mailed to the customer.') . ' ' . implode(', ', $links);
        });
    }

    /** A link where the customer chooses a new password on the media server. */
    public function password(int $service): void
    {
        $this->access($service, function (Paywarr $paywarr, Service $service) {
            $paywarr->adminPasswordReset($service, true);

            return __('A link to choose a new password was mailed to the customer.');
        });
    }

    private function access(int $id, callable $do): void
    {
        abort_unless(static::canAccess() && PaywarrCustomers::canAccess() && PaywarrCustomers::canChange(), 403);
        $service = Service::where('user_id', $this->id)->where('status', Service::STATUS_ACTIVE)->whereHas('product.server', fn ($q) => $q->where('extension', 'Paywarr'))->findOrFail($id);
        PaywarrCustomers::carryOut($service, fn (Paywarr $paywarr) => $do($paywarr, $service));
    }
}
