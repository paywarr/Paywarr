<?php

declare(strict_types=1);

use Paymenter\Extensions\Servers\Paywarr\AccessControl\AdmissionWorkflow as Flow;
use Paymenter\Extensions\Servers\Paywarr\AccessControl\AdmissionStore as Store;

require __DIR__ . '/../../extensions/Servers/Paywarr/AccessControl/AdmissionWorkflow.php';
require __DIR__ . '/../../extensions/Servers/Paywarr/AccessControl/AdmissionStore.php';

function checkStore(bool $condition, string $what): void
{
    if (!$condition) {
        throw new RuntimeException($what);
    }
}

function invalidRecord(callable $fn): void
{
    try {
        $fn();
    } catch (DomainException | InvalidArgumentException | JsonException) {
        return;
    }
    throw new RuntimeException('Invalid record accepted');
}

$email = 'member@example.com';
$record = Flow::apply('application', true, $email, ['Hvorfor?' => 'Jeg vil gerne være med'], 20000);
checkStore(Store::key($email) === Store::key(' MEMBER@example.com '), 'canonical identity key');
checkStore(Store::key($email) !== Store::key('other@example.com'), 'distinct identities');
checkStore(!str_contains(Store::key($email), $email), 'no email in row key');
checkStore(Store::decode(Store::encode($record), $email) === $record, 'round trip');
invalidRecord(fn () => Store::decode('{broken', $email));
invalidRecord(fn () => Store::decode(Store::encode($record), 'other@example.com'));
invalidRecord(fn () => Store::encode(['version' => 0] + $record));
invalidRecord(fn () => Store::encode(['state' => 'approved'] + $record));
invalidRecord(fn () => Store::encode(['state' => 'invited'] + $record));
invalidRecord(fn () => Store::encode(['state' => 'unknown'] + $record));
invalidRecord(fn () => Store::encode(['token_hash' => str_repeat('a', 64)] + $record));
invalidRecord(fn () => Store::encode(['unexpected' => 'secret'] + $record));
$oversized = Flow::apply('application', true, $email, array_fill_keys(['q1', 'q2', 'q3', 'q4', 'q5'], str_repeat("\x01", 4000)), 20000);
invalidRecord(fn () => Store::encode($oversized));
$invited = Flow::invite('application', $record, $email, 9, str_repeat('b', 64), 20001, 21000);
checkStore(Store::decode(Store::encode($invited), $email) === $invited, 'invite round trip');
$approved = Flow::redeem($invited, $email, 5, true, str_repeat('b', 64), 20002);
checkStore(Store::decode(Store::encode($approved), $email) === $approved, 'approved round trip');
checkStore(Store::decode(Store::encode(Flow::revoke($approved, 9, 20003)), $email)['state'] === 'revoked', 'revoked round trip');
echo "Access Control storage codec checks passed.\n";
