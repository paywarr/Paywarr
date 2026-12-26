<?php

// What separates the products of one page, from the cards of product.php: a row for each thing that is not the same for all.
// A figure that is not set is null: the product does not say, and the page does not guess.
// $rows = (require base_path('themes/paywarr/data/compare.php'))($cards)  =>  [[name, [text | true | false | null, one for each card]]]
return function (array $cards): array {
    $cards = array_values($cards);
    $rows = [];
    foreach (['streams' => 'Screens at once', 'extra_users' => 'People you can add'] as $key => $name) {
        $rows[] = [__($name), array_map(fn (array $card): ?string => isset($card['amounts'][$key]) ? (string) $card['amounts'][$key]['count'] : null, $cards)];
    }
    $rows[] = [__('Free trial'), array_map(fn (array $card): string|false => ($card['trial'] ?? 0) > 0 ? __('paywarr-theme::home.trial', ['days' => $card['trial']]) : false, $cards)];
    // The other things a product includes are yes or no; the figures above are already rows.
    $has = array_map(fn (array $card): array => array_values(array_diff($card['features'], array_column($card['amounts'], 'text'))), $cards);
    foreach (array_unique(array_merge([], ...$has)) as $feature) {
        $rows[] = [$feature, array_map(fn (array $own): bool => in_array($feature, $own, true), $has)];
    }

    return array_values(array_filter($rows, fn (array $row): bool => count(array_unique(array_map(json_encode(...), $row[1]))) > 1));
};
