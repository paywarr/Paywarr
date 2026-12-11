<?php

use Paymenter\Extensions\Servers\Wizarr\Wizarr;

test('shared invitations explain terminal states and the next provider step', function () {
    $ext = new Wizarr([]);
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
