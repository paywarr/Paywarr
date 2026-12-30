<?php

namespace Paymenter\Extensions\Others\PaywarrConsole\Admin\Pages;

use Filament\Pages\Page;
use Livewire\Attributes\Locked;
use Paymenter\Extensions\Others\PaywarrConsole\Guide;
use Paymenter\Extensions\Others\PaywarrConsole\InConsole;

/** Creating and editing, the same way for every kind of record. Who may do it is decided by the page inside. */
class Compose extends Page
{
    use InConsole;

    protected static ?string $slug = 'compose/{thing}/{record?}';

    protected static ?string $title = 'Edit';

    protected string $view = 'paywarr-console::compose';

    #[Locked]
    public string $thing = '';

    #[Locked]
    public ?string $record = null;

    public static function shouldRegisterNavigation(): bool
    {
        return false;
    }

    public static function canAccess(): bool
    {
        return auth()->user()?->role !== null;
    }

    public function mount(string $thing, ?string $record = null): void
    {
        abort_if(Guide::component($thing, $record === null) === null, 404);
        $this->thing = $thing;
        $this->record = $record;
    }

    protected function getViewData(): array
    {
        return ['component' => Guide::component($this->thing, $this->record === null)];
    }
}
