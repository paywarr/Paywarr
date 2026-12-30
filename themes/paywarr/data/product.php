<?php

// One product as a design shows it: its cheapest plan's price, what it includes, and where to buy it.
// In a view: $card = (require base_path('themes/paywarr/data/product.php'))($product, $category)
require __DIR__ . '/texts.php';

return function ($product, $category, ?array $store = null): array {
    $h = 'paywarr-theme::home.';
    // From Paywarr: what each subscription includes; without it, prices and descriptions only.
    $store ??= app()->bound('wizarr.storefront') ? (array) app('wizarr.storefront') : [];
    $info = $store[$product->id] ?? [];
    $currency = session('currency', config('settings.default_currency'));
    $plan = null;
    $lowest = null;
    foreach ($product->availablePlans() as $candidate) {
        $amount = $candidate->type === 'free' ? 0.0 : (float) ($candidate->prices->where('currency_code', $currency)->first()->price ?? INF);
        if ($lowest === null || $amount < $lowest) {
            [$plan, $lowest] = [$candidate, $amount];
        }
    }
    $unit = (string) ($plan->billing_unit ?? '');
    $period = match (true) {
        !$plan || $plan->type === 'free' => '',
        $plan->type === 'one-time' => __($h . 'one_time'),
        (int) $plan->billing_period <= 1 => __($h . 'per')[$unit] ?? '',
        default => __($h . 'every', ['count' => (int) $plan->billing_period, 'unit' => __($h . 'units')[$unit] ?? $unit]),
    };
    $features = array_map('ucfirst', $info['types'] ?? []);
    if (($info['streams'] ?? 0) > 0) {
        $features[] = trans_choice($h . 'streams', $info['streams']);
    }
    if (!empty($info['requests'])) {
        $features[] = __($h . 'requests');
    }
    if (($info['extra_users'] ?? 0) > 0) {
        $features[] = trans_choice($h . 'extra_users', $info['extra_users']);
    }
    // The same as numbers, for a design that measures the subscriptions against each other.
    $amounts = array_filter(['streams' => (int) ($info['streams'] ?? 0), 'extra_users' => (int) ($info['extra_users'] ?? 0)]);
    $image = $product->image ?: ($category->image ?? null);
    $image = $image ? Storage::url($image) : (require __DIR__ . '/picture.php')('art_product');

    return [
        'id' => $product->id,
        'name' => $product->name,
        'description' => (string) $product->description,
        'image' => $image,
        'price' => $plan ? (string) $plan->price()->formatted->price : null,
        'period' => $period,
        'features' => $features,
        'amounts' => collect($amounts)->map(fn (int $count, string $key): array => ['count' => $count, 'text' => trans_choice($h . $key, $count)])->all(),
        'popular' => !empty($info['popular']),
        'trial' => (int) ($info['trial_days'] ?? 0),
        'available' => $product->stock !== 0 && $plan !== null,
        'stock' => $product->stock,
        'url' => route('products.show', ['category' => $category, 'product' => $product->slug]),
        'buy' => route('products.checkout', ['category' => $category, 'product' => $product->slug]),
    ];
};
