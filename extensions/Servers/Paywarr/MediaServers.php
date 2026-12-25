<?php

namespace Paymenter\Extensions\Servers\Paywarr;

use App\Helpers\ExtensionHelper;
use App\Models\Product;
use App\Models\Server;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Setting up a media server: what one answers, what new products on it start with, and which products it delivers.
 * The server stays Paymenter's own record, and a product keeps every setting of its own.
 */
final class MediaServers
{
    public const TYPES = ['jellyfin' => 'Jellyfin', 'plex' => 'Plex', 'emby' => 'Emby', 'silo' => 'Silo'];

    /** Product settings a server can suggest. The rest say what one product is: a trial, a gift card, a top-up, free access. */
    public const SHARED = ['silo_access_group_id', 'library_ids', 'link_lifetime', 'login_url', 'max_streams', 'extra_users_max', 'extra_users_share_streams',
        'seerr_included', 'direct_arr_requests', 'requests_radarr', 'requests_sonarr'];

    private const DEFAULTS = 'product_defaults';

    /** The connection's fields for this type of server. @return array<string, array> name => field */
    public static function fields(array $settings): array
    {
        return array_column((new Paywarr([]))->getConfig($settings), null, 'name');
    }

    /**
     * Asks the media server with these settings, saved or not.
     *
     * @return array{ok: bool, text: string, with: array<string, string>, servers: list<int>, libraries: array<string, string>, offers: array<string, array>}
     */
    public static function look(array $settings): array
    {
        $answer = ['ok' => false, 'text' => '', 'with' => [], 'servers' => [], 'libraries' => [], 'offers' => []];
        $settings = array_intersect_key($settings, array_flip(Paywarr::CONNECTION_KEYS));
        $name = self::TYPES[Paywarr::serverType($settings)] ?? null;
        if ($name === null || trim((string) ($settings['host'] ?? '')) === '' || trim((string) ($settings['api_key'] ?? '')) === '') {
            return ['text' => 'Fill in the address and the key first.'] + $answer;
        }
        $paywarr = new Paywarr($settings + (Paywarr::globalSettings() ?? []));
        try {
            [$servers, $libraries] = $paywarr->mediaServer();
        } catch (WizarrException|\RuntimeException $e) {
            return ['text' => match (true) {
                in_array($e instanceof WizarrException ? $e->status : $e->getCode(), [401, 403], true) => ':name refuses the key. Check that all of it was copied.',
                str_starts_with($e->getMessage(), 'Could not reach') => ':name cannot be reached. Check the address, and that it is running.',
                default => $e->getMessage(),
            }, 'with' => ['name' => $name]] + $answer;
        } catch (Throwable $e) {
            report($e);

            return ['text' => 'The test could not finish. The details are in the error log.'] + $answer;
        }
        $offers = array_intersect_key(array_column($paywarr->getProductConfig([]), null, 'name'), array_flip(self::SHARED));
        if (!$paywarr->usesProductInvitationExpiry([])) {
            unset($offers['link_lifetime']);
        }

        return ['ok' => true, 'text' => count($libraries) === 1 ? ':name answers, with one library.' : ':name answers, with :count libraries.', 'with' => ['name' => $name, 'count' => (string) count($libraries)],
            'servers' => $servers, 'libraries' => $libraries, 'offers' => $offers];
    }

    /** What new products on this server start with. */
    public static function defaults(Server $server): array
    {
        $kept = json_decode((string) $server->settings()->where('key', self::DEFAULTS)->first()?->value, true);

        return is_array($kept) ? array_intersect_key($kept, array_flip(self::SHARED)) : [];
    }

    public static function keepDefaults(Server $server, array $values): void
    {
        $values = array_filter(array_intersect_key($values, array_flip(self::SHARED)), fn ($value) => $value !== null && $value !== '' && $value !== [] && $value !== false);
        $server->settings()->updateOrCreate(['key' => self::DEFAULTS], ['type' => 'string', 'value' => json_encode($values, JSON_THROW_ON_ERROR)]);
    }

    /** The defaults a product does not follow, by name. */
    public static function differs(Product $product, array $defaults): array
    {
        $own = ExtensionHelper::settingsToArray($product->settings);
        $plain = fn ($value) => is_array($value = is_string($value) && str_starts_with($value, '[') ? json_decode($value, true) : $value) ? implode(',', Arr::sort(array_map('strval', $value))) : (string) $value;

        return array_values(array_filter(array_keys($defaults), fn (string $key) => $plain($own[$key] ?? '') !== $plain($defaults[$key])));
    }

    /**
     * Products this server can take on: nothing delivers them now, and nobody has them. Moving a product people pay for
     * is done on the product itself, where what follows from it is said.
     *
     * @return array<int, string>
     */
    public static function free(): array
    {
        return Product::whereNull('server_id')->whereDoesntHave('services', fn ($q) => $q->where('status', '!=', 'cancelled'))->orderBy('name')->pluck('name', 'id')->all();
    }

    /** Has this server deliver these products, with its defaults where a product says nothing itself. */
    public static function take(Server $server, array $products): void
    {
        $defaults = self::defaults($server);
        DB::transaction(function () use ($server, $products, $defaults): void {
            foreach (Product::whereKey(array_intersect(array_map('intval', $products), array_keys(self::free())))->get() as $product) {
                $product->update(['server_id' => $server->id]);
                self::give($product, array_diff_key($defaults, array_filter(ExtensionHelper::settingsToArray($product->settings), fn ($value) => $value !== null && $value !== '')) + ['server_ids' => [(string) OwnClient::SERVER_ID]]);
            }
        });
    }

    /** Puts the server's defaults on products it delivers. What the defaults do not mention is left alone. */
    public static function follow(Server $server, array $products): int
    {
        $defaults = self::defaults($server);
        $changed = Product::whereKey($products)->where('server_id', $server->id)->get();
        DB::transaction(fn () => $changed->each(fn (Product $product) => self::give($product, $defaults)));

        return $changed->count();
    }

    private static function give(Product $product, array $values): void
    {
        foreach ($values as $key => $value) {
            $product->settings()->updateOrCreate(['key' => $key], ['type' => is_array($value) ? 'array' : 'string', 'value' => is_array($value) ? json_encode(array_values($value)) : (string) $value]);
        }
    }

    /** A media server from its name and connection, as Paymenter's own page makes it. */
    public static function create(string $name, array $settings): Server
    {
        return DB::transaction(function () use ($name, $settings): Server {
            $server = Server::create(['name' => $name, 'extension' => 'Paywarr', 'type' => 'server', 'enabled' => true]);
            foreach (ExtensionHelper::getConfig('server', 'Paywarr', $settings) as $field) {
                $server->settings()->updateOrCreate(['key' => $field['name']], ['type' => $field['database_type'] ?? 'string', 'value' => $settings[$field['name']] ?? null, 'encrypted' => $field['encrypted'] ?? false]);
            }

            return $server;
        });
    }

    /** The same connection and defaults under another name. Its products stay with the first. */
    public static function copy(Server $server, string $name): Server
    {
        $copy = self::create($name, ExtensionHelper::settingsToArray($server->settings));
        self::keepDefaults($copy, self::defaults($server));

        return $copy;
    }

    /** How full each media server behind this one is, and its limit. @return array<string, array> */
    public static function room(Server $server): array
    {
        $backend = Admin\PaywarrInventory::backendFor((int) $server->id);
        if ($backend === null || empty($backend['ok'])) {
            return [];
        }

        return (new Paywarr([]))->capacityRows([$backend], Product::where('server_id', $server->id)->with('settings')->get(),
            \App\Models\Service::where('status', 'pending')->whereHas('product', fn ($q) => $q->where('server_id', $server->id))->get());
    }

    /** The most customers a media server may have; null for no limit. */
    public static function limit(array $settings, int $mediaServer, ?int $most): void
    {
        Paywarr::setCapacity((new Paywarr($settings))->backendKey() . '|' . $mediaServer, $most);
    }
}
