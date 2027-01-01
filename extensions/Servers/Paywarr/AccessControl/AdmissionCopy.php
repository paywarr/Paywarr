<?php

declare(strict_types=1);

namespace Paymenter\Extensions\Servers\Paywarr\AccessControl;

use DomainException;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * The public portal's copy is independent of admission policy. Plain text
 * only; render with Blade's escaping, never as HTML or arbitrary markup.
 */
final class AdmissionCopy
{
    public const KEY = 'shop_admission:copy';

    // Field label, default text, multiline (optional description).
    public const GROUPS = [
        'Page headings and introductions' => [
            'title_application' => ['Application page heading', 'Welcome', false],
            'title_invite' => ['Invitation page heading', 'Invitation required', false],
            'intro_open' => ['Applications open', 'Choose how you would like to get access, or sign in to check your application.', true],
            'intro_closed' => ['Applications closed', 'Applications are currently closed.', true],
            'intro_invite' => ['Invitation-only introduction', 'You need an invitation to access this site.', true],
            'intro_signin' => ['Existing account instructions', 'Already have an account? Sign in with its email address.', true],
        ],
        'Sign in and registration' => [
            'sign_in' => ['Sign-in button', 'Sign in', false],
            'reset_password' => ['Password reset link', 'Reset password', false],
            'register_heading' => ['Invitation registration heading', 'Register with an invitation', false],
            'register_email' => ['Invited email label', 'Invited email address', false],
            'invitation_code' => ['Invitation code label', 'Invitation code', false],
            'register_button' => ['Registration button', 'Continue to registration', false],
            'verify_message' => ['Email verification message', 'Verify your email address to check your status or use your invitation.', true],
            'verify_link' => ['Verify email link', 'Verify email', false],
            'redeem_button' => ['Redeem invitation button', 'Use invitation', false],
            'account_link' => ['Account link', 'My account', false],
            'support_link' => ['Support link', 'Support', false],
        ],
        'Application form' => [
            'application_heading' => ['Application heading', 'Apply for access', false],
            'application_email' => ['Application email label', 'Email address', false],
            'application_next_heading' => ['After applying heading', 'What happens next?', false],
            'application_next' => ['After applying explanation', 'The team will review your application. If approved, you will receive an invitation to register or sign in.', true],
            'application_help' => ['Application instructions', 'Only the review team can see your answers. Leave out passwords and payment details.', true],
            'application_button' => ['Application button', 'Send application', false],
            'application_sent' => ['Confirmation after submitting', 'If eligible, your application will be reviewed. Check your email for an invitation.', false],
            'application_changed' => ['Outdated form message', 'This form has changed. Refresh the page before continuing.', false],
            'application_error' => ['Application error message', 'We could not submit this application. Refresh the page and check the form.', false],
            'application_throttled' => ['Rate limit message', 'Please wait a few minutes before applying again.', false],
            'way_apply' => ['Way in, step 1', 'Apply', false],
            'way_answer' => ['Way in, step 2', 'We answer', false],
            'way_invitation' => ['Way in, step 3', 'Use your invitation', false],
            'way_shop' => ['Way in, step 4', 'Choose a product', false],
            'apply_full' => ['Applications full (all ordinary places taken)', 'All places are taken right now. Please check back later.', true],
        ],
        'Application and invitation status' => [
            'status_pending' => ['Pending review', 'Your access is awaiting review.', false],
            'status_invited' => ['Invited', 'Your invitation is ready. Use the latest code sent to your email.', false],
            'status_expired' => ['Expired', 'Your invitation has expired. Contact support for a new code.', false],
            'status_declined' => ['Declined', 'Your application was declined. Contact support if you need help.', false],
            'status_revoked' => ['Revoked', 'Your access has been withdrawn. Your services, invoices and support remain available.', false],
            'status_apply' => ['No decision, applications open', 'Apply for access or use an invitation code.', false],
            'status_invite' => ['No decision, invitations only', 'A direct invitation is required.', false],
            'registration_error' => ['Registration denied', 'Registration requires a valid shop invitation.', false],
            'discord_unknown' => ['Discord login without an account', 'There is no account with this Discord login yet. New here? Apply for access with the email address your Discord uses, or use the invitation code from your email. Already a customer? Sign in with your email and password, then connect Discord under Account.', true],
            'discord_apply' => ['Discord login without an account, applications open', 'There is no account with this Discord login yet. Apply here with the same email address. Once you are approved, press the Discord button again and your account is made, without a code. Already a customer? Sign in with your email and password, then connect Discord under Account.', true],
            'redeem_error' => ['Invitation rejected', 'This code could not be used. Check the email address, expiry and latest invitation.', false],
            'redeem_success' => ['Successful redemption', 'Shop access granted.', false],
            'status_lapsed' => ['Access ended (expired or released)', 'Your shop access has ended. Your services, invoices and support remain available.', false],
        ],
        'Paid access' => [
            'buy_link' => ['Buy access link on the portal', 'Buy access', false],
            'buy_heading' => ['Paid access page heading', 'Buy access', false],
            'buy_once_heading' => ['One-time access heading', 'One-time access', false],
            'buy_once_intro' => ['One-time access introduction', 'Get access to the shop for a one-time fee. This does not buy a product or subscription.', true],
            'buy_total' => ['Total label', 'Total', false],
            'buy_tax' => ['Tax line (:tax is the amount)', 'Of which tax: :tax', false],
            'buy_tax_later' => ['Tax note before sign-in', 'Tax for your country is shown after you sign in.', false],
            'buy_lifetime' => ['Validity: until withdrawn', 'Access lasts until it is withdrawn.', false],
            'buy_days' => ['Validity: limited (:days is the number)', 'Access lasts :days days from the confirmed payment.', false],
            'buy_button' => ['Continue to payment button', 'Continue to payment', false],
            'buy_item' => ['Invoice line of one-time access', 'Shop access', false],
            'buy_once_changed' => ['One-time offer changed or closed', 'The offer has changed or is no longer available. Check the amount and terms and confirm again.', false],
            'buy_products_heading' => ['Product access heading (when both are offered)', 'Access with a product', false],
            'buy_intro' => ['Product access introduction', 'Shop access starts after confirmed payment and lasts as long as your service.', true],
            'buy_service_full' => ['Service without a free place', 'No free place right now.', false],
            'buy_service_free' => ['Free places (:count is the number)', 'Free places: :count', false],
            'buy_service_open' => ['Service with unlimited places', 'Available', false],
            'buy_plan_once' => ['Plan paid once', 'One time', false],
            'buy_step_product' => ['Step 1', 'Product', false],
            'buy_step_account' => ['Step 2', 'Account', false],
            'buy_step_verify' => ['Step 3', 'Verify email', false],
            'buy_step_payment' => ['Step 4', 'Payment', false],
            'buy_change' => ['Change product link', 'Change product', false],
            'buy_choose' => ['Choose product button', 'Choose', false],
            'buy_chosen' => ['Your choice heading', 'Your choice', false],
            'buy_continue' => ['Continue to the product button', 'Continue to checkout', false],
            'buy_terms_accept' => ['Terms checkbox', 'I accept the terms above.', false],
            'buy_pending' => ['While a payment is open', 'Your place is held while you pay. The shop opens when the payment is confirmed.', true],
            'buy_resume' => ['Resume payment link', 'Continue your payment', false],
            'buy_signin' => ['Existing customers', 'Already a customer?', true],
            'buy_register_heading' => ['New customer heading', 'New customer', false],
            'buy_register_button' => ['Create account button', 'Create account', false],
            'buy_verify' => ['Verify before buying', 'Verify your email address before you buy access.', true],
            'buy_not_eligible' => ['Account cannot buy', 'This account cannot buy access. Contact support if you need help.', true],
            'buy_unavailable' => ['Paid access unavailable (off or full)', 'Paid access is not available right now.', false],
            'buy_full' => ['The chosen service filled up', 'This service has no free place any more. Choose another one or try again later.', false],
            'buy_changed' => ['Choice changed', 'Choose your product on the access page again and accept the current terms.', false],
            'buy_back' => ['Back to the access page link', 'Back', false],
            'buy_gateway' => ['Payment method not accepted', 'This payment method cannot be used for shop access. Choose another one.', false],
            'buy_no_credit' => ['Account credit refused', 'Shop access cannot be paid with account credit. Choose another payment method.', false],
        ],
    ];

    public static function defaults(): array
    {
        $texts = [];
        foreach (self::GROUPS as $fields) {
            foreach ($fields as $key => [, $default]) {
                $texts[$key] = $default;
            }
        }

        return $texts;
    }

    private static function row(): Builder
    {
        return DB::table('properties')->where('model_type', 'paywarr')->where('model_id', 0)->where('key', self::KEY);
    }

    /** The public view can always fall back to the central defaults. */
    public static function texts(): array
    {
        try {
            return self::read()['texts'];
        } catch (Throwable) {
            return self::defaults();
        }
    }

    /** @return array{version:int,texts:array<string,string>} */
    public static function read(bool $lock = false): array
    {
        $row = ($lock ? self::row()->lockForUpdate() : self::row())->first(['value']);
        if ($row === null) {
            return ['version' => 0, 'texts' => self::defaults()];
        }
        $data = json_decode((string) $row->value, true, 8, JSON_THROW_ON_ERROR);
        if (!is_array($data) || !is_int($data['version'] ?? null) || $data['version'] < 1 || !is_array($data['texts'] ?? null)) {
            throw new DomainException('Invalid portal copy.');
        }
        // Saving the form keeps every text, so an unchanged earlier default is on file; it was wrong for everyone without a code.
        if (($data['texts']['intro_signin'] ?? '') === 'Already have an account? Sign in with the email address that received your code.') {
            unset($data['texts']['intro_signin']);
        }

        return ['version' => $data['version'], 'texts' => self::validate(array_replace(self::defaults(), array_intersect_key($data['texts'], self::defaults())))];
    }

    private static function validate(array $texts): array
    {
        $result = [];
        foreach (self::GROUPS as $fields) {
            foreach ($fields as $key => [, , $multiline]) {
                $text = $texts[$key] ?? null;
                if (!is_string($text) || preg_match('//u', $text) !== 1 || strlen($text) > ($multiline ? 4000 : 800)
                    || (!$multiline && (trim($text) === '' || preg_match('/\R/u', $text)))) {
                    throw new DomainException('Invalid portal field: ' . $key);
                }
                $result[$key] = trim($text);
            }
        }
        if (count($texts) !== count($result)) {
            throw new DomainException('Unknown portal field.');
        }

        return $result;
    }

    public static function save(array $texts, int $version): void
    {
        if (!AdmissionSettings::canConfigure()) {
            throw new DomainException('Configuration denied.');
        }
        $texts = self::validate($texts);
        DB::transaction(function () use ($texts, $version): void {
            $current = self::read(true);
            if ($current['version'] !== $version) {
                throw new DomainException('Portal copy changed. Refresh and try again.');
            }
            $data = ['value' => json_encode(['version' => $version + 1, 'texts' => $texts], JSON_THROW_ON_ERROR), 'updated_at' => now()];
            if ($version === 0) {
                DB::table('properties')->insert($data + ['key' => self::KEY, 'model_type' => 'paywarr', 'model_id' => 0,
                    'name' => 'Shop portal copy', 'created_at' => now()]);
            } else {
                self::row()->update($data);
            }
            AdmissionSettings::audit('portal.copy', null, $version + 1);
        });
    }
}
