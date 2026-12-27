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

test('Plex invitation: edit, resend and cancel the same subscription seat', function () {
    global $STUB;
    $api = new \Paymenter\Extensions\Servers\Paywarr\PlexClient($STUB, 'plex-token', 'test-client', $STUB . '/plextv', $STUB . '/plexclients');
    $client = new \Paymenter\Extensions\Servers\Paywarr\PlexAccessClient($api, $STUB, '');
    stub('/_test/reset');
    $invite = $client->createInvitation(['library_ids' => [101]]);
    $id = $invite['id'];
    $code = $invite['code'];
    $read = fn () => $client->customerInvitation($code);

    try {
        same($id, $client->redeem($id, 'typo@example.test', ''), 'first send attaches to the seat');
        $old = $read();
        same('pending', $client->customerInvitationStatus($old), 'refresh can look up an unaccepted share');
        same(null, $client->opened($code), 'the original link cannot redeem another seat');
        $client->changeCustomerInvitation($id, $code, 0, 'edit', 'correct@example.test');
        $new = $read();
        same('correct@example.test', $new['email'], 'correct email persists');
        ok($old['share'] !== $new['share'], 'old provider share was replaced');
        ok(!in_array($old['share'], array_map('strval', array_column(state()['plex']['shares'], 'id')), true), 'old invite is revoked');
        throws(fn () => $client->changeCustomerInvitation($id, $code, 0, 'resend', ''), 'invitation changed', 'a duplicate form cannot send again');

        $client->changeCustomerInvitation($id, $code, 1, 'resend', '');
        $resent = $read();
        ok($new['share'] !== $resent['share'], 'resend replaces the pending provider share');
        $client->changeCustomerInvitation($id, $code, 2, 'cancel', '');
        same('cancelled', $client->customerInvitationStatus($read()), 'cancellation persists');
        $client->enableUser($id);
        same(null, $read()['share'], 'a subscription reactivation cannot resend a cancelled invitation');
        $client->changeCustomerInvitation($id, $code, 3, 'resend', '');
        $shares = [...state()['plex']['shares'], ['id' => 602, 'machineIdentifier' => 'machine-1', 'invitedEmail' => 'taken@example.test', 'pending' => true]];
        stub('/_test/set', ['plex' => ['shares' => $shares]]);
        $refused = $client->changeCustomerInvitation($id, $code, 4, 'edit', 'taken@example.test');
        ok($refused['error'] instanceof \Paymenter\Extensions\Servers\Paywarr\WizarrException, 'Plex reports the failed replacement');
        same('cancelled', $client->customerInvitationStatus($read()), 'the revoked share is never shown as still pending');
        $client->changeCustomerInvitation($id, $code, 5, 'edit', 'recovered@example.test');
        $received = $read();
        $shares = array_map(fn ($share) => (string) $share['id'] === $received['share'] ? ['pending' => false] + $share : $share, state()['plex']['shares']);
        stub('/_test/set', ['plex' => ['shares' => $shares]]);
        same('accepted', $client->customerInvitationStatus($received), 'acceptance is confirmed by Plex');
        throws(fn () => $client->changeCustomerInvitation($id, $code, 6, 'cancel', ''), 'Only an unaccepted', 'accepted access is protected');
        same($received, $read(), 'accepted share stays attached');
    } finally {
        $client->deleteUser($id);
        $client->deleteInvitation($id);
        stub('/_test/reset');
    }
});
