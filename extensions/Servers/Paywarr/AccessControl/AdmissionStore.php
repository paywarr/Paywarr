<?php

declare(strict_types=1);

namespace Paymenter\Extensions\Servers\Wizarr\AccessControl;

use DomainException;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Internal storage adapter. No public routes or authorization are registered.
 * Uses Paymenter's existing unique (key, model_id, model_type) constraint.
 * Read failures propagate; they must never be treated as an absent admission.
 */
final class AdmissionStore
{
    public static function key(string $email): string
    {
        return 'shop_admission:' . hash('sha256', AdmissionWorkflow::email($email));
    }

    public static function encode(array $record): string
    {
        self::validate($record);
        $json = json_encode($record, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (strlen($json) > 60000) {
            throw new DomainException('Admission record exceeds storage limit.');
        }

        return $json;
    }

    public static function decode(string $json, string $email): array
    {
        $record = json_decode($json, true, 32, JSON_THROW_ON_ERROR);
        if (!is_array($record)) {
            throw new DomainException('Invalid admission record.');
        }
        self::validate($record);
        if ($record['email'] !== AdmissionWorkflow::email($email)) {
            throw new DomainException('Admission identity mismatch.');
        }

        return $record;
    }

    public function find(string $email): ?array
    {
        $row = $this->row($email)->first(['value']);

        return $row === null ? null : self::decode((string) $row->value, $email);
    }

    /** Returns false on a duplicate; never replaces an existing record. */
    public function create(array $record): bool
    {
        $json = self::encode($record);
        if ($record['version'] !== 1 || !in_array($record['state'], ['pending', 'invited'], true)) {
            throw new DomainException('Invalid initial admission.');
        }
        try {
            return DB::table('properties')->insert([
                'key' => self::key($record['email']), 'model_type' => 'paywarr', 'model_id' => 0,
                'name' => 'Shop admission', 'value' => $json, 'created_at' => now(), 'updated_at' => now(),
            ]);
        } catch (UniqueConstraintViolationException) {
            return false;
        }
    }

    /** Compare-and-swap: stale approval, redemption or revocation returns false. */
    public function replace(array $expected, array $next): bool
    {
        $old = self::encode($expected);
        $new = self::encode($next);
        $allowed = match ($expected['state']) {
            'pending' => ['invited', 'declined'],
            'invited' => ['invited', 'approved', 'revoked'],
            'approved' => ['revoked'],
            default => [],
        };
        if ($expected['email'] !== $next['email'] || $expected['answers'] !== $next['answers']
            || $expected['created_at'] !== $next['created_at'] || $next['updated_at'] < $expected['updated_at']
            || $expected['version'] >= PHP_INT_MAX || $next['version'] !== $expected['version'] + 1
            || !in_array($next['state'], $allowed, true)
            || ($expected['user_id'] !== null && $expected['user_id'] !== $next['user_id'])) {
            throw new DomainException('Invalid admission transition.');
        }

        return $this->row($expected['email'])->where('value', $old)->update([
            'value' => $new, 'updated_at' => now(),
        ]) === 1;
    }

    private function row(string $email): Builder
    {
        return DB::table('properties')->where('model_type', 'paywarr')->where('model_id', 0)->where('key', self::key($email));
    }

    private static function validate(array $record): void
    {
        $keys = ['email', 'answers', 'state', 'version', 'created_at', 'updated_at', 'actor', 'user_id', 'token_hash', 'expires_at'];
        if (count($record) !== count($keys) || array_diff($keys, array_keys($record)) !== []) {
            throw new DomainException('Invalid admission record fields.');
        }
        if (!is_string($record['email']) || !is_array($record['answers']) || !is_int($record['created_at'])
            || !is_int($record['updated_at']) || $record['updated_at'] < $record['created_at']
            || !is_int($record['version']) || $record['version'] < 1
            || !in_array($record['state'], ['pending', 'invited', 'approved', 'declined', 'revoked'], true)) {
            throw new DomainException('Invalid admission record.');
        }
        $initial = AdmissionWorkflow::apply('application', true, $record['email'], $record['answers'], $record['created_at']);
        if ($initial['email'] !== $record['email']) {
            throw new DomainException('Invalid admission email.');
        }
        $state = $record['state'];
        $actor = $record['actor'];
        $user = $record['user_id'];
        if (($state === 'pending' && $actor !== null) || ($state !== 'pending' && (!is_int($actor) || $actor < 1))
            || ($user !== null && (!is_int($user) || $user < 1 || !in_array($state, ['approved', 'revoked'], true)))
            || ($state === 'approved' && $user === null)) {
            throw new DomainException('Invalid admission ownership.');
        }
        if ($state === 'invited') {
            if (!is_string($record['token_hash']) || preg_match('/\A[a-f0-9]{64}\z/', $record['token_hash']) !== 1
                || !is_int($record['expires_at']) || $record['expires_at'] <= $record['updated_at']
                || $record['expires_at'] - $record['updated_at'] > 30 * 86400) {
                throw new DomainException('Invalid admission invitation.');
            }
        } elseif ($record['token_hash'] !== null || $record['expires_at'] !== null) {
            throw new DomainException('Unexpected admission invitation.');
        }
    }
}
