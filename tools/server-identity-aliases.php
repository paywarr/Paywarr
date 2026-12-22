<?php
declare(strict_types=1);

// Compatibility for previous native extension records during migration and
// genuine delayed/failed heartbeat jobs. Do not expose a second extension.
spl_autoload_register(static function (string $class): void {
    $target = match ($class) {
        'Paymenter\\Extensions\\Servers\\Wizarr\\Wizarr' => 'Paymenter\\Extensions\\Servers\\Paywarr\\Paywarr',
        'Paymenter\\Extensions\\Servers\\Wizarr\\Jobs\\QueueHeartbeat' => 'Paymenter\\Extensions\\Servers\\Paywarr\\Jobs\\QueueHeartbeat',
        default => null,
    };
    if ($target !== null && !class_exists($class, false)) {
        class_alias($target, $class);
    }
}, prepend: true);
