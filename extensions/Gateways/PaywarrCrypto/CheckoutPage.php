<?php
declare(strict_types=1);

namespace Paymenter\Extensions\Gateways\PaywarrCrypto;

use App\Models\Invoice;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\HtmlString;
use Paymenter\Extensions\Gateways\PaywarrBTCPay\Runtime as BTCPayRuntime;
use App\Helpers\ExtensionHelper;

final class CheckoutPage
{
    public function bitcart(int $invoiceId)
    {
        return $this->show($invoiceId, false);
    }

    public function btcpay(int $invoiceId)
    {
        return $this->show($invoiceId, true);
    }

    private function show(int $invoiceId, bool $btcpay)
    {
        abort_unless(Auth::check(), 404);
        $invoice = Invoice::query()->whereKey($invoiceId)->where('user_id', Auth::id())->firstOrFail();
        $table = $btcpay ? 'paywarr_btcpay_attempts' : 'paywarr_crypto_attempts';
        abort_unless(Schema::hasTable($table), 404);
        $query = DB::table($table)->where('invoice_id', $invoice->id);
        if ($btcpay) {
            $query->where('environment', 'live');
        }
        $rows = $query->limit(2)->get();
        abort_unless($rows->count() === 1, 404);
        $row = (array) $rows->first();
        $url = null;
        // Never initiate another invoice or fetch a provider from a customer GET.
        if ($row['state'] === 'pending' && $invoice->status === Invoice::STATUS_PENDING) {
            try {
                if (CheckoutPolicy::quote($invoice->currency_code, $invoice->remaining) ===
                    ['currency' => $row['currency'], 'price' => $row['price']]) {
                    $url = $btcpay ? self::btcpayUrl($row) : self::bitcartUrl($row);
                }
            } catch (\Throwable) {
                // A disabled, changed or unavailable configuration must fail closed.
                $url = null;
            }
        }

        $payment = CheckoutPresentation::forCustomer($row, $url);
        return response()->view('layouts.app', [
            'slot' => new HtmlString(view('paywarr-crypto-checkout::checkout', [
                'payment' => $payment,
                'invoiceUrl' => route('invoices.show', $invoice),
                'refreshUrl' => route($btcpay ? 'extensions.paywarr-btcpay.checkout' : 'extensions.paywarr-crypto.checkout', ['invoiceId' => $invoice->id]),
            ])->render()),
            'title' => __('Crypto checkout'),
        ])->header('Cache-Control', 'private, no-store')->header('Referrer-Policy', 'no-referrer');
    }

    private static function bitcartUrl(array $row): ?string
    {
        $gateway = GatewayRuntime::record((int) $row['gateway_id']);
        if (!$gateway->enabled) {
            return null;
        }
        $config = GatewayRuntime::settings($gateway);
        if (!CheckoutPolicy::enabled($config) ||
            (($config['checkout_mode'] ?? null) === 'bitcoin_auto' && BitcoinRpc::configured() === null)) {
            return null;
        }
        $settings = AdminConfig::settings($config);
        if ($settings->apiUrl !== $row['api_url'] || $settings->checkoutUrl !== $row['checkout_url'] ||
            $settings->storeId !== $row['store_id']) {
            return null;
        }
        return $settings->checkoutUrl . '/i/' . GatewaySettings::identifier($row['provider_id']);
    }

    private static function btcpayUrl(array $row): ?string
    {
        $gateway = BTCPayRuntime::record((int) $row['gateway_id']);
        if (!$gateway->enabled ||
            (ExtensionHelper::settingsToArray($gateway->settings)['checkout_mode'] ?? null) !== 'manual_review') {
            return null;
        }
        $client = BTCPayRuntime::client($gateway, 'live');
        if ($client->url !== $row['server_url'] || $client->storeId !== $row['store_id']) {
            return null;
        }
        $url = $client->checkout($row['checkout_url']);
        return $url === $client->url . '/i/' . $row['provider_id'] ? $url : null;
    }
}
