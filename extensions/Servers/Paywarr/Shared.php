<?php

namespace Paymenter\Extensions\Servers\Paywarr;

use Closure;
use Illuminate\Contracts\Debug\ShouldntReport;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Answers of a service that everyone shares, such as all plays of 30 days. A page gets the last good answer at once; an
 * answer that got old is asked for again after the page is sent. A service that does not answer is left alone for a
 * minute, so it never makes page after page wait. Whose an answer is, is decided by who reads it, every time.
 */
final class Shared
{
    public const PLAYS = 'paywarr:plays:30';

    public const PLAYS_90 = 'paywarr:recs:v2:plays';

    public const PLAYING = 'paywarr:streams:now';

    public const EPISODES = 'paywarr:dash:new-episodes';

    public const SHELVES = 'paywarr:shelves:v3';

    private const AT = 'illuminate:cache:flexible:created:';

    /** The answer, at most $fresh seconds old when the service answers and $keep when it does not. Throws when there is none. */
    public static function get(string $key, int $fresh, Closure $ask, int $keep = 86400): mixed
    {
        if (($why = Cache::get("$key:down")) !== null) {
            return Cache::get($key) ?? throw new WizarrException($why);
        }

        return Cache::flexible($key, [$fresh, $keep], function () use ($key, $ask) {
            try {
                return $ask();
            } catch (Throwable $e) {
                Cache::put("$key:down", $e->getMessage(), 60);
                Log::info("Paywarr: $key was not renewed: " . $e->getMessage());

                // Laravel would report it as an error of the shop when this runs after the page.
                throw new class($e->getMessage()) extends WizarrException implements ShouldntReport {};
            }
        });
    }

    /** ready, old (the last good answer, from "at") or away (none, and the service does not answer); null: never asked. @return array{state: ?string, at: ?int} */
    public static function state(string $key, int $fresh): array
    {
        $at = Cache::get($key) === null ? null : Cache::get(self::AT . $key);
        $down = Cache::get("$key:down") !== null;
        if ($at === null) {
            return ['state' => $down ? 'away' : null, 'at' => null];
        }

        // A renewal under way is not "old" yet.
        return ['state' => $down || $at < time() - $fresh - 300 ? 'old' : 'ready', 'at' => (int) $at];
    }

    public static function forget(string ...$keys): void
    {
        foreach ($keys ?: [self::PLAYS, self::PLAYS_90, self::PLAYING, self::EPISODES, self::SHELVES] as $key) {
            array_map(Cache::forget(...), [$key, self::AT . $key, "$key:down"]);
        }
    }
}
