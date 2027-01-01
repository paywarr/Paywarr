<?php

declare(strict_types=1);

namespace Paymenter\Extensions\Servers\Paywarr\AccessControl;

use App\Models\User;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;

/** Trusted review operations for the Filament page. */
final class AdmissionActions
{
    public static function review(): AdmissionReview
    {
        return new AdmissionReview(new AdmissionStore);
    }

    private static function mailKey(): string
    {
        return 'paywarr-admission-mail:' . auth()->id();
    }

    /** This staff member has sent as many decisions as one minute allows. */
    public static function busy(): bool
    {
        return RateLimiter::tooManyAttempts(self::mailKey(), 30);
    }

    /** Returns the mail transport result only after the decision commits. */
    public static function decide(string $action, string $email, ?int $version, int $days = 7): bool
    {
        $email = AdmissionWorkflow::email($email);
        if (!in_array($action, ['invite', 'approve', 'resend', 'decline', 'revoke'], true)) {
            throw new DomainException('Unknown action.');
        }
        $review = self::review();
        $review->inspect($email);
        // A busy mail queue must never prevent an emergency revocation.
        if ($action !== 'revoke') {
            if (self::busy()) {
                throw new DomainException('Too many decisions.');
            }
            RateLimiter::hit(self::mailKey(), 60);
        }
        $issued = DB::transaction(function () use ($review, $action, $email, $version, $days): ?array {
            $current = $review->inspect($email);
            if (($current['version'] ?? null) !== $version || !match ($action) {
                'invite' => $current === null,
                'approve', 'decline' => ($current['state'] ?? '') === 'pending',
                'resend' => ($current['state'] ?? '') === 'invited',
                'revoke' => in_array($current['state'] ?? '', ['approved', 'invited'], true),
            }) {
                throw new DomainException('Refresh and review the current decision.');
            }
            $issued = null;
            if ($action === 'decline' && $version !== null) {
                $review->decline($email, $version);
            } elseif ($action === 'revoke' && $version !== null) {
                $review->revoke($email, $version);
            } else {
                $issued = $review->issue($email, $version, $days);
            }
            AdmissionSettings::audit($action, $email, ($version ?? 0) + 1);

            return $issued;
        }, 3);

        return AdmissionDelivery::send($email, $action, $issued['token'] ?? null, $issued['expires_at'] ?? null);
    }

    /** Explicitly retain a verified existing account by ID after staff preview. */
    public static function retain(int $userId, string $expectedEmail): void
    {
        if (!AdmissionSettings::canConfigure()) {
            throw new DomainException('Permission required.');
        }

        DB::transaction(function () use ($userId, $expectedEmail): void {
            $user = User::query()->lockForUpdate()->findOrFail($userId);
            $email = AdmissionWorkflow::email($user->email);
            $store = new AdmissionStore;
            if (!$user->hasVerifiedEmail() || $email !== $expectedEmail || $store->forUser($userId, $email) !== 'none'
                || $store->find($email) !== null) {
                throw new DomainException('Account needs manual review.');
            }
            $invite = self::review()->issue($email, null, 1);
            $record = (new AdmissionStore)->find($email);
            (new AdmissionSeats)->activateInvitation(AdmissionStore::key($email), $userId, time());
            if ($record === null || !$store->replace($record, AdmissionWorkflow::redeem($record, $email, $userId, true, $invite['token'], time()))) {
                throw new DomainException('Account changed.');
            }
            AdmissionSettings::audit('retain', $email, 2);
        }, 3);
    }
}
