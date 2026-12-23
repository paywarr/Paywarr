<?php

namespace Paymenter\Extensions\Others\PaywarrConsole\Admin\Pages;

use App\Admin\Resources\ProductResource;
use Filament\Pages\Page;
use Paymenter\Extensions\Others\PaywarrConsole\InConsole;

/** One guided flow from a name to a product that can be sold. */
class NewProduct extends Page
{
    use InConsole;

    protected static ?string $slug = 'new-product';

    protected static ?string $title = 'New product';

    protected static string|\BackedEnum|null $navigationIcon = 'ri-add-box-line';

    protected string $view = 'paywarr-console::new-product';

    public static function canAccess(): bool
    {
        return ProductResource::canCreate();
    }
}
