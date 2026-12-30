<?php

namespace Paymenter\Extensions\Others\PaywarrConsole\Admin\Pages;

use Filament\Pages\Page;
use Paymenter\Extensions\Others\PaywarrConsole\InConsole;

/** Versions, and the notices of what Paywarr is built on. */
class About extends Page
{
    use InConsole;

    protected static ?string $slug = 'about';

    protected static ?string $title = 'About';

    protected static string|\BackedEnum|null $navigationIcon = 'ri-information-line';

    protected string $view = 'paywarr-console::about';

    public static function canAccess(): bool
    {
        return auth()->user()?->role !== null;
    }

    protected function getViewData(): array
    {
        $licence = base_path('LICENSE');
        $versions = base_path('paywarr-versions.txt');

        return ['licence' => is_file($licence) ? (string) file_get_contents($licence) : null, 'versions' => is_file($versions) ? parse_ini_file($versions) ?: [] : ['paymenter' => config('app.version')]];
    }
}
