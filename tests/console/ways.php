<?php

// The marks on the Access page, and the name of a connection without an address, against the real database.
use App\Models\Product;
use App\Models\Service;
use Illuminate\Support\Facades\DB;
use Paymenter\Extensions\Servers\Paywarr\Admin\PaywarrInventory;
use Paymenter\Extensions\Servers\Paywarr\Paywarr;

$check = function (bool $right, string $what): void {
    if (!$right) {
        throw new RuntimeException($what);
    }
};
$check(PaywarrInventory::label(['kind' => 'silo', 'host' => 'https://silo.example.com']) === 'Silo (silo.example.com)', 'with an address');
$check(PaywarrInventory::label(['kind' => 'other', 'host' => '']) === 'Media connection', 'no empty parentheses');
DB::beginTransaction();
try {
    $paywarr = fn () => Service::where('status', 'active')->whereHas('product.server', fn ($query) => $query->where('extension', 'Paywarr'));
    $check($paywarr()->exists(), 'there is a subscription to look at');
    $paywarr()->update(['price' => 5]);
    $check((new Paywarr([]))->freeInUse() === false, 'only paid subscriptions: free access is not in use');
    $one = $paywarr()->firstOrFail();
    Service::whereKey($one->id)->update(['price' => 0]);
    $check((new Paywarr([]))->freeInUse() === true, 'one free subscription: in use');
    Service::whereKey($one->id)->update(['status' => 'cancelled']);
    $check((new Paywarr([]))->freeInUse() === false, 'a cancelled one does not count');

    $store = new ReflectionMethod(Paywarr::class, 'storePut');
    $product = Product::firstOrFail();
    $store->invoke(null, 'capacity_managed', []);
    Product::whereKey($product->id)->update(['stock' => 0]);
    $check(Paywarr::waitlistOpen() === true, 'sold out by its own stock: open');
    Product::whereKey($product->id)->update(['hidden' => true]);
    $check(Paywarr::waitlistOpen() === false, 'not in the shop: closed');
    Product::whereKey($product->id)->update(['hidden' => false, 'server_id' => null]);
    $check(Paywarr::waitlistOpen() === false, 'not on a media server: closed');
    Product::whereKey($product->id)->update(['server_id' => $product->server_id]);
    $store->invoke(null, 'capacity_managed', [(int) $product->id]);
    $check(Paywarr::waitlistOpen() === true, 'sold out because the servers are full: open');
    Product::whereKey($product->id)->update(['stock' => 2]);
    $check(Paywarr::waitlistOpen() === false, 'seats left: closed');
} finally {
    DB::rollBack();
}
echo 'ways-agree';
