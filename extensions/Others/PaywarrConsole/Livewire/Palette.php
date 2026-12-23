<?php

namespace Paymenter\Extensions\Others\PaywarrConsole\Livewire;

use Filament\Facades\Filament;
use Livewire\Attributes\Renderless;
use Livewire\Component;
use Paymenter\Extensions\Others\PaywarrConsole\Admin\Pages\Customer;

/** The command palette. Pages are searched in the browser; records through Filament's own global search, with its access rules. */
class Palette extends Component
{
    /** @return list<array{group: string, title: string, details: string, url: string}> */
    #[Renderless]
    public function records(string $words): array
    {
        abort_unless(auth()->user()?->role !== null, 403);
        $words = mb_substr(trim($words), 0, 80);
        if (mb_strlen($words) < 2) {
            return [];
        }
        $found = [];
        foreach (Filament::getGlobalSearchProvider()?->getResults($words)?->getCategories() ?? [] as $group => $results) {
            foreach (collect($results)->take(5) as $result) {
                $found[] = ['group' => (string) $group, 'title' => trim(strip_tags((string) $result->title)), 'url' => self::address((string) $result->url),
                    'details' => trim(implode(' · ', array_map(fn ($detail) => strip_tags((string) $detail), array_values($result->details))))];
            }
        }

        return $found;
    }

    /** A person opens on the console's own page; every other record where Filament says. */
    private static function address(string $url): string
    {
        return preg_match('#/users(?:/(\d+)|\?(?:.*&)?tableActionRecord=(\d+))#', $url, $m) && Customer::canAccess() ? Customer::getUrl(['person' => ($m[1] ?? '') !== '' ? $m[1] : $m[2]]) : $url;
    }

    public function render()
    {
        return view('paywarr-console::palette');
    }
}
