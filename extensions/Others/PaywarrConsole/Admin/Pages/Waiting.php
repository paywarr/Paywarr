<?php

namespace Paymenter\Extensions\Others\PaywarrConsole\Admin\Pages;

use Filament\Notifications\Notification;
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

    public function putOff(string $key): void
    {
        abort_unless(static::canAccess(), 403);
        if (Queue::putOff($key)) {
            Notification::make()->title(__('Put off until tomorrow, only for you. It comes back sooner if it changes.'))->success()->send();
        }
        $this->again();
    }

    public function hide(string $key): void
    {
        abort_unless(static::canAccess(), 403);
        if (Queue::hide($key)) {
            Notification::make()->title(__('Hidden, only for you. Health still shows it, and you can take it back below.'))->success()->send();
        }
        $this->again();
    }

    public function takeBack(string $key): void
    {
        abort_unless(static::canAccess(), 403);
        Queue::takeBack($key);
        $this->again();
    }

    /** The number in the menu is outside this component, so the page is opened again. */
    private function again(): void
    {
        $this->redirect(static::getUrl($this->kind === 'all' ? [] : ['kind' => $this->kind]), navigate: true);
    }

    protected function getViewData(): array
    {
        $all = collect(Queue::items());
        $checks = Map::reaches(PaywarrChecks::class);

        return ['later' => array_values(array_filter(Queue::all(), fn (array $item) => $item['until'] !== null || $item['hidden'])), 'total' => Queue::count(), 'counts' => $all->groupBy('kind')->map->sum('n'),
            'groups' => $all->when($this->kind !== 'all', fn ($items) => $items->where('kind', $this->kind))->groupBy('when'),
            'unknown' => $checks ? Standing::counts()['unknown'] : 0, 'health' => $checks ? PaywarrChecks::getUrl() : null];
    }
}
