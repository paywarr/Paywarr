<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Paymenter\Extensions\Servers\Wizarr\AccessControl\AdmissionOnboarding;
use Paymenter\Extensions\Servers\Wizarr\AccessControl\AdmissionStore as Store;
use Paymenter\Extensions\Servers\Wizarr\AccessControl\AdmissionWorkflow as Flow;

require_once '/admission-src/AdmissionOnboarding.php';

$store = new Store;
$onboarding = new AdmissionOnboarding($store);
$email = 'onboarding-' . bin2hex(random_bytes(6)) . '@example.com';
$other = 'other-' . $email;
$token = bin2hex(random_bytes(32));
$modeRow = fn () => DB::table('properties')->where('model_type', 'paywarr')->where('model_id', 0)->where('key', Store::MODE_KEY);
checkAdmission(!$modeRow()->exists(), 'isolated onboarding fixture');
$user = null;
try {
    $user = User::withoutEvents(fn () => User::create([
        'first_name' => 'Admission', 'last_name' => 'Fixture',
        'email' => $email, 'password' => bin2hex(random_bytes(32)),
    ]));
    $now = time();
    $invited = Flow::invite('invite', null, $email, 9, $token, $now, $now + 3600);
    $otherRecord = Flow::invite('invite', null, $other, 9, $token, $now, $now + 3600);
    checkAdmission($store->create($invited) && $store->create($otherRecord), 'create onboarding invitations');

    Auth::forgetUser();
    checkAdmission(!$onboarding->redeem($token), 'guest cannot redeem');
    Auth::setUser($user);
    DB::table('properties')->insert(['key' => Store::MODE_KEY, 'model_type' => 'paywarr', 'model_id' => 0,
        'name' => 'Shop admission mode', 'value' => '"invite"', 'created_at' => now(), 'updated_at' => now()]);
    checkAdmission(!$onboarding->redeem($token), 'unverified native user cannot redeem');

    // Keep the stale authenticated model deliberately. Redemption must read
    // the actual user row under a lock, including the current verified email.
    DB::table('users')->where('id', $user->id)->update(['email_verified_at' => now()]);
    $modeRow()->update(['value' => '"public"']);
    checkAdmission(!$onboarding->redeem($token), 'public mode does not consume an admission token');
    $modeRow()->update(['value' => '{broken']);
    checkAdmission(!$onboarding->redeem($token), 'unavailable mode fails closed');
    $modeRow()->update(['value' => '"application"']);
    session()->put('impersonating', $user->id);
    checkAdmission(!$onboarding->redeem($token), 'impersonation cannot consume a customer invitation');
    session()->forget('impersonating');
    checkAdmission(!$onboarding->redeem(str_repeat('b', 64)), 'wrong token is denied');
    checkAdmission($store->find($email) === $invited, 'denied attempts do not change invitation');

    checkAdmission($onboarding->redeem($token), 'verified native user redeems in application mode');
    checkAdmission($store->forUser((int) $user->id, $email) === 'approved', 'approved account is bound to native ID');
    checkAdmission(!$onboarding->redeem($token), 'consumed invitation cannot be used again');
    $approved = $store->find($email);
    checkAdmission($store->replace($approved, Flow::revoke($approved, 9, time())), 'revoke previously approved account');
    DB::table('users')->where('id', $user->id)->update(['email' => $other, 'email_verified_at' => now()]);
    $modeRow()->update(['value' => '"invite"']);
    checkAdmission(!$onboarding->redeem($token), 'revoked account cannot redeem another invitation after verified email change');
    checkAdmission($store->find($other) === $otherRecord, 'denied re-redemption preserves new invitation');
    checkAdmission(!DB::table('orders')->where('user_id', $user->id)->exists(), 'admission creates no orders');
} finally {
    session()->forget('impersonating');
    Auth::forgetUser();
    $modeRow()->delete();
    $keys = [Store::key($email), Store::key($other)];
    if ($user !== null) {
        $keys[] = Store::userKey((int) $user->id);
    }
    DB::table('properties')->where('model_type', 'paywarr')->where('model_id', 0)->whereIn('key', $keys)->delete();
    if ($user !== null) {
        User::withoutEvents(fn () => $user->delete());
    }
}

echo "ADMISSION-ONBOARDING-INTEGRATION-OK\n";
