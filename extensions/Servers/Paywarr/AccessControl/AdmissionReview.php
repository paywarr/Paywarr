<?php

declare(strict_types=1);

namespace Paymenter\Extensions\Servers\Paywarr\AccessControl;

use App\Models\User;
use DomainException;
use Illuminate\Support\Facades\Auth;

/** Permission boundary for review operations. Delivery is handled by AdmissionActions. */
final class AdmissionReview
{
    public function __construct(private readonly AdmissionStore $store) {}

    /** Permission checked on every page; list results never include answers or token digests. */
    public function recent(?int $beforeId = null, int $limit = 25, ?string $state = null): array
    {
        self::actor();

        return $this->store->recent($beforeId, $limit, $state);
    }

    public function pendingCount(): int
    {
        self::actor();

        return $this->store->pendingCount();
    }

    /** Read access is separate from permission to approve or revoke. */
    public function inspect(string $email): ?array
    {
        self::actor();
        $record = $this->store->find($email);
        if ($record !== null) {
            unset($record['token_hash']);
        }

        return $record;
    }

    /**
     * Read the current mode from protected storage. Null expected version means
     * direct invite for a new identity only. Plain token is returned once after
     * persistence for delivery; never include it in logs or list views.
     *
     * @return array{token: string, expires_at: int, version: int}
     */
    public function issue(string $email, ?int $expectedVersion, int $days): array
    {
        $actor = self::actor('admin.users.create', 'admin.users.update');
        if ($days < 1 || $days > 30) {
            throw new DomainException('Invalid invitation duration.');
        }
        $current = $this->expected($email, $expectedVersion);
        $now = time();
        $token = bin2hex(random_bytes(32));
        $next = AdmissionWorkflow::invite($this->store->mode(), $current, $email, $actor, $token, $now, $now + $days * 86400);
        // The ordinary pool: a new invitation reserves a seat, a re-sent one keeps it; refused when full.
        (new AdmissionSeats)->reserveInvitation(AdmissionStore::key($email), $next['expires_at'], $now);
        $saved = $current === null ? $this->store->create($next) : $this->store->replace($current, $next);
        if (!$saved) {
            throw new DomainException('Admission changed. Refresh and review again.');
        }

        return ['token' => $token, 'expires_at' => $next['expires_at'], 'version' => $next['version']];
    }

    public function decline(string $email, int $expectedVersion): void
    {
        $this->decide($email, $expectedVersion, false);
    }

    public function revoke(string $email, int $expectedVersion): void
    {
        $this->decide($email, $expectedVersion, true);
    }

    private function decide(string $email, int $expectedVersion, bool $revoke): void
    {
        $actor = self::actor('admin.users.update');
        $current = $this->expected($email, $expectedVersion);
        if ($current === null) {
            throw new DomainException('Admission changed. Refresh and review again.');
        }
        $next = $revoke ? AdmissionWorkflow::revoke($current, $actor, time()) : AdmissionWorkflow::decline($current, $actor, time());
        if (!$this->store->replace($current, $next)) {
            throw new DomainException('Admission changed. Refresh and review again.');
        }
        if ($revoke) {
            (new AdmissionSeats)->release(AdmissionStore::key($email), 'revoked');
        }
    }

    private function expected(string $email, ?int $version): ?array
    {
        $current = $this->store->find($email);
        if (($current['version'] ?? null) !== $version || ($version !== null && $version < 1)) {
            throw new DomainException('Admission changed. Refresh and review again.');
        }

        return $current;
    }

    private static function actor(string ...$permissions): int
    {
        $user = Auth::user();
        if (!$user instanceof User || (int) $user->id < 1 || session()->has('impersonating')) {
            throw new DomainException('Admission review is not permitted.');
        }
        foreach (['admin.users.viewAny', ...$permissions] as $permission) {
            if (!$user->hasPermission($permission)) {
                throw new DomainException('Admission review is not permitted.');
            }
        }

        return (int) $user->id;
    }
}
