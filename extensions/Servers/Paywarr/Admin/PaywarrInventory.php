<?php

namespace Paymenter\Extensions\Servers\Paywarr\Admin;

use App\Helpers\ExtensionHelper;
use App\Models\Server;
use App\Models\Service;
use Illuminate\Support\Facades\Cache;
use Paymenter\Extensions\Servers\Paywarr\Paywarr;

/**
 * What the Paywarr pages in admin show, asked from every Wizarr and Silo
 * behind your Paymenter servers, kept for a minute (Paywarr::adminInventory()).
 */
class PaywarrInventory
{
    private const KEY = 'paywarr:admin:inventory';

    private const OBSERVATION = self::KEY . ':last';

    /** @return array<int, array> one entry per Wizarr or Silo */
    public static function get(): array
    {
        $inventory = Cache::remember(self::KEY, 60, function () {
            $inventory = (new Paywarr([]))->adminInventory(
                Server::where('extension', 'Paywarr')->with('settings')->get(),
                self::services(),
            );
            Cache::put(self::OBSERVATION, $inventory, 3600);

            return $inventory;
        });
        // For the menu badge and the dashboard, which never ask themselves.
        Cache::put(self::KEY . ':down', count(array_filter($inventory, fn ($backend) => !$backend['ok'])), 3600);

        return $inventory;
    }

    /** What was asked last, without asking again (null: nothing kept). */
    public static function cached(): ?array
    {
        $value = Cache::get(self::KEY) ?? Cache::get(self::OBSERVATION);

        return is_array($value) ? $value : null;
    }

    /** How many Wizarr or Silo did not answer the last time a Paywarr page asked (kept an hour). */
    public static function downCount(): int
    {
        return (int) Cache::get(self::KEY . ':down', 0);
    }

    /** After a change: the next view asks again. */
    public static function forget(): void
    {
        Cache::forget(self::KEY);
        Cache::forget(self::OBSERVATION);
        Cache::forget(self::KEY . ':down');
    }

    public static function services(): iterable
    {
        return Service::query()
            ->whereHas('product.server', fn ($query) => $query->where('extension', 'Paywarr'))
            ->with(['user', 'product.server.settings', 'properties'])
            ->get();
    }

    /** The Wizarr or Silo behind Paymenter server $serverId. */
    public static function backendFor(int $serverId): ?array
    {
        foreach (self::get() as $backend) {
            if (isset($backend['paymenter'][$serverId])) {
                return $backend;
            }
        }

        return null;
    }

    /** Paywarr set up for a backend from get(). */
    public static function wizarrFor(array $backend): Paywarr
    {
        return new Paywarr(ExtensionHelper::settingsToArray(Server::findOrFail($backend['server_id'])->settings));
    }

    /** A label for a backend: "Silo (silo.example.com)", or only "Silo" without an address. */
    public static function label(array $backend): string
    {
        $kind = ['silo' => 'Silo', 'own' => ucfirst((string) ($backend['servers'][0]['type'] ?? 'media server'))][$backend['kind']] ?? 'Media connection';

        $host = parse_url((string) $backend['host'], PHP_URL_HOST) ?: trim((string) $backend['host']);

        return $host === '' ? $kind : "$kind ($host)";
    }
}
