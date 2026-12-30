<?php

namespace Paymenter\Extensions\Servers\Paywarr\Admin;

use App\Helpers\ExtensionHelper;
use App\Models\Gateway;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Paymenter\Extensions\Gateways\PaywarrBTCPay\Diagnostics;
use Paymenter\Extensions\Servers\Paywarr\Connections;
use Throwable;

/**
 * Asks the payment methods and the mail server whether they take what is saved. It only signs in and reads: nothing is made,
 * changed or sent. The answers are kept beside those of the connections and read by Standing.
 */
final class Probes
{
    private const PLAIN = ['with' => [], 'unsure' => false, 'look' => false];

    /** Known to only read, so they are asked every hour. Another extension's own test runs when a person asks for it. */
    private const HOURLY = ['Stripe', 'PayPal', 'Mollie', 'PaywarrMoneroPay', 'PaywarrBTCPay', 'PaywarrCrypto'];

    /** Every hour, after the connections. Never stops the rest of the hourly run. */
    public static function run(): void
    {
        try {
            foreach (Gateway::with('settings')->get() as $gateway) {
                if ($gateway->enabled && in_array($gateway->extension, self::HOURLY, true)) {
                    self::gateway($gateway);
                }
            }
            if (!config('settings.mail_disable', true) && filled(config('settings.mail_host'))) {
                self::mail();
            }
        } catch (Throwable $e) {
            report($e); // What was found last stays, and gets old by itself.
        }
    }

    public static function testable(Gateway $gateway): bool
    {
        return in_array($gateway->extension, self::HOURLY, true) || Standing::testable($gateway);
    }

    /** Asked with what is typed, before anything is saved. BTCPay Server and Monero are asked with what they have saved. */
    public static function beforeSaving(string $extension): bool
    {
        return in_array($extension, ['Stripe', 'PayPal', 'Mollie'], true)
            || (!in_array($extension, self::HOURLY, true) && $extension !== '' && Standing::testable(self::unsaved($extension)));
    }

    public static function typed(string $extension, array $values): array
    {
        return self::ask(self::unsaved($extension), $values) + self::PLAIN;
    }

    /** Whether what is typed brings in no real money. Known from the settings alone; an unknown method says nothing. */
    public static function forTests(string $extension, array $values): bool
    {
        return match ($extension) {
            'Stripe' => (bool) preg_match('/^(sk|rk)_test_/', trim((string) ($values['stripe_secret_key'] ?? ''))),
            'PayPal', 'PayPal_IPN' => !empty($values['test_mode']),
            'Mollie' => str_starts_with(trim((string) ($values['api_key'] ?? '')), 'test_'),
            default => false,
        };
    }

    private static function unsaved(string $extension): Gateway
    {
        return new Gateway(['name' => $extension, 'extension' => $extension, 'type' => 'gateway']);
    }

    /** @return array{ok: bool, text: string, with: array, unsure: bool, look: bool} */
    public static function gateway(Gateway $gateway): array
    {
        return self::keep("gateway:$gateway->id", self::ask($gateway, ExtensionHelper::settingsToArray($gateway->settings)), self::marks($gateway));
    }

    private static function ask(Gateway $gateway, array $values): array
    {
        try {
            return match ($gateway->extension) {
                'Stripe' => self::stripe($values),
                'PayPal' => self::paypal($values),
                'Mollie' => self::mollie($values),
                'PaywarrBTCPay' => self::btcpay($gateway, $values),
                default => self::own($gateway, $values),
            };
        } catch (ConnectionException) {
            // Nothing is known about the key, but nobody can pay either.
            return ['ok' => false, 'text' => ':name cannot be reached from the shop.', 'with' => ['name' => $gateway->name]];
        } catch (Throwable $e) {
            report($e);
            return ['ok' => false, 'unsure' => true, 'text' => 'The test could not finish. The details are in the error log.'];
        }
    }

    public static function mail(): array
    {
        $values = [];
        foreach (MailServer::KEYS as $key) {
            $values[$key] = config("settings.$key");
        }

        return self::keep('mail', MailServer::signIn($values), self::mailMark());
    }

    /** An answer is about the settings it was given with. When they change it says nothing any more. */
    public static function marks(Gateway $gateway): string
    {
        return self::mark($gateway->settings->sortBy('key')->map(fn ($setting) => [$setting->key, $setting->value])->values()->all());
    }

    public static function mailMark(): string
    {
        return self::mark(array_map(fn (string $key) => (string) config("settings.$key"), MailServer::KEYS));
    }

    private static function mark(array $values): string
    {
        return hash_hmac('sha256', (string) json_encode($values), (string) config('app.key'));
    }

    private static function keep(string $id, array $answer, string $mark): array
    {
        $answer += self::PLAIN;
        Connections::remember($id, $answer + ['of' => $mark]);

        return $answer;
    }

    private static function http(): PendingRequest
    {
        return Http::connectTimeout(5)->timeout(10)->withoutRedirecting()->acceptJson();
    }

    private static function stripe(array $values): array
    {
        [$key, $public] = [trim((string) ($values['stripe_secret_key'] ?? '')), trim((string) ($values['stripe_publishable_key'] ?? ''))];
        if ($key === '' || $public === '') {
            return self::missing();
        }
        $test = self::forTests('Stripe', $values);
        if (str_starts_with($public, 'pk_') && $test !== str_starts_with($public, 'pk_test_')) {
            return ['ok' => false, 'text' => 'One of the keys is for tests and the other is not. Both have to come from the same place.'];
        }

        return self::answered('Stripe', self::http()->withToken($key)->get('https://api.stripe.com/v1/payment_intents', ['limit' => 1]), $test);
    }

    private static function paypal(array $values): array
    {
        if (blank($values['client_id'] ?? null) || blank($values['client_secret'] ?? null)) {
            return self::missing();
        }
        $test = !empty($values['test_mode']);

        return self::answered('PayPal', self::http()->withBasicAuth($values['client_id'], $values['client_secret'])->asForm()
            ->post(($test ? 'https://api-m.sandbox.paypal.com' : 'https://api-m.paypal.com') . '/v1/oauth2/token', ['grant_type' => 'client_credentials']), $test);
    }

    private static function mollie(array $values): array
    {
        $key = trim((string) ($values['api_key'] ?? ''));

        return $key === '' ? self::missing() : self::answered('Mollie', self::http()->withToken($key)->get('https://api.mollie.com/v2/methods'), self::forTests('Mollie', $values));
    }

    private static function btcpay(Gateway $gateway, array $values): array
    {
        $live = ($values['checkout_mode'] ?? '') === 'live';
        $said = Diagnostics::check($gateway, $live ? 'live' : 'test')['connection'];

        return match ($said) {
            'ok' => $live ? ['ok' => true, 'text' => 'BTCPay Server answers and the store is right.'] : ['ok' => true, 'look' => true, 'text' => 'BTCPay Server answers, but it is not set to take real payments.'],
            'transport' => ['ok' => false, 'text' => 'BTCPay Server cannot be reached. Check its address and that it is running.'],
            'not_found' => ['ok' => false, 'text' => 'BTCPay Server answers, but not with this store. Check the store ID.'],
            'unauthorized', 'forbidden' => ['ok' => false, 'text' => 'BTCPay Server refuses the key. Check the API key and its permissions.'],
            default => ['ok' => false, 'text' => 'BTCPay Server does not answer as expected (:reason).', 'with' => ['reason' => str_replace('_', ' ', $said)]],
        };
    }

    /** An extension's own test answers true or says what is wrong. */
    private static function own(Gateway $gateway, array $values): array
    {
        /** @var bool|string|null $said */
        $said = ExtensionHelper::testConfig($gateway, $values);
        if ($said !== true) {
            return ['ok' => false, 'text' => is_string($said) && $said !== '' ? $said : 'It does not answer as it should. Check its settings.'];
        }

        return $gateway->extension === 'PaywarrMoneroPay' && ($values['checkout_mode'] ?? '') !== 'verified_auto'
            ? ['ok' => true, 'look' => true, 'text' => 'It answers, but it is not set to take real payments.'] : ['ok' => true, 'text' => 'It answers.'];
    }

    private static function missing(): array
    {
        return ['ok' => false, 'text' => 'Something is still missing in its settings.'];
    }

    /** Only the status is used: a provider's own words can repeat part of a key. */
    private static function answered(string $name, Response $response, bool $test): array
    {
        return ['with' => ['name' => $name, 'status' => (string) $response->status()]] + match (true) {
            $response->successful() && $test => ['ok' => true, 'look' => true, 'text' => ':name accepts the key, but it is for tests: no real money comes in.'],
            $response->successful() => ['ok' => true, 'text' => ':name accepts the key.'],
            in_array($response->status(), [400, 401], true) => ['ok' => false, 'text' => ':name refuses the key. Check that all of it was copied.'],
            // A key with few rights is a good one that may not be read with.
            $response->status() === 403 => ['ok' => false, 'unsure' => true, 'text' => ':name knows the key, but it may not read payments, so Paywarr cannot say whether it works.'],
            default => ['ok' => false, 'unsure' => true, 'text' => ':name answered with an error (:status), so nothing is known about the key.'],
        };
    }
}
