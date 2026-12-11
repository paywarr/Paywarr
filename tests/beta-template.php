<?php
function expect($actual, $expected) {
    if ($actual !== $expected) {
        fwrite(STDERR, "Expected $expected; got $actual\n");
        exit(1);
    }
}
foreach (['beta' => ['Beta', '8096'], 'dev' => ['Dev', '8097']] as $channel => [$name, $port]) {
$xml = simplexml_load_file(__DIR__ . "/../docker/paywarr-$channel.xml");
if (!$xml) exit(1);
expect((string)$xml->Name, "Paywarr-$name");
expect((string)$xml->Repository, "ghcr.io/paywarr/paywarr:$channel");
expect((string)$xml->Privileged, 'false');
$config = [];
foreach ($xml->Config as $item) $config[(string)$item['Target']] = (string)$item;
expect($config['80'], $port);
expect($config['/app/var'], "/mnt/user/appdata/paywarr-$channel/var");
expect($config['/app/storage/app/public'], "/mnt/user/appdata/paywarr-$channel/public");
expect($config['/app/storage/logs'], "/mnt/user/appdata/paywarr-$channel/logs");
expect($config['DB_HOST'], '');
expect($config['DB_DATABASE'], "paywarr_$channel");
expect($config['DB_USERNAME'], "paywarr_$channel");
expect($config['DB_PASSWORD'], '');
echo "$channel template isolation passed\n";
}
