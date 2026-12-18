<?php

namespace Paymenter\Extensions\Others\PaywarrSeasons;

use RuntimeException;

/**
 * The Christmas calendar's reward library, odds and shuffle, without the
 * database (ChristmasCalendar stores them). A reward is a gift the calendar
 * already knows how to give (Calendar::TYPES): free days, free requests, a
 * discount on the next invoice, a code, a friend code, a surprise or a
 * greeting, with a name, an icon, a rarity and a value in free days (for the
 * calendar's budget). A door made from a reward is a copy (door()), so
 * changing the library later never changes a planned or given door.
 */
class Rewards
{
    /** The kinds a reward can be: every gift the calendar gives, not a Random door. */
    public const TYPES = ['days', 'requests', 'discount', 'code', 'friend', 'surprise', 'note'];

    /** The odds for a door, in percent, until the admin saves others. */
    public const DEFAULT_ODDS = ['common' => 53.0, 'uncommon' => 28.0, 'rare' => 13.0, 'epic' => 5.0, 'legendary' => 1.0];

    /** Door 24's own odds by default: only Rare, Epic or Legendary. */
    public const DEFAULT_EVE_ODDS = ['common' => 0.0, 'uncommon' => 0.0, 'rare' => 70.0, 'epic' => 25.0, 'legendary' => 5.0];

    /** The shuffle's rules until the admin saves others: no reward twice, no limits. */
    public const DEFAULT_SETTINGS = ['odds' => self::DEFAULT_ODDS, 'eve_odds' => self::DEFAULT_EVE_ODDS, 'no_duplicates' => true,
        'allow_greetings' => false, 'type_caps' => [], 'min' => ['rare' => 0, 'epic' => 0, 'legendary' => 0], 'max_value' => 0.0];

    /**
     * The starter library: 80 rewards (40 common, 18 uncommon, 12 rare, 7 epic, 3 legendary).
     * [id, rarity, icon, type, amount, name, description, category, tags, choices]
     */
    private const STARTER = [
        ['days-cocoa', 'common', '☕', 'days', 1, 'Cocoa day', 'A free day for hot cocoa and a film.', 'Free days', 'cosy'],
        ['days-snow', 'common', '❄️', 'days', 1, 'Snow day', 'A free day, as if school were closed.', 'Free days', 'winter'],
        ['days-candle', 'common', '🕯️', 'days', 1, 'Candlelight day', 'A free day by candlelight.', 'Free days', 'cosy'],
        ['days-elf', 'common', '🧝', 'days', 1, 'Elf\'s day off', 'The elves take a day off, and so can you: a free day.', 'Free days', 'fun'],
        ['days-blanket', 'common', '🛋️', 'days', 1, 'Blanket day', 'A free day under the blanket.', 'Free days', 'cosy'],
        ['days-gingerbread', 'common', '🍪', 'days', 1, 'Gingerbread day', 'A free day with something sweet.', 'Free days', 'treat'],
        ['days-sleigh', 'common', '🛷', 'days', 1, 'Sleigh ride', 'A free day, on the house.', 'Free days', 'winter'],
        ['days-star', 'common', '⭐', 'days', 1, 'Star day', 'A free day under the Christmas star.', 'Free days', 'classic'],
        ['req-wish-1', 'common', '🎬', 'requests', 1, 'One wish', 'A free request for a film or series.', 'Requests', 'wish'],
        ['req-wish-2', 'common', '🎬', 'requests', 2, 'Two wishes', 'Two free requests.', 'Requests', 'wish'],
        ['req-letter', 'common', '✉️', 'requests', 1, 'Letter to Santa', 'Write it on the list: a free request.', 'Requests', 'wish'],
        ['req-sack', 'common', '🎅', 'requests', 2, 'From Santa\'s sack', 'Two free requests from the sack.', 'Requests', 'classic'],
        ['req-stocking', 'common', '🧦', 'requests', 1, 'Stocking filler', 'A free request in your stocking.', 'Requests', 'classic'],
        ['req-double', 'common', '🎞️', 'requests', 2, 'Double feature', 'Two free requests for a double feature.', 'Requests', 'film'],
        ['req-classic', 'common', '📼', 'requests', 1, 'A classic', 'A free request for a Christmas classic.', 'Requests', 'film'],
        ['req-family', 'common', '👪', 'requests', 2, 'Family night', 'Two free requests for family night.', 'Requests', 'family'],
        ['disc-5', 'common', '🏷️', 'discount', 5, 'Small saving', '5% off your next invoice.', 'Discounts', 'invoice'],
        ['disc-10', 'common', '🏷️', 'discount', 10, 'Christmas saving', '10% off your next invoice.', 'Discounts', 'invoice'],
        ['disc-8', 'common', '🪙', 'discount', 8, 'Pocket money', '8% off your next invoice.', 'Discounts', 'invoice'],
        ['disc-10b', 'common', '🧾', 'discount', 10, 'Lighter bill', '10% off your next invoice.', 'Discounts', 'invoice'],
        ['disc-6', 'common', '🎀', 'discount', 6, 'A ribbon off', '6% off your next invoice.', 'Discounts', 'invoice'],
        ['disc-12', 'common', '🔔', 'discount', 12, 'Jingle saving', '12% off your next invoice.', 'Discounts', 'invoice'],
        ['code-10', 'common', '🎟️', 'code', 10, 'Your code', 'A code for you: 10% off a period.', 'Codes', 'code'],
        ['code-12', 'common', '🎟️', 'code', 12, 'Upgrade nudge', 'A code for you: 12% off a period, for example a bigger plan.', 'Codes', 'code'],
        ['code-8', 'common', '🎫', 'code', 8, 'Small ticket', 'A code for you: 8% off a period.', 'Codes', 'code'],
        ['code-10b', 'common', '🎫', 'code', 10, 'Winter ticket', 'A code for you: 10% off a period.', 'Codes', 'code'],
        ['friend-10', 'common', '🎁', 'friend', 10, 'For a friend', 'A code that gives a friend 10% off their first period.', 'Friend codes', 'share'],
        ['friend-12', 'common', '🎁', 'friend', 12, 'Share the cheer', 'A code that gives a friend 12% off their first period.', 'Friend codes', 'share'],
        ['friend-14', 'common', '🤝', 'friend', 14, 'Bring a friend', 'A code that gives a friend 14% off their first period.', 'Friend codes', 'share'],
        ['friend-10b', 'common', '💌', 'friend', 10, 'A card for a friend', 'A code that gives a friend 10% off their first period.', 'Friend codes', 'share'],
        ['gift-cocoa', 'common', '☕', 'days', 1, 'Cocoa treat', 'A free day for a Christmas film and hot cocoa.', 'Free days', 'cosy'],
        ['gift-wrap', 'common', '🎁', 'code', 5, 'Wrapping gift', 'A personal code for 5% off a period.', 'Codes', 'code'],
        ['gift-lights', 'common', '💡', 'requests', 1, 'Lights on', 'One free request for your next film night.', 'Requests', 'film'],
        ['gift-snowman', 'common', '⛄', 'days', 1, 'Snowman day', 'Enjoy one free day.', 'Free days', 'winter'],
        ['gift-thanks', 'common', '💚', 'discount', 7, 'Thank you gift', '7% off your next invoice.', 'Discounts', 'invoice'],
        ['gift-popcorn', 'common', '🍿', 'requests', 2, 'Popcorn night', 'Two free requests for a film night.', 'Requests', 'film'],
        ['gift-countdown', 'common', '⏳', 'code', 7, 'Countdown ticket', 'A personal code for 7% off a period.', 'Codes', 'code'],
        ['gift-classics', 'common', '📺', 'requests', 1, 'Christmas classics', 'One free request for a Christmas classic.', 'Requests', 'film'],
        ['gift-family', 'common', '🎄', 'code', 9, 'Together ticket', 'A personal code for 9% off a period.', 'Codes', 'code'],
        ['gift-merry', 'common', '⭐', 'code', 11, 'Merry December gift', 'A personal code for 11% off a period.', 'Codes', 'code'],

        ['days-2-weekend', 'uncommon', '📅', 'days', 2, 'Long weekend', 'Two free days.', 'Free days', 'weekend'],
        ['days-2-lucia', 'uncommon', '🕯️', 'days', 2, 'Lucia\'s light', 'Two free days to light up December.', 'Free days', 'classic'],
        ['days-3-holiday', 'uncommon', '🏖️', 'days', 3, 'Mini holiday', 'Three free days.', 'Free days', 'holiday'],
        ['days-2-reindeer', 'uncommon', '🦌', 'days', 2, 'Reindeer run', 'Two free days, delivered fast.', 'Free days', 'fun'],
        ['days-3-fireside', 'uncommon', '🔥', 'days', 3, 'By the fire', 'Three free days by the fire.', 'Free days', 'cosy'],
        ['req-3-wishlist', 'uncommon', '📝', 'requests', 3, 'Wish list', 'Three free requests.', 'Requests', 'wish'],
        ['req-4-marathon', 'uncommon', '🎞️', 'requests', 4, 'Mini marathon', 'Four free requests for a film marathon.', 'Requests', 'film'],
        ['req-3-weekend', 'uncommon', '🍿', 'requests', 3, 'Weekend picks', 'Three free requests for the weekend.', 'Requests', 'weekend'],
        ['req-4-holidays', 'uncommon', '🎅', 'requests', 4, 'Holiday picks', 'Four free requests for the holidays.', 'Requests', 'holiday'],
        ['disc-15', 'uncommon', '🏷️', 'discount', 15, 'Good saving', '15% off your next invoice.', 'Discounts', 'invoice'],
        ['disc-20', 'uncommon', '🏷️', 'discount', 20, 'Big saving', '20% off your next invoice.', 'Discounts', 'invoice'],
        ['disc-18', 'uncommon', '🔔', 'discount', 18, 'Bells ringing', '18% off your next invoice.', 'Discounts', 'invoice'],
        ['code-20', 'uncommon', '🎟️', 'code', 20, 'Upgrade code', 'A code for you: 20% off a period, for example a bigger plan.', 'Codes', 'code'],
        ['code-15', 'uncommon', '🎫', 'code', 15, 'Holiday ticket', 'A code for you: 15% off a period.', 'Codes', 'code'],
        ['friend-25', 'uncommon', '🎁', 'friend', 25, 'Share the joy', 'A code that gives a friend 25% off their first period.', 'Friend codes', 'share'],
        ['friend-20', 'uncommon', '🤝', 'friend', 20, 'Friends\' night', 'A code that gives a friend 20% off their first period.', 'Friend codes', 'share'],
        ['surprise-small', 'uncommon', '🎲', 'surprise', 0, 'Small surprise', 'One of three small gifts, by chance.', 'Surprises', 'surprise',
            [['type' => 'days', 'amount' => 1, 'weight' => 50], ['type' => 'requests', 'amount' => 3, 'weight' => 30], ['type' => 'discount', 'amount' => 15, 'weight' => 20]]],
        ['surprise-stocking', 'uncommon', '🧦', 'surprise', 0, 'Stocking surprise', 'What is in the stocking? Days or requests.', 'Surprises', 'surprise',
            [['type' => 'days', 'amount' => 2, 'weight' => 40], ['type' => 'requests', 'amount' => 2, 'weight' => 60]]],

        ['days-5', 'rare', '📅', 'days', 5, 'Five free days', 'Five free days from us.', 'Free days', 'big'],
        ['days-4-advent', 'rare', '🕯️', 'days', 4, 'Advent days', 'Four free days, one for each candle.', 'Free days', 'classic'],
        ['days-6', 'rare', '🎄', 'days', 6, 'Under the tree', 'Six free days.', 'Free days', 'big'],
        ['days-5-cabin', 'rare', '🏔️', 'days', 5, 'Cabin trip', 'Five free days, as if at a cabin.', 'Free days', 'holiday'],
        ['req-5', 'rare', '🎬', 'requests', 5, 'Fill up', 'Five free requests: fill up for the holidays.', 'Requests', 'big'],
        ['req-6', 'rare', '📽️', 'requests', 6, 'Cinema week', 'Six free requests.', 'Requests', 'film'],
        ['req-8', 'rare', '🍿', 'requests', 8, 'Big screen', 'Eight free requests.', 'Requests', 'film'],
        ['disc-25', 'rare', '🏷️', 'discount', 25, 'Quarter off', '25% off your next invoice.', 'Discounts', 'invoice'],
        ['disc-30', 'rare', '💰', 'discount', 30, 'Big Christmas saving', '30% off your next invoice.', 'Discounts', 'invoice'],
        ['code-30', 'rare', '🎟️', 'code', 30, 'Golden ticket', 'A code for you: 30% off a period.', 'Codes', 'code'],
        ['friend-35', 'rare', '🎁', 'friend', 35, 'Best friend', 'A code that gives a friend 35% off their first period.', 'Friend codes', 'share'],
        ['surprise-rare', 'rare', '🎲', 'surprise', 0, 'Rare surprise', 'One of three good gifts, by chance.', 'Surprises', 'surprise',
            [['type' => 'days', 'amount' => 4, 'weight' => 50], ['type' => 'requests', 'amount' => 6, 'weight' => 30], ['type' => 'discount', 'amount' => 25, 'weight' => 20]]],

        ['days-7', 'epic', '🌟', 'days', 7, 'A free week', 'Seven free days.', 'Free days', 'big'],
        ['days-10', 'epic', '🎄', 'days', 10, 'Ten days of Christmas', 'Ten free days.', 'Free days', 'big'],
        ['req-10', 'epic', '🎬', 'requests', 10, 'Request party', 'Ten free requests.', 'Requests', 'big'],
        ['req-15', 'epic', '📽️', 'requests', 15, 'Film festival', 'Fifteen free requests.', 'Requests', 'film'],
        ['disc-40', 'epic', '💰', 'discount', 40, 'Huge saving', '40% off your next invoice.', 'Discounts', 'invoice'],
        ['code-40', 'epic', '🎟️', 'code', 40, 'Platinum ticket', 'A code for you: 40% off a period.', 'Codes', 'code'],
        ['surprise-epic', 'epic', '🎁', 'surprise', 0, 'Epic surprise', 'A big gift, by chance.', 'Surprises', 'surprise',
            [['type' => 'days', 'amount' => 7, 'weight' => 50], ['type' => 'requests', 'amount' => 10, 'weight' => 30], ['type' => 'discount', 'amount' => 40, 'weight' => 20]]],

        ['days-14', 'legendary', '👑', 'days', 14, 'Two free weeks', 'Fourteen free days. Merry Christmas!', 'Free days', 'jackpot'],
        ['req-25', 'legendary', '🏆', 'requests', 25, 'Request marathon', 'Twenty-five free requests.', 'Requests', 'jackpot'],
        ['disc-50', 'legendary', '💎', 'discount', 50, 'Half price', '50% off your next invoice.', 'Discounts', 'jackpot'],
    ];

    /** @return array<string, array<string, mixed>> the starter library, by id */
    public static function starter(): array
    {
        $library = [];
        foreach (self::STARTER as $row) {
            [$id, $rarity, $icon, $type, $amount, $name, $description, $category, $tag] = $row;
            $reward = ['id' => 'starter-' . $id, 'name' => $name, 'description' => $description, 'type' => $type, 'amount' => $amount,
                'rarity' => $rarity, 'icon' => $icon, 'active' => true, 'tags' => ['starter', $tag], 'category' => $category] + (isset($row[9]) ? ['choices' => $row[9]] : []);
            $reward['value'] = self::estimate($reward);
            $library[$reward['id']] = $reward;
        }

        return $library;
    }

    /**
     * Adds the starter rewards the library doesn't have yet (by id): never
     * changes or brings back a reward the admin has (also a deactivated one).
     *
     * @return array{0: array<string, array<string, mixed>>, 1: int} the library and how many were added
     */
    public static function install(array $library): array
    {
        $added = 0;
        foreach (self::starter() as $id => $reward) {
            if (!isset($library[$id])) {
                $library[$id] = $reward;
                $added++;
            }
        }

        return [$library, $added];
    }

    /**
     * A reward checked and cleaned; null when it isn't valid. The gift must
     * be one the calendar can give (Calendar::valid), the rarity is required,
     * an icon is a short text (an emoji), a picture an upload in Calendar::IMAGE_DIR.
     */
    public static function clean(array $reward): ?array
    {
        $id = (string) ($reward['id'] ?? '');
        $name = trim((string) ($reward['name'] ?? ''));
        $type = (string) ($reward['type'] ?? '');
        $rarity = (string) ($reward['rarity'] ?? '');
        $icon = trim((string) ($reward['icon'] ?? ''));
        $value = $reward['value'] ?? null;
        if (!preg_match('/^[a-z0-9][a-z0-9-]{0,59}$/', $id) || $name === '' || mb_strlen($name) > 80 || !in_array($type, self::TYPES, true)
            || !isset(Calendar::RARITIES[$rarity]) || mb_strlen($icon) > 8 || str_contains($icon, '<')
            || ($value !== null && $value !== '' && (!is_numeric($value) || (float) $value < 0 || (float) $value > 10000))) {
            return null;
        }
        $gift = ['type' => $type, 'amount' => (int) ($reward['amount'] ?? 0), 'rarity' => $rarity, 'choices' => $reward['choices'] ?? null,
            'image' => (string) ($reward['image'] ?? '')];
        if (!Calendar::valid($gift)) {
            return null;
        }
        $tags = array_values(array_slice(array_unique(array_filter(array_map(fn ($t) => mb_substr(trim((string) $t), 0, 30), (array) ($reward['tags'] ?? [])))), 0, 10));
        $clean = ['id' => $id, 'name' => $name, 'description' => mb_substr(trim((string) ($reward['description'] ?? '')), 0, 300), 'type' => $type,
            'amount' => $type === 'note' || $type === 'surprise' ? 0 : (int) $reward['amount'], 'rarity' => $rarity, 'icon' => $icon,
            'active' => (bool) ($reward['active'] ?? true), 'tags' => $tags, 'category' => mb_substr(trim((string) ($reward['category'] ?? '')), 0, 40)];
        $door = Calendar::clean($gift + ['text' => '']);
        if ($type === 'surprise') {
            $clean['choices'] = $door['choices'];
        }
        if (isset($door['image'])) {
            $clean['image'] = $door['image'];
        }
        $clean['value'] = $value === null || $value === '' ? self::estimate($clean) : round((float) $value, 2);

        return $clean;
    }

    /**
     * What a gift is worth in free days, for the calendar's budget: a day is
     * 1, a request 0.3, a percent off an invoice or a code 0.3 of a month's
     * day (0.3 per percent), a friend code 0.1 per percent (it brings a new
     * customer), a greeting 0, a surprise its weighted average.
     */
    public static function estimate(array $gift): float
    {
        $amount = (int) ($gift['amount'] ?? 0);
        if (($gift['type'] ?? '') === 'surprise') {
            $choices = (array) ($gift['choices'] ?? []);
            $total = array_sum(array_map(fn ($c) => (int) ($c['weight'] ?? 0), $choices));

            return $total < 1 ? 0.0 : round(array_sum(array_map(fn ($c) => self::estimate($c) * (int) $c['weight'], $choices)) / $total, 2);
        }

        return round(match ((string) ($gift['type'] ?? '')) {
            'days' => $amount,
            'requests', 'discount', 'code' => $amount * 0.3,
            'friend' => $amount * 0.1,
            default => 0,
        }, 2);
    }

    /** A door of the plan from a reward: a copy of its gift, name, icon and value, so later changes to the library don't change it. */
    public static function door(array $reward, array $extras = []): array
    {
        $door = ['type' => $reward['type'], 'amount' => (int) $reward['amount'], 'rarity' => $reward['rarity'],
            'text' => $reward['description'] !== '' ? $reward['description'] : Calendar::giftLine($reward),
            'reward' => $reward['id'], 'name' => $reward['name'], 'icon' => $reward['icon'], 'value' => (float) $reward['value']]
            + (isset($reward['choices']) ? ['choices' => $reward['choices']] : []) + (isset($reward['image']) ? ['image' => $reward['image']] : []);

        return Calendar::clean($door + array_intersect_key($extras, ['link' => 1, 'link_text' => 1]));
    }

    /**
     * Odds as saved: the five rarities, each a percent from 0 to 100 with at
     * most two decimals. Returns why they can't be used, or null when they
     * add up to exactly 100.
     */
    public static function oddsProblem(mixed $odds): ?string
    {
        if (!is_array($odds)) {
            return 'The odds are missing.';
        }
        $cents = 0;
        foreach (array_keys(Calendar::RARITIES) as $rarity) {
            $value = $odds[$rarity] ?? null;
            if (!is_numeric($value) || (float) $value < 0 || (float) $value > 100 || abs(round((float) $value * 100) - (float) $value * 100) > 1e-6) {
                return Calendar::RARITIES[$rarity] . ': a percent from 0 to 100, with at most two decimals.';
            }
            $cents += (int) round((float) $value * 100);
        }

        return $cents === 10000 ? null : 'The odds add up to ' . rtrim(rtrim(number_format($cents / 100, 2, '.', ''), '0'), '.') . '%, not 100%.';
    }

    /** The shuffle's settings as saved, with the defaults for what is missing or not valid. */
    public static function settings(?array $stored): array
    {
        $stored ??= [];
        $clean = fn (mixed $odds, array $default) => self::oddsProblem($odds) === null
            ? array_map(fn ($rarity) => round((float) $odds[$rarity], 2), array_combine(array_keys(Calendar::RARITIES), array_keys(Calendar::RARITIES))) : $default;
        $caps = [];
        foreach ((array) ($stored['type_caps'] ?? []) as $type => $cap) {
            if (in_array($type, self::TYPES, true) && $cap !== null && $cap !== '' && is_numeric($cap) && (int) $cap >= 0) {
                $caps[$type] = min(24, (int) $cap);
            }
        }
        $min = [];
        foreach (['rare', 'epic', 'legendary'] as $rarity) {
            $min[$rarity] = max(0, min(24, (int) ($stored['min'][$rarity] ?? 0)));
        }
        $maxValue = $stored['max_value'] ?? 0;

        return ['odds' => $clean($stored['odds'] ?? null, self::DEFAULT_ODDS), 'eve_odds' => $clean($stored['eve_odds'] ?? null, self::DEFAULT_EVE_ODDS),
            'no_duplicates' => (bool) ($stored['no_duplicates'] ?? true), 'allow_greetings' => (bool) ($stored['allow_greetings'] ?? false), 'type_caps' => $caps, 'min' => $min,
            'max_value' => is_numeric($maxValue) && (float) $maxValue > 0 ? round((float) $maxValue, 2) : 0.0];
    }

    /**
     * Only draw active rewards that the configured audience can actually receive.
     * Surprise choices are evaluated using the same filtering as Calendar::pick.
     * A greeting is a deliberate opt-in, never a fallback for a disabled gift.
     */
    public static function eligible(array $library, array $settings, array $rules): array
    {
        $allowGreetings = (bool) ($settings['allow_greetings'] ?? false);
        $off = $rules['off'] ?? [];
        $audiences = !empty($rules['everyone']) ? [true, false] : [true];

        return array_filter($library, static function (array $reward) use ($allowGreetings, $off, $audiences): bool {
            if (empty($reward['active'])) {
                return false;
            }
            foreach ($audiences as $subscriber) {
                if ($reward['type'] === 'surprise') {
                    $choices = array_filter($reward['choices'] ?? [], fn ($choice) => !in_array($choice['type'], $off, true)
                        && ($subscriber || !in_array($choice['type'], Calendar::NEEDS_SUBSCRIPTION, true)));
                    if ($choices === [] || (!$allowGreetings && in_array('note', array_column($choices, 'type'), true))) {
                        return false;
                    }
                } elseif (in_array($reward['type'], $off, true)
                    || (!$subscriber && in_array($reward['type'], Calendar::NEEDS_SUBSCRIPTION, true))
                    || (!$allowGreetings && $reward['type'] === 'note')) {
                    return false;
                }
            }

            return true;
        });
    }

    /** How many active rewards each rarity has. @return array<string, int> */
    public static function counts(array $library): array
    {
        $counts = array_fill_keys(array_keys(Calendar::RARITIES), 0);
        foreach ($library as $reward) {
            if (!empty($reward['active'])) {
                $counts[$reward['rarity']]++;
            }
        }

        return $counts;
    }

    /**
     * Why a shuffle of a full calendar can't work with this library and these
     * settings (empty: it can). Warnings, not errors, when only the odds and
     * the calendar will differ.
     *
     * @return array{errors: string[], warnings: string[]}
     */
    public static function feasibility(array $library, array $settings, array $rules = Calendar::DEFAULT_RULES): array
    {
        $counts = self::counts(self::eligible($library, $settings, $rules));
        $errors = $warnings = [];
        $active = array_sum($counts);
        if ($settings['no_duplicates'] && $active < 24) {
            $errors[] = 'Only ' . $active . ' active reward(s): 24 different rewards are needed for 24 doors without repeats.';
        }
        foreach ($settings['min'] as $rarity => $n) {
            if ($n > 0 && $settings['no_duplicates'] && $counts[$rarity] < $n) {
                $errors[] = 'At least ' . $n . ' ' . Calendar::RARITIES[$rarity] . ' door(s) are asked for, but only ' . $counts[$rarity] . ' ' . Calendar::RARITIES[$rarity] . ' reward(s) are active.';
            }
        }
        if (array_sum($settings['min']) > 24) {
            $errors[] = 'The minimums ask for more than 24 doors.';
        }
        foreach (['odds' => 'doors 1 to 23', 'eve_odds' => 'door 24'] as $key => $where) {
            $usable = array_filter(array_keys(Calendar::RARITIES), fn ($r) => $settings[$key][$r] > 0 && $counts[$r] > 0);
            if ($usable === []) {
                $errors[] = 'No rarity with odds above 0% has active rewards for ' . $where . '.';
            }
            foreach (Calendar::RARITIES as $rarity => $name) {
                if ($settings[$key][$rarity] > 0 && $counts[$rarity] === 0) {
                    $warnings[] = $name . ' has ' . $settings[$key][$rarity] . '% for ' . $where . ' but no active rewards: those draws go to the other rarities.';
                }
            }
        }
        $expected = (int) ceil($settings['odds']['legendary'] * 23 / 100 + $settings['eve_odds']['legendary'] / 100);
        if ($settings['no_duplicates'] && $expected > $counts['legendary'] && $counts['legendary'] > 0) {
            $warnings[] = 'About ' . $expected . ' Legendary door(s) are expected, but only ' . $counts['legendary'] . ' Legendary reward(s) are active: the rest go to other rarities.';
        }

        return ['errors' => $errors, 'warnings' => $warnings];
    }

    /** Check the effective plan, including legacy doors and manual edits. */
    public static function checkLimits(array $doors, array $settings): void
    {
        $used = array_column($doors, 'reward');
        $types = array_count_values(array_column($doors, 'type'));
        if ($settings['max_value'] > 0 && self::value($doors) > $settings['max_value']) {
            throw new RuntimeException('The calendar exceeds the budget.');
        }
        if ($settings['no_duplicates'] && count($used) !== count(array_unique($used))) {
            throw new RuntimeException('The doors contain duplicate rewards.');
        }
        foreach ($settings['type_caps'] as $type => $cap) {
            if (($types[$type] ?? 0) > $cap) {
                throw new RuntimeException('The doors exceed the limit for ' . $type . '.');
            }
        }
    }

    /**
     * Shuffle: new rewards behind doors $days of a draft (day => door), drawn
     * from the active library. For each door a rarity is drawn by the odds
     * (door 24 by its own), then a reward of that rarity at random. The other
     * doors stay and count: no reward twice (by id) when no_duplicates is on,
     * no more of a kind than type_caps, the minimum Rare, Epic and Legendary
     * doors, and the total value under max_value. A rarity without a reward
     * that fits is left out of that draw and noted. Throws with a message
     * when the rules can't be met.
     *
     * @param  int[]  $days
     * @param  callable(int, int): int  $random
     * @return array{doors: array<int, array<string, mixed>>, notes: string[]}
     */
    public static function shuffle(array $library, array $settings, array $doors, array $days, callable $random, array $rules = Calendar::DEFAULT_RULES): array
    {
        $days = array_values(array_unique(array_filter($days, fn ($d) => $d >= 1 && $d <= 24)));
        $available = array_values(self::eligible($library, $settings, $rules));
        if ($days !== [] && $available === []) {
            throw new RuntimeException('No eligible rewards. Enable real gift types under Who and which gifts, or install more rewards for the selected audience.');
        }
        $kept = array_diff_key($doors, array_flip($days));
        $used = array_column($kept, 'reward');
        $types = array_count_values(array_column($kept, 'type'));
        $rarities = array_count_values(array_map(fn ($d) => Calendar::rarity($d), $kept));
        $value = self::value($kept);
        self::checkLimits($kept, $settings);
        $notes = [];

        $fits = function (array $reward) use (&$used, &$types, &$value, $settings): bool {
            return !($settings['no_duplicates'] && in_array($reward['id'], $used, true))
                && !(isset($settings['type_caps'][$reward['type']]) && ($types[$reward['type']] ?? 0) >= $settings['type_caps'][$reward['type']])
                && !($settings['max_value'] > 0 && $value + (float) $reward['value'] > $settings['max_value'] + 1e-9);
        };
        $take = function (int $day, array $reward) use (&$doors, &$used, &$types, &$rarities, &$value): void {
            $doors[$day] = self::door($reward, $doors[$day] ?? []);
            $used[] = $reward['id'];
            $types[$reward['type']] = ($types[$reward['type']] ?? 0) + 1;
            $rarities[$reward['rarity']] = ($rarities[$reward['rarity']] ?? 0) + 1;
            $value += (float) $reward['value'];
        };
        $pickOf = function (string $rarity) use ($available, $fits, $random): ?array {
            $candidates = array_values(array_filter($available, fn ($r) => $r['rarity'] === $rarity && $fits($r)));

            return $candidates === [] ? null : $candidates[$random(0, count($candidates) - 1)];
        };

        // The minimums first, on doors drawn at random (door 24 only for a rarity its own odds allow).
        $open = $days;
        foreach (['legendary', 'epic', 'rare'] as $rarity) {
            $need = $settings['min'][$rarity] - ($rarities[$rarity] ?? 0);
            while ($need-- > 0) {
                $slots = array_values(array_filter($open, fn ($d) => $settings[$d === 24 ? 'eve_odds' : 'odds'][$rarity] > 0));
                $reward = $pickOf($rarity);
                if ($slots === [] || $reward === null) {
                    throw new RuntimeException('Not enough ' . Calendar::RARITIES[$rarity] . ' rewards (or free doors) for the minimum of ' . $settings['min'][$rarity] . '.');
                }
                $day = $slots[$random(0, count($slots) - 1)];
                $take($day, $reward);
                $open = array_values(array_diff($open, [$day]));
            }
        }

        // Door 24 first: its own odds are the narrowest, so it must not find the budget or its rarities used up.
        usort($open, fn (int $a, int $b) => ($b === 24) <=> ($a === 24) ?: $a <=> $b);
        foreach ($open as $day) {
            $odds = $day === 24 ? $settings['eve_odds'] : $settings['odds'];
            $weights = [];
            foreach ($odds as $rarity => $percent) {
                if ($percent > 0) {
                    $weights[$rarity] = (int) round($percent * 100);
                }
            }
            $reward = null;
            while ($weights !== [] && $reward === null) {
                $roll = $random(1, array_sum($weights));
                foreach ($weights as $rarity => $weight) {
                    if (($roll -= $weight) <= 0) {
                        break;
                    }
                }
                $reward = $pickOf($rarity);
                if ($reward === null) {
                    $notes[$rarity . $day] = 'Door ' . $day . ': no ' . Calendar::RARITIES[$rarity] . ' reward fits the rules, so another rarity was drawn.';
                    unset($weights[$rarity]);
                }
            }
            if ($reward === null) {
                throw new RuntimeException('Door ' . $day . ': no active reward fits the odds and the rules (repeats, limits per kind, budget). Add rewards or loosen the rules.');
            }
            $take($day, $reward);
        }
        ksort($doors);

        return ['doors' => $doors, 'notes' => array_values($notes)];
    }

    /** How many of the plan's doors have each rarity, in percent: the calendar as drawn, next to the odds. @return array<string, float> */
    public static function distribution(array $doors): array
    {
        $counts = array_fill_keys(array_keys(Calendar::RARITIES), 0);
        foreach ($doors as $door) {
            $counts[Calendar::rarity($door)]++;
        }
        $n = max(1, count($doors));

        return array_map(fn ($c) => round($c * 100 / $n, 1), $counts);
    }

    /** The plan's total value in free days. */
    public static function value(array $doors): float
    {
        return round(array_sum(array_map(fn ($d) => (float) ($d['value'] ?? self::estimate($d)), $doors)), 2);
    }
}
