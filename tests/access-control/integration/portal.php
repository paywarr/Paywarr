<?php

declare(strict_types=1);

use Illuminate\Mail\Transport\ArrayTransport;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Paymenter\Extensions\Servers\Paywarr\AccessControl\AdmissionActions;
use Paymenter\Extensions\Servers\Paywarr\AccessControl\AdmissionCopy;
use Paymenter\Extensions\Servers\Paywarr\AccessControl\AdmissionSettings;
use Paymenter\Extensions\Servers\Paywarr\AccessControl\AdmissionWorkflow;

$denied = static function (callable $call, string $test): void {
    try {
        $call();
    } catch (DomainException) {
        served(true, $test);

        return;
    }
    throw new RuntimeException($test);
};
$adminRole = DB::table('roles')->insertGetId(['name' => "Shop reviewers $tag", 'permissions' => json_encode(['admin.users.viewAny',
    'admin.users.create', 'admin.users.update', 'admin.settings.update']), 'created_at' => now(), 'updated_at' => now()]);
$users['reviewer'] = $person('reviewer');
$users['reviewer']->forceFill(['role_id' => $adminRole])->save();
$users['retain'] = $person('retain');
$users['direct'] = $person('direct');
$users['applicant'] = $person('applicant');
$settingsRow = fn () => DB::table('properties')->where('model_type', 'paywarr')->where('model_id', 0)->where('key', AdmissionSettings::FORM);
served(!$settingsRow()->exists(), 'isolated application configuration');
$copyRow = fn () => DB::table('properties')->where('model_type', 'paywarr')->where('model_id', 0)->where('key', AdmissionCopy::KEY);
served(!$copyRow()->exists(), 'isolated portal copy');
$setMode(null);
try {
    Auth::setUser($users['staff']);
    $denied(fn () => AdmissionSettings::save('application', true, 'Question', 0, 'application'), 'seller cannot change shop access');
    $denied(fn () => AdmissionCopy::save(AdmissionCopy::defaults(), 0), 'seller cannot edit portal copy');
    $denied(fn () => AdmissionActions::review()->pendingCount(), 'seller cannot count pending applications');
    Auth::setUser($users['reviewer']);
    $denied(fn () => AdmissionSettings::save('application', true, 'Question', 0, ''), 'changing mode requires explicit confirmation');
    $denied(fn () => AdmissionSettings::save('application', true, "Why?\nWhy?", 0, 'application'), 'duplicate questions refused');
    $denied(fn () => AdmissionSettings::save('application', true, "a\nb\nc\nd\ne\nf", 0, 'application'), 'six questions refused');
    $denied(fn () => AdmissionActions::retain((int) $users['retain']->id, $users['none']->email), 'retention checks the previewed identity');
    AdmissionActions::retain((int) $users['retain']->id, $users['retain']->email);
    $denied(fn () => AdmissionActions::retain((int) $users['revoked']->id, $users['revoked']->email), 'retention cannot undo revocation');
    AdmissionSettings::save('application', true, "Why join?\nWhat do you expect?", 0, 'application');
    $denied(fn () => AdmissionSettings::save('public', false, '', 0, 'public'), 'stale admin cannot reopen a private shop');
    served($get($browser($users['retain']), '/cart')->status() === 200, 'retained verified customer keeps the shop');
    $landing = $note($get('', '/shop-access'));
    served($landing->status() === 200 && str_contains($landing->body(), 'data-apply-entry')
        && !str_contains($landing->body(), 'id="shop-application"'), 'guest landing offers applications without embedding the form');
    $application = $note($get('', '/shop-access?view=apply'));
    served($application->status() === 200 && str_contains($application->body(), 'Why join?')
        && str_contains($application->body(), 'id="shop-application"'), 'guest sees server-owned questions on application view');
    $adminPage = $note($get($browser($users['reviewer']), '/admin/paywarr-shop-access'));
    served($adminPage->status() === 200 && str_contains($adminPage->body(), 'data-admission-admin'), 'admin review page renders for authorized reviewers');
    $sellerPage = $get($jars['staff'], '/admin/paywarr-shop-access');
    served(in_array($sellerPage->status(), [302, 403], true) && !str_contains($sellerPage->body(), 'data-admission-admin'), 'seller cannot access application details');
    $custom = array_replace(AdmissionCopy::defaults(), ['title_application' => 'Join our community',
        'intro_open' => '<script>unsafeCopy()</script>', 'application_button' => 'Request membership']);
    AdmissionCopy::save($custom, 0);
    $denied(fn () => AdmissionCopy::save(AdmissionCopy::defaults(), 0), 'stale portal text revision refused');
    $badCopy = array_replace($custom, ['sign_in' => '']);
    $denied(fn () => AdmissionCopy::save($badCopy, 1), 'required portal labels cannot be blank');
    $customLanding = $get('', '/shop-access')->body();
    $customApplication = $get('', '/shop-access?view=apply')->body();
    served(str_contains($customLanding, 'Join our community') && str_contains($customApplication, 'Request membership')
        && str_contains($customLanding, '&lt;script&gt;unsafeCopy()&lt;/script&gt;')
        && !str_contains($customLanding, '<script>unsafeCopy()</script>'), 'custom copy renders escaped on portal and application form');
    served(AdmissionSettings::read()['version'] === 1 && $store->mode() === 'application', 'copy editing keeps admission policy and form revision');
    AdmissionCopy::save(AdmissionCopy::defaults(), 1);
    $pendingBefore = AdmissionActions::review()->pendingCount();
    $applicant = $users['applicant']->email;
    $denied(fn () => AdmissionSettings::submit($applicant, ['Other question' => 'A', 'B'], 1), 'client cannot supply question labels');
    AdmissionSettings::submit($applicant, ['A', 'B'], 1);
    AdmissionSettings::submit($applicant, ['Changed', 'B'], 1);
    served(AdmissionActions::review()->pendingCount() === $pendingBefore + 1, 'pending badge counts each application once');
    served($store->find($applicant)['answers'] === ['Why join?' => 'A', 'What do you expect?' => 'B'], 'duplicate does not overwrite answers');
    served(str_contains($get($browser($users['applicant']), '/shop-access')->body(), 'data-admission-status="pending"'), 'verified applicant sees pending status');
    AdmissionSettings::save('application', false, '', 1, '');
    $denied(fn () => AdmissionSettings::submit($users['none']->email, ['A', 'B'], 1), 'closed form rejects stale submission');
    served(!str_contains($get('', '/shop-access')->body(), 'data-apply-entry')
        && !str_contains($get('', '/shop-access?view=apply')->body(), 'id="shop-application"'), 'closed form and direct application view hidden');
    $direct = $users['direct'];
    $invite = AdmissionActions::review()->issue($direct->email, null, 2);
    $jar = $browser($direct);
    $url = '/shop-access/redeem';
    served($refused($post($jars['none'], $url, ['invitation' => $invite['token']]), '/shop-access'), 'wrong authenticated owner rejected');
    served($refused($post($jar, $url, ['invitation' => $invite['token']]), '/'), 'direct invitation works with applications closed');
    served($store->forUser((int) $direct->id, $direct->email) === 'approved', 'approved after authenticated POST');
    served($refused($post($jar, $url, ['invitation' => $invite['token']]), '/shop-access'), 'replay refused');
    served(!DB::table('orders')->where('user_id', $direct->id)->exists(), 'no free purchase at redemption');
    AdmissionSettings::save('invite', true, 'Hidden question?', 2, 'invite');
    $denied(fn () => AdmissionSettings::submit($users['none']->email, ['A'], 3), 'invite only rejects public applications');
    served(!str_contains($get('', '/shop-access')->body(), 'data-apply-entry')
        && !str_contains($get('', '/shop-access?view=apply')->body(), 'Hidden question?'), 'invite only hides form even on direct application view');
    // Exercise the real mailer and capture the message only in this test process.
    // No SMTP connection is made and no invitation appears in the job output.
    $transport = new ArrayTransport;
    Mail::extend('admission-fixture', static fn () => $transport);
    config(['mail.default' => 'admission-fixture', 'mail.mailers.admission-fixture' => ['transport' => 'admission-fixture'],
        'mail.from' => ['address' => 'shop@example.com', 'name' => 'Shop'], 'settings.mail_disable' => false,
        'app.url' => 'https://admission.example']);
    $recipient = $users['none'];
    served(AdmissionActions::decide('invite', $recipient->email, null, 2), 'direct invitation reaches the native mail transport');
    $message = $transport->messages()->sole()->getOriginalMessage();
    $body = $message->getTextBody();
    $saved = $store->find($recipient->email);
    served($message->getTo()[0]->getAddress() === $recipient->email && str_contains($body, 'https://admission.example/shop-access')
        && preg_match('/^[0-9a-f]{64}$/m', str_replace("\r", '', $body), $secret) === 1
        && hash_equals($saved['token_hash'], hash('sha256', $secret[0]))
        && !str_contains(json_encode($saved, JSON_THROW_ON_ERROR), $secret[0]), 'email delivers the secret once and the stored record contains only its digest');
    served($refused($post($jars['none'], $url, ['invitation' => $secret[0]]), '/')
        && $store->forUser((int) $recipient->id, $recipient->email) === 'approved', 'mailed code opens an invite-only shop for the intended account');
    config(['settings.mail_disable' => true]);
    served(!AdmissionActions::decide('approve', $applicant, 1), 'failed mail is visible to the reviewer');
    served(AdmissionActions::review()->pendingCount() === $pendingBefore, 'issued invitations do not count as pending applications');
    $first = $store->find($applicant);
    served($first['state'] === 'invited', 'mail failure leaves an invitation for reissue');
    AdmissionActions::decide('resend', $applicant, 2);
    served($store->find($applicant)['token_hash'] !== $first['token_hash'], 'reissue rotates secret');
    AdmissionActions::decide('revoke', $applicant, 3);
    served($store->find($applicant)['state'] === 'revoked', 'admin revokes an unclaimed code');
    $denied(fn () => $store->maintain($applicant, 4, 'restore'), 'revoked unclaimed code cannot become an approved account');
    $store->maintain($applicant, 4, 'reopen');
    $denied(fn () => $store->maintain($applicant, 5, 'erase'), 'pending review preserves answers');
    AdmissionActions::decide('decline', $applicant, 5);
    $store->maintain($applicant, 6, 'reopen');
    served($store->find($applicant)['state'] === 'pending' && $store->find($applicant)['token_hash'] === null, 'reopening grants no access or code');
    AdmissionActions::decide('approve', $applicant, 7);
    $beforeErase = $store->find($applicant);
    $store->maintain($applicant, 8, 'erase');
    $afterErase = $store->find($applicant);
    served($afterErase['answers'] === [] && $afterErase['token_hash'] === $beforeErase['token_hash']
        && $afterErase['expires_at'] === $beforeErase['expires_at'], 'deleting answers preserves invitation and expiry');
    $denied(fn () => $store->maintain($applicant, 8, 'erase'), 'stale cleanup refused');
    AdmissionActions::decide('revoke', $direct->email, $store->find($direct->email)['version']);
    $rev = $store->find($direct->email)['version'];
    Auth::setUser($users['staff']);
    $denied(fn () => $store->maintain($direct->email, $rev, 'restore'), 'seller cannot restore an account');
    Auth::setUser($users['reviewer']);
    $direct->forceFill(['email_verified_at' => null])->save();
    $denied(fn () => $store->maintain($direct->email, $rev, 'restore'), 'unverified account cannot be restored');
    $direct->forceFill(['email_verified_at' => now()])->save();
    $store->maintain($direct->email, $rev, 'restore');
    served($store->forUser((int) $direct->id, $direct->email) === 'approved', 'matching verified account restored');
    $denied(fn () => $store->maintain($direct->email, $rev, 'restore'), 'stale restoration refused');
    $events = DB::table('properties')->where('name', 'Shop access event')->pluck('value')->implode(' ');
    served(str_contains($events, '"action":"restore"') && str_contains($events, '"action":"erase"')
        && str_contains($events, '"action":"reopen"') && str_contains($events, '"action":"revoke"') && !str_contains($events, $applicant)
        && !str_contains($events, $invite['token']) && !str_contains($events, 'Why join?'), 'audit retains decisions without email, answers or secret');
    AdmissionSettings::save('public', false, '', 3, 'public');
    served($get('', '/cart')->status() === 200 && $refused($get('', '/shop-access'), '/'), 'public rollback restores original storefront');
} finally {
    Auth::forgetUser();
    $settingsRow()->delete();
    $copyRow()->delete();
    $users['reviewer']->forceFill(['role_id' => null])->save();
    DB::table('roles')->where('id', $adminRole)->delete();
    $setMode('"invite"');
}
echo "ADMISSION-PORTAL-INTEGRATION-OK\n";
