<?php

namespace Paymenter\Extensions\Others\PaywarrConsole\Livewire;

use Filament\Facades\Filament;
use Livewire\Attributes\Renderless;
use Livewire\Component;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Paymenter\Extensions\Others\PaywarrConsole\Prefs;
use Paymenter\Extensions\Others\PaywarrConsole\Admin\Pages\Customer;
use Paymenter\Extensions\Others\PaywarrConsole\Admin\Pages\Setup;
use Paymenter\Extensions\Others\PaywarrConsole\SettingGroups;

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
        $found = Setup::canAccess() ? array_map(fn (array $one) => ['group' => __('Settings'), 'title' => $one['name'], 'details' => __(SettingGroups::ALL[$one['group']][0]),
            'url' => Setup::getUrl(['setting' => $one['id']])], array_slice(self::settings($words), 0, 6)) : [];
        foreach (Filament::getGlobalSearchProvider()?->getResults($words)?->getCategories() ?? [] as $group => $results) {
            foreach (collect($results)->take(5) as $result) {
                $found[] = ['group' => (string) $group, 'title' => trim(strip_tags((string) $result->title)), 'url' => self::address((string) $result->url),
                    'details' => trim(implode(' · ', array_map(fn ($detail) => strip_tags((string) $detail), array_values($result->details))))];
            }
        }

        return $found;
    }

    /** The settings with these words; those with them in the name first. */
    private static function settings(string $words): array
    {
        $plain = fn (string $text) => Str::lower(Str::ascii($text));
        $asked = preg_split('/\s+/', $plain($words), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $has = fn (string $text) => array_filter($asked, fn (string $word) => !str_contains($plain($text), $word)) === [];
        $hits = array_filter(Setup::index(), fn (array $one) => $has("$one[name] $one[before] $one[words]"));
        usort($hits, fn (array $a, array $b) => $has($b['name']) <=> $has($a['name']));

        return $hits;
    }

    /** A person opens on the console's own page; every other record where Filament says. */
    private static function address(string $url): string
    {
        return preg_match('#/users(?:/(\d+)|\?(?:.*&)?tableActionRecord=(\d+))#', $url, $m) && Customer::canAccess() ? Customer::getUrl(['person' => $m[1] !== '' ? $m[1] : $m[2]]) : $url;
    }

    /** One appearance choice or the shortcuts, kept on the account. @return array{ok: bool, text: string} */
    #[Renderless]
    public function prefer(string $key, mixed $value): array
    {
        abort_unless(in_array($key, ['theme', 'density', 'effects', 'accent', 'language', 'stars'], true), 422);
        try {
            Prefs::put($key, $value);

            return ['ok' => true, 'text' => ''];
        } catch (InvalidArgumentException $e) {
            return ['ok' => false, 'text' => $e->getMessage()];
        }
    }

    public function render()
    {
        return view('paywarr-console::palette');
    }
}
