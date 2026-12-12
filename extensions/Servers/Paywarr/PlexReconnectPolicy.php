<?php

namespace Paymenter\Extensions\Servers\Wizarr;

final class PlexReconnectPolicy
{
    public static function sameMachine(string $original, string $candidate): bool
    {
        return trim($original) !== '' && trim($candidate) !== '' && hash_equals($original, $candidate);
    }

    public static function validFlow(array $flow, string $user, string $record, int $now): bool
    {
        $at = $flow['at'] ?? null;

        return $user !== '' && ($flow['user'] ?? null) === $user && ($flow['record'] ?? null) === $record
            && is_int($at) && $at <= $now && $now - $at < 900;
    }
}
