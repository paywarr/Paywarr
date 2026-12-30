<?php

declare(strict_types=1);

namespace Paymenter\Extensions\Servers\Paywarr\ServiceEngine;

use InvalidArgumentException;

/**
 * Pure, opt-in foundation: decisions only, no database, provider or payment writes.
 * A future coordinator must atomically reserve operations and verify ownership.
 */
final class OperationPolicy
{
    /** A local operation identity, not proof of provider-side idempotency. */
    public static function key(int $service, string $kind, int $generation, string $connection, string $grant): string
    {
        if ($service < 1 || $generation < 1
            || !in_array($kind, ['provision', 'suspend', 'resume', 'terminate', 'upgrade', 'reconcile'], true)
            || preg_match('/\A[a-f0-9]{64}\z/', $connection) !== 1
            || preg_match('/\A[A-Za-z0-9._:-]{0,128}\z/', $grant) !== 1) {
            throw new InvalidArgumentException('Invalid service operation identity.');
        }

        return hash('sha256', json_encode([1, $service, $kind, $generation, $connection, $grant], JSON_THROW_ON_ERROR));
    }

    /** Evaluate one row only; target-wide conflicts must be checked by the coordinator. */
    public static function dispatchDecision(string $state, int $operationGeneration, ?int $currentGeneration, ?bool $authorized): string
    {
        if ($operationGeneration < 1 || ($currentGeneration !== null && $currentGeneration < 1)) {
            throw new InvalidArgumentException('Invalid service operation generation.');
        }
        if (in_array($state, ['succeeded', 'permanent_failure', 'superseded'], true)) {
            return 'no_op';
        }
        if ($state === 'running') {
            return 'wait';
        }
        if ($state === 'manual_review') {
            return 'hold';
        }
        if (!in_array($state, ['pending', 'retryable_failure'], true)) {
            throw new InvalidArgumentException('Invalid service operation state.');
        }
        if ($currentGeneration === null || $operationGeneration > $currentGeneration) {
            return 'hold';
        }
        if ($operationGeneration < $currentGeneration) {
            return 'supersede';
        }

        return $authorized === true ? 'start' : 'hold';
    }

    /** Success is operation-specific (an invitation is not a redeemed account). */
    public static function recordOutcome(string $state, string $evidence): string
    {
        if ($state !== 'running') {
            throw new InvalidArgumentException('Only a running operation accepts a provider outcome.');
        }

        return match ($evidence) {
            'confirmed_success' => 'succeeded',
            'confirmed_no_effect_retryable' => 'retryable_failure',
            'confirmed_no_effect_permanent' => 'permanent_failure',
            'unknown' => 'manual_review',
            default => throw new InvalidArgumentException('Invalid provider outcome evidence.'),
        };
    }

    public static function recoverInterrupted(string $state): string
    {
        return self::recordOutcome($state, 'unknown');
    }
}
