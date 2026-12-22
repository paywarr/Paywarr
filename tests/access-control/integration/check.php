<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Paymenter\Extensions\Servers\Paywarr\AccessControl\AdmissionWorkflow as Flow;
use Paymenter\Extensions\Servers\Paywarr\AccessControl\AdmissionStore as Store;

// Loaded by Paymenter's autoloader from this checkout's Paywarr (run.sh mounts it as the Wizarr extension).

function checkAdmission(bool $condition, string $what): void
{
    if (!$condition) {
        throw new RuntimeException($what);
    }
}

$email = 'admission-' . bin2hex(random_bytes(6)) . '@example.com';
$emails = [$email];
$store = new Store;
$row = fn () => DB::table('properties')->where('model_type', 'paywarr')->where('model_id', 0)->where('key', Store::key($email));
$at = time();
$token = bin2hex(random_bytes(32));
try {
    // A genuinely absent setting defaults to public; malformed or unknown
    // values must not accidentally unlock a restricted storefront.
    $modeRow = fn () => DB::table('properties')->where('model_type', 'paywarr')->where('model_id', 0)->where('key', Store::MODE_KEY);
    checkAdmission(!$modeRow()->exists(), 'isolated mode fixture');
    checkAdmission($store->mode() === 'public', 'unset mode defaults to public');
    try {
        DB::table('properties')->insert(['key' => Store::MODE_KEY, 'model_type' => 'paywarr', 'model_id' => 0,
            'name' => 'Shop admission mode', 'value' => '"invite"', 'created_at' => now(), 'updated_at' => now()]);
        foreach (['"invite"' => 'invite', '"application"' => 'application', '"public"' => 'public',
            '"PUBLIC"' => 'unavailable', 'null' => 'unavailable', '{}' => 'unavailable', '{broken' => 'unavailable'] as $raw => $expectedMode) {
            $modeRow()->update(['value' => $raw]);
            checkAdmission($store->mode() === $expectedMode, 'strict stored admission mode: ' . $raw);
        }
    } finally {
        $modeRow()->delete();
    }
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

    // Revocation is bound to the account (user ID), not to an email address:
    // the revoked user changes their verified email and redeems a new invitation.
    $moved = 'moved-' . bin2hex(random_bytes(6)) . '@example.com';
    $emails[] = $moved;
    $fresh = Flow::invite('application', null, $moved, 9, $token, $at, $at + 3600);
    checkAdmission($store->create($fresh), 'direct invitation for the new address');
    $bypass = false;
    try {
        $bypass = $store->replace($fresh, Flow::redeem($fresh, $moved, 12, true, $token, $at + 3));
    } catch (DomainException) {
    }
    checkAdmission(!$bypass, 'a revoked account cannot redeem another invitation after an email change');
    checkAdmission($store->forUser(12, $moved) === 'revoked' && $store->forUser(12, $email) === 'revoked', 'revocation follows the user ID across emails');

    // An approved account that changes its email needs a new review (no silent transfer, no fresh application path).
    $third = 'third-' . bin2hex(random_bytes(6)) . '@example.com';
    $emails[] = $third;
    $invite3 = Flow::invite('invite', null, $third, 9, $token, $at, $at + 3600);
    checkAdmission($store->create($invite3), 'direct invitation in Invite Only');
    $approved3 = Flow::redeem($invite3, $third, 21, true, $token, $at + 4);
    checkAdmission($store->replace($invite3, $approved3), 'redeem the direct invitation');
    checkAdmission($store->forUser(21, $third) === 'approved', 'approved account');
    checkAdmission($store->forUser(21, 'changed-' . $third) === 'pending', 'changed email needs review');
    checkAdmission($store->forUser(22, $third) === 'none', 'another account with the same email gets nothing');

    // One account, two invitations for two addresses: only the first redemption binds the account.
    $fourth = 'fourth-' . bin2hex(random_bytes(6)) . '@example.com';
    $emails[] = $fourth;
    $invite4 = Flow::invite('application', null, $fourth, 9, $token, $at, $at + 3600);
    checkAdmission($store->create($invite4), 'second invitation');
    $second4 = false;
    try {
        $second4 = $store->replace($invite4, Flow::redeem($invite4, $fourth, 21, true, $token, $at + 5));
    } catch (DomainException) {
    }
    checkAdmission(!$second4 && $store->find($fourth)['state'] === 'invited', 'an approved account cannot bind a second identity without review');

    // Revoking the approved record revokes the account, whatever its email.
    checkAdmission($store->replace($approved3, Flow::revoke($approved3, 9, $at + 6)), 'revoke the account');
    checkAdmission($store->forUser(21, $third) === 'revoked' && $store->forUser(21, $fourth) === 'revoked', 'revoked account');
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
    DB::table('properties')->where('model_type', 'paywarr')->where('model_id', 0)
        ->where(fn ($q) => $q->whereIn('key', array_map([Store::class, 'key'], $emails))->orWhereIn('key', ['shop_admission:user:12', 'shop_admission:user:21']))->delete();
}
// Simulate failure before the database query can complete: an unreadable
// setting must differ from a successful read of a missing setting.
$database = DB::getFacadeRoot();
try {
    DB::swap(new class {
        public function table(string $name): never
        {
            throw new RuntimeException('Simulated database unavailable');
        }
    });
    checkAdmission($store->mode() === 'unavailable', 'database failure must never default to public');
} finally {
    DB::swap($database);
}
echo "ADMISSION-STORAGE-INTEGRATION-OK\n";
