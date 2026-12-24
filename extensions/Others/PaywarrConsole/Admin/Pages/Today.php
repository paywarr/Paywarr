<?php

namespace Paymenter\Extensions\Others\PaywarrConsole\Admin\Pages;

use Carbon\CarbonImmutable;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use InvalidArgumentException;
use Livewire\Attributes\Renderless;
use Livewire\Attributes\Url;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use Paymenter\Extensions\Others\PaywarrConsole\Board;
use Paymenter\Extensions\Others\PaywarrConsole\InConsole;
use Paymenter\Extensions\Others\PaywarrConsole\Prefs;
use Throwable;

/** The dashboard, and Dashboard Studio on top of it. Changes are the person's own and saved as they are made. */
class Today extends Page
{
    use InConsole, WithFileUploads;

    protected static ?string $slug = 'today';

    protected static ?string $title = 'Dashboard';

    protected static string|\BackedEnum|null $navigationIcon = 'ri-dashboard-3-line';

    protected string $view = 'paywarr-console::today';

    #[Url(except: 30)]
    public int $days = 30;

    public bool $editing = false;

    /** @var TemporaryUploadedFile|null */
    public $file = null;

    public static function canAccess(): bool
    {
        return auth()->user()?->role !== null;
    }

    public function span(int $days): void
    {
        $this->days = in_array($days, [14, 30, 90], true) ? $days : 30;
    }

    public function edit(bool $on = true): void
    {
        $this->editing = $on;
    }

    public function choose(string $name): void
    {
        if (isset(Prefs::get('boards')[$name]) || isset(Board::STARTS[$name])) {
            Prefs::put('board', $name);
        }
    }

    public function add(string $part): void
    {
        $parts = Board::parts();
        if (isset($parts[$part])) {
            $this->change(fn (array $items) => [...$items, ['w' => $part, 's' => $parts[$part]['size']]]);
        }
    }

    public function remove(string $part): void
    {
        $this->change(fn (array $items) => array_filter($items, fn ($item) => $item['w'] !== $part));
    }

    public function size(string $part, int $columns): void
    {
        $this->change(fn (array $items) => array_map(fn ($item) => $item['w'] === $part ? ['s' => $item['s'] + max(-1, min(1, $columns))] + $item : $item, $items));
    }

    public function move(string $part, int $steps): void
    {
        $this->change(function (array $items) use ($part, $steps) {
            $from = array_search($part, array_column($items, 'w'), true);
            if ($from !== false) {
                array_splice($items, max(0, min(count($items) - 1, $from + $steps)), 0, array_splice($items, $from, 1));
            }

            return $items;
        });
    }

    /** The order after dragging. @param list<string> $order */
    public function order(array $order): void
    {
        $order = array_flip(array_filter($order, 'is_string'));
        $this->change(function (array $items) use ($order) {
            usort($items, fn ($a, $b) => ($order[$a['w']] ?? 99) <=> ($order[$b['w']] ?? 99));

            return $items;
        });
    }

    public function copy(string $name): void
    {
        $this->attempt(function () use ($name) {
            $name = Board::name($name);
            abort_if(isset(Prefs::get('boards')[$name]), 422, __('You already have a dashboard with that name.'));
            Prefs::put('boards', Prefs::get('boards') + [$name => Board::current()[1]]);
            Prefs::put('board', $name);
        });
    }

    public function rename(string $name): void
    {
        $this->attempt(function () use ($name) {
            [$old, $items, $own] = Board::current();
            $name = Board::name($name);
            if (!$own || $name === $old) {
                return;
            }
            $boards = Prefs::get('boards');
            abort_if(isset($boards[$name]), 422, __('You already have a dashboard with that name.'));
            unset($boards[$old]);
            Prefs::put('boards', $boards + [$name => $items]);
            Prefs::put('board', $name);
        });
    }

    public function drop(): void
    {
        [$name, , $own] = Board::current();
        if ($own) {
            $boards = Prefs::get('boards');
            unset($boards[$name]);
            Prefs::put('boards', $boards);
            Prefs::put('board', null);
        }
    }

    #[Renderless]
    public function export()
    {
        [$name, $items] = Board::current();
        $json = json_encode(['paywarr-dashboard' => 1, 'name' => $name, 'items' => $items], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);

        return response()->streamDownload(fn () => print $json, 'dashboard-' . (\Illuminate\Support\Str::slug($name) ?: 'paywarr') . '.json', ['Content-Type' => 'application/json']);
    }

    /** A file someone exported. It can only name parts; it holds no data and runs nothing. */
    public function updatedFile(): void
    {
        $this->attempt(function () {
            abort_unless($this->file instanceof TemporaryUploadedFile && $this->file->getSize() <= 20000, 422, __('That is not a dashboard file.'));
            $data = json_decode((string) $this->file->get(), true, 8);
            $items = is_array($data) && ($data['paywarr-dashboard'] ?? null) === 1 ? Board::items($data['items'] ?? null) : [];
            abort_if($items === [], 422, __('That is not a dashboard file.'));
            $name = $first = Board::name($data['name'] ?? __('Imported'));
            for ($i = 2; isset(Prefs::get('boards')[$name]) || isset(Board::STARTS[$name]); $i++) {
                $name = mb_substr($first, 0, 36) . " $i";
            }
            Prefs::put('boards', Prefs::get('boards') + [$name => $items]);
            Prefs::put('board', $name);
            Notification::make()->success()->title(__('Dashboard added: :name', ['name' => $name]))->send();
        });
        $this->file?->delete();
        $this->file = null;
    }

    /** Changing one of the shared dashboards first makes it the person's own copy. */
    private function change(callable $how): void
    {
        $this->attempt(function () use ($how) {
            [$name, $items] = Board::current();
            Prefs::put('boards', [$name => Board::items(array_values($how($items)))] + Prefs::get('boards'));
            Prefs::put('board', $name);
        });
    }

    private function attempt(callable $do): void
    {
        try {
            $do();
        } catch (InvalidArgumentException|\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $e) {
            if ($e instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface && $e->getStatusCode() !== 422) {
                throw $e;
            }
            Notification::make()->danger()->title(__($e->getMessage()))->send();
        }
    }

    protected function getViewData(): array
    {
        $hour = CarbonImmutable::now()->hour;
        [$name, $items, $own] = Board::current();
        $parts = Board::parts();
        $widgets = Board::widgets();
        $shown = [];
        foreach ($items as $item) {
            if (!isset($parts[$item['w']])) {
                continue; // Not this person's to see, or its module is off. It comes back by itself.
            }
            $part = $item + $parts[$item['w']] + ['class' => $widgets[$item['w']] ?? null, 'data' => [], 'failed' => false];
            try {
                $part['data'] = $part['class'] ? [] : Board::data($item['w'], $this->days);
            } catch (Throwable $e) {
                report($e);
                $part['failed'] = true; // One broken part never takes the page down.
            }
            $shown[] = $part;
        }

        return ['hello' => match (true) { $hour < 5 => __('Still up'), $hour < 12 => __('Good morning'), $hour < 18 => __('Good afternoon'), default => __('Good evening') },
            'board' => $name, 'own' => $own, 'shown' => $shown, 'boards' => array_values(array_unique([...array_keys(Prefs::get('boards')), ...array_keys(Board::STARTS)])), 'ownBoards' => array_keys(Prefs::get('boards')),
            'free' => array_diff_key($parts, array_flip(array_column($items, 'w')))];
    }
}
