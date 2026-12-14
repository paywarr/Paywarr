<?php

declare(strict_types=1);

namespace Paymenter\Extensions\Gateways\PaywarrCrypto;

/** Non-secret settings; the API token is saved separately with encryption enforced. */
final class AdminConfig
{
    public static function fields(): array
    {
        return [
            ['name' => 'checkout_mode', 'label' => 'Crypto checkout', 'type' => 'select', 'required' => true, 'default' => 'disabled',
                'options' => ['disabled' => 'Disabled', 'manual_review' => 'Enabled — manual approval required', 'bitcoin_auto' => 'Bitcoin — independent automatic verification (experimental)'],
                'description' => 'Experimental. Save the API token on the Crypto administration page and use a dedicated Bitcoin watch-only node for automatic mode.'],
            ['name' => 'api_url', 'label' => 'Bitcart API URL', 'type' => 'text', 'required' => true],
            ['name' => 'checkout_url', 'label' => 'Bitcart checkout URL', 'type' => 'text', 'required' => true],
            ['name' => 'store_id', 'label' => 'Bitcart store ID', 'type' => 'text', 'required' => true],
        ];
    }

    public static function settings(#[\SensitiveParameter] array $values): GatewaySettings
    {
        return new GatewaySettings($values['api_url'] ?? '', $values['checkout_url'] ?? '', $values['store_id'] ?? '', $values['api_token'] ?? '');
    }
}
