<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Auth\Events\Verified;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Paymenter\Extensions\Servers\Paywarr\AccessControl\AdmissionGuard;
use Paymenter\Extensions\Servers\Paywarr\AccessControl\AdmissionOnboarding;
use Paymenter\Extensions\Servers\Paywarr\AccessControl\AdmissionRegistration;
use Paymenter\Extensions\Servers\Paywarr\AccessControl\AdmissionStore as Store;
use Paymenter\Extensions\Servers\Paywarr\AccessControl\AdmissionWorkflow as Flow;

// Loaded by Paymenter's autoloader from this checkout's Paywarr (run.sh mounts it as the Wizarr extension).

$store = new Store;
$onboarding = new AdmissionOnboarding($store);
$email = 'onboarding-' . bin2hex(random_bytes(6)) . '@example.com';
$other = 'other-' . $email;
$token = bin2hex(random_bytes(32));
$otherToken = bin2hex(random_bytes(32));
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
    $otherRecord = Flow::invite('invite', null, $other, 9, $otherToken, $now, $now + 3600);
    checkAdmission($store->create($invited) && $store->create($otherRecord), 'create onboarding invitations');

    // The administration listing excludes the mode and binding rows and
    // returns bounded pages without application answers or token digests.
    $page = $store->recent(null, 1);
    checkAdmission(count($page['items']) === 1 && $page['items'][0]['email'] === $other && $page['next_cursor'] !== null, 'newest-first bounded admission list');
    $older = $store->recent($page['next_cursor'], 1);
    checkAdmission(count($older['items']) === 1 && $older['items'][0]['email'] === $email && $older['next_cursor'] === null, 'cursor gets the next admission only');
    foreach ([$page['items'][0], $older['items'][0]] as $item) {
        checkAdmission(!array_key_exists('token_hash', $item) && !array_key_exists('answers', $item), 'list excludes answer and token data');
    }

    Auth::forgetUser();
    checkAdmission(!$onboarding->redeem($token), 'guest cannot redeem');
    Auth::setUser($user);
    DB::table('properties')->insert(['key' => Store::MODE_KEY, 'model_type' => 'paywarr', 'model_id' => 0,
        'name' => 'Shop admission mode', 'value' => '"invite"', 'created_at' => now(), 'updated_at' => now()]);
    checkAdmission(!$onboarding->redeem($token), 'unverified native user cannot redeem');
    checkAdmission(!$onboarding->redeemRegistered(), 'there is no registered proof yet');
    Auth::forgetUser();
    request()->setLaravelSession(app('session')->driver());
    checkAdmission(AdmissionRegistration::start($email, $token), 'validate invitation before native registration');
    AdmissionRegistration::bind($user);
    checkAdmission($store->registrationDigest((int) $user->id) === hash('sha256', $token), 'new native account holds only the verified token digest');
    checkAdmission(!AdmissionRegistration::allows($email), 'the native registration grant is no longer in the session');
    Auth::setUser($user);
    checkAdmission(!$onboarding->redeemRegistered(), 'registered proof still needs verified email');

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
    checkAdmission(!$onboarding->redeem($otherToken), 'token for another email is denied');
    checkAdmission($store->find($email) === $invited, 'denied attempts do not change invitation');

    AdmissionGuard::register();
    event(new Verified($user));
    checkAdmission($store->registrationDigest((int) $user->id) === null, 'the registered proof is cleared on redemption');
    checkAdmission($store->forUser((int) $user->id, $email) === 'approved', 'approved account is bound to native ID');
    checkAdmission(!$onboarding->redeem($token), 'consumed invitation cannot be used again');
    $approved = $store->find($email);
    checkAdmission($store->replace($approved, Flow::revoke($approved, 9, time())), 'revoke previously approved account');
    DB::table('users')->where('id', $user->id)->update(['email' => $other, 'email_verified_at' => now()]);
    $modeRow()->update(['value' => '"invite"']);
    checkAdmission(!$onboarding->redeem($otherToken), 'revoked account cannot redeem another invitation after verified email change');
    checkAdmission($store->find($other) === $otherRecord, 'denied re-redemption preserves new invitation');
    checkAdmission(!DB::table('orders')->where('user_id', $user->id)->exists(), 'admission creates no orders');
} finally {
    session()->forget('impersonating');
    Auth::forgetUser();
    $modeRow()->delete();
    $keys = [Store::key($email), Store::key($other)];
    if ($user !== null) {
        $store->forgetRegistration((int) $user->id);
        $keys[] = Store::userKey((int) $user->id);
    }
    DB::table('properties')->where('model_type', 'paywarr')->where('model_id', 0)->whereIn('key', $keys)->delete();
    if ($user !== null) {
        User::withoutEvents(fn () => $user->delete());
    }
}

echo "ADMISSION-ONBOARDING-INTEGRATION-OK\n";
