<?php

declare(strict_types=1);

namespace Paymenter\Extensions\Servers\Paywarr\AccessControl;

use DomainException;
use Illuminate\Database\Connection;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Seat capacity for shop admission (issue #151): an ordinary pool (invitations
 * and approvals), a premium pool (Product Access) and a one-time pool
 * (One-time Access), each with an optional
 * limit (null = unlimited, 0 = no new seats) and an optional validity.
 *
 * The admission record and account binding (AdmissionStore) stay the authority
 * for who is admitted. A seat only counts capacity and keeps the terms of a
 * grant: its expiry. Every allocation runs in a transaction that first writes
 * the pool's row, which serializes allocations on MariaDB (row lock) and
 * SQLite (database write lock), then counts and inserts. The database also
 * keeps one live seat per identity (unique live_identity).
 *
 * Lowering a limit never releases anybody: it only refuses new seats.
 */
final class AdmissionSeats
{
    public const POOLS = ['ordinary', 'premium', 'onetime'];

    /** Pools whose places are paid for: settled by AdmissionPayments. */
    public const PAID = ['premium', 'onetime'];

    public const LABELS = ['ordinary' => 'Ordinary', 'premium' => 'Premium', 'onetime' => 'One-time'];

    public const BACKFILLED = 'shop_admission:seats-backfilled';

    public function __construct(private readonly ?string $connection = null) {}

    /** @return Connection */
    private function db()
    {
        return DB::connection($this->connection);
    }

    /** @return Builder */
    private function seats()
    {
        return $this->db()->table('paywarr_admission_seats');
    }

    /** @return array<string, array{capacity: ?int, validity_days: ?int, version: int}> */
    public function pools(): array
    {
        $pools = [];
        foreach ($this->db()->table('paywarr_admission_pools')->whereIn('pool', self::POOLS)->get() as $row) {
            $pools[$row->pool] = ['capacity' => $row->capacity === null ? null : (int) $row->capacity,
                'validity_days' => $row->validity_days === null ? null : (int) $row->validity_days, 'version' => (int) $row->version];
        }
        if (!isset($pools['ordinary'], $pools['premium'])) {
            throw new DomainException('Admission pools unavailable.');
        }

        return $pools;
    }

    /**
     * Seats in use: active grants that have not expired and reservations.
     * An unused invitation stops counting when its code expires; a payment
     * attempt counts until AdmissionPayments has settled or released it under
     * the pool lock, so a free place shown here can really be allocated.
     */
    public function occupancy(string $pool, ?int $now = null): array
    {
        $now ??= time();
        $active = $this->seats()->where('pool', $pool)->where('state', 'active')
            ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', $now))->count();
        $reserved = $this->seats()->where('pool', $pool)->where('state', 'reserved')
            ->where(fn ($q) => $q->whereNotNull('invoice_id')->orWhereNull('reserved_until')->orWhere('reserved_until', '>', $now))->count();

        return ['active' => $active, 'reserved' => $reserved];
    }

    /** Free seats in $pool: null when unlimited. */
    public function available(string $pool, ?int $now = null): ?int
    {
        $pools = $this->pools();
        if (!isset($pools[$pool])) {
            throw new DomainException('Unknown pool.');
        }
        $capacity = $pools[$pool]['capacity'];
        if ($capacity === null) {
            return null;
        }
        $used = array_sum($this->occupancy($pool, $now));

        return max(0, $capacity - $used);
    }

    /** True when $pool can take one more seat now (what the portal shows; every allocation checks again). */
    public function hasRoom(string $pool): bool
    {
        $free = $this->available($pool);

        return $free === null || $free > 0;
    }

    /**
     * The live (reserved or active) seat of an identity in $scope: '' for an
     * ordinary or one-time-fee place, 'service:<server id>' for a place bought
     * with a product of that service (Premium Access V2).
     */
    public function live(string $identity, string $scope = ''): ?object
    {
        return $this->seats()->where('live_identity', $identity)->where('scope', $scope)->first();
    }

    /** Any live seat of an identity, whatever its scope. */
    public function liveAny(string $identity): ?object
    {
        return $this->seats()->where('live_identity', $identity)->orderBy('id')->first();
    }

    /** The scope of a service's places. */
    public static function scope(int $serverId): string
    {
        return 'service:' . $serverId;
    }

    /** Live places of $scope (a service): active grants and open payment attempts. */
    public function occupancyScope(string $scope, ?int $now = null): int
    {
        $now ??= time();

        return $this->seats()->where('scope', $scope)->whereNotNull('live_identity')
            ->where(fn ($q) => $q->where('state', 'reserved')->orWhere(fn ($q) => $q->where('state', 'active')
                ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', $now))))->count();
    }

    /**
     * The terms of an admitted identity: null when it may use the shop, else
     * 'expired' (its grant ran out or was released). An identity that has
     * never had a seat (approved before capacity existed) keeps its access.
     */
    public function status(string $identity, ?int $now = null): ?string
    {
        $now ??= time();
        $rows = $this->seats()->where('identity', $identity);
        if (!(clone $rows)->exists()) {
            return null;
        }
        $current = (clone $rows)->where('state', 'active')
            ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', $now))->exists();

        return $current ? null : 'expired';
    }

    /**
     * An ordinary seat for an invitation: a direct invitation, the approval of
     * a pending application or a re-sent code. A re-sent code keeps its seat.
     */
    public function reserveInvitation(string $identity, int $until, int $now): void
    {
        $this->allocate('ordinary', function () use ($identity, $until, $now): void {
            $live = $this->live($identity);
            if ($live !== null) {
                if ($live->pool !== 'ordinary' || $live->state !== 'reserved' || $live->invoice_id !== null) {
                    throw new DomainException('This identity already holds a seat.');
                }
                $this->seats()->where('id', $live->id)->update(['reserved_until' => max($until, (int) $live->reserved_until)] + $this->touch());

                return;
            }
            $this->insert($identity, null, 'ordinary', 'reserved', 'invitation', $now, ['reserved_until' => $until]);
        }, $now);
    }

    /**
     * Redemption: the invitation's reserved seat becomes the account's grant.
     * Only that seat: a code whose place was released (expired or revoked)
     * never takes a new place on its own.
     */
    public function activateInvitation(string $identity, int $userId, int $now): void
    {
        $this->allocate('ordinary', function () use ($identity, $userId, $now): void {
            $live = $this->live($identity);
            if ($live === null || $live->pool !== 'ordinary' || $live->state !== 'reserved' || $live->invoice_id !== null
                || ($live->reserved_until !== null && (int) $live->reserved_until <= $now)) {
                throw new DomainException('This invitation no longer holds a place.');
            }
            $this->seats()->where('id', $live->id)->update($this->grantTerms('ordinary', $now) + ['state' => 'active', 'user_id' => $userId, 'reserved_until' => null] + $this->touch());
            $this->audit('seat.grant.ordinary', $identity);
        }, $now);
    }

    /**
     * A grant made directly by staff (keeping an existing customer, restoring,
     * renewing) in $pool: capacity applies, and a paid customer stays premium.
     */
    public function grant(string $pool, string $identity, int $userId, string $source, int $now): void
    {
        $this->allocate($pool, function () use ($pool, $identity, $userId, $source, $now): void {
            if ($this->live($identity) !== null) {
                throw new DomainException('This identity already holds a seat.');
            }
            $this->insert($identity, $userId, $pool, 'active', $source, $now, $this->grantTerms($pool, $now));
        }, $now);
    }

    /** The pool an identity last held a place in (ordinary when it never had one). */
    public function lastPool(string $identity): string
    {
        return (string) ($this->seats()->where('identity', $identity)->orderByDesc('id')->value('pool') ?? 'ordinary');
    }

    /** Releases every live seat of $identity (revocation, staff release): all its services too. */
    public function release(string $identity, string $reason, ?int $now = null): bool
    {
        $now ??= time();
        $done = $this->seats()->where('live_identity', $identity)
            ->update(['state' => 'released', 'live_identity' => null, 'released_at' => $now, 'release_reason' => $reason] + $this->touch()) >= 1;
        if ($done) {
            $this->audit('seat.release.' . $reason, $identity);
        }

        return $done;
    }

    /**
     * Staff release one exact place, as they saw it ($version): an active
     * grant. Unused invitations are withdrawn with Revoke (which also
     * invalidates the code) and open payments end by their hold or a refund.
     * Takes the account's lock first, like a purchase, so a checkout that
     * already passed the admission check finishes before the place ends.
     */
    public function releaseExact(int $seatId, int $version, string $reason = 'staff'): void
    {
        if (!AdmissionSettings::canConfigure()) {
            throw new DomainException('Permission required.');
        }
        $this->db()->transaction(function () use ($seatId, $version, $reason): void {
            $seat = $this->seats()->where('id', $seatId)->first();
            if ($seat === null || $seat->user_id === null) {
                throw new DomainException('Refresh: this place changed.');
            }
            \App\Models\User::query()->lockForUpdate()->find((int) $seat->user_id);
            $this->db()->table('properties')->where('model_type', 'paywarr')->where('model_id', 0)
                ->where('key', AdmissionStore::userKey((int) $seat->user_id))->lockForUpdate()->first();
            $now = time();
            $changed = $this->seats()->where('id', $seatId)->where('version', $version)->where('state', 'active')->whereNotNull('live_identity')
                ->update(['state' => 'released', 'live_identity' => null, 'released_at' => $now, 'release_reason' => $reason] + $this->touch());
            if ($changed !== 1) {
                throw new DomainException('Refresh: this place changed.');
            }
            $this->audit('seat.release.' . $reason, (string) $seat->identity, $version + 1);
        });
    }

    /** Columns every change of a seat writes: the optimistic version staff actions compare. */
    public function touch(): array
    {
        return ['version' => $this->db()->raw('version + 1'), 'updated_at' => now()];
    }

    /**
     * Runs $allocation with $pool locked, after releasing lapsed seats and the
     * one-time backfill; refuses when the pool is full. $allocation inserts or
     * converts at most one seat.
     */
    public function allocate(string $pool, callable $allocation, ?int $now = null, bool $checkRoom = true): mixed
    {
        $now ??= time();

        return $this->db()->transaction(function () use ($pool, $allocation, $now, $checkRoom) {
            // First statement: a write to the pool row. MariaDB locks the row; SQLite takes its write lock.
            if ($this->db()->table('paywarr_admission_pools')->where('pool', $pool)->update(['allocations' => $this->db()->raw('allocations + 1')]) !== 1) {
                throw new DomainException('Admission pools unavailable.');
            }
            $this->backfill($now);
            $this->releaseLapsed($now);
            $before = array_sum($this->occupancy($pool, $now));
            $capacity = $this->pools()[$pool]['capacity'];
            $result = $allocation();
            $after = array_sum($this->occupancy($pool, $now));
            if ($checkRoom && $capacity !== null && $after > $before && $after > $capacity) {
                throw new PoolFull;
            }

            return $result;
        });
    }

    /**
     * Unused invitations and expired grants give their seats back. Payment
     * attempts are settled or released by AdmissionPayments, never here.
     */
    public function releaseLapsed(int $now): int
    {
        $released = 0;
        foreach (['unused' => $this->seats()->where('state', 'reserved')->whereNull('invoice_id')->where('reserved_until', '<=', $now),
            'expired' => $this->seats()->where('state', 'active')->whereNotNull('expires_at')->where('expires_at', '<=', $now)] as $reason => $query) {
            foreach ((clone $query)->pluck('identity') as $identity) {
                $this->audit('seat.release.' . $reason, (string) $identity);
            }
            $released += $query->update(['state' => 'released', 'live_identity' => null, 'released_at' => $now, 'release_reason' => $reason] + $this->touch());
        }

        return $released;
    }

    /**
     * Once, at the first allocation after the upgrade: every approved account
     * takes an ordinary seat (even beyond a newly set limit) and every open
     * invitation keeps one reserved. Nobody loses access.
     */
    public function backfill(int $now): int
    {
        $marker = $this->db()->table('properties')->where('model_type', 'paywarr')->where('model_id', 0)->where('key', self::BACKFILLED);
        if ($marker->exists()) {
            return 0;
        }
        $added = 0;
        $rows = $this->db()->table('properties')->where('model_type', 'paywarr')->where('model_id', 0)
            ->whereIn('name', ['Shop admission account', 'Shop admission'])->orderBy('id')->get(['key', 'name', 'value']);
        foreach ($rows as $row) {
            $value = json_decode((string) $row->value, true);
            if (!is_array($value)) {
                throw new DomainException('Invalid admission storage.');
            }
            if ($row->name === 'Shop admission account' && ($value['state'] ?? null) === 'approved' && is_string($value['email_key'] ?? null)) {
                $identity = $value['email_key'];
                $grant = ['user_id' => (int) $value['user_id'], 'state' => 'active', 'granted_at' => (int) ($value['updated_at'] ?? $now)];
            } elseif ($row->name === 'Shop admission' && ($value['state'] ?? null) === 'invited' && (int) ($value['expires_at'] ?? 0) > $now) {
                $identity = (string) $row->key;
                $grant = ['user_id' => null, 'state' => 'reserved', 'reserved_until' => (int) $value['expires_at']];
            } else {
                continue;
            }
            if ($this->seats()->where('identity', $identity)->exists()) {
                continue;
            }
            $this->seats()->insert($grant + ['identity' => $identity, 'live_identity' => $identity, 'pool' => 'ordinary',
                'source' => 'grandfathered', 'created_at' => now(), 'updated_at' => now()]);
            $added++;
        }
        $this->db()->table('properties')->insert(['key' => self::BACKFILLED, 'model_type' => 'paywarr', 'model_id' => 0,
            'name' => 'Shop admission seats', 'value' => json_encode(['at' => $now, 'seats' => $added]), 'created_at' => now(), 'updated_at' => now()]);

        return $added;
    }

    /** granted_at and expires_at from the pool's current validity; later changes don't move existing grants. */
    public function grantTerms(string $pool, int $now): array
    {
        $days = $this->pools()[$pool]['validity_days'];

        return ['granted_at' => $now, 'expires_at' => $days === null ? null : $now + $days * 86400];
    }

    public function insert(string $identity, ?int $userId, string $pool, string $state, string $source, int $now, array $extra = []): int
    {
        $id = (int) $this->seats()->insertGetId($extra + ['identity' => $identity, 'live_identity' => $identity, 'user_id' => $userId,
            'pool' => $pool, 'state' => $state, 'source' => $source, 'created_at' => now(), 'updated_at' => now()]);
        $this->audit('seat.' . $state . '.' . $pool, $identity);

        return $id;
    }

    /**
     * Staff change a pool: limit and validity, with an optimistic version.
     * Lowering a limit below its occupancy only stops new seats.
     */
    public function configure(string $pool, ?int $capacity, ?int $validityDays, int $version): void
    {
        if (!AdmissionSettings::canConfigure() || !in_array($pool, self::POOLS, true)
            || ($capacity !== null && ($capacity < 0 || $capacity > 1000000))
            || ($validityDays !== null && ($validityDays < 1 || $validityDays > 36500))) {
            throw new DomainException('Invalid pool settings.');
        }
        $this->db()->transaction(function () use ($pool, $capacity, $validityDays, $version): void {
            $changed = $this->db()->table('paywarr_admission_pools')->where('pool', $pool)->where('version', $version)
                ->update(['capacity' => $capacity, 'validity_days' => $validityDays, 'version' => $version + 1, 'updated_at' => now()]);
            if ($changed !== 1) {
                throw new DomainException('Pool settings changed. Refresh and try again.');
            }
            // Under the pool's lock: existing customers take their places before a first limit can refuse anyone.
            $this->backfill(time());
            $this->audit('pool.' . $pool . '.' . ($capacity ?? 'unlimited') . '.' . ($validityDays ?? 'lifetime'), null, $version + 1);
        });
    }

    /** Decision metadata only: the identity digest, never an address or code. On the allocation's own connection. */
    public function audit(string $action, ?string $identity, int $version = 0): void
    {
        $this->db()->table('properties')->insert([
            'key' => 'shop_admission:audit:' . bin2hex(random_bytes(16)), 'model_type' => 'paywarr', 'model_id' => 0,
            'name' => 'Shop access event', 'created_at' => now(), 'updated_at' => now(),
            'value' => json_encode(['action' => $action, 'actor' => Auth::id(), 'record' => $identity, 'version' => $version, 'at' => time()], JSON_THROW_ON_ERROR),
        ]);
    }
}
