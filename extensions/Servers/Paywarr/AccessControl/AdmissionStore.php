<?php

declare(strict_types=1);

namespace Paymenter\Extensions\Servers\Paywarr\AccessControl;

use App\Models\User;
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
    public const MODE_KEY = 'shop_admission:mode';

    /**
     * Read the protected mode without a cache or fallback to ordinary settings.
     * Only a successful read of an absent row means public (existing installs).
     * Invalid, ambiguous or unreadable configuration fails closed.
     * AdmissionSettings writes this row with a permission and version check.
     */
    public function mode(): string
    {
        try {
            $row = DB::table('properties')->where('model_type', 'paywarr')->where('model_id', 0)
                ->where('key', self::MODE_KEY)->first(['value']);
            if ($row === null) {
                return 'public';
            }

            return match ($row->value) {
                '"public"' => 'public',
                '"application"' => 'application',
                '"invite"' => 'invite',
                default => 'unavailable',
            };
        } catch (\Throwable) {
            return 'unavailable';
        }
    }

    public static function key(string $email): string
    {
        return 'shop_admission:' . hash('sha256', AdmissionWorkflow::email($email));
    }

    /** The account-bound authority: one row per Paymenter user ID, written with each approval or revocation. */
    public static function userKey(int $userId): string
    {
        if ($userId < 1) {
            throw new DomainException('Invalid admission account.');
        }

        return 'shop_admission:user:' . $userId;
    }

    /** Proof tied to the newly registered native account, outside of customer-editable properties. */
    public function rememberRegistration(int $userId, string $digest): void
    {
        if (preg_match('/\A[a-f0-9]{64}\z/', $digest) !== 1) {
            throw new DomainException('Invalid invitation registration.');
        }
        DB::table('properties')->insert([
            'model_type' => 'paywarr', 'model_id' => 0, 'key' => self::registrationKey($userId),
            'name' => 'Shop invitation registration', 'value' => $digest, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function registrationDigest(int $userId): ?string
    {
        $digest = $this->registrationRow($userId)->value('value');

        return is_string($digest) ? $digest : null;
    }

    public function forgetRegistration(int $userId): void
    {
        $this->registrationRow($userId)->delete();
    }

    private function registrationRow(int $userId): Builder
    {
        return DB::table('properties')->where('model_type', 'paywarr')->where('model_id', 0)->where('key', self::registrationKey($userId));
    }

    private static function registrationKey(int $userId): string
    {
        if ($userId < 1) {
            throw new DomainException('Invalid admission account.');
        }

        return 'shop_admission:registration:' . $userId;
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

    /** Count only pending applications, not invitations or other review states. */
    public function pendingCount(): int
    {
        $query = DB::table('properties')->where('model_type', 'paywarr')->where('model_id', 0)
            ->where('name', 'Shop admission');
        // Both supported engines validate the protected JSON before extracting state.
        $state = DB::connection()->getDriverName() === 'sqlite'
            ? "json_extract(value, '$.state')"
            : "json_unquote(json_extract(value, '$.state'))";

        return $query->whereRaw("case when json_valid(value) then $state else null end = ?", ['pending'])->count();
    }

    /**
     * Bounded, newest-created-first administration list. Only identity and
     * decision metadata leave storage; use authorized inspect for answers.
     *
     * @return array{items: list<array>, next_cursor: int|null}
     */
    public function recent(?int $beforeId = null, int $limit = 25, ?string $state = null): array
    {
        if ($limit < 1 || $limit > 100 || ($beforeId !== null && $beforeId < 1)
            || ($state !== null && !in_array($state, ['pending', 'invited', 'approved', 'declined', 'revoked'], true))) {
            throw new DomainException('Invalid admission page.');
        }
        $query = DB::table('properties')->where('model_type', 'paywarr')->where('model_id', 0)
            ->where('name', 'Shop admission');
        if ($state !== null) {
            // As pendingCount: the engine extracts the state field from the protected JSON.
            $query->whereRaw((DB::connection()->getDriverName() === 'sqlite' ? "json_extract(value, '$.state')" : "json_unquote(json_extract(value, '$.state'))") . ' = ?', [$state]);
        }
        if ($beforeId !== null) {
            $query->where('id', '<', $beforeId);
        }

        $rows = $query->orderByDesc('id')->limit($limit + 1)->get(['id', 'key', 'value']);
        $items = [];
        $cursor = null;
        foreach ($rows as $row) {
            if (count($items) === $limit) {
                return ['items' => $items, 'next_cursor' => $cursor];
            }

            $record = json_decode((string) $row->value, true, 32, JSON_THROW_ON_ERROR);
            if (!is_array($record)) {
                throw new DomainException('Invalid admission record.');
            }
            self::validate($record);
            if ($row->key !== self::key($record['email'])) {
                throw new DomainException('Admission identity mismatch.');
            }

            $items[] = array_intersect_key($record, array_flip(['email', 'state', 'version', 'created_at', 'updated_at', 'user_id', 'expires_at']));
            $cursor = (int) $row->id;
        }

        return ['items' => $items, 'next_cursor' => null];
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

    /**
     * The admission of an authenticated account, from its user ID first: a
     * revoked account stays revoked whatever email it has now, and an approved
     * account whose email changed needs a new review ('pending'). Without an
     * account binding, the email's record decides (pending, invited, declined
     * or none); an approved record always has a binding. Read failures propagate.
     * With $lock (inside a purchase transaction) the account binding is read
     * FOR UPDATE, the lock replace() takes to approve or revoke, so a purchase
     * and a revocation of the same account are serialized.
     */
    public function forUser(int $userId, string $email, bool $lock = false): string
    {
        $binding = $this->binding($userId, $lock);
        if ($binding !== null && $binding['state'] === 'revoked') {
            return 'revoked';
        }
        if ($binding !== null && $binding['email_key'] !== self::key($email)) {
            return 'pending';
        }
        $record = $this->find($email);
        if ($record === null) {
            return 'none';
        }
        $admission = AdmissionWorkflow::admission($record, $userId, $email);

        return $admission === 'approved' && $binding === null ? 'pending' : $admission;
    }

    /** Explicit administrator maintenance, separate from ordinary invitation transitions. */
    public function maintain(string $email, int $version, string $action): void
    {
        if (!AdmissionSettings::canConfigure()) {
            throw new DomainException('Shop administration required.');
        }

        DB::transaction(function () use ($email, $version, $action): void {
            $record = $this->find($email);
            if ($record === null || $record['version'] !== $version || $version >= PHP_INT_MAX) {
                throw new DomainException('Refresh the record.');
            }
            $old = self::encode($record);
            $userId = $record['user_id'];
            $state = $record['state'];
            $record['version']++;
            if ($action === 'erase' && $record['answers'] !== [] && $state !== 'pending') {
                // Keep the decision timestamp, actor, identity and any unused invitation intact.
                $record['answers'] = [];
            } elseif ($action === 'reopen' && $userId === null && in_array($state, ['declined', 'revoked'], true)) {
                $record['state'] = 'pending';
                $record['actor'] = null;
                $record['updated_at'] = max(time(), $record['updated_at']);
            } elseif ($action === 'restore' && $state === 'revoked' && $userId !== null) {
                // Follow the same lock order as checkout and redemption.
                $user = User::query()->lockForUpdate()->find($userId);
                $binding = $this->binding($userId, true);
                if (!$user || !$user->hasVerifiedEmail() || AdmissionWorkflow::email($user->email) !== $record['email']
                    || $binding === null || $binding['state'] !== 'revoked' || $binding['email_key'] !== self::key($email)) {
                    throw new DomainException('Account identity needs review.');
                }
                $record['state'] = 'approved';
                $record['actor'] = (int) auth()->id();
                $record['updated_at'] = max(time(), $record['updated_at']);
                $value = json_encode(['user_id' => $userId, 'email_key' => $binding['email_key'],
                    'state' => 'approved', 'updated_at' => $record['updated_at']], JSON_THROW_ON_ERROR);
                if ($this->bindingRow($userId)->where('value', $binding['raw'])->update(['value' => $value, 'updated_at' => now()]) !== 1) {
                    throw new DomainException('Account binding changed.');
                }
                // A restored admission is a new grant in the pool it last held (a paid customer stays premium); its limit applies.
                $seats = new AdmissionSeats;
                $seats->grant($seats->lastPool(self::key($email)), self::key($email), $userId, 'restored', time());
            } elseif (in_array($action, ['release', 'renew'], true) && $state === 'approved' && $userId !== null) {
                // Same lock order as a purchase: the account, then its binding, then the place.
                User::query()->lockForUpdate()->find($userId);
                $this->binding($userId, true);
                $seats = new AdmissionSeats;
                $live = $seats->liveAny(self::key($email));
                if ($action === 'release' && $live !== null && $seats->status(self::key($email)) === null) {
                    // Ends the grant (frees its place) without revoking the decision; renew gives a new one.
                    $seats->release(self::key($email), 'staff', time());
                } elseif ($action === 'renew' && $live === null && $seats->status(self::key($email)) === 'expired') {
                    // A new place in the pool the customer last held, with that pool's current validity.
                    $seats->grant($seats->lastPool(self::key($email)), self::key($email), $userId, 'renewal', time());
                } else {
                    throw new DomainException('Unavailable action.');
                }
                $record['updated_at'] = max(time(), $record['updated_at']);
            } else {
                throw new DomainException('Unavailable action.');
            }
            if (!$this->swap($email, $old, self::encode($record))) {
                throw new DomainException('Record changed.');
            }
            AdmissionSettings::audit($action, $email, $record['version']);
        }, 3);
    }

    /**
     * A verified payment admits its own account (AdmissionPayments::settle):
     * record and account binding change together. An account already approved
     * for this address (an expired grant bought again) keeps its record.
     * False for a revoked or re-addressed account, a decline, or a changed record.
     */
    public function grantPurchase(string $email, int $userId, int $now): bool
    {
        return DB::transaction(function () use ($email, $userId, $now): bool {
            $binding = $this->binding($userId, true);
            $record = $this->find($email);
            if ($binding !== null) {
                return $binding['state'] === 'approved' && $binding['email_key'] === self::key($email)
                    && ($record['state'] ?? null) === 'approved' && $record['user_id'] === $userId;
            }
            try {
                $next = AdmissionWorkflow::purchase($record, $email, $userId, $now);
            } catch (DomainException) {
                return false;
            }
            $json = self::encode($next);
            if ($record === null) {
                DB::table('properties')->insert(['key' => self::key($email), 'model_type' => 'paywarr', 'model_id' => 0,
                    'name' => 'Shop admission', 'value' => $json, 'created_at' => now(), 'updated_at' => now()]);
            } elseif (!$this->swap($email, self::encode($record), $json)) {
                throw new StaleAdmission;
            }
            DB::table('properties')->insert(['key' => self::userKey($userId), 'model_type' => 'paywarr', 'model_id' => 0, 'name' => 'Shop admission account',
                'value' => json_encode(['user_id' => $userId, 'email_key' => self::key($email), 'state' => 'approved', 'updated_at' => $next['updated_at']], JSON_THROW_ON_ERROR),
                'created_at' => now(), 'updated_at' => now()]);
            AdmissionSettings::audit('purchase', $email, $next['version']);

            return true;
        });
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

        if ($next['user_id'] === null) {
            return $this->swap($expected['email'], $old, $new);
        }

        // Approval or revocation of an account: the record and the account binding change together, or neither does.
        try {
            return DB::transaction(function () use ($expected, $next, $old, $new): bool {
                $userId = $next['user_id'];
                $current = $this->binding($userId, true);
                $emailKey = self::key($next['email']);
                if ($next['state'] === 'approved' && $current !== null) {
                    throw new DomainException('Admission requires a separate review.');
                }
                if (!$this->swap($expected['email'], $old, $new)) {
                    return false;
                }
                $value = json_encode(['user_id' => $userId, 'email_key' => $emailKey, 'state' => $next['state'], 'updated_at' => $next['updated_at']], JSON_THROW_ON_ERROR);
                if ($current === null) {
                    DB::table('properties')->insert(['key' => self::userKey($userId), 'model_type' => 'paywarr', 'model_id' => 0,
                        'name' => 'Shop admission account', 'value' => $value, 'created_at' => now(), 'updated_at' => now()]);
                } elseif ($this->bindingRow($userId)->where('value', $current['raw'])->update(['value' => $value, 'updated_at' => now()]) !== 1) {
                    throw new StaleAdmission;
                }

                return true;
            });
        } catch (StaleAdmission|UniqueConstraintViolationException) {
            return false;
        }
    }

    /** @return array{user_id: int, email_key: string, state: string, updated_at: int, raw: string}|null */
    private function binding(int $userId, bool $lock = false): ?array
    {
        $query = $this->bindingRow($userId);
        $raw = ($lock ? $query->lockForUpdate() : $query)->value('value');
        if ($raw === null) {
            return null;
        }
        $binding = json_decode((string) $raw, true, 4, JSON_THROW_ON_ERROR);
        if (!is_array($binding) || ($binding['user_id'] ?? null) !== $userId || !is_string($binding['email_key'] ?? null)
            || preg_match('/\Ashop_admission:[a-f0-9]{64}\z/', $binding['email_key']) !== 1
            || !in_array($binding['state'] ?? null, ['approved', 'revoked'], true) || !is_int($binding['updated_at'] ?? null)) {
            throw new DomainException('Invalid admission account.');
        }

        return $binding + ['raw' => (string) $raw];
    }

    private function bindingRow(int $userId): Builder
    {
        return DB::table('properties')->where('model_type', 'paywarr')->where('model_id', 0)->where('key', self::userKey($userId));
    }

    private function swap(string $email, string $old, string $new): bool
    {
        return $this->row($email)->where('value', $old)->update([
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

/** @internal Rolls back a half-written approval or revocation. */
final class StaleAdmission extends \RuntimeException {}
