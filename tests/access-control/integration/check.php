<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Paymenter\Extensions\Servers\Wizarr\AccessControl\AdmissionWorkflow as Flow;
use Paymenter\Extensions\Servers\Wizarr\AccessControl\AdmissionStore as Store;

require_once '/admission-src/AdmissionWorkflow.php';
require_once '/admission-src/AdmissionStore.php';

function checkAdmission(bool $condition, string $what): void
{
    if (!$condition) {
        throw new RuntimeException($what);
    }
}

$email = 'admission-' . bin2hex(random_bytes(6)) . '@example.com';
$store = new Store;
$row = fn () => DB::table('properties')->where('model_type', 'paywarr')->where('model_id', 0)->where('key', Store::key($email));
$at = time();
$token = bin2hex(random_bytes(32));
try {
    checkAdmission($store->find($email) === null, 'missing record');
    $pending = Flow::apply('application', true, $email, ['Question?' => 'Answer'], $at);
    checkAdmission($store->create($pending), 'insert application');
    checkAdmission(!$store->create($pending), 'unique application identity');
    $first = $store->find($email);
    $second = $store->find(strtoupper($email));
    checkAdmission($first === $pending && $second === $pending, 'stored application and normalized identity');
    $invited = Flow::invite('application', $first, $email, 9, $token, $at, $at + 3600);
    checkAdmission($store->replace($first, $invited), 'persist invitation');
    checkAdmission(!$store->replace($second, Flow::decline($second, 10, $at)), 'stale administrator decision cannot win');
    checkAdmission(!str_contains((string) $row()->value('value'), $token), 'plaintext token never stored');
    $left = $store->find($email);
    $right = $store->find($email);
    $approved = Flow::redeem($left, $email, 12, true, $token, $at + 1);
    checkAdmission($store->replace($left, $approved), 'persist redemption');
    checkAdmission(!$store->replace($right, Flow::redeem($right, $email, 13, true, $token, $at + 1)), 'stale redemption cannot overwrite owner');
    checkAdmission($store->find($email) === $approved, 'one approved identity');
    $revoked = Flow::revoke($approved, 9, $at + 2);
    checkAdmission($store->replace($approved, $revoked), 'persist revocation');
    checkAdmission($store->find($email) === $revoked, 'revocation survives new read');
    $row()->update(['value' => '{broken']);
    $failed = false;
    try {
        $store->find($email);
    } catch (JsonException) {
        $failed = true;
    }
    checkAdmission($failed, 'corrupt row cannot become missing approval');
} finally {
    $row()->delete();
}
echo "ADMISSION-STORAGE-INTEGRATION-OK\n";
