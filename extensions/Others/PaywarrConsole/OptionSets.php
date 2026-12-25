<?php

namespace Paymenter\Extensions\Others\PaywarrConsole;

use App\Models\ConfigOption;
use App\Models\Property;

/** Options that go together, under one name, so a product gets all of them at once. A set holds no options itself. */
final class OptionSets
{
    private const KEY = 'option-sets';

    /** @return array<string, list<int>> name => the options in it that still exist */
    public static function all(): array
    {
        $kept = json_decode((string) self::row()->value('value'), true);
        $kept = is_array($kept) ? $kept : [];
        $alive = $kept === [] ? [] : ConfigOption::whereNull('parent_id')->whereKey(array_merge(...array_values($kept)))->orderBy('sort')->get()->modelKeys();

        return array_filter(array_map(fn (array $ids) => array_values(array_intersect($alive, $ids)), $kept));
    }

    /** An empty list takes the set away. */
    public static function put(string $name, array $ids): void
    {
        $name = mb_substr(trim(strip_tags($name)), 0, 60);
        abort_if($name === '', 422);
        $sets = [$name => array_values(array_map('intval', $ids))] + self::all();
        ksort($sets, SORT_NATURAL | SORT_FLAG_CASE);
        // Shared by all staff: a row of the console itself, not of one person.
        Property::withoutEvents(fn () => Property::updateOrCreate(['model_type' => Prefs::TYPE, 'model_id' => 0, 'key' => self::KEY], ['name' => 'Paywarr Console', 'value' => json_encode(array_filter($sets), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)]));
    }

    private static function row()
    {
        return Property::where('model_type', Prefs::TYPE)->where('model_id', 0)->where('key', self::KEY);
    }
}
