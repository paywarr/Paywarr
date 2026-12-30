<?php

namespace Paymenter\Extensions\Others\PaywarrConsole;

use App\Admin\Resources\GatewayResource;
use App\Admin\Resources\ProductResource;
use App\Admin\Resources\ServerResource;
use App\Models\Gateway;
use App\Models\Product;
use App\Models\Server;
use App\Models\Service;
use Paymenter\Extensions\Others\PaywarrConsole\Admin\Pages\Connection;
use Paymenter\Extensions\Others\PaywarrConsole\Admin\Pages\Walkthrough;
use Paymenter\Extensions\Servers\Paywarr\Admin\Standing;
use Paymenter\Extensions\Servers\Paywarr\Connections;
use Paymenter\Extensions\Servers\Paywarr\StaffGateways;

/**
 * What a shop needs before it can sell, read from what is there: nothing is ticked off by hand, so nothing is said to be ready
 * that is not. How something that is set up is doing comes from Standing, like everywhere else.
 */
final class FirstStart
{
    /** What this person may set up. @return list<array{id: string, name: string, about: string, icon: string, optional: bool, done: bool, begun: bool, url: string, standing: ?array}> */
    public static function items(): array
    {
        if (request()->attributes->has('paywarr.console.start')) {
            return request()->attributes->get('paywarr.console.start');
        }
        $worst = function (string $prefix): ?array {
            foreach (class_exists(Standing::class) ? Standing::rows() : [] as $row) { // Worst first.
                if (str_starts_with($row['id'], $prefix)) {
                    return $row;
                }
            }

            return null;
        };
        $settings = Walkthrough::canAccess();
        $ours = class_exists(Connections::class);
        $items = [];
        if ($settings) {
            $name = (string) config('settings.company_name');
            $items[] = ['shop', 'The basics of the shop', 'Name, language and currency', 'ri-store-2-line', false, !in_array($name, ['', 'Paymenter'], true) && !str_contains((string) config('app.url'), '//localhost'),
                self::begun('guide:shop'), Walkthrough::getUrl(['guide' => 'shop']), $worst('address')];
        }
        if ($ours && ServerResource::canCreate()) {
            $items[] = ['media', 'Connect a media server', 'What customers get access to', 'ri-server-line', false, Server::where('extension', 'Paywarr')->exists(),
                self::begun('servers'), ServerResource::getUrl('create'), $worst('server:')];
        }
        if (ProductResource::canCreate()) {
            $items[] = ['product', 'Make the first product', 'Name, price and libraries', 'ri-price-tag-3-line', false, Product::where('hidden', false)->exists(),
                self::begun('products'), ProductResource::getUrl('create'), null];
        }
        if (GatewayResource::canCreate()) {
            $all = Gateway::all()->filter(fn (Gateway $gateway) => (bool) $gateway->enabled);
            [$trying, $open] = $all->partition(fn (Gateway $gateway) => class_exists(StaffGateways::class) && StaffGateways::has($gateway->extension));
            $items[] = ['payment', 'Take payments', 'Stripe, PayPal, Bitcoin and others', 'ri-bank-card-line', false, $open->isNotEmpty(),
                $trying->isNotEmpty() || self::begun('gateways'), $open->isEmpty() && $trying->isNotEmpty() ? GatewayResource::getUrl('edit', ['record' => $trying->first()]) : GatewayResource::getUrl('create'), $worst('gateway:')];
        }
        if ($settings) {
            $items[] = ['mail', 'Make mail work', 'Invoices and invitations', 'ri-mail-line', false, !config('settings.mail_disable', true) && filled(config('settings.mail_host')),
                self::begun('guide:mail'), Walkthrough::getUrl(['guide' => 'mail']), null];
        }
        if ($ours && Connection::canAccess()) {
            $items[] = ['discord', 'Connect Discord', 'Can wait', 'ri-discord-line', true, Connections::working('discord') !== [],
                self::begun('connection:discord'), Connection::getUrl(['connection' => 'discord']), $worst('connection:discord')];
        }
        $items = array_map(fn (array $one) => array_combine(['id', 'name', 'about', 'icon', 'optional', 'done', 'begun', 'url', 'standing'], $one), $items);
        request()->attributes->set('paywarr.console.start', $items);

        return $items;
    }

    /** Whether the dashboard still shows it: until all is there, or the shop has its first customer. */
    public static function open(): bool
    {
        return array_filter(self::items(), fn (array $one) => !$one['optional'] && !$one['done']) !== [] && !Service::exists();
    }

    private static function begun(string $of): bool
    {
        return Admin\Pages\Walkthrough::drafts($of) !== [];
    }
}
