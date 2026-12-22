<?php

declare(strict_types=1);

namespace App\Exceptions {
    class DisplayException extends \RuntimeException {}
}

namespace Illuminate\Support\Facades {
    class DB
    {
        public static function transaction(callable $run): mixed { return $run(); }
    }
    class Cache
    {
        public static function forget(string $key): void {}
    }
}

namespace {
    require __DIR__ . '/../../extensions/Servers/Paywarr/Concerns/Backup.php';

    final class BackupFixture
    {
        use \Paymenter\Extensions\Servers\Paywarr\Concerns\Backup;
        public static array $writes = [];
        public static function secretKeys(): array { return ['api_key']; }
        public static function storePut(string $key, mixed $value): void { self::$writes[$key] = $value; }
        public static function storeGet(string $key, mixed $default): mixed { return $default; }
        public static function forgetGlobalSettings(): void {}
    }

    $key = 'shop_admission:' . str_repeat('a', 64);
    $backup = BackupFixture::backupData([
        $key => '{"state":"revoked"}',
        strtoupper($key) => '{"state":"approved"}',
        'shop_admission:account:123' => '{"state":"revoked"}',
        'shop_admission:mode' => '"invite"',
        'help' => '["normal"]',
        'settings' => '{"api_key":"secret","welcome_text":"Hello"}',
    ], '2.29.0');
    if ($backup['data'] !== ['help' => ['normal'], 'settings' => ['welcome_text' => 'Hello']]) {
        throw new \RuntimeException('Admission records leaked into ordinary JSON backup');
    }
    foreach ([$key, strtoupper($key), 'shop_admission:account:123', 'shop_admission:mode'] as $protected) {
        BackupFixture::$writes = [];
        $rejected = false;
        try {
            BackupFixture::restoreBackup(['paywarr' => '2.29.0', 'data' => ['help' => ['changed'], $protected => ['state' => 'approved']]]);
        } catch (\App\Exceptions\DisplayException) {
            $rejected = true;
        }
        if (!$rejected || BackupFixture::$writes !== []) {
            throw new \RuntimeException('Unsafe restore not rejected before writes');
        }
    }
    if (BackupFixture::restoreBackup(['paywarr' => '2.29.0', 'data' => ['help' => ['changed']]]) !== 1 || BackupFixture::$writes !== ['help' => ['changed']]) {
        throw new \RuntimeException('Ordinary backup restore regressed');
    }
    echo "Access Control backup isolation checks passed.\n";
}
