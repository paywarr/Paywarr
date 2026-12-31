<?php

namespace Paymenter\Extensions\Others\PaywarrConsole\Admin\Pages;

use App\Admin\Resources\ExtensionResource;
use App\Admin\Resources\GatewayResource;
use App\Admin\Resources\ServerResource;
use App\Exceptions\DisplayException;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Livewire\Attributes\Url;
use Paymenter\Extensions\Others\PaywarrConsole\Directory;
use Paymenter\Extensions\Others\PaywarrConsole\InConsole;

/** Everything Paywarr is connected to, and everything it can be, in one place. */
class Integrations extends Page
{
    use InConsole;

    protected static ?string $slug = 'integrations';

    protected static ?string $title = 'Integration Center';

    protected static string|\BackedEnum|null $navigationIcon = 'ri-plug-2-line';

    protected string $view = 'paywarr-console::integrations';

    #[Url(as: 'group', except: 'all')]
    public string $group = 'all';

    /** Choosing what to add, instead of the list. */
    #[Url(except: false)]
    public bool $add = false;

    /** @var array<string, array{ok: bool, text: string}> */
    public array $tests = [];

    public static function canAccess(): bool
    {
        return GatewayResource::canViewAny() || ServerResource::canViewAny() || ExtensionResource::canViewAny() || Connection::canAccess();
    }

    public function test(string $id): void
    {
        $this->tests[$id] = Directory::test($id);
    }

    public function toggle(string $id): void
    {
        try {
            $now = Directory::toggle($id);
        } catch (DisplayException $e) {
            Notification::make()->danger()->title(__($e->getMessage()))->send();

            return;
        }
        unset($this->tests[$id]);
        Notification::make()->success()->title($now['on'] ? __(':name is on', ['name' => $now['name']]) : __(':name is off', ['name' => $now['name']]))
            ->body(str_starts_with($id, 'module:') ? __('Its pages follow the next time a page opens.') : null)->send();
    }

    public function duplicate(string $connection): void
    {
        $this->redirect(Directory::duplicate($connection), navigate: true);
    }

    public function choose(string $connection): void
    {
        Directory::makeDefault($connection);
    }

    public function getView(): string
    {
        return $this->add ? 'paywarr-console::gallery' : $this->view;
    }

    protected function getViewData(): array
    {
        if ($this->add) {
            return ['gallery' => Directory::gallery()];
        }
        $items = collect(Directory::all());

        return ['items' => $items->when($this->group !== 'all', fn ($all) => $all->where('group', $this->group))->groupBy('group'), 'counts' => $items->countBy('group'),
            'on' => $items->where('state', 'on')->count(), 'attention' => $items->filter(Directory::needsLook(...))->count(), 'unknown' => $items->where('state', 'on')->where('standing.state', 'unknown')->count(), 'off' => $items->where('state', 'off')->count()];
    }
}
