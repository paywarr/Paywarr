<?php

namespace Paymenter\Extensions\Others\PaywarrConsole;

use App\Admin\Resources\ExtensionResource;
use App\Admin\Resources\GatewayResource;
use App\Admin\Resources\ServerResource;
use App\Helpers\ExtensionHelper;
use App\Models\Extension;
use App\Models\Gateway;
use App\Models\Server;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Route;
use Paymenter\Extensions\Gateways\PaywarrBTCPay\Diagnostics;
use Paymenter\Extensions\Servers\Paywarr\Admin\Pages\PaywarrSettings;
use Paymenter\Extensions\Servers\Paywarr\Admin\PaywarrInventory;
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

    /** Shop-wide connections under Membership settings: name => [the settings that must be filled, what it does, icon]. */
    public const CONNECTIONS = [
        'Discord community' => [['discord_guild_id', 'discord_client_id', 'discord_client_secret', 'discord_bot_token'], 'Sign-in, roles and announcements for members.', 'ri-discord-line'],
        'Seerr' => [['seerr_url', 'seerr_api_key'], 'Title requests, with a limit per subscription.', 'ri-movie-2-line'],
        'Tracearr' => [['tracearr_url', 'tracearr_api_key'], 'Playback and stream sharing.', 'ri-radar-line'],
        'Tautulli' => [['tautulli_url', 'tautulli_api_key'], 'Playback history for Plex.', 'ri-history-line'],
        'Sonarr' => [['sonarr_url', 'sonarr_api_key'], 'Series on their way.', 'ri-tv-2-line'],
        'Radarr' => [['radarr_url', 'radarr_api_key'], 'Films on their way.', 'ri-film-line'],
    ];

    /** Modules with a page of their own for everything they can: that is where "Settings" leads while they are on. */
    private const HOMES = ['PaywarrSeasons' => 'Paymenter\\Extensions\\Others\\PaywarrSeasons\\Admin\\Pages\\SeasonsEffects', 'PaywarrThemeStudio' => 'Paymenter\\Extensions\\Others\\PaywarrThemeStudio\\Admin\\Pages\\ThemeStudio'];

    public const GROUPS = ['payments' => 'Taking payments', 'delivery' => 'Delivering what people buy', 'connections' => 'Connected services', 'native' => 'Built in', 'other' => 'Other extensions'];

    /** @return list<array> */
    public static function all(): array
    {
        $items = [];
        if (GatewayResource::canViewAny()) {
            foreach (Gateway::with('settings')->get() as $gateway) {
                $items[] = self::item('gateway:' . $gateway->id, $gateway->extension, $gateway->name, 'payments', $gateway->enabled ? 'on' : 'off', Map::fromCenter(GatewayResource::getUrl('edit', ['record' => $gateway])), [
                    'test' => $gateway->extension === 'PaywarrBTCPay' || ExtensionHelper::hasFunction($gateway, 'testConfig'), 'note' => self::network($gateway)]);
            }
        }
        if (ServerResource::canViewAny()) {
            $answers = collect(PaywarrInventory::cached() ?? []);
            foreach (Server::with('settings')->get() as $server) {
                $type = (string) $server->settings->firstWhere('key', 'connection_type')?->value;
                $names = ['jellyfin' => 'Jellyfin', 'plex' => 'Plex', 'emby' => 'Emby', 'silo' => 'Silo', 'wizarr' => 'Wizarr'];
                $items[] = self::item('server:' . $server->id, $server->extension, $server->name, 'delivery', 'on', Map::fromCenter(ServerResource::getUrl('edit', ['record' => $server])), [
                    'test' => ExtensionHelper::hasFunction($server, 'testConfig'), 'about' => $server->extension === 'Paywarr' ? __(':type accounts for paying customers.', ['type' => $names[$type] ?? __('Media')]) : null,
                    'icon' => 'ri-server-line', 'note' => $answers->contains(fn ($a) => empty($a['ok'])) && $server->extension === 'Paywarr' ? __('Did not answer last time') : null, 'alarm' => true]);
            }
        }
        if (class_exists(PaywarrSettings::class) && PaywarrSettings::canAccess()) {
            $values = Paywarr::globalSettings() ?? [];
            foreach (self::CONNECTIONS as $name => [$keys, $about, $icon]) {
                $filled = count(array_filter($keys, fn ($key) => trim((string) ($values[$key] ?? '')) !== ''));
                $items[] = ['id' => 'connection:' . $name, 'name' => $name, 'group' => 'connections', 'about' => __($about), 'icon' => $icon, 'test' => false, 'toggle' => false,
                    'state' => $filled === count($keys) ? 'on' : ($filled ? 'part' : 'new'), 'url' => Admin\Pages\Connection::getUrl(['connection' => self::slug($name)]), 'note' => null, 'alarm' => false, 'known' => true];
            }
        }
        if (ExtensionResource::canViewAny()) {
            foreach (Extension::where('type', 'other')->where('extension', '!=', 'PaywarrConsole')->with('settings')->get() as $extension) {
                $items[] = self::item('module:' . $extension->id, $extension->extension, $extension->name, 'other', $extension->enabled ? 'on' : 'off', self::home($extension) ?? Map::fromCenter(ExtensionResource::getUrl('edit', ['record' => $extension])), [
                    'toggle' => ExtensionResource::canEdit($extension)]);
            }
        }
        // Supported here, but not set up yet.
        $have = array_column($items, 'extension');
        foreach (self::KNOWN as $key => [, $group]) {
            if (in_array($key, $have, true) || !class_exists($class = "\\Paymenter\\Extensions\\" . ($group === 'payments' ? 'Gateways' : 'Others') . "\\$key\\$key")) {
                continue;
            }
            $resource = $group === 'payments' ? GatewayResource::class : ExtensionResource::class;
            if ($resource::canViewAny()) {
                $items[] = self::item("new:$key", $key, $key, $group, 'new', Map::fromCenter($group === 'payments' && $resource::canCreate() ? $resource::getUrl('create', ['extension' => $key]) : $resource::getUrl('index')));
            }
        }

        return $items;
    }

    private static function home(Extension $extension): ?string
    {
        $page = self::HOMES[$extension->extension] ?? null;

        // Turned on just now, its page is there from the next request on.
        return $page !== null && $extension->enabled && Route::has($page::getRouteName(Filament::getPanel('admin'))) && $page::canAccess() ? $page::getUrl() : null;
    }

    /** "Discord community" => "discord", its address in the console. */
    public static function slug(string $connection): string
    {
        return strtolower((string) strtok($connection, ' '));
    }

    /** The page of the connected service a test answer is about: a media server's test also looks at Discord and Seerr. */
    public static function place(string $answer): ?string
    {
        foreach (['Discord', 'Seerr'] as $service) {
            if (str_contains($answer, $service) && class_exists(PaywarrSettings::class) && PaywarrSettings::canAccess()) {
                return Admin\Pages\Connection::getUrl(['connection' => strtolower($service)]);
            }
        }

        return null;
    }

    /** Runs the integration's own connection test. @return array{ok: bool, text: string} */
    public static function test(string $id): array
    {
        [$kind, $key] = array_pad(explode(':', $id, 2), 2, '');
        try {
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

                    return ['ok' => $result === 'ok', 'text' => $result === 'ok' ? __('BTCPay Server answers and the store is right.') : match ($result) { 'transport' => __('BTCPay Server cannot be reached. Check its address and that it is running.'), 'not_found' => __('BTCPay Server answers, but not with this store. Check the store ID.'), 'unauthorized', 'forbidden' => __('BTCPay Server refuses the key. Check the API key and its permissions.'), default => __('BTCPay Server does not answer as expected (:reason).', ['reason' => str_replace('_', ' ', $result)]) }];
                }
                /** @var bool|string $answer Extensions answer true or say what is wrong. */
                $answer = ExtensionHelper::testConfig($gateway, ExtensionHelper::settingsToArray($gateway->settings));
            }

            return ['ok' => $answer === true, 'text' => $answer === true ? __('It answers.') : __((string) $answer)];
        } catch (\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $e) {
            throw $e;
        } catch (Throwable $e) {
            report($e);

            return ['ok' => false, 'text' => __('The test could not finish. The details are in the error log.')];
        }
    }

    /** Turns a module on or off as Paymenter's own edit page does. */
    public static function toggle(string $id): Extension
    {
        $extension = Extension::where('type', 'other')->findOrFail(str_replace('module:', '', $id));
        abort_unless(ExtensionResource::canEdit($extension) && $extension->extension !== 'PaywarrConsole', 403);
        ExtensionHelper::call($extension, $extension->enabled ? 'disabled' : 'enabled', [$extension], mayFail: true);
        $extension->update(['enabled' => !$extension->enabled]);

        return $extension;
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
            'state' => $state, 'url' => $url, 'test' => false, 'toggle' => false, 'note' => null, 'alarm' => false, 'known' => $known];
    }
}
