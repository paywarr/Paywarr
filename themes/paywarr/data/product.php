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
    // What is promised and what limits it, by name: only what the product says, so a page never guesses.
    $facts = array_filter([
        'access' => match (true) {
            !$plan => null,
            $plan->type === 'free' || $lowest <= 0 => __('Free access'),
            $plan->type === 'one-time' => __('One payment'),
            default => __('Subscription'),
        },
        'server' => implode(', ', array_map('ucfirst', $info['types'] ?? [])),
        'streams' => ($info['streams'] ?? 0) > 0 ? (string) $info['streams'] : null,
        'extra_users' => ($info['extra_users'] ?? 0) > 0 ? (string) $info['extra_users'] : null,
        'trial' => ($info['trial_days'] ?? 0) > 0 ? trans_choice('{1} :count day|[2,*] :count days', (int) $info['trial_days']) : null,
        'discord' => !empty($info['discord']) ? __('Membership needed') : null,
    ]);
    $names = ['access' => __('Access'), 'server' => __('Media server'), 'streams' => __('Screens at once'), 'extra_users' => __('People you can add'), 'trial' => __('Free trial'), 'discord' => 'Discord'];
    // The shop's own list in the description stands as a list, the rest as one short text. What the facts say is not said twice.
    $plain = fn (string $html): string => trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags(str_replace('<', ' <', $html)))));
    preg_match_all('/<li\b[^>]*>(.*?)<\/li>/is', (string) $product->description, $list);
    $points = array_values(array_udiff(
        array_unique(array_filter([...array_diff($features, [...array_map('ucfirst', $info['types'] ?? []), ...array_map(fn (int $count, string $key): string => trans_choice($h . $key, $count), $amounts, array_keys($amounts))]), ...array_map($plain, $list[1])])),
        [...array_values($facts), ...array_map('ucfirst', $info['types'] ?? [])],
        'strcasecmp',
    ));
    $paywarr = 'Paymenter\\Extensions\\Servers\\Paywarr\\Paywarr';
    $image = $product->image ?: ($category->image ?? null);
    $image = $image ? Storage::url($image) : (require __DIR__ . '/picture.php')('art_product');

    return [
        'id' => $product->id,
        'name' => $product->name,
        'description' => (string) $product->description,
        'words' => $plain((string) preg_replace('/<li\b[^>]*>.*?<\/li>/is', '', (string) $product->description)),
        'points' => array_slice($points, 0, 8),
        'image' => $image,
        'price' => $plan ? (string) $plan->price()->formatted->price : null,
        'period' => $period,
        'features' => $features,
        'amounts' => collect($amounts)->map(fn (int $count, string $key): array => ['count' => $count, 'text' => trans_choice($h . $key, $count)])->all(),
        'facts' => collect($facts)->map(fn (string $value, string $key): array => ['name' => $names[$key], 'value' => $value])->all(),
        // Where it is watched, for each kind of server the product gives.
        'watch' => array_values(array_filter(array_map(fn (string $type): ?string => __($h . 'devices')[$type] ?? null, $info['types'] ?? []))),
        'popular' => !empty($info['popular']),
        'trial' => (int) ($info['trial_days'] ?? 0),
        'available' => $product->stock !== 0 && $plan !== null,
        'stock' => $product->stock,
        // Sold out, but its page takes names: the words of the button that leads there.
        'waitlist' => $product->stock === 0 && is_callable([$paywarr, 'waitlistWord']) ? $paywarr::waitlistWord($product) : null,
        'url' => route('products.show', ['category' => $category, 'product' => $product->slug]),
        'buy' => route('products.checkout', ['category' => $category, 'product' => $product->slug]),
    ];
};
