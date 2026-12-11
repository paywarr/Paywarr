<?php
$xml = simplexml_load_file(__DIR__ . '/../docker/paywarr-beta.xml');
if (!$xml) exit(1);
function expect($actual, $expected) {
    if ($actual !== $expected) {
        fwrite(STDERR, "Expected $expected; got $actual\n");
        exit(1);
    }
}
expect((string)$xml->Name, 'Paywarr-Beta');
expect((string)$xml->Repository, 'ghcr.io/paywarr/paywarr:beta');
expect((string)$xml->Privileged, 'false');
$config = [];
foreach ($xml->Config as $item) $config[(string)$item['Target']] = (string)$item;
expect($config['80'], '8096');
expect($config['/app/var'], '/mnt/user/appdata/paywarr-beta/var');
expect($config['/app/storage/app/public'], '/mnt/user/appdata/paywarr-beta/public');
expect($config['/app/storage/logs'], '/mnt/user/appdata/paywarr-beta/logs');
expect($config['DB_HOST'], '');
expect($config['DB_DATABASE'], 'paywarr_beta');
expect($config['DB_USERNAME'], 'paywarr_beta');
expect($config['DB_PASSWORD'], '');
echo "Beta template isolation passed\n";
