<?php

declare(strict_types=1);

namespace Paymenter\Extensions\Servers\Paywarr\AccessControl;

use Illuminate\Support\Facades\Mail;
use Illuminate\Mail\Message;
use Paymenter\Extensions\Servers\Paywarr\ShopGate;
use Throwable;

/**
 * The ordinary Paywarr mail history stores the full body. Deliver this
 * one-time code synchronously via Paymenter's mailer without body logging.
 */
final class AdmissionDelivery
{
    public static function send(string $email, string $action, ?string $code = null, ?int $expires = null): bool
    {
        try {
            $mailer = config('mail.default');
            if (config('settings.mail_disable') || in_array(config("mail.mailers.$mailer.transport"), ['log', 'array', 'failover', 'roundrobin'], true)) {
                return false;
            }
            $site = rtrim((string) config('app.url'), '/');
            if (parse_url($site, PHP_URL_SCHEME) !== 'https' || !parse_url($site, PHP_URL_HOST)) {
                return false;
            }
            $discord = (ShopGate::$extension?->signInWith() ?? 'email') !== 'email';
            $subject = match ($action) {
                'decline' => 'Your shop application',
                'revoke' => 'Shop access updated',
                'remind' => 'Your invitation to the shop expires soon',
                default => 'Your invitation to the shop',
            };
            $body = match ($action) {
                // Only a digest of the code is kept, so it cannot be sent again here.
                'remind' => "Your invitation is not used yet. It expires " . gmdate('Y-m-d H:i', $expires) . " UTC.\n\nVisit $site/shop-access and use this email address and the code from our invitation mail."
                    . ($discord ? " If your Discord uses this email address and you are new here, just press the Discord button on $site/login instead." : '')
                    . "\n\nCannot find the code? Contact us for a new one.",
                'decline' => 'Your application was not approved.',
                'revoke' => 'Your shop access or invitation has been withdrawn. You can still manage existing services and invoices.',
                default => "Visit $site/shop-access. If you have an account, sign in with this email address, verify it if necessary and redeem the code. Otherwise register with this address and code. Your invitation will be redeemed when you verify your email.\n\n"
                    . ($discord ? "New here, and your Discord uses this email address? Then just press the Discord button on $site/login. You do not need the code.\n\n" : '')
                    . $code . "\n\nExpires " . gmdate('Y-m-d H:i', $expires) . " UTC. This invitation allows shopping only. It does not create a subscription.",
            };

            return Mail::raw($body, static function (Message $message) use ($email, $subject): void {
                $message->to($email)->subject($subject);
            }) !== null;
        } catch (Throwable) {
            return false;
        }
    }
}
