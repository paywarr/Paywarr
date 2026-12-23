<?php

namespace Paymenter\Extensions\Others\PaywarrConsole\Admin\Pages;

use App\Admin\Resources\UserResource;
use App\Models\User;
use Filament\Pages\Page;
use Livewire\Attributes\Locked;
use Paymenter\Extensions\Others\PaywarrConsole\InConsole;
use Paymenter\Extensions\Others\PaywarrConsole\Person;

/** Everything about one customer on one page. */
class Customer extends Page
{
    use InConsole;

    protected static ?string $slug = 'customers/{person}';

    protected static ?string $title = 'Customer';

    protected string $view = 'paywarr-console::customer';

    #[Locked]
    public int $id = 0;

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
        return Person::of(Person::counted(User::whereKey($this->id))->firstOrFail());
    }
}
