<?php

namespace Paymenter\Extensions\Servers\Paywarr;

use App\Helpers\ExtensionHelper;
use App\Models\BillingAgreement;
use App\Models\Gateway;
use App\Models\Property;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Paymenter\Extensions\Servers\Paywarr\Admin\Probes;
use Paymenter\Extensions\Servers\Paywarr\Admin\Standing;
use ReflectionClass;

/**
 * Payment methods only staff can pay with, so one can be tried before customers see it. Kept by the extension's name: a shop has
 * each one once, and it can be named before the method exists, so a customer never sees it in between.
 * Paymenter asks hides() in its two lists of payment methods (tools/paymenter-gateway-options.sh).
 */
final class StaffGateways
{
    public const KEY = 'staff-gateways';

    /** Whether this Paymenter asks. Where it does not, nothing may be said to be hidden. */
    public static function works(): bool
    {
        return str_contains((string) file_get_contents((string) (new ReflectionClass(ExtensionHelper::class))->getFileName()), '/* Paywarr staff gateways */');
    }

    public static function hides(Gateway $gateway): bool
    {
        return self::has($gateway->extension) && !self::may(Auth::user());
    }

    /** Who may set up payment methods may try them. */
    public static function may(?User $user): bool
    {
        return $user !== null && $user->hasPermission('admin.gateways.update');
    }

    public static function has(string $extension): bool
    {
        return in_array($extension, self::all(), true);
    }

    public static function put(string $extension, bool $staff): void
    {
        DB::transaction(function () use ($extension, $staff): void {
            $rest = array_values(array_diff(self::all(true), [$extension]));
            Paywarr::storePut(self::KEY, $staff ? [...$rest, $extension] : $rest);
        });
        Standing::forget();
    }

    /** Lets customers pay with it, once it is known to be more than a test. Returns why not. @return ?array{text: string, with: array} */
    public static function open(Gateway $gateway): ?array
    {
        $gateway->load('settings');
        if (Probes::forTests($gateway->extension, ExtensionHelper::settingsToArray($gateway->settings))) {
            return ['text' => 'The key is for tests: customers would get what they order without paying. Put in the real key first.', 'with' => []];
        }
        if (Probes::testable($gateway) && !($answer = Probes::gateway($gateway))['ok'] && !$answer['unsure']) {
            return ['text' => $answer['text'], 'with' => $answer['with']];
        }
        self::put($gateway->extension, false);

        return null;
    }

    /** Keeps customers from it. Returns why not. */
    public static function close(Gateway $gateway): ?string
    {
        if (!self::works()) {
            return 'This Paymenter cannot show a payment method to staff only.';
        }
        if (BillingAgreement::where('gateway_id', $gateway->id)->whereHas('user', fn ($user) => $user->whereNull('role_id'))->exists()) {
            return 'Customers have saved a card or an agreement with it, and their renewals use it.';
        }
        self::put($gateway->extension, true);

        return null;
    }

    /** Read directly: if it cannot be read, the page fails. It never says that a method is for everyone. @return list<string> */
    private static function all(bool $lock = false): array
    {
        $kept = Property::where('model_type', 'paywarr')->where('model_id', 0)->where('key', self::KEY)->when($lock, fn ($rows) => $rows->lockForUpdate())->value('value');

        return $kept === null ? [] : json_decode((string) $kept, true, 4, JSON_THROW_ON_ERROR);
    }
}
