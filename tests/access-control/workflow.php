<?php

declare(strict_types=1);

use Paymenter\Extensions\Servers\Paywarr\AccessControl\AdmissionWorkflow as Flow;

require __DIR__ . '/../../extensions/Servers/Paywarr/AccessControl/AdmissionWorkflow.php';

function equal(mixed $expected, mixed $actual, string $message): void
{
    if ($expected !== $actual) {
        throw new RuntimeException($message . ': ' . var_export($actual, true));
    }
}

function refused(callable $fn): void
{
    try {
        $fn();
    } catch (DomainException | InvalidArgumentException) {
        return;
    }
    throw new RuntimeException('An invalid transition was accepted');
}

$now = 20000;
$token = str_repeat('a', 64);
$other = str_repeat('b', 64);
$pending = Flow::apply('application', true, ' Member@Example.com ', ['Why?' => 'To join'], $now);
equal('pending', $pending['state'], 'new application awaits review');
equal('member@example.com', $pending['email'], 'normalized address');
equal(['Why?' => 'To join'], $pending['answers'], 'question snapshot');
refused(fn () => Flow::apply('application', false, 'member@example.com', [], $now));
refused(fn () => Flow::apply('invite', true, 'member@example.com', [], $now));
refused(fn () => Flow::apply('public', true, 'member@example.com', [], $now));
refused(fn () => Flow::apply('application', true, 'invalid', [], $now));
refused(fn () => Flow::apply('application', true, 'member@example.com', array_fill(0, 6, 'x'), $now));
refused(fn () => Flow::apply('application', true, 'member@example.com', ['Why?' => str_repeat('x', 4001)], $now));

foreach (['application', 'invite', 'public'] as $mode) {
    // Issuance deliberately does not depend on whether applications are open.
    $direct = Flow::invite($mode, null, 'member@example.com', 8, $token, $now, $now + 3600);
    equal('invited', $direct['state'], 'direct invite without application');
    equal(8, $direct['actor'], 'issuer is recorded');
    equal(hash('sha256', $token), $direct['token_hash'], 'only the token digest is stored');
    equal(false, str_contains(json_encode($direct, JSON_THROW_ON_ERROR), $token), 'no plaintext token');
    refused(fn () => Flow::redeem($direct, 'other@example.com', 12, true, $token, $now));
    refused(fn () => Flow::redeem($direct, 'member@example.com', 12, false, $token, $now));
    refused(fn () => Flow::redeem($direct, 'member@example.com', 12, true, $other, $now));
    refused(fn () => Flow::redeem($direct, 'member@example.com', 12, true, $token, $now + 3600));
    refused(fn () => Flow::redeem($direct, 'member@example.com', 0, true, $token, $now));
    $approved = Flow::redeem($direct, 'MEMBER@example.com', 12, true, $token, $now + 1);
    equal('approved', $approved['state'], 'redeemed invite approves shop admission only');
    equal(12, $approved['user_id'], 'approval binds the verified user');
    equal(null, $approved['token_hash'], 'used token removed');
    equal('approved', Flow::admission($approved, 12, 'member@example.com'), 'same identity');
    equal('none', Flow::admission($approved, 13, 'member@example.com'), 'different account cannot inherit approval');
    equal('none', Flow::admission($approved, 12, 'changed@example.com'), 'changed email needs review');
    refused(fn () => Flow::redeem($approved, 'member@example.com', 12, true, $token, $now + 2));
    $revoked = Flow::revoke($approved, 8, $now + 2);
    equal('revoked', Flow::admission($revoked, 12, 'member@example.com'), 'revocation blocks previously admitted user');
    refused(fn () => Flow::invite($mode, $revoked, 'member@example.com', 8, $other, $now + 2, $now + 3600));
}
$invited = Flow::invite('application', $pending, 'member@example.com', 8, $token, $now, $now + 3600);
equal(2, $invited['version'], 'approval advances revision');
equal($pending['answers'], $invited['answers'], 'application evidence preserved');
$replacement = Flow::invite('application', $invited, 'member@example.com', 8, $other, $now + 1, $now + 3600);
refused(fn () => Flow::redeem($replacement, 'member@example.com', 12, true, $token, $now + 1));
equal('approved', Flow::redeem($replacement, 'member@example.com', 12, true, $other, $now + 1)['state'], 'replacement link works');
$declined = Flow::decline($pending, 8, $now);
equal('declined', $declined['state'], 'decline is a decision');
refused(fn () => Flow::invite('application', $declined, 'member@example.com', 8, $token, $now, $now + 3600));
refused(fn () => Flow::decline($invited, 8, $now));
refused(fn () => Flow::invite('application', $pending, 'other@example.com', 8, $token, $now, $now + 3600));
refused(fn () => Flow::invite('application', null, 'member@example.com', 0, $token, $now, $now + 3600));
refused(fn () => Flow::invite('unknown', null, 'member@example.com', 8, $token, $now, $now + 3600));
refused(fn () => Flow::invite('application', null, 'member@example.com', 8, $token, $now, $now));
refused(fn () => Flow::invite('application', null, 'member@example.com', 8, 'short', $now, $now + 3600));
refused(fn () => Flow::revoke($pending, 8, $now));
echo "Access Control workflow checks passed.\n";
