<?php

declare(strict_types=1);

namespace Paymenter\Extensions\Servers\Paywarr\AccessControl;

use App\Exceptions\DisplayException;
use App\Models\InvoiceItem;
use App\Models\Product;
use App\Models\Service;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Premium Access V2: shop admission bought with a Paymenter product.
 *
 * The catalog is the products staff chose, grouped by service: the product's
 * Paymenter server (any extension; its name is what customers see). The
 * customer's choice (product, accepted terms) is kept on the account (and in
 * the session before registration), so it survives registration, email
 * verification in another browser and the native checkout.
 *
 * Paymenter's own product page, cart and checkout do the rest. Inside the
 * checkout transaction this class decides whether a new service is a premium
 * purchase (claim), reserves the service's place under the premium pool lock
 * (reserve: full refuses and rolls the checkout back) and binds the place to
 * the invoice line (attach). AdmissionPayments settles it.
 */
final class PremiumAccess
{
    public const CHOICE = 'shop_admission:choice:';

    public const SESSION = 'paywarr.premium_choice';

    /** Services being created as premium purchases in this request (claim → reserve). */
    private static array $claimed = [];

    /** @var array<int, true> services whose place this process reserved and whose invoice line is still to come */
    private static array $reserved = [];

    private static bool $registered = false;

    /** Paymenter model events; called by AdmissionGuard::register(). */
    public static function register(): void
    {
        if (self::$registered) {
            return;
        }
        self::$registered = true;
        Service::created(static fn (Service $service) => self::reserve($service));
        InvoiceItem::created(static fn (InvoiceItem $item) => self::attach($item));
        // A service that ends (cancelled, terminated, deleted) frees its place.
        Service::updated(static function (Service $service): void {
            if ($service->wasChanged('status') && $service->status === Service::STATUS_CANCELLED) {
                self::serviceEnded((int) $service->id);
            }
        });
        Service::deleted(static fn (Service $service) => self::serviceEnded((int) $service->id));
        \Illuminate\Support\Facades\Event::listen(\App\Events\Auth\Login::class, static fn ($event) => self::adopt($event->user));
    }

    /**
     * The services on offer with their products and free places.
     *
     * @return array<int, array{id:int, name:string, free:?int, full:bool, products:list<Product>}>
     */
    public static function catalog(?array $settings = null): array
    {
        $settings ??= AdmissionPayments::read();
        if ($settings['mode'] === 'off' || $settings['products'] === []) {
            return [];
        }
        $services = [];
        $products = Product::query()->with(['category', 'server', 'plans.prices'])->whereIn('id', $settings['products'])->whereNotNull('server_id')->orderBy('name')->get();
        foreach ($products as $product) {
            $id = (int) $product->server_id;
            if (!isset($services[$id])) {
                $free = self::free($id, $settings);
                $services[$id] = ['id' => $id, 'name' => (string) ($product->server->name ?? 'Service ' . $id), 'free' => $free, 'full' => $free !== null && $free <= 0, 'products' => []];
            }
            $services[$id]['products'][] = $product;
        }
        uasort($services, fn ($a, $b) => strcasecmp($a['name'], $b['name']));

        return $services;
    }

    /** Free places of a service now: null when unlimited (what the portal shows; every reservation checks again under the lock). */
    public static function free(int $serverId, array $settings, ?int $now = null): ?int
    {
        $seats = new AdmissionSeats;
        if ($settings['capacity'] === 'service') {
            $limit = $settings['limits'][(string) $serverId] ?? null;

            return $limit === null ? null : max(0, $limit - $seats->occupancyScope(AdmissionSeats::scope($serverId), $now));
        }

        return $seats->available('premium', $now);
    }

    /** An offered product, with its service. */
    public static function offered(int $productId, ?array $settings = null): ?Product
    {
        $settings ??= AdmissionPayments::read();
        if ($settings['mode'] === 'off' || !in_array($productId, $settings['products'], true)) {
            return null;
        }

        return Product::query()->with('category')->whereKey($productId)->whereNotNull('server_id')->first();
    }

    /**
     * The customer chooses a product and accepts the terms. Kept in the session
     * and, once there is an account, on the account (so another browser, after
     * verifying, continues with the same choice).
     */
    public static function choose(?User $user, int $productId): ?array
    {
        $settings = AdmissionPayments::read();
        $product = self::offered($productId, $settings);
        if ($product === null || self::free((int) $product->server_id, $settings) === 0) {
            return null;
        }
        $choice = ['product_id' => (int) $product->id, 'server_id' => (int) $product->server_id, 'terms_hash' => hash('sha256', $settings['terms']), 'at' => time()];
        if ($user === null && app()->bound('request') && request()->hasSession()) {
            session()->put(self::SESSION, $choice);
        }
        if ($user !== null) {
            self::store((int) $user->id, $choice);
        }

        return $choice;
    }

    /** Read the account choice for customers and the session choice for guests. */
    public static function choice(?User $user): ?array
    {
        $choice = null;
        if ($user !== null) {
            $value = DB::table('properties')->where('model_type', 'paywarr')->where('model_id', 0)->where('key', self::CHOICE . $user->id)->value('value');
            $choice = is_string($value) ? json_decode($value, true) : null;
        }
        if ($user === null && app()->bound('request') && request()->hasSession()) {
            $choice = session()->get(self::SESSION);
        }

        if (!is_array($choice) || !is_int($choice['product_id'] ?? null)) {
            return null;
        }
        $settings = AdmissionPayments::read();
        $product = self::offered($choice['product_id'], $settings);
        if (!$product || ($choice['server_id'] ?? null) !== (int) $product->server_id
            || ($choice['terms_hash'] ?? null) !== hash('sha256', $settings['terms'])
            || self::free((int) $product->server_id, $settings) === 0) {
            return null;
        }

        return $choice;
    }

    private static function store(int $userId, ?array $choice): void
    {
        $key = self::CHOICE . $userId;
        DB::table('properties')->where('model_type', 'paywarr')->where('model_id', 0)->where('key', $key)->delete();
        if ($choice !== null) {
            DB::table('properties')->insert(['key' => $key, 'model_type' => 'paywarr', 'model_id' => 0, 'name' => 'Shop premium choice',
                'value' => json_encode($choice, JSON_THROW_ON_ERROR), 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    /** Registration and existing-account login both fire Paymenter’s Login event. */
    public static function adopt(User $user): void
    {
        try {
            $choice = self::choice(null);
            if (request()->hasSession()) {
                session()->forget(self::SESSION);
            }
            if ($choice !== null) {
                self::store((int) $user->id, $choice);
                session()->flash('paywarr.resume', true);
            }
        } catch (Throwable $e) {
            // The choice is a convenience: the buy page asks again.
            report($e);
        }
    }

    /**
     * Whether a customer who is not admitted may open this shop page: the
     * page of an offered product they may buy, and the cart. Everything else
     * keeps the normal admission rules.
     */
    public static function allowsPage(Request $request, ?User $user): bool
    {
        if ($user === null || !$request->routeIs('products.show', 'products.checkout', 'cart')) {
            return false;
        }
        try {
            $settings = AdmissionPayments::read();
            if ($settings['mode'] === 'off' || !in_array((new AdmissionStore)->mode(), ['application', 'invite'], true)) {
                return false;
            }
            if ($request->routeIs('cart')) {
                return self::choice($user) !== null && AdmissionPayments::eligible($user, null, $settings);
            }
            $product = $request->route('product');
            $product = $product instanceof Product ? $product : Product::query()->where('slug', (string) $product)->first();
            $offered = $product === null ? null : self::offered((int) $product->id, $settings);
            // Only the product chosen (with its terms) on the access page opens; the others stay behind the gate.
            $choice = self::choice($user);

            return $offered !== null && (int) ($choice['product_id'] ?? 0) === (int) $offered->id
                && AdmissionPayments::eligible($user, (int) $offered->server_id, $settings);
        } catch (Throwable) {
            return false;
        }
    }

    /** Order::creating: a customer who may buy a premium product may place the order (its services are checked one by one). */
    public static function allowsOrder(mixed $ownerId): bool
    {
        $user = self::buyer($ownerId);

        return $user !== null && self::choice($user) !== null && AdmissionPayments::eligible($user);
    }

    /**
     * Service::creating, before the normal admission check: true when the
     * service is a premium purchase (then reserve() takes its place), false
     * when the normal rules apply. Throws when it is a premium product the
     * customer may not buy now.
     */
    public static function claim(Service $service): bool
    {
        $user = self::buyer($service->user_id);
        if ($user === null) {
            return false;
        }
        $settings = AdmissionPayments::read();
        $product = self::offered((int) $service->product_id, $settings);
        if ($product === null || self::ordinary($user)) {
            return false;
        }
        $identity = AdmissionStore::key((string) $user->email);
        $scope = AdmissionSeats::scope((int) $product->server_id);
        if ((new AdmissionSeats)->live($identity, $scope)?->state === 'active') {
            // More of a service the customer already holds: an ordinary purchase of an admitted customer.
            return false;
        }
        $copy = AdmissionCopy::texts();
        if (!AdmissionPayments::eligible($user, (int) $product->server_id, $settings)) {
            throw new DisplayException($copy['buy_not_eligible']);
        }
        $choice = self::choice($user);
        if ($choice === null || $choice['product_id'] !== (int) $product->id || !hash_equals(hash('sha256', $settings['terms']), $choice['terms_hash'])) {
            throw new DisplayException($copy['buy_changed']);
        }
        if ((float) $service->price <= 0) {
            // A free plan never buys a place: shop access needs a confirmed payment.
            throw new DisplayException($copy['buy_unavailable']);
        }
        self::$claimed[spl_object_id($service)] = ['server' => (int) $product->server_id, 'product' => (int) $product->id];

        return true;
    }

    /** Service::created: the claimed premium purchase takes its service's place (inside the checkout transaction). */
    public static function reserve(Service $service): void
    {
        $claim = self::$claimed[spl_object_id($service)] ?? null;
        if ($claim === null) {
            return;
        }
        unset(self::$claimed[spl_object_id($service)]);
        // The customer's lock (already held by Paymenter's checkout) keeps the two ways to buy access apart.
        $user = User::query()->lockForUpdate()->findOrFail($service->user_id);
        $settings = AdmissionPayments::read();
        $seats = new AdmissionSeats;
        $identity = AdmissionStore::key((string) $user->email);
        $scope = AdmissionSeats::scope($claim['server']);
        $now = time();
        $full = AdmissionCopy::texts()['buy_full'];
        try {
            $seats->allocate('premium', function () use ($seats, $settings, $service, $claim, $user, $identity, $scope, $now, $full): void {
                (new AdmissionPayments)->expireHolds($now);
                if (DB::table('paywarr_admission_seats')->where('live_identity', $identity)->whereIn('scope', ['', $scope])->lockForUpdate()->exists()) {
                    throw new DisplayException(AdmissionCopy::texts()['buy_not_eligible']);
                }
                if ($settings['capacity'] === 'service') {
                    $limit = $settings['limits'][(string) $claim['server']] ?? null;
                    if ($limit !== null && $seats->occupancyScope($scope, $now) >= $limit) {
                        throw new DisplayException($full);
                    }
                }
                $terms = ['kind' => 'product', 'product_id' => $claim['product'], 'plan_id' => (int) $service->plan_id, 'server_id' => $claim['server'],
                    'service_id' => (int) $service->id, 'currency' => (string) $service->currency_code, 'user_id' => (int) $user->id, 'identity' => $identity,
                    'gateways' => $settings['gateways'], 'terms' => $settings['terms'], 'terms_hash' => hash('sha256', $settings['terms']),
                    'settings_version' => $settings['version'], 'settle_until' => $now + $settings['settle_hours'] * 3600];
                $seats->insert($identity, (int) $user->id, 'premium', 'reserved', 'payment', $now, ['reserved_until' => $now + $settings['hold_minutes'] * 60,
                    'scope' => $scope, 'service_id' => (int) $service->id, 'terms' => json_encode($terms, JSON_THROW_ON_ERROR)]);
                self::$reserved[(int) $service->id] = true;
            }, $now, $settings['capacity'] === 'shared');
        } catch (PoolFull) {
            throw new DisplayException($full);
        }
    }

    /** InvoiceItem::created: the checkout's invoice line of a reserved service binds the place to that invoice. */
    public static function attach(InvoiceItem $item): void
    {
        // Only the line of a place this checkout just reserved: other invoices (renewals, upgrades) are never touched.
        if ($item->reference_type !== Service::class || !isset(self::$reserved[(int) $item->reference_id])) {
            return;
        }
        unset(self::$reserved[(int) $item->reference_id]);
        $seat = DB::table('paywarr_admission_seats')->where('service_id', $item->reference_id)->where('state', 'reserved')->whereNull('invoice_id')->first();
        if ($seat === null) {
            return;
        }
        $terms = json_decode((string) $seat->terms, true, 8, JSON_THROW_ON_ERROR);
        $terms['price'] = number_format((float) $item->price, 2, '.', '');
        $terms['quantity'] = (int) $item->quantity;
        DB::table('paywarr_admission_seats')->where('id', $seat->id)->whereNull('invoice_id')
            ->update(['invoice_id' => $item->invoice_id, 'terms' => json_encode($terms, JSON_THROW_ON_ERROR)] + (new AdmissionSeats)->touch());
    }

    /** A bought service ended: settle its place after commit (the scheduler retries). */
    public static function serviceEnded(int $serviceId): void
    {
        try {
            $invoiceId = DB::table('paywarr_admission_seats')->where('service_id', $serviceId)->whereNotNull('invoice_id')->orderByDesc('id')->value('invoice_id');
        } catch (Throwable $e) {
            // Never block Paymenter's own service change; the scheduler's reconcile settles the place.
            report($e);

            return;
        }
        if ($invoiceId === null) {
            return;
        }
        DB::afterCommit(static function () use ($invoiceId): void {
            try {
                (new AdmissionPayments)->settle((int) $invoiceId);
            } catch (Throwable $e) {
                report($e);
            }
        });
    }

    /**
     * A customer admitted without a bought place (an invitation, an approval,
     * before capacity existed, or a V1 fee): they buy like anyone in the shop.
     */
    public static function ordinary(User $user): bool
    {
        $identity = AdmissionStore::key((string) $user->email);
        if ((new AdmissionStore)->forUser((int) $user->id, (string) $user->email) !== 'approved') {
            return false;
        }
        $seats = DB::table('paywarr_admission_seats')->where('identity', $identity);
        if (!(clone $seats)->exists()) {
            return true;
        }

        return (new AdmissionSeats)->live($identity)?->state === 'active';
    }

    /**
     * The customer a premium purchase is for: the signed-in customer creating
     * their own order in a private shop. Staff, the admin API and console work
     * (renewals) are never premium purchases.
     */
    private static function buyer(mixed $ownerId): ?User
    {
        $actor = Auth::user();
        if (!$actor instanceof User || (int) $actor->id !== (int) $ownerId || StorefrontAccess::staff($actor)
            || AdmissionGuard::apiKeyAllows(AdmissionGuard::ORDER)
            || !in_array((new AdmissionStore)->mode(), ['application', 'invite'], true)) {
            return null;
        }

        return $actor;
    }
}
