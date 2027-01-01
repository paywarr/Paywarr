<?php

// The front page's content: texts from the design's fields, the subscriptions, the apps and the questions.
// In a view: @php(extract((require base_path('themes/paywarr/data/storefront.php'))($categories)))
require __DIR__ . '/texts.php';

return function ($categories): array {
    $h = 'paywarr-theme::home.';
    // An empty field means the default text, in the visitor's language (lang/).
    $title = theme('hero_title', '') ?: __($h . 'title', ['name' => config('app.name')]);
    // The shop's own name gets the accent where it appears in the headline.
    $titleHtml = str_replace(e(config('app.name')), '<span class="text-glow">' . e(config('app.name')) . '</span>', e($title));
    $badge = theme('hero_badge', '') ?: __($h . 'badge');
    $button = theme('hero_button', '') ?: __($h . 'button');
    $text = Str::markdown(theme('home_page_text', '') ?: e(__($h . 'text')), ['allow_unsafe_links' => false, 'renderer' => ['soft_break' => '<br>']]);
    // Set by the Paywarr (Wizarr) extension when only Discord members may see the shop.
    $shopLocked = app()->bound('wizarr.shopLocked') && app('wizarr.shopLocked');
    $store = app()->bound('wizarr.storefront') ? (array) app('wizarr.storefront') : [];
    // Posters from the media server, only where the shop shows its selection to visitors.
    $posters = app()->bound('wizarr.showcase') ? (array) app('wizarr.showcase') : [];
    $types = [];
    $trials = [];
    $anyStreams = $anyRequests = false;
    foreach ($store as $row) {
        $types = array_merge($types, $row['types'] ?? []);
        if (($row['trial_days'] ?? 0) > 0) {
            $trials[] = (int) $row['trial_days'];
        }
        $anyStreams = $anyStreams || ($row['streams'] ?? 0) > 0;
        $anyRequests = $anyRequests || !empty($row['requests']);
    }
    $types = array_values(array_intersect(['plex', 'jellyfin', 'emby', 'silo'], $types));
    $trialDays = $trials ? min($trials) : 0;
    $faq = array_map(fn (array $item) => ['question' => __($h . 'faq_' . $item[0] . '_q', $item[1]), 'answer' => __($h . 'faq_' . $item[0] . '_a', $item[1])], array_values(array_filter([
        ['fast', []],
        $trialDays ? ['trial', ['days' => $trialDays]] : null,
        $anyStreams ? ['screens', []] : null,
        $anyRequests ? ['requests', []] : null,
        ['devices', []],
        ['cancel', []],
    ])));
    $user = auth()->user();
    $watch = $user && app()->bound('wizarr.watchLinks') ? array_slice((array) app('wizarr.watchLinks'), 0, 3) : [];
    $steps = theme('show_steps', true) ? [__($h . 'step1_title'), __($h . 'step2_title'), __($h . 'step3_title')] : [];
    $mayRegister = !config('settings.registration_disabled', false) && Route::has('register');
    $card = require __DIR__ . '/product.php';
    $descriptions = theme('show_category_description', true);
    $shelves = $shopLocked ? [] : $categories->map(fn ($category) => [
        'name' => $category->name,
        'description' => $descriptions ? (string) $category->description : '',
        'products' => $category->products->where('hidden', false)->sortBy('sort')->map(fn ($product) => $card($product, $category, $store))->values()->all(),
        'groups' => $category->children()->orderBy('sort')->get()->map(fn ($child) => [
            'name' => $child->name,
            'description' => $descriptions ? (string) $child->description : '',
            'url' => route('category.show', ['category' => $child->slug]),
        ])->all(),
    ])->all();

    request()->attributes->set('paywarr.studio.shelves', $shelves);

    // The parts under the welcome, in the order chosen in the design's fields.
    $parts = ['plans', 'guide', 'faq'];
    $blocks = array_values(array_intersect((require __DIR__ . '/chosen.php')('home_blocks'), $parts)) ?: $parts;
    $plansUrl = in_array('plans', $blocks, true) || $categories->isEmpty() ? '#subscriptions' : route('category.show', ['category' => $categories->first()->slug]);

    // Paywarr's products are all about watching; a shop with others keeps the designs' neutral words.
    $sellsWatching = $store !== [];

    return compact('sellsWatching', 'blocks', 'plansUrl', 'titleHtml', 'badge', 'button', 'text', 'shopLocked', 'types', 'trialDays', 'faq', 'user', 'watch', 'steps', 'mayRegister', 'shelves', 'posters');
};
