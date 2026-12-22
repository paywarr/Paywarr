<?php

declare(strict_types=1);

namespace App\Models {
    final class User
    {
        public function __construct(public int $id, public string $email, public ?int $role_id = null, public ?string $email_verified_at = '2026-01-01', public array $permissions = []) {}
        public function hasVerifiedEmail(): bool { return $this->email_verified_at !== null; }
        public function hasPermission(string $permission): bool { return $this->role_id !== null && (in_array('*', $this->permissions, true) || in_array($permission, $this->permissions, true)); }
    }
}

namespace Illuminate\Support\Facades {
    // Seat rows of an admitted identity (issue #151): 'none' (approved before capacity), 'active' or 'expired'.
    final class DB
    {
        public static string $seat = 'none';

        public static function connection(?string $name = null): object
        {
            return new class {
                public function table(string $table): object
                {
                    return new class {
                        private bool $active = false;
                        public function where($column, ...$args): static { $this->active = $this->active || $column === 'state'; return $this; }
                        public function exists(): bool { return DB::$seat !== 'none' && (!$this->active || DB::$seat === 'active'); }
                    };
                }
            };
        }
    }
}

namespace Paymenter\Extensions\Servers\Paywarr\AccessControl {
    // Boundary double: the real mode()/forUser() run on SQLite and MariaDB (integration/enforce.php).
    final class AdmissionStore
    {
        public static function key(string $email): string { return 'shop_admission:' . hash('sha256', $email); }
        public string $mode = 'public';
        public array $admission = [];
        public bool $broken = false;
        public array $reads = [];
        public function mode(): string { return $this->mode; }
        public array $locked = [];
        public function forUser(int $userId, string $email, bool $lock = false): string
        {
            $this->reads[] = $userId;
            $this->locked[] = $lock;
            if ($this->broken) {
                throw new \RuntimeException('database gone');
            }

            return $this->admission[$userId] ?? 'none';
        }
    }
}

namespace {
    use App\Models\User;
    use Paymenter\Extensions\Servers\Paywarr\AccessControl\AdmissionStore;
    use Paymenter\Extensions\Servers\Paywarr\AccessControl\StorefrontAccess;

    require __DIR__ . '/../../extensions/Servers/Paywarr/AccessControl/ShopAdmission.php';
    require __DIR__ . '/../../extensions/Servers/Paywarr/AccessControl/StorefrontAccess.php';
    require __DIR__ . '/../../extensions/Servers/Paywarr/AccessControl/AdmissionSeats.php';

    $passed = 0;
    $same = function (mixed $expected, mixed $actual, string $what) use (&$passed): void {
        if ($expected !== $actual) {
            fwrite(STDERR, "FAIL $what: expected " . var_export($expected, true) . ', got ' . var_export($actual, true) . "\n");
            exit(1);
        }
        $passed++;
    };

    $store = new AdmissionStore;
    $access = new StorefrontAccess($store);
    $customer = new User(5, 'member@example.com');
    $other = new User(6, 'friend@example.com');
    $staff = new User(1, 'admin@example.com', 1, '2026-01-01', ['*']);
    $support = new User(8, 'support@example.com', 2, '2026-01-01', ['admin.tickets.view']);
    $seller = new User(9, 'seller@example.com', 3, '2026-01-01', ['admin.services.update']);
    $unverified = new User(7, 'new@example.com', null, null);

    // Public: nothing changes, and admission is not even read.
    $same('allow', $access->decide(null), 'public: guests see the shop');
    $same('allow', $access->decide($customer), 'public: customers see the shop');
    $same(null, $access->purchaseRefusal($customer, null), 'public: customers buy');
    $same([], $store->reads, 'public: no admission read');

    foreach (['application' => 'apply', 'invite' => 'invite_required'] as $mode => $entry) {
        $store->mode = $mode;
        $store->admission = [5 => 'approved', 6 => 'revoked', 7 => 'approved'];
        $same($entry, $access->decide(null), "$mode: a guest is sent to sign in");
        $same('allow', $access->decide($customer), "$mode: an approved, verified account");
        $same('denied', $access->decide($other), "$mode: a revoked account");
        $same('verify_email', $access->decide($unverified), "$mode: approved but email not verified");
        $same('allow', $access->decide($staff), "$mode: staff");
        $same(null, $access->purchaseRefusal($customer, null), "$mode: an approved account buys");
        $same('denied', $access->purchaseRefusal($other, null), "$mode: a revoked account cannot buy");
        $same('denied', $access->purchaseRefusal($customer, $other), "$mode: an approved account cannot buy for a revoked one");
        $same(null, $access->purchaseRefusal($staff, null), "$mode: staff buy");
        $same('allow', $access->decide($seller), "$mode: a role that sells for customers sees the shop");
        $same($entry, $access->decide($support), "$mode: a role without selling permissions is a customer");
        $same(true, StorefrontAccess::staff($seller, ['admin.services.update']), "$mode: staff by permission");
        $same(false, StorefrontAccess::staff($seller, ['admin.orders.create']), "$mode: not staff for another permission");
        $same(false, StorefrontAccess::staff($support), "$mode: support role is not staff");
        $same($entry, $access->purchaseRefusal($seller, null, true, ['admin.orders.create']), "$mode: service-only staff needs admission to place an order");
        $same($entry, $access->purchaseRefusal($seller, $customer, true, ['admin.orders.create']), "$mode: an approved recipient does not bypass the actor's admission");
        $same(null, $access->purchaseRefusal($seller, null, true, ['admin.services.update']), "$mode: the exact selling permission still grants an exception");
        $store->locked = [];
        $access->purchaseRefusal($customer, null);
        $same([true], $store->locked, "$mode: the purchase reads the admission locked");
        $store->locked = [];
        $access->decide($customer);
        $same([false], $store->locked, "$mode: a page view does not lock");
        foreach (['none' => $entry, 'pending' => 'pending', 'invited' => 'pending', 'declined' => 'denied', 'garbage' => 'unavailable'] as $admission => $decision) {
            $store->admission[5] = $admission;
            $same($decision, $access->decide($customer), "$mode: admission '$admission'");
        }
        $store->admission[5] = 'approved';
        foreach (['none' => 'allow', 'active' => 'allow', 'expired' => 'denied'] as $seat => $decision) {
            \Illuminate\Support\Facades\DB::$seat = $seat;
            $same($decision, $access->decide($customer), "$mode: approved with seat '$seat'");
            $same($decision === 'allow' ? null : 'denied', $access->purchaseRefusal($customer, null), "$mode: purchase with seat '$seat'");
        }
        \Illuminate\Support\Facades\DB::$seat = 'none';
    }

    // Fail closed.
    $store->mode = 'unavailable';
    $same('unavailable', $access->decide($customer), 'an unreadable mode refuses');
    $same('unavailable', $access->decide(null), 'an unreadable mode refuses guests');
    $same('unavailable', $access->purchaseRefusal($customer, null), 'an unreadable mode refuses purchases');
    $store->mode = 'application';
    $store->broken = true;
    $same('unavailable', $access->decide($customer), 'an unreadable admission refuses');
    $same('unavailable', $access->purchaseRefusal($customer, null), 'an unreadable admission refuses purchases');

    $same('Verify your email address before you buy.', StorefrontAccess::message('verify_email'), 'message: verify');
    $same(StorefrontAccess::message('denied'), StorefrontAccess::message('apply'), 'messages do not tell a revoked account from a new one');

    echo "$passed passed, 0 failed\n";
}
