<?php

use App\Admin\Support\PaywarrCatalog;

test('catalog: classify server types without assuming connectivity or disclosing settings', function () {
    require_once dirname(__DIR__, 2) . '/admin-theme/overrides/app/Admin/Support/PaywarrCatalog.php';
    foreach (['plex' => 'Plex', 'jellyfin' => 'Jellyfin', 'emby' => 'Emby', 'silo' => 'Silo'] as $type => $name) {
        same($name, PaywarrCatalog::provider('Paywarr', ['connection_type' => $type, 'api_key' => 'not-for-display']), 'server provider');
    }
    same('Emby', PaywarrCatalog::provider('Paywarr', ['backend' => 'own', 'media_type' => 'emby']), 'legacy own server');
    same('Hosting', PaywarrCatalog::provider('Hosting', ['connection_type' => 'plex']), 'third-party server');
    same(null, PaywarrCatalog::provider('Paywarr', ['connection_type' => 'unknown']), 'unknown provider');
    same('Paywarr Stats', PaywarrCatalog::module('PaywarrStats')[0], 'friendly name');
    same(null, PaywarrCatalog::module('Hosting'), 'third-party module untouched');
});

test('catalog: omitted bundled settings survive; explicitly submitted values remain editable', function () {
    require_once dirname(__DIR__, 2) . '/admin-theme/overrides/app/Admin/Support/PaywarrCatalog.php';
    foreach (['Paywarr', 'PaywarrStats', 'PaywarrSeasons'] as $name) {
        same(false, PaywarrCatalog::writeSetting($name, [], 'token'), 'missing key');
        same(true, PaywarrCatalog::writeSetting($name, ['enabled' => false], 'enabled'), 'explicit false');
        same(true, PaywarrCatalog::writeSetting($name, ['token' => null], 'token'), 'explicit clear');
    }
    same(true, PaywarrCatalog::writeSetting('Hosting', [], 'token'), 'upstream behavior');
});
