<?php

namespace Paymenter\Extensions\Servers\Paywarr\Admin;

use App\Exceptions\DisplayException;
use App\Helpers\ExtensionHelper;
use App\Models\Extension;
use App\Models\Server;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Paymenter\Extensions\Servers\Paywarr\Connections;
use Paymenter\Extensions\Servers\Paywarr\Paywarr;
use Throwable;

/**
 * The address and key Paywarr Stats has of its own from before, for Tracearr and for Silo. They win over Connections and
 * Servers without a word, so they are moved there, and the fields go. Nothing is lost: the old values are kept, encrypted,
 * until they are put back or 30 days have passed.
 */
final class StatsConnections
{
    private const MOVED = 'stats_moved';

    private const KEEP = 30 * 86400;

    /**
     * What Paywarr Stats still has of its own. 'same': the shop has exactly this, or it is half an address that is never used, so taking it away changes nothing.
     *
     * @return array<string, array{url: string, key: string, same: bool}> by service: tracearr, silo
     */
    public static function left(): array
    {
        $own = self::own();
        $left = [];
        foreach (['tracearr', 'silo'] as $kind) {
            [$url, $key] = [trim((string) ($own["{$kind}_url"] ?? '')), trim((string) ($own["{$kind}_api_key"] ?? ''))];
            if ($url !== '' || $key !== '') {
                $shop = $kind === 'silo' ? self::silos() : self::tracearrs();
                $left[$kind] = ['url' => $url, 'key' => $key, 'same' => $url === '' || $key === '' || count($shop) === 1 && [self::at($shop[0][0]), $shop[0][1]] === [self::at($url), $key]];
            }
        }

        return $left;
    }

    /** Takes away what says the same as the shop's own settings. Every hour; the numbers stay as they are. */
    public static function settle(): void
    {
        try {
            $same = array_keys(array_filter(self::left(), fn (array $one) => $one['same']));
            if ($same !== []) {
                self::clear($same);
            }
        } catch (Throwable $e) {
            report($e); // Tidying up never stops the rest of the hourly run.
        }
    }

    /** Whether everything left can go: a Silo needs a media server to be read from instead. */
    public static function movable(): array
    {
        return array_keys(array_filter(self::left(), fn (array $one, string $kind) => $one['url'] !== '' && $one['key'] !== '' && ($kind === 'tracearr' || self::silos() !== []), ARRAY_FILTER_USE_BOTH));
    }

    /** What moving does, in words, before it is done. @return list<string> */
    public static function plan(): array
    {
        $left = self::left();
        $lines = [];
        foreach (self::movable() as $kind) {
            $host = (string) preg_replace('~^https?://|/$~', '', $left[$kind]['url']);
            $lines[] = match (true) {
                $kind === 'silo' => __('Silo: Paywarr Stats reads every Silo server under Servers. Its own address :host is not used any more.', ['host' => $host]),
                Connections::watchKind() !== 'tracearr' => __('Tracearr: :host becomes a connection. Paywarr Stats then reads :source, like the rest of the shop.', ['host' => $host, 'source' => __(Connections::types()[Connections::watchKind()]['name'])]),
                self::connected($left[$kind]['url']) => __('Tracearr: Paywarr Stats uses the connection to :host that the shop already has.', ['host' => $host]),
                default => __('Tracearr: :host becomes a connection. The rest of the shop reads it too: streams, stream limits, new titles and sharing.', ['host' => $host]),
            };
        }

        return $lines;
    }

    public static function move(): void
    {
        $left = self::left();
        $kinds = self::movable();
        $made = null;
        if (in_array('tracearr', $kinds, true) && !self::connected($left['tracearr']['url'])) {
            $names = array_map(fn (array $one) => mb_strtolower($one['name']), Connections::all());
            $name = in_array('tracearr', $names, true) ? 'Tracearr (Paywarr Stats)' : 'Tracearr';
            $made = Connections::save('tracearr', null, ['name' => $name, 'values' => ['tracearr_url' => $left['tracearr']['url'], 'tracearr_api_key' => $left['tracearr']['key']]]);
        }
        if ($kinds !== []) {
            self::clear($kinds, $made);
        }
    }

    /** Whether the last move can still be put back. */
    public static function canUndo(): bool
    {
        $moved = Paywarr::storeGet(self::MOVED);
        if (is_array($moved) && ($moved['at'] ?? 0) < time() - self::KEEP) {
            Paywarr::storePut(self::MOVED, null);

            return false;
        }

        return is_array($moved) && !empty($moved['values']);
    }

    /** Paywarr Stats as it was before the move. A connection the move made stays: something may use it by now. */
    public static function undo(): void
    {
        if (!self::canUndo()) {
            throw new DisplayException('There is nothing to put back.');
        }
        self::write(array_map(Paywarr::decryptSetting(...), Paywarr::storeGet(self::MOVED)['values']));
        Paywarr::storePut(self::MOVED, null);
    }

    /** Both ends change: the connections, and the settings of a module. */
    public static function may(): bool
    {
        return Pages\PaywarrSettings::canAccess() && (bool) Auth::user()?->hasPermission('admin.extensions.update');
    }

    private static function clear(array $kinds, ?string $made = null): void
    {
        $own = self::own();
        $keys = array_merge(...array_map(fn (string $kind) => ["{$kind}_url", "{$kind}_api_key"], $kinds));
        // The name went with the one Silo address: every Silo is known by its own now.
        $keys = in_array('silo', $kinds, true) ? [...$keys, 'silo_live_server'] : $keys;
        $old = array_filter(array_intersect_key($own, array_flip($keys)), fn ($value) => trim((string) $value) !== '');
        DB::transaction(function () use ($keys, $old, $made): void {
            $before = self::canUndo() ? Paywarr::storeGet(self::MOVED)['values'] : [];
            Paywarr::storePut(self::MOVED, ['at' => time(), 'made' => $made, 'values' => array_map(fn ($value) => Paywarr::encryptSetting((string) $value), $old) + $before]);
            self::write(array_fill_keys($keys, null));
        });
    }

    private static function write(array $values): void
    {
        $settings = Extension::where('extension', 'PaywarrStats')->first()?->settings();
        foreach ($settings === null ? [] : $values as $key => $value) {
            $value === null ? (clone $settings)->where('key', $key)->delete()
                : (clone $settings)->updateOrCreate(['key' => $key], ['type' => 'string', 'value' => $value, 'encrypted' => str_ends_with($key, '_key')]);
        }
        Paywarr::forgetConnectionCaches();
        Standing::forget();
    }

    private static function own(): array
    {
        $stats = Extension::where('extension', 'PaywarrStats')->with('settings')->first();

        return $stats === null ? [] : ExtensionHelper::settingsToArray($stats->settings);
    }

    private static function connected(string $url): bool
    {
        return in_array(self::at($url), array_map(fn (array $one) => self::at($one[0]), self::tracearrs()), true);
    }

    /** @return list<array{0: string, 1: string}> address and key of what the rest of the shop reads; none when it reads Tautulli */
    private static function tracearrs(): array
    {
        return Connections::watchKind() !== 'tracearr' ? [] : array_values(array_map(fn (array $one) => [$one['values']['tracearr_url'], $one['values']['tracearr_api_key']], Connections::working('tracearr')));
    }

    /** @return list<array{0: string, 1: string}> */
    private static function silos(): array
    {
        $silos = [];
        foreach (Server::where('extension', 'Paywarr')->with('settings')->get() as $server) {
            $settings = Paywarr::serverSettings($server);
            if (Paywarr::serverType($settings) === 'silo' && filled($settings['host'] ?? null) && filled($settings['api_key'] ?? null)) {
                $silos[self::at($settings['host'])] ??= [trim((string) $settings['host']), trim((string) $settings['api_key'])];
            }
        }

        return array_values($silos);
    }

    private static function at(string $url): string
    {
        return strtolower(rtrim(trim($url), '/'));
    }
}
