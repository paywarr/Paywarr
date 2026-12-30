<?php

namespace Paymenter\Extensions\Others\PaywarrConsole\Admin\Pages;

use App\Admin\Resources\RoleResource;
use App\Admin\Resources\UserResource;
use App\Models\User;
use Filament\Pages\Page;
use Paymenter\Extensions\Others\PaywarrConsole\InConsole;

/** Who can sign in to the admin, with which role, and whether a password is all it takes. */
class Staff extends Page
{
    use InConsole;

    protected static ?string $slug = 'staff';

    protected static ?string $title = 'Staff';

    protected static string|\BackedEnum|null $navigationIcon = 'ri-team-line';

    protected string $view = 'paywarr-console::staff';

    /** Names and mail addresses, so both the right to see the roles and the right to see accounts. */
    public static function canAccess(): bool
    {
        return RoleResource::canViewAny() && UserResource::canViewAny();
    }

    protected function getViewData(): array
    {
        return ['people' => UserResource::getEloquentQuery()->reorder()->whereNotNull('role_id')->with('role')->withMax('sessions', 'last_activity')->orderBy('first_name')->orderBy('id')->get()
            ->each(fn (User $user) => $user->setAttribute('two_step', filled($user->getRawOriginal('tfa_secret'))))];
    }
}
