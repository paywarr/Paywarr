<?php

namespace Paymenter\Extensions\Others\PaywarrConsole;

use App\Admin\Resources\ExtensionResource;
use App\Admin\Resources\GatewayResource;
use App\Admin\Resources\ServerResource;
use App\Helpers\ExtensionHelper;
use App\Models\Extension;
use App\Models\Gateway;
use App\Models\Product;
use App\Models\Server;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Route;
use Paymenter\Extensions\Gateways\PaywarrBTCPay\Diagnostics;
use Paymenter\Extensions\Servers\Paywarr\Admin\PaywarrInventory;
use Paymenter\Extensions\Servers\Paywarr\Connections;
use Paymenter\Extensions\Servers\Paywarr\Paywarr;
use Throwable;

/**
 * Every integration and module of the Integration Center, from what is installed. Paymenter's extension
 * records stay the only source: nothing is copied, and unknown extensions are listed as they are.
 */
final class Directory
{
    /** Paywarr's own words for what it supports: extension => [name, group, what it does, icon]. */
    private const KNOWN = [
        'PaywarrBTCPay' => ['BTCPay Server', 'payments', 'Bitcoin and Lightning straight to your own wallet.', 'ri-bit-coin-line'],
        'PaywarrMoneroPay' => ['MoneroPay', 'payments', 'Private Monero payments, verified by your own wallet.', 'ri-shield-keyhole-line'],
        'Stripe' => ['Stripe', 'payments', 'Cards, wallets and saved payment methods.', 'ri-bank-card-line'],
        'PayPal' => ['PayPal', 'payments', 'PayPal checkout and subscriptions.', 'ri-paypal-line'],
        'Mollie' => ['Mollie', 'payments', 'European payment methods.', 'ri-bank-line'],
        'PaywarrStats' => ['Viewing insights', 'native', 'What customers watch, per server and over time.', 'ri-bar-chart-2-line'],
        'PaywarrSeasons' => ['Seasons', 'native', 'Calendar, votes, event cards and effects.', 'ri-snowy-line'],
        'PaywarrThemeStudio' => ['Theme Studio', 'native', 'Change the shop\'s design in a draft and publish it.', 'ri-palette-line'],
        'DiscordNotifications' => ['Discord notifications', 'native', 'Shop events in a Discord channel.', 'ri-discord-line'],
        'Announcements' => ['Announcements', 'native', 'News on the customer\'s dashboard.', 'ri-megaphone-line'],
        'Affiliates' => ['Affiliates', 'native', 'Partners who earn on new customers.', 'ri-share-line'],
    ];

    /** Modules with a page of their own for everything they can: that is where "Settings" leads while they are on. */
    private const HOMES = ['PaywarrSeasons' => 'Paymenter\\Extensions\\Others\\PaywarrSeasons\\Admin\\Pages\\SeasonsEffects', 'PaywarrThemeStudio' => 'Paymenter\\Extensions\\Others\\PaywarrThemeStudio\\Admin\\Pages\\ThemeStudio'];

    public const GROUPS = ['delivery' => 'Media servers', 'requests' => 'Requests and new titles', 'watching' => 'What is watched', 'community' => 'Community and alerts', 'payments' => 'Taking payments', 'native' => 'Built in', 'other' => 'Other extensions'];

    private const MEDIA = ['jellyfin' => 'Jellyfin', 'plex' => 'Plex', 'emby' => 'Emby', 'silo' => 'Silo'];

    /** @return list<array> */
    public static function all(): array
    {
        $items = [];
        $health = class_exists(Connections::class) ? Connections::health() : [];
        if (GatewayResource::canViewAny()) {
            foreach (Gateway::with('settings')->get() as $gateway) {
                $items[] = self::item('gateway:' . $gateway->id, $gateway->extension, $gateway->name, 'payments', $gateway->enabled ? 'on' : 'off', Map::fromCenter(GatewayResource::getUrl('edit', ['record' => $gateway])), [
                    'test' => $gateway->extension === 'PaywarrBTCPay' || ExtensionHelper::hasFunction($gateway, 'testConfig'), 'note' => self::network($gateway), 'health' => $gateway->enabled ? $health['gateway:' . $gateway->id] ?? null : null]);
            }
        }
        if (ServerResource::canViewAny()) {
            // What the hourly look at the media servers found, where that is newer than the last test.
            $seen = [];
            foreach (class_exists(PaywarrInventory::class) ? PaywarrInventory::cached() ?? [] : [] as $backend) {
                foreach (array_keys($backend['paymenter'] ?? []) as $id) {
                    $seen[$id] = ['ok' => !empty($backend['ok']), 'text' => !empty($backend['ok']) ? 'It answers.' : (string) ($backend['error'] ?? ''), 'with' => [], 'at' => (int) ($backend['checked_at'] ?? 0)];
                }
            }
            $products = Product::whereNotNull('server_id')->pluck('server_id')->countBy();
            foreach (Server::with('settings')->get() as $server) {
                $set = $server->extension === 'Paywarr' ? $server->settings->pluck('value', 'key') : collect();
                $type = $server->extension === 'Paywarr' ? Paywarr::serverType($set->all()) : '';
                $last = [$health['server:' . $server->id] ?? null, $seen[$server->id] ?? null];
                $items[] = self::item('server:' . $server->id, $server->extension, $server->name, 'delivery', 'on', Map::fromCenter(ServerResource::getUrl('edit', ['record' => $server])), [
                    'test' => ExtensionHelper::hasFunction($server, 'testConfig'), 'icon' => 'ri-server-line', 'health' => ($last[0]['at'] ?? 0) >= ($last[1]['at'] ?? 0) ? $last[0] : $last[1], 'uses' => $products[$server->id] ?? 0,
                    'about' => $server->extension === 'Paywarr' ? implode(' · ', array_filter([self::MEDIA[$type] ?? __('Media server'), (string) preg_replace('~^https?://|/$~', '', (string) ($set['host'] ?? ''))])) : null]);
            }
        }
        array_push($items, ...self::connections());
        if (ExtensionResource::canViewAny()) {
            foreach (Extension::where('type', 'other')->where('extension', '!=', 'PaywarrConsole')->with('settings')->get() as $extension) {
                $items[] = self::item('module:' . $extension->id, $extension->extension, $extension->name, 'other', $extension->enabled ? 'on' : 'off', self::home($extension) ?? Map::fromCenter(ExtensionResource::getUrl('edit', ['record' => $extension])), [
                    'toggle' => ExtensionResource::canEdit($extension)]);
            }
        }

        return $items;
    }

    private static function remember(string $id, array $answer): void
    {
        if (class_exists(Connections::class)) {
            Connections::remember($id, $answer);
        }
    }

    /** Seerr, Sonarr and the others: one entry for each connection. @return list<array> */
    private static function connections(): array
    {
        if (!Admin\Pages\Connection::canAccess()) {
            return [];
        }
        $types = Connections::types();
        $health = Connections::health();
        $all = Connections::all();
        $many = array_count_values(array_column($all, 'type'));
        $items = [];
        foreach ($all as $id => $connection) {
            $about = $types[$connection['type']];
            $address = collect($connection['values'])->first(fn (string $value, string $key) => str_ends_with($key, '_url') && !Connections::secret($connection['type'], $key));
            $items[] = ['id' => "connection:$id", 'name' => $connection['name'], 'group' => isset(self::GROUPS[$about['group']]) ? $about['group'] : 'other', 'icon' => $about['icon'], 'known' => true,
                'about' => implode(' · ', array_filter([$connection['name'] === $about['name'] ? null : __($about['name']), $address ? (string) preg_replace('~^https?://|/$~', '', $address) : __($about['about'])])),
                'state' => !$connection['on'] ? 'off' : ($connection['ready'] ? 'on' : 'part'), 'url' => Admin\Pages\Connection::getUrl(['connection' => str_replace(':', '-', $id)]),
                'test' => $about['test'] !== null && $connection['ready'], 'toggle' => true, 'note' => null, 'alarm' => false, 'health' => $health[$id] ?? null,
                'default' => ($many[$connection['type']] > 1 || $about['watch']) && Connections::isDefault($connection), 'choose' => $many[$connection['type']] > 1 && !$about['watch'] && $connection['on'] && $connection['ready'], 'copy' => $about['several'],
                'uses' => array_sum(array_column(Connections::uses($id), 'count'))];
        }

        return $items;
    }

    /**
     * Everything that can be added: media servers, services, payment methods and modules, from what is installed.
     *
     * @return array<string, list<array{name: string, about: string, icon: string, url: string, have: int, several: bool}>>
     */
    public static function gallery(): array
    {
        $groups = [];
        if (ServerResource::canCreate() && class_exists(Paywarr::class)) {
            $have = Server::where('extension', 'Paywarr')->with('settings')->get()->countBy(fn ($server) => Paywarr::serverType(ExtensionHelper::settingsToArray($server->settings)));
            foreach (array_column((new Paywarr([]))->allConfigFields(), null, 'name')['connection_type']['options'] as ['value' => $type, 'label' => $name]) {
                $groups['delivery'][] = ['name' => $name, 'about' => __('Accounts and libraries for paying customers.'), 'icon' => 'ri-server-line', 'have' => $have[$type] ?? 0, 'several' => true,
                    'url' => Map::fromCenter(ServerResource::getUrl('create', ['connection_type' => $type]))];
            }
        }
        if (ServerResource::canCreate()) {
            $have = Server::pluck('extension')->countBy();
            foreach (ExtensionHelper::getExtensions('server') as $server) {
                if ($server['name'] !== 'Paywarr') {
                    $groups['other'][] = self::offer($server, $have[$server['name']] ?? 0, true, Map::fromCenter(ServerResource::getUrl('create', ['extension' => $server['name']])));
                }
            }
        }
        if (Admin\Pages\Connection::canAccess()) {
            $have = array_count_values(array_column(Connections::all(), 'type'));
            foreach (Connections::types() as $type => $about) {
                $groups[isset(self::GROUPS[$about['group']]) ? $about['group'] : 'other'][] = ['name' => __($about['name']), 'about' => __($about['about']), 'icon' => $about['icon'], 'have' => $have[$type] ?? 0, 'several' => $about['several'],
                    'url' => Admin\Pages\Connection::getUrl(['connection' => $type] + ($about['several'] ? ['new' => 1] : []))];
            }
        }
        if (GatewayResource::canCreate()) {
            $have = Gateway::pluck('extension')->countBy();
            foreach (ExtensionHelper::getExtensions('gateway') as $gateway) {
                // Shared parts of Paywarr's payment methods, and none by itself.
                if ($gateway['name'] !== 'PaywarrCrypto') {
                    $groups['payments'][] = self::offer($gateway, $have[$gateway['name']] ?? 0, true, Map::fromCenter(GatewayResource::getUrl('create', ['extension' => $gateway['name']])));
                }
            }
        }
        if (ExtensionResource::canViewAny()) {
            foreach (ExtensionHelper::getInstallableExtensions() as $module) {
                $groups[self::KNOWN[$module['name']][1] ?? 'other'][] = self::offer($module, 0, false, Map::fromCenter(ExtensionResource::getUrl('index')));
            }
        }

        return array_filter(array_replace(array_fill_keys(array_keys(self::GROUPS), []), $groups));
    }

    private static function offer(array $extension, int $have, bool $several, string $url): array
    {
        [$name, , $about, $icon] = self::KNOWN[$extension['name']] ?? [$extension['meta']->name ?? $extension['name'], '', '', 'ri-puzzle-2-line'];

        return ['name' => __($name), 'about' => $about !== '' ? __($about) : (string) ($extension['meta']->description ?? ''), 'icon' => $icon, 'have' => $have, 'several' => $several, 'url' => $url];
    }

    private static function home(Extension $extension): ?string
    {
        $page = self::HOMES[$extension->extension] ?? null;

        // Turned on just now, its page is there from the next request on.
        return $page !== null && $extension->enabled && Route::has($page::getRouteName(Filament::getPanel('admin'))) && $page::canAccess() ? $page::getUrl() : null;
    }

    /** The page of the connected service a test answer is about: a media server's test also looks at Discord and Seerr. */
    public static function place(string $answer): ?string
    {
        foreach (['Discord', 'Seerr'] as $service) {
            if (str_contains($answer, $service) && Admin\Pages\Connection::canAccess()) {
                return Admin\Pages\Connection::getUrl(['connection' => strtolower($service)]);
            }
        }

        return null;
    }

    public static function needsLook(array $item): bool
    {
        return $item['state'] === 'part' || ($item['state'] === 'on' && (($item['note'] !== null && $item['alarm']) || ($item['health']['ok'] ?? true) === false));
    }

    /** Runs the integration's own connection test. @return array{ok: bool, text: string} */
    public static function test(string $id): array
    {
        [$kind, $key] = array_pad(explode(':', $id, 2), 2, '');
        try {
            if ($kind === 'connection') {
                abort_unless(Admin\Pages\Connection::canAccess(), 403);
                $answer = Connections::check($key);

                return ['ok' => $answer['ok'], 'text' => __($answer['text'], $answer['with'])];
            }
            if ($kind === 'server') {
                $server = Server::findOrFail($key);
                abort_unless(ServerResource::canEdit($server), 403);
                /** @var bool|string $answer */
                $answer = ExtensionHelper::testConfig($server, ExtensionHelper::settingsToArray($server->settings));
            } else {
                $gateway = Gateway::findOrFail($key);
                abort_unless(GatewayResource::canEdit($gateway), 403);
                if ($gateway->extension === 'PaywarrBTCPay') {
                    $mode = (string) $gateway->settings->firstWhere('key', 'checkout_mode')?->value;
                    $result = Diagnostics::check($gateway, $mode === 'live' ? 'live' : 'test')['connection'];

                    $answer = ['ok' => $result === 'ok', 'text' => $result === 'ok' ? __('BTCPay Server answers and the store is right.') : match ($result) { 'transport' => __('BTCPay Server cannot be reached. Check its address and that it is running.'), 'not_found' => __('BTCPay Server answers, but not with this store. Check the store ID.'), 'unauthorized', 'forbidden' => __('BTCPay Server refuses the key. Check the API key and its permissions.'), default => __('BTCPay Server does not answer as expected (:reason).', ['reason' => str_replace('_', ' ', $result)]) }];
                    self::remember($id, $answer + ['with' => []]);

                    return $answer;
                }
                /** @var bool|string $answer Extensions answer true or say what is wrong. */
                $answer = ExtensionHelper::testConfig($gateway, ExtensionHelper::settingsToArray($gateway->settings));
            }

            self::remember($id, ['ok' => $answer === true, 'text' => $answer === true ? 'It answers.' : (string) $answer, 'with' => []]);

            return ['ok' => $answer === true, 'text' => $answer === true ? __('It answers.') : __((string) $answer)];
        } catch (\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $e) {
            throw $e;
        } catch (Throwable $e) {
            report($e);

            return ['ok' => false, 'text' => __('The test could not finish. The details are in the error log.')];
        }
    }

    /** Turns a connection or a module on or off, a module as Paymenter's own edit page does. @return array{name: string, on: bool} */
    public static function toggle(string $id): array
    {
        if (str_starts_with($id, 'connection:')) {
            abort_unless(Admin\Pages\Connection::canAccess(), 403);
            $connection = Connections::find(substr($id, 11)) ?? abort(404);
            Connections::save($connection['type'], $connection['id'], ['on' => !$connection['on']]);

            return ['name' => $connection['name'], 'on' => !$connection['on']];
        }
        $extension = Extension::where('type', 'other')->findOrFail(str_replace('module:', '', $id));
        abort_unless(ExtensionResource::canEdit($extension) && $extension->extension !== 'PaywarrConsole', 403);
        ExtensionHelper::call($extension, $extension->enabled ? 'disabled' : 'enabled', [$extension], mayFail: true);
        $extension->update(['enabled' => !$extension->enabled]);

        return ['name' => $extension->name, 'on' => (bool) $extension->enabled];
    }

    /** Copies a connection, turned off, and says where to finish it. */
    public static function duplicate(string $connection): string
    {
        abort_unless(Admin\Pages\Connection::canAccess(), 403);
        $source = Connections::find($connection) ?? abort(404);
        $taken = array_map('mb_strtolower', array_column(Connections::all(), 'name'));
        for ($n = 2, $name = __(':name copy', ['name' => $source['name']]); in_array(mb_strtolower($name), $taken, true); $n++) {
            $name = __(':name copy', ['name' => $source['name']]) . ' ' . $n;
        }

        return Admin\Pages\Connection::getUrl(['connection' => str_replace(':', '-', Connections::copy($connection, $name))]);
    }

    public static function makeDefault(string $connection): void
    {
        abort_unless(Admin\Pages\Connection::canAccess(), 403);
        Connections::makeDefault($connection);
    }

    private static function network(Gateway $gateway): ?string
    {
        $mode = class_exists(\Paymenter\Extensions\Gateways\PaywarrCrypto\GatewayMode::class) ? \Paymenter\Extensions\Gateways\PaywarrCrypto\GatewayMode::describe($gateway) : null;

        return $mode['label'] ?? null;
    }

    private static function item(string $id, string $extension, string $name, string $group, string $state, string $url, array $more = []): array
    {
        [$title, , $about, $icon] = self::KNOWN[$extension] ?? [$name, $group, __('Third-party extension :name.', ['name' => $extension]), 'ri-puzzle-2-line'];
        $known = isset(self::KNOWN[$extension]) || $extension === 'Paywarr';

        return array_filter($more, fn ($value) => $value !== null) + ['id' => $id, 'extension' => $extension, 'name' => $group === 'delivery' ? $name : __($title), 'group' => self::KNOWN[$extension][1] ?? $group, 'about' => $known ? __($about) : $about, 'icon' => $icon,
            'state' => $state, 'url' => $url, 'test' => false, 'toggle' => false, 'note' => null, 'alarm' => false, 'known' => $known, 'health' => null, 'default' => false, 'choose' => false, 'copy' => false, 'uses' => 0];
    }
}
