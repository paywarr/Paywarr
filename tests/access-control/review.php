<?php

declare(strict_types=1);

namespace App\Models {
    final class User
    {
        public function __construct(public int $id, public array $permissions) {}
        public function hasPermission(string $permission): bool { return in_array($permission, $this->permissions, true); }
    }
}

namespace Illuminate\Support\Facades {
    final class Auth
    {
        public static ?\App\Models\User $actor = null;
        public static function user(): ?\App\Models\User { return self::$actor; }
    }
}

namespace Paymenter\Extensions\Servers\Wizarr\AccessControl {
    // In-memory boundary double; actual persistence is verified by the DB matrix.
    final class AdmissionStore
    {
        public array $rows = [];
        public bool $conflict = false;
        public function find(string $email): ?array { return $this->rows[AdmissionWorkflow::email($email)] ?? null; }
        public function create(array $record): bool
        {
            if ($this->conflict || $this->find($record['email']) !== null) { return false; }
            $this->rows[$record['email']] = $record;
            return true;
        }
        public function replace(array $expected, array $next): bool
        {
            if ($this->conflict || $this->find($expected['email']) !== $expected) { return false; }
            $this->rows[$next['email']] = $next;
            return true;
        }
    }
}

namespace {
    use App\Models\User;
    use Illuminate\Support\Facades\Auth;
    use Paymenter\Extensions\Servers\Wizarr\AccessControl\AdmissionReview;
    use Paymenter\Extensions\Servers\Wizarr\AccessControl\AdmissionStore;
    use Paymenter\Extensions\Servers\Wizarr\AccessControl\AdmissionWorkflow;

    require __DIR__ . '/../../extensions/Servers/Paywarr/AccessControl/AdmissionWorkflow.php';
    require __DIR__ . '/../../extensions/Servers/Paywarr/AccessControl/AdmissionReview.php';

    function denied(callable $fn): void
    {
        try { $fn(); } catch (\DomainException) { return; }
        throw new \RuntimeException('Expected review to be refused');
    }
    function checkReview(bool $condition, string $message): void
    {
        if (!$condition) { throw new \RuntimeException($message); }
    }

    $store = new AdmissionStore;
    $review = new AdmissionReview($store);
    $email = 'member@example.com';
    $view = 'admin.users.viewAny';
    $create = 'admin.users.create';
    $update = 'admin.users.update';
    foreach ([null, new User(1, []), new User(2, [$view]), new User(3, [$create, $update])] as $actor) {
        Auth::$actor = $actor;
        denied(fn () => $review->issue('application', $email, null, 7));
    }
    checkReview($store->rows === [], 'unauthorized issuance must not write');
    Auth::$actor = new User(9, [$view, $create, $update]);
    $issued = $review->issue('application', $email, null, 7);
    checkReview(preg_match('/\A[a-f0-9]{64}\z/', $issued['token']) === 1, 'trusted random token');
    $row = $store->find($email);
    checkReview($row['actor'] === 9 && $row['token_hash'] === hash('sha256', $issued['token']), 'server actor and digest persisted');
    checkReview(!array_key_exists('token_hash', $review->inspect($email)), 'review output excludes token digest');
    denied(fn () => $review->issue('application', $email, null, 7));
    denied(fn () => $review->issue('application', $email, 0, 7));
    denied(fn () => $review->issue('application', $email, 1, 31));
    $store->conflict = true;
    denied(fn () => $review->issue('application', $email, 1, 7));
    checkReview($store->find($email) === $row, 'conflict returns no new token and preserves record');
    $store->conflict = false;
    $reissued = $review->issue('invite', $email, 1, 7);
    checkReview($issued['token'] !== $reissued['token'], 'replacement token is fresh');
    denied(fn () => $review->revoke($email, 1));
    $review->revoke($email, 2);
    checkReview($store->find($email)['state'] === 'revoked', 'current version revoked');
    denied(fn () => $review->issue('application', $email, 3, 7));
    $second = 'applicant@example.com';
    $store->create(AdmissionWorkflow::apply('application', true, $second, ['Why?' => 'Join'], time()));
    Auth::$actor = new User(10, [$view]);
    checkReview($review->inspect($second)['answers'] === ['Why?' => 'Join'], 'authorized review read');
    denied(fn () => $review->decline($second, 1));
    Auth::$actor = new User(11, [$view, $update]);
    $review->decline($second, 1);
    checkReview($store->find($second)['state'] === 'declined', 'decline uses existing permission');
    Auth::$actor = null;
    denied(fn () => $review->inspect($second));
    echo "Access Control admin review checks passed.\n";
}
