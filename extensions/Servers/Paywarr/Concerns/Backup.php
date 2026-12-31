<?php

namespace Paymenter\Extensions\Servers\Paywarr\Concerns;

/**
 * Backup of Paywarr's own data (Paywarr → Backup): settings (without keys,
 * secrets and tokens), mail texts and design, campaigns, movie nights,
 * challenges, waiting list, help page, logs and the rest Paywarr keeps.
 * Customers, subscriptions and invoices are Paymenter's: back up its database
 * for those. Part of Wizarr (Paywarr).
 */
trait Backup
{
    /** About the file itself, and who may pay with what now: an old answer would open a test to customers. */
    private const NOT_IN_BACKUP = ['backup-made', 'staff-gateways'];

    /** Everything Paywarr keeps, without secrets: ['paywarr' => version, 'made' => time, 'data' => [key => value]]. */
    public static function backupData(?array $rows = null, ?string $version = null): array
    {
        $rows ??= \App\Models\Property::where('model_type', 'paywarr')->where('model_id', 0)->pluck('value', 'key')->all();
        $data = [];
        foreach ($rows as $key => $value) {
            if (in_array($key, self::NOT_IN_BACKUP, true)) {
                continue;
            }
            if (self::isAdmissionBackupKey((string) $key)) {
                continue; // Only the full Paymenter database backup contains admission data.
            }
            $decoded = json_decode((string) $value, true);
            $data[$key] = $decoded ?? $value;
        }
        if (isset($data['settings']) && is_array($data['settings'])) {
            $data['settings'] = array_diff_key($data['settings'], array_flip(self::secretKeys()));
        }

        return ['paywarr' => $version ?? (self::versionIn((string) @file_get_contents(__DIR__ . '/../Wizarr.php')) ?? ''), 'made' => time(), 'data' => $data];
    }

    /**
     * Puts a backup back: every key in it replaces what is there; the keys,
     * secrets and tokens you have now are kept. Returns how many were restored.
     */
    public static function restoreBackup(array $backup): int
    {
        if (!isset($backup['data']) || !is_array($backup['data']) || !array_key_exists('paywarr', $backup)) {
            throw new \App\Exceptions\DisplayException('This is not a Paywarr backup.');
        }
        if (array_key_exists('settings', $backup['data']) && !is_array($backup['data']['settings'])) {
            throw new \App\Exceptions\DisplayException('This backup contains invalid settings. Nothing was restored.');
        }
        foreach (array_keys($backup['data']) as $key) {
            if (self::isAdmissionBackupKey((string) $key)) {
                throw new \App\Exceptions\DisplayException('Shop admission data requires a full Paymenter database restore. Nothing was restored.');
            }
        }
        $count = \Illuminate\Support\Facades\DB::transaction(function () use ($backup): int {
            $count = 0;
            foreach ($backup['data'] as $key => $value) {
                if (!is_string($key) || in_array($key, self::NOT_IN_BACKUP, true) || !preg_match('/^[a-z0-9_:-]{1,100}$/i', $key)) {
                    continue;
                }
                if ($key === 'settings' && is_array($value)) {
                    $current = self::storeGet('settings', []);
                    $value = array_diff_key($value, array_flip(self::secretKeys())) + array_intersect_key(is_array($current) ? $current : [], array_flip(self::secretKeys()));
                }
                self::storePut($key, $value);
                $count++;
            }

            return $count;
        });
        self::forgetGlobalSettings();
        \Illuminate\Support\Facades\Cache::forget('paywarr:settings-moved');

        return $count;
    }

    private static function isAdmissionBackupKey(string $key): bool
    {
        return str_starts_with(strtolower($key), 'shop_admission:');
    }
}
