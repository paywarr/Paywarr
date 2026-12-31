<?php

namespace Paymenter\Extensions\Others\PaywarrConsole\Admin\Pages;

use Filament\Pages\Page;
use Paymenter\Extensions\Others\PaywarrConsole\FirstStart;
use Paymenter\Extensions\Others\PaywarrConsole\InConsole;

/** What a new shop needs, in the order it needs it. */
class Start extends Page
{
    use InConsole;

    protected static ?string $slug = 'start';

    protected static ?string $title = 'Getting started';

    protected static string|\BackedEnum|null $navigationIcon = 'ri-flag-line';

    protected string $view = 'paywarr-console::start';

    public static function canAccess(): bool
    {
        return FirstStart::items() !== [];
    }

    protected function getViewData(): array
    {
        return ['items' => FirstStart::items()];
    }
}
