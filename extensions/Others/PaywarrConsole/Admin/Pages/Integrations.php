<?php

namespace Paymenter\Extensions\Others\PaywarrConsole\Admin\Pages;

use App\Admin\Resources\ExtensionResource;
use App\Admin\Resources\GatewayResource;
use App\Admin\Resources\ServerResource;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Livewire\Attributes\Url;
use Paymenter\Extensions\Others\PaywarrConsole\Directory;
use Paymenter\Extensions\Others\PaywarrConsole\InConsole;

/** Everything Paywarr is connected to or can be, in one place. */
class Integrations extends Page
{
    use InConsole;

    protected static ?string $slug = 'integrations';

    protected static ?string $title = 'Integration Center';

    protected static string|\BackedEnum|null $navigationIcon = 'ri-plug-2-line';

    protected string $view = 'paywarr-console::integrations';

    #[Url(as: 'group', except: 'all')]
    public string $group = 'all';

    /** @var array<string, array{ok: bool, text: string}> */
    public array $tests = [];

    public static function canAccess(): bool
    {
        return GatewayResource::canViewAny() || ServerResource::canViewAny() || ExtensionResource::canViewAny();
    }

    public function test(string $id): void
    {
        $this->tests[$id] = Directory::test($id);
    }

    public function toggle(string $id): void
    {
        $extension = Directory::toggle($id);
        Notification::make()->success()->title($extension->enabled ? __(':name is on', ['name' => $extension->name]) : __(':name is off', ['name' => $extension->name]))
            ->body(__('Its pages follow the next time a page opens.'))->send();
    }

    protected function getViewData(): array
    {
        $items = collect(Directory::all());

        return ['items' => $items->when($this->group !== 'all', fn ($all) => $all->where('group', $this->group))->groupBy('group'), 'counts' => $items->countBy('group'),
            'on' => $items->where('state', 'on')->count(),
            'attention' => $items->filter(fn ($item) => $item['note'] !== null && $item['alarm'] || $item['state'] === 'part')->count(), 'free' => $items->where('state', 'new')->count()];
    }
}
