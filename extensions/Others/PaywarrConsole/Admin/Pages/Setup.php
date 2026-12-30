<?php

namespace Paymenter\Extensions\Others\PaywarrConsole\Admin\Pages;

use App\Admin\Pages\Settings;
use Paymenter\Extensions\Others\PaywarrConsole\InConsole;

/** Paymenter's own settings form, saving and permission, with a search over every field. */
class Setup extends Settings
{
    use InConsole;

    protected static ?string $slug = 'setup';

    protected static ?string $title = 'Shop settings';

    protected string $view = 'paywarr-console::setup';
}
