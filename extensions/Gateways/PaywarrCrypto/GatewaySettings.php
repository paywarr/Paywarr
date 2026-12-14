<?php

declare(strict_types=1);

namespace Paymenter\Extensions\Gateways\PaywarrCrypto;

use InvalidArgumentException;

final class GatewaySettings
{
    public readonly string $apiUrl;
    public readonly string $checkoutUrl;

    public function __construct(string $apiUrl, string $checkoutUrl, public readonly string $storeId, #[\SensitiveParameter] private readonly string $token)
    {
        $this->apiUrl = self::baseUrl($apiUrl);
        $this->checkoutUrl = self::baseUrl($checkoutUrl);
        self::identifier($storeId);
        if (!preg_match('/\A[\x21-\x7e]{1,4096}\z/', $token)) {
            throw new InvalidArgumentException('Invalid Bitcart API token');
        }
    }

    public static function identifier(string $value): string
    {
        if (!preg_match('/\A[A-Za-z0-9_-]{1,128}\z/', $value)) {
            throw new InvalidArgumentException('Invalid Bitcart identifier');
        }
        return $value;
    }

    public function headers(): array
    {
        return ['Authorization' => 'Bearer ' . $this->token, 'Accept' => 'application/json'];
    }

    private static function baseUrl(string $url): string
    {
        if (strlen($url) > 512 || preg_match('/[\x00-\x20\x7f\\\\]/', $url) || !filter_var($url, FILTER_VALIDATE_URL)) {
            throw new InvalidArgumentException('Invalid Bitcart URL');
        }
        $parts = parse_url($url);
        if (($parts['scheme'] ?? '') !== 'https' || empty($parts['host']) ||
            isset($parts['user'], $parts['pass']) || isset($parts['user']) ||
            isset($parts['query']) || isset($parts['fragment'])) {
            throw new InvalidArgumentException('Bitcart requires an HTTPS base URL');
        }
        return rtrim($url, '/');
    }
}
