<?php

declare(strict_types=1);

use Paymenter\Extensions\Servers\Paywarr\AccessControl\ShopAdmission;

require __DIR__ . '/../../extensions/Servers/Paywarr/AccessControl/ShopAdmission.php';

function expectAdmission(string $expected, ?string $mode, bool $loggedIn, bool $staff, bool $verified, ?string $admission): void
{
    $actual = ShopAdmission::decision($mode, $loggedIn, $staff, $verified, $admission);
    if ($expected !== $actual) {
        throw new RuntimeException(sprintf('%s: expected %s, got %s', json_encode([$mode, $loggedIn, $staff, $verified, $admission]), $expected, $actual));
    }
}

// Existing public installations must remain unchanged, including guests.
expectAdmission('allow', null, false, false, false, null);
expectAdmission('allow', 'public', false, false, false, null);
expectAdmission('allow', 'public', true, false, false, 'none');

foreach (['application', 'invite'] as $mode) {
    $entry = $mode === 'application' ? 'apply' : 'invite_required';
    expectAdmission($entry, $mode, false, false, false, null);
    expectAdmission($entry, $mode, false, true, true, 'approved'); // never trust guest flags
    expectAdmission($entry, $mode, true, false, true, 'none');
    expectAdmission('allow', $mode, true, true, false, null); // authenticated staff only
    expectAdmission('allow', $mode, true, false, true, 'approved');
    expectAdmission('verify_email', $mode, true, false, false, 'approved');
    expectAdmission('allow', $mode, true, false, false, 'grandfathered');
    expectAdmission('allow', $mode, true, false, true, 'grandfathered');
    expectAdmission('pending', $mode, true, false, true, 'pending');
    expectAdmission('pending', $mode, true, false, true, 'invited'); // not redeemed
    expectAdmission('denied', $mode, true, false, true, 'declined');
    expectAdmission('denied', $mode, true, false, true, 'revoked');
    expectAdmission('unavailable', $mode, true, false, true, null); // read failed
    expectAdmission('unavailable', $mode, true, false, true, 'bogus');
}
expectAdmission('unavailable', 'unknown-mode', false, false, false, null);
expectAdmission('unavailable', 'unknown-mode', true, false, true, 'approved');
expectAdmission('unavailable', 'unknown-mode', true, true, true, 'approved');

echo "Access Control admission policy: all 34 scenarios passed.\n";
