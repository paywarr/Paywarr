<?php

namespace Paymenter\Extensions\Others\PaywarrConsole;

use App\Models\Property;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use InvalidArgumentException;
use Throwable;

/**
 * How one staff member wants the console: appearance, shortcuts and dashboards. One row per person in
 * Paymenter's own properties table, under a type of its own, so nothing shows between a customer's fields.
 */
final class Prefs
{
    public const TYPE = 'paywarr-console';

    private const KEY = 'preferences';

    /** The most one person may store; far more than a dozen dashboards. */
    private const LIMIT = 50000;

    private const START = ['shell' => null, 'theme' => 'system', 'density' => null, 'effects' => 'full', 'accent' => null, 'language' => null, 'advanced' => false, 'stars' => [], 'later' => [], 'hidden' => [], 'board' => null, 'boards' => []];

    /** @return array{shell: ?string, theme: string, density: ?string, effects: string, accent: ?string, language: ?string, advanced: bool, stars: list<array{u: string, t: string}>, later: array<string, int>, hidden: list<string>, board: ?string, boards: array<string, list<array{w: string, s: int}>>} */
    public static function all(): array
    {
        $attributes = request()->attributes;
        if (!$attributes->has('paywarr.console.prefs')) {
            try {
                $all = Auth::id() ? self::read(self::row()->value('value')) : self::START;
            } catch (Throwable $e) {
                report($e); // The defaults always work.
                $all = self::START;
            }
            $attributes->set('paywarr.console.prefs', $all);
        }

        return $attributes->get('paywarr.console.prefs');
    }

    /** What is stored, setting by setting: one that another version wrote differently starts over alone. */
    private static function read(mixed $stored): array
    {
        $clean = [];
        foreach ($stored ? (array) json_decode((string) $stored, true, 16) : [] as $key => $value) {
            try {
                $clean[$key] = self::check((string) $key, $value);
            } catch (InvalidArgumentException) {
                continue;
            }
        }

        return $clean + self::START;
    }

    public static function get(string $key): mixed
    {
        return self::all()[$key] ?? null;
    }

    /** @throws InvalidArgumentException */
    public static function put(string $key, mixed $value): void
    {
        abort_unless(Auth::user()?->role !== null, 403);
        $value = self::check($key, $value);
        // Two changes at the same moment must both stay: read and write under one lock.
        $all = Cache::lock('paywarr-console:prefs:' . Auth::id(), 10)->block(5, function () use ($key, $value) {
            $all = [$key => $value] + self::read(self::row()->value('value'));
            $json = json_encode($all, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            if (strlen($json) > self::LIMIT) {
                throw new InvalidArgumentException(__('That is more than the console can keep for one person.'));
            }
            Property::withoutEvents(fn () => Property::updateOrCreate(['model_type' => self::TYPE, 'model_id' => Auth::id(), 'key' => self::KEY], ['name' => 'Paywarr Console', 'value' => $json]));

            return $all;
        });
        request()->attributes->set('paywarr.console.prefs', $all);
    }

    public static function forget(int $userId): void
    {
        Property::where('model_type', self::TYPE)->where('model_id', $userId)->delete();
    }

    private static function row()
    {
        return Property::where('model_type', self::TYPE)->where('model_id', Auth::id())->where('key', self::KEY);
    }

    /** The value as it may be stored and printed. @throws InvalidArgumentException */
    private static function check(string $key, mixed $value): mixed
    {
        $one = fn (array $of) => in_array($value, $of, true) ? $value : throw new InvalidArgumentException("Not a value for $key.");

        return match ($key) {
            'theme' => $one(['light', 'dark', 'system']),
            'shell' => $one([null, 'classic', 'console']),
            'density' => $one([null, 'comfortable', 'compact']),
            'effects' => $one(['full', 'calm']),
            'advanced' => $one([true, false]),
            'accent' => $value === null || $value === '' ? null : (Shell::color((string) $value) ?? throw new InvalidArgumentException('Not a color.')),
            'language' => $one([null, ...array_keys(Words::LANGUAGES)]),
            'stars' => self::stars($value),
            'later' => self::later($value),
            'hidden' => array_slice(array_values(array_unique(array_filter(is_array($value) ? $value : [], fn ($key) => is_string($key) && preg_match('/^[0-9a-f]{32}$/', $key)))), -200),
            'board' => $value === null ? null : Board::name($value),
            'boards' => Board::boards($value),
            default => throw new InvalidArgumentException('Unknown setting.'),
        };
    }

    /** What this person put off, and until when. What has come back is forgotten. @return array<string, int> */
    private static function later(mixed $value): array
    {
        $now = time();

        return array_slice(array_filter(is_array($value) ? $value : [], fn ($until, $key) => is_int($until) && $until > $now && $until < $now + 2 * 86400 && preg_match('/^[0-9a-f]{32}$/', (string) $key), ARRAY_FILTER_USE_BOTH), -200, null, true);
    }

    private static function stars(mixed $value): array
    {
        $stars = [];
        foreach (is_array($value) ? $value : [] as $star) {
            $url = is_array($star) ? (string) ($star['u'] ?? '') : '';
            $title = trim(strip_tags((string) (is_array($star) ? $star['t'] ?? '' : '')));
            // Only this admin's own pages.
            if (preg_match('#^/admin(/[\w./-]*)?$#', $url) && !str_contains($url, '..') && $title !== '') {
                $stars[$url] = ['u' => $url, 't' => mb_substr($title, 0, 60)];
            }
        }

        return array_slice(array_values($stars), 0, 12);
    }
}
