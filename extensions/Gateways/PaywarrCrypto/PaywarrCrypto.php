<?php

declare(strict_types=1);

namespace Paymenter\Extensions\Gateways\PaywarrCrypto;

use App\Attributes\ExtensionMeta;
use App\Classes\Extension\Gateway;
use App\Models\Invoice;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\View;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\ValidationException;

#[ExtensionMeta(
    name: 'Bitcart (retired)',
    description: 'Retired gateway, retained only for reconciliation of historical payments.',
    version: '0.1.0',
    author: 'Paywarr',
    url: 'https://github.com/paywarr/Paywarr',
)]
final class PaywarrCrypto extends Gateway
{
    public function getConfig($values = [])
    {
        return AdminConfig::fields();
    }

    public function supportsBillingAgreements(): bool
    {
        return false;
    }

    public function canUseGateway($total, $currency, $type, $items = []): bool
    {
        return false;
    }

    public function testConfig()
    {
        try {
            $client = BitcartClient::http(AdminConfig::settings(GatewayRuntime::settings(GatewayRuntime::record())));
            return $client->checkConnection() && $client->checkToken();
        } catch (\Throwable) {
            return false;
        }
    }

    public function pay(Invoice $invoice, $total)
    {
        throw ValidationException::withMessages([
            'selectedMethod' => __('Bitcart is retired. New crypto checkout is unavailable through this gateway.'),
        ]);
    }

    public function boot()
    {
        View::addNamespace('paywarr-crypto', __DIR__ . '/resources/views');
        require __DIR__ . '/routes.php';
        Event::listen('navigation.dashboard', static fn () => [
            'name' => __('Crypto payments'), 'route' => 'extensions.paywarr-crypto.history',
            'icon' => 'ri-wallet-3', 'priority' => 28,
            'condition' => Auth::check(),
        ]);
        Event::listen('navigation.dashboard', static fn () => [
            'name' => __('Legacy Bitcart payments'), 'route' => 'extensions.paywarr-crypto.admin',
            'icon' => 'ri-secure-payment', 'priority' => 29, 'paywarr_section' => 'admin',
            'condition' => CryptoPages::canView(Auth::user()),
        ]);

        if (!app()->runningInConsole()) {
            return;
        }

        Artisan::command('paywarr:crypto-check', function () {
            try {
                $record = GatewayRuntime::record();
                $client = BitcartClient::http(AdminConfig::settings(GatewayRuntime::settings($record)));
                if (!$client->checkConnection() || !$client->checkToken()) {
                    $this->error('Bitcart store or token check failed.');
                    return 1;
                }
                $this->info('Bitcart store and invoice API reachable. Check wallet readiness separately.');
                return 0;
            } catch (\Throwable) {
                $this->error('Bitcart connection failed. Check gateway configuration.');
                return 1;
            }
        });

        Artisan::command('paywarr:crypto-sweep', function () {
            $this->line(json_encode(GatewayRuntime::sweep(), JSON_THROW_ON_ERROR));
        });

        Artisan::command('paywarr:crypto-list {--limit=50}', function () {
            $this->table(['Order', 'Invoice', 'State', 'Price', 'Currency', 'Provider ID', 'Reference'], array_map(static fn ($row) => array_slice($row, 0, 7), GatewayRuntime::history((int) $this->option('limit'))));
        });

        Artisan::command('paywarr:crypto-approve {order} {transaction} {--confirm-chain}', function () {
            if (!$this->option('confirm-chain')) {
                $this->error('Independently verify the chain, receiving wallet, amount and confirmations; then explicitly pass --confirm-chain.');
                return 1;
            }
            try {
                GatewayRuntime::approve((string) $this->argument('order'), (string) $this->argument('transaction'));
                $this->info('Payment recorded, or already recorded. Check the invoice in Paymenter.');
                return 0;
            } catch (\Throwable) {
                $this->error('Payment not approved or outcome uncertain. Check the invoice and attempt before retrying.');
                return 1;
            }
        });

        $register = static function (Schedule $schedule) {
            $schedule->command('paywarr:crypto-sweep')->everyFiveMinutes()
                ->name('paywarr-crypto-sweep')->withoutOverlapping(15);
        };
        app()->afterResolving(Schedule::class, $register);
        if (app()->resolved(Schedule::class)) {
            $register(app()->make(Schedule::class));
        }
    }
}
