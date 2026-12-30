<?php

namespace Paymenter\Extensions\Others\PaywarrConsole\Admin\Pages;

use Filament\Pages\Page;
use Livewire\Attributes\Url;
use Paymenter\Extensions\Others\PaywarrConsole\InConsole;
use Paymenter\Extensions\Others\PaywarrConsole\Map;
use Paymenter\Extensions\Others\PaywarrConsole\Queue;
use Paymenter\Extensions\Servers\Paywarr\Admin\Pages\PaywarrChecks;
use Paymenter\Extensions\Servers\Paywarr\Admin\Standing;

/** Everything that waits for a person: the whole queue, where the dashboard shows the first five. */
class Waiting extends Page
{
    use InConsole;

    protected static ?string $slug = 'waiting';

    protected static ?string $title = 'Needs action';

    protected static string|\BackedEnum|null $navigationIcon = 'ri-inbox-line';

    protected string $view = 'paywarr-console::waiting';

    #[Url(except: 'all')]
    public string $kind = 'all';

    public static function canAccess(): bool
    {
        return auth()->user()?->role !== null;
    }

    public static function getNavigationBadge(): ?string
    {
        return ($count = Queue::count()) > 0 ? (string) $count : null;
    }

    public static function getNavigationBadgeColor(): string
    {
        return in_array('bad', array_column(Queue::items(), 'tone'), true) ? 'danger' : 'warning';
    }

    protected function getViewData(): array
    {
        $all = collect(Queue::items());
        $checks = Map::reaches(PaywarrChecks::class);

        return ['total' => Queue::count(), 'counts' => $all->groupBy('kind')->map->sum('n'),
            'groups' => $all->when($this->kind !== 'all', fn ($items) => $items->where('kind', $this->kind))->groupBy('when'),
            'unknown' => $checks ? Standing::counts()['unknown'] : 0, 'health' => $checks ? PaywarrChecks::getUrl() : null];
    }
}
