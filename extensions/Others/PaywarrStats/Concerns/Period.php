<?php

namespace Paymenter\Extensions\Others\PaywarrStats\Concerns;

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Paymenter\Extensions\Others\PaywarrStats\MyStats;
use Throwable;

/**
 * The part of My stats about a period: its chart beside the period before,
 * titles, genres, devices, picture and times. GET /stats/period.
 *
 * It needs the whole history, so the page shows first and this is asked for
 * after it; when the history is already kept it comes with the page.
 */
trait Period
{
    public const PERIOD_PARTS = ['movies', 'series', 'genres', 'devices', 'quality', 'hours', 'year'];

    /** GET /stats/period: only this part, for the page that asked. */
    public function periodPage()
    {
        $user = Auth::user();
        try {
            $history = $this->historyForUser($user);
        } catch (Throwable $e) {
            Log::warning('Paywarr Stats: could not load the period of user ' . $user->id . ': ' . $e->getMessage());
            $history = null;
        }

        return response($this->periodHtml($history, request()->query()))->header('Cache-Control', 'private, no-store');
    }

    /** This part when the history is already kept, else the place it comes to. */
    private function periodFor($user, array $query): string
    {
        $kept = Cache::get($this->historyKey($user));
        if (is_array($kept)) {
            return $this->periodHtml($kept, $query);
        }
        // In Theme Studio's preview it shows the draft too.
        $url = route('extensions.paywarr-stats.period') . '?' . http_build_query(array_filter(['days' => $query['days'] ?? null, 'server' => $query['server'] ?? null, 'theme-studio' => $query['theme-studio'] ?? null], 'is_string'));

        return view()->file(dirname(__DIR__) . '/resources/views/period-wait.blade.php', ['url' => $url, 't' => self::t(...)])->render();
    }

    /** A design may draw it itself, as views/customer/stats-period.blade.php, with the same data (docs/theme-contract.md). */
    private function periodHtml(?array $history, array $query): string
    {
        // Theme Studio: which parts, in this order; none chosen is all of them.
        $chosen = function_exists('theme') ? theme('stats_parts', []) : [];
        $chosen = array_intersect(is_string($chosen) ? (array) json_decode($chosen, true) : (array) $chosen, self::PERIOD_PARTS);
        $data = ['parts' => array_values($chosen ?: self::PERIOD_PARTS), 'mine' => $history === null ? null : MyStats::of($history, $query), 'base' => rtrim(route('extensions.paywarr-stats'), '/'),
            'empty' => $history !== null && !$history['plays'], 't' => self::t(...), 'duration' => $this->duration(...),
            // The address of a title's picture, by its fingerprint (posterFor); '' when it has none.
            'poster' => fn (?string $id): string => $id !== null && ($path = $history['posters'][$id] ?? '') !== '' ? rtrim(route('extensions.paywarr-stats'), '/') . '/poster/0?v=' . self::posterKey($path) : ''];

        return (view()->exists('customer.stats-period') ? view('customer.stats-period', $data) : view()->file(dirname(__DIR__) . '/resources/views/period.blade.php', $data))->render();
    }
}
