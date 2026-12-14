<?php

declare(strict_types=1);

namespace Paymenter\Extensions\Gateways\PaywarrCrypto;

/** Configuration contract for the future native Gateway subclass. */
final class AdminConfig
{
    public static function fields(): array
    {
        return [
            ['name' => 'api_url', 'label' => 'Bitcart API URL', 'type' => 'text', 'required' => true],
            ['name' => 'checkout_url', 'label' => 'Bitcart checkout URL', 'type' => 'text', 'required' => true],
            ['name' => 'store_id', 'label' => 'Bitcart store ID', 'type' => 'text', 'required' => true],
            ['name' => 'api_token', 'label' => 'Bitcart API token', 'type' => 'text', 'required' => true, 'encrypted' => true],
        ];
    }

    public static function settings(#[\SensitiveParameter] array $values): GatewaySettings
    {
        return new GatewaySettings($values['api_url'] ?? '', $values['checkout_url'] ?? '', $values['store_id'] ?? '', $values['api_token'] ?? '');
    }
}
