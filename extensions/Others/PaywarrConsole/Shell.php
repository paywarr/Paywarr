<?php

namespace Paymenter\Extensions\Others\PaywarrConsole;

use App\Models\Extension;
use Throwable;

/** Which shell this person sees, and the look the shop chose. */
final class Shell
{
    public const KEY = 'paywarr.shell';

    public const LOOK = 'paywarr.look';

    /** Two directions under review; one of them stays. */
    public const LOOKS = ['nocturne' => 'Nocturne', 'bureau' => 'Bureau'];

    public static function look(): string
    {
        $look = (request()->hasSession() ? request()->session()->get(self::LOOK) : null) ?? self::setting('look');

        return isset(self::LOOKS[$look]) ? $look : 'nocturne';
    }

    public static function on(): bool
    {
        $first = self::setting('first') === 'classic' ? 'classic' : 'console';

        return (request()->hasSession() ? request()->session()->get(self::KEY, $first) : $first) === 'console';
    }

    public static function density(): string
    {
        return self::setting('density') === 'compact' ? 'compact' : 'comfortable';
    }

    /** A color that is safe to print in a style attribute, or null. */
    public static function accent(): ?string
    {
        $color = trim((string) self::setting('accent'));

        return preg_match('/^(#[0-9a-f]{3,8}|(rgb|hsl)a?\([\d\s.,%\/]+\))$/i', $color) ? $color : null;
    }

    public static function asset(string $file): string
    {
        $path = public_path("paywarr-console/$file");

        return asset("paywarr-console/$file") . '?v=' . (is_file($path) ? substr(md5(filesize($path) . '|' . filemtime($path)), 0, 10) : '0');
    }

    private static function setting(string $key): mixed
    {
        static $settings = null;
        try {
            $settings ??= Extension::where('extension', 'PaywarrConsole')->first()?->settings->pluck('value', 'key')->all() ?? [];
        } catch (Throwable) {
            $settings = [];
        }

        return $settings[$key] ?? null;
    }
}
