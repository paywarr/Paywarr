<?php

declare(strict_types=1);

namespace Paymenter\Extensions\Gateways\PaywarrCrypto;

use Closure;
use RuntimeException;
use Illuminate\Support\Facades\Http;

final class BitcartClient
{
    public function __construct(public readonly GatewaySettings $settings, private readonly Closure $transport) {}

    /** Only trusted administrator configuration may supply the destination. */
    public static function http(GatewaySettings $settings): self
    {
        return new self($settings, static function (string $method, string $url, array $headers, array $body): array {
            try {
                $request = Http::withHeaders($headers)->asJson()->connectTimeout(5)->timeout(15)
                    ->withOptions(['allow_redirects' => false]);
                $response = $method === 'POST' ? $request->post($url, $body) : $request->get($url);
                if (!$response->successful() || !is_array($response->json())) {
                    throw new RuntimeException('Invalid Bitcart response');
                }
                return $response->json();
            } catch (\Throwable) {
                // Do not leak provider response bodies, URLs or authorization headers.
                throw new RuntimeException('Bitcart request failed');
            }
        });
    }

    public function checkConnection(): bool
    {
        $store = $this->request('GET', '/stores/' . $this->settings->storeId);
        return ($store['id'] ?? null) === $this->settings->storeId;
    }

    public function checkToken(): bool
    {
        // Unlike the public store endpoint, invoice listing requires invoice scope.
        $response = $this->request('GET', '/invoices?limit=1');
        return is_array($response['result'] ?? null) || is_array($response['results'] ?? null) || array_is_list($response);
    }

    public function create(array $attempt, array $urls = []): array
    {
        $order = GatewaySettings::identifier($attempt['order_id'] ?? '');
        if (($attempt['store_id'] ?? null) !== $this->settings->storeId ||
            !is_string($attempt['currency'] ?? null) || !preg_match('/\A[A-Z]{3}\z/', $attempt['currency']) ||
            !is_string($attempt['price'] ?? null) || !preg_match('/\A[0-9]{1,18}(?:\.[0-9]{1,18})?\z/', $attempt['price']) ||
            !preg_match('/[1-9]/', $attempt['price'])) {
            throw new RuntimeException('Invalid immutable payment quote');
        }
        $body = array_intersect_key($attempt, array_flip(['order_id', 'store_id', 'currency', 'price']));
        $body += array_intersect_key($urls, array_flip(['notification_url', 'redirect_url']));
        $remote = $this->request('POST', '/invoices/order_id/' . $order, $body);
        $id = GatewaySettings::identifier($remote['id'] ?? '');
        if (($remote['status'] ?? null) !== 'pending' || !is_array($remote['payments'] ?? null) || $remote['payments'] === [] ||
            !InvoiceVerification::matches(array_merge($attempt, ['id' => $id]), array_replace($remote, ['status' => 'complete']))) {
            throw new RuntimeException('Unexpected Bitcart invoice; manual review required');
        }
        return $remote;
    }

    public function fetch(string $id): array
    {
        $id = GatewaySettings::identifier($id);
        $remote = $this->request('GET', '/invoices/' . $id);
        if (($remote['id'] ?? null) !== $id || ($remote['store_id'] ?? null) !== $this->settings->storeId) {
            throw new RuntimeException('Unexpected Bitcart invoice identity');
        }
        return $remote;
    }

    public function checkoutUrl(string $id): string
    {
        return $this->settings->checkoutUrl . '/i/' . GatewaySettings::identifier($id);
    }

    private function request(string $method, string $path, array $body = []): array
    {
        return ($this->transport)($method, $this->settings->apiUrl . $path, $this->settings->headers(), $body);
    }
}
