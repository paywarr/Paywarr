<?php
declare(strict_types=1);

// Paymenter's gateway selector refreshes its settings component after the
// extension changes. Paywarr Console moves that component into a separate
// Guided/Wizard step, so it is not always a child of the selector's container.
$root = $argv[1] ?? throw new RuntimeException('Paymenter directory required');
$path = rtrim($root, '/') . '/app/Admin/Resources/GatewayResource.php';
if (!is_file($path)) {
    throw new RuntimeException('Paymenter GatewayResource.php not found.');
}

$source = file_get_contents($path);
if ($source === false) {
    throw new RuntimeException('Cannot read Paymenter GatewayResource.php.');
}

$old = <<<'PHP'
->afterStateUpdated(fn (Select $component) => $component
                        ->getContainer()
                        ->getComponent('settings')
                        ->getChildComponentContainer()
                        ->fill())
PHP;

$new = <<<'PHP'
->afterStateUpdated(function (Select $component): void {
                        $settings = $component->getContainer()->getComponent('settings');
                        if ($settings !== null) {
                            $settings->getChildComponentContainer()->fill();
                        }
                    })
PHP;

if (str_contains($source, $new)) {
    exit(0);
}
if (substr_count($source, $old) !== 1) {
    throw new RuntimeException('Unsupported Paymenter gateway selector callback; no changes made.');
}

$updated = str_replace($old, $new, $source);
$tmp = tempnam(dirname($path), '.paywarr-gateway-');
if ($tmp === false) {
    throw new RuntimeException('Cannot stage gateway selector patch.');
}
try {
    if (file_put_contents($tmp, $updated) === false) {
        throw new RuntimeException('Cannot write gateway selector patch.');
    }
    chmod($tmp, fileperms($path) & 0777);
    if (!rename($tmp, $path)) {
        throw new RuntimeException('Cannot replace gateway selector patch.');
    }
} finally {
    if (is_file($tmp)) {
        unlink($tmp);
    }
}
