<?php

use App\Exceptions\DisplayException;
use Illuminate\Support\Facades\Cache;

test('delayed jobs cannot provision a cancelled subscription', function () {
    foreach (['createServer', 'unsuspendServer', 'upgradeServer'] as $action) {
        $service = wizarrService(42);
        $service->status = 'cancelled';
        stub('/_test/clear-requests');
        try {
            ext()->$action($service, settings(), []);
            throw new RuntimeException("unexpected success for $action");
        } catch (DisplayException $e) {
            same([], state()['requests'], 'no provider calls');
            same([], props($service), 'no local grant');
        }
    }
});

test('suspension and recovery invalidate cached access links for the owner only', function () {
    $service = subscribed(settings());
    foreach (['suspendServer', 'unsuspendServer'] as $action) {
        $service->status = $action === 'suspendServer' ? 'suspended' : 'active';
        $keys = ['wizarr:nav-invite:', 'wizarr:nav-watch:', 'wizarr:request-kinds:', 'paywarr-stats:has-subscription:'];
        foreach ($keys as $key) {
            Cache::put($key . $service->user_id, 'old');
            Cache::put($key . '99', 'other');
        }
        ext()->$action($service, settings(), props($service));
        foreach ($keys as $key) {
            same(null, Cache::get($key . $service->user_id), "$action invalidates $key");
            same('other', Cache::get($key . '99'), 'other customer unaffected');
        }
    }
});
