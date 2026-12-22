<?php

use Paymenter\Extensions\Servers\Paywarr\Paywarr;

test('shared invitations explain terminal states and the next provider step', function () {
    $ext = new Paywarr([]);
    foreach (['expired', 'full', 'revoked', 'claimed', 'unavailable'] as $state) {
        $messages[] = $ext->inviteGuidance($state, 'plex');
    }
    same(5, count(array_unique($messages)), 'different recovery guidance');
    foreach (['plex', 'jellyfin', 'emby', 'silo'] as $provider) {
        ok(stripos($ext->inviteGuidance('active', $provider), $provider) !== false, 'provider-specific next step');
    }
    $view = file_get_contents(dirname(__DIR__, 2) . '/extensions/Servers/Paywarr/resources/views/client/public-invite.blade.php');
    ok(str_contains($view, '@csrf') && str_contains($view, '@if($available)'), 'claim is conditional and protected');
    ok(!str_contains($view, '{{ $code }}'), 'code is never printed as text');
});

test('invite handlers keep raw exceptions out of application logs', function () {
    foreach (['Join', 'PublicInvites'] as $name) {
        $source = file_get_contents(dirname(__DIR__, 2) . '/extensions/Servers/Paywarr/Concerns/' . $name . '.php');
        ok(!str_contains($source, 'report($') && !preg_match('/Log::.*getMessage/', $source), 'avoid logging links in ' . $name);
        ok(str_contains($source, 'no-referrer') && str_contains($source, 'private, no-store'), 'private page');
    }
});

test('claim and direct request forms share navigation-safe submit feedback', function () {
    $dir = dirname(__DIR__, 2) . '/extensions/Servers/Paywarr/resources/views/client/';
    foreach (['public-invite', 'direct-requests'] as $name) {
        $view = file_get_contents($dir . $name . '.blade.php');
        ok(str_contains($view, 'submitScript') && str_contains($view, '@csrf'), 'protected ' . $name);
    }
    $script = file_get_contents($dir . 'submit.js');
    ok(str_contains($script, 'pageshow') && str_contains($script, 'event.defaultPrevented'), 'back and cancelled submissions');
    ok(str_contains(file_get_contents($dir . 'public-invite.blade.php'), '<time datetime='), 'explicit expiry');
});
