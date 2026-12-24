<?php

namespace Paymenter\Extensions\Others\PaywarrSeasons;

use App\Models\User;
use DateTimeImmutable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;

/**
 * The Northern Lights: the Christmas calendar as a hall of 24 doors under a living sky. A page of its own, so no
 * theme changes it and it changes no theme. It draws what ChristmasCalendar decided: a door that is not open holds
 * nothing but its number, and nothing on the page tells what is behind it.
 */
final class NorthernLights
{
    private const TYPES = ['css' => 'text/css; charset=utf-8', 'js' => 'application/javascript', 'woff2' => 'font/woff2', 'webp' => 'image/webp'];

    /** The cuts, each in a 40 by 40 square. */
    public const CUTS = [
        'candle' => 'M20 1c5 6 5 11 0 13-5-2-5-7 0-13Zm-5 15h10v17H15Zm-8 18h26v4H7Z',
        'bird' => 'M3 14c5-1 7-6 13-6 7 0 9 6 11 10l10-6c0 12-8 19-18 19l-3 6h-3l2-6C9 29 8 23 9 17Zm10-1a1.500 1.500 0 1 0 0 3 1.500 1.500 0 0 0 0-3Z',
        'sun' => 'M20 11a9 9 0 1 1 0 18 9 9 0 0 1 0-18ZM18 1h4l-1 7h-2Zm0 38h4l-1-7h-2ZM1 18v4l7-1v-2Zm38 0v4l-7-1v-2ZM5 8l3-3 4 6-1 1Zm30 0-3-3-4 6 1 1ZM5 32l3 3 4-6-1-1Zm30 0-3 3-4-6 1-1Z',
        'key' => 'M20 2a9 9 0 0 1 2 17.700V24h6v4h-6v3h4v4h-4v3h-4V19.700A9 9 0 0 1 20 2Zm0 4a5 5 0 1 0 0 10 5 5 0 0 0 0-10Z',
        'gift' => 'M4 13h14v7H4Zm18 0h14v7H22ZM6 23h12v14H6Zm16 0h12v14H22ZM19 11C15 1 6 3 9 9c1 2 5 3 10 2Zm2 0c4-10 13-8 10-2-1 2-5 3-10 2Z',
        'tag' => 'M3 4l15-1 20 20-15 15L3 18Zm7 3a3 3 0 1 0 0 6 3 3 0 0 0 0-6Zm5 9a3.500 3.500 0 1 0 0 7 3.500 3.500 0 0 0 0-7Zm12-1L17 30h3l10-15Zm-1 9a3.500 3.500 0 1 0 0 7 3.500 3.500 0 0 0 0-7Z',
        'star' => 'M20 0l3.500 12.500L34 6l-6.500 10.500L40 20l-12.500 3.500L34 34l-10.500-6.500L20 40l-3.500-12.500L6 34l6.500-10.500L0 20l12.500-3.500L6 6l10.500 6.500Zm0 15-5 5 5 5 5-5Z',
    ];

    /** The cut a gift is shown with. */
    public const ART = ['days' => 'sun', 'requests' => 'gift', 'discount' => 'tag', 'code' => 'key', 'friend' => 'bird', 'note' => 'candle', 'surprise' => 'star', 'random' => 'star'];

    /** The page for a customer. */
    public static function page(User $user, DateTimeImmutable $now, string $notice = '', string $error = '')
    {
        $year = (int) $now->format('Y');
        $rules = ChristmasCalendar::rules();
        $plan = ChristmasCalendar::plan($year);
        $opened = ChristmasCalendar::opened($user, $year);
        $discount = ChristmasCalendar::pendingDiscount($user);
        $may = ChristmasCalendar::mayOpen($user, $rules);

        return self::view($now, $rules, $opened, $may, ['notice' => $notice, 'error' => $error, 'limited' => ChristmasCalendar::limited((int) $now->format('Y')), 'odds' => Calendar::odds($plan, $rules),
            'discount' => $discount ? PaywarrSeasons::t(':percent% off your next invoice is waiting for you (until :date).', ['percent' => $discount['percent'], 'date' => date(PaywarrSeasons::t('M j, Y'), $discount['until'])]) : null]);
    }

    /**
     * What staff see before it opens: the plan's (or its draft's) gifts on a day of December, on made-up doors.
     * Nothing is given, counted or kept, and the browser has no address to open a door at.
     */
    public static function preview(int $year, int $day)
    {
        abort_unless((bool) Auth::user()?->hasPermission('admin.services.view'), 403);
        $rules = ChristmasCalendar::rules();
        $doors = ChristmasCalendar::draft($year)['doors'] ?? ChristmasCalendar::plan($year);
        $now = new DateTimeImmutable(sprintf('%d-12-%02d 18:00', $year, max(1, min(31, $day))), PaywarrSeasons::zone());
        $opened = $gifts = [];
        foreach ($doors as $d => $door) {
            $gift = Draw::gift($door, $d, $rules, Draw::limits(null), Draw::START, true, random_int(...))['gift'];
            $got = $gift + ['text' => $door['text'], 'got' => '', 'surprise' => $door['type'] === 'surprise', 'code' => in_array($gift['type'], ['code', 'friend'], true) ? 'XMAS-TEST-ONLY' : null, 'image' => $door['image'] ?? null]
                + ($door['type'] === $gift['type'] ? ['name' => $door['name'] ?? null, 'icon' => $door['icon'] ?? null] : []);
            if ($d < min(24, $day)) {
                $opened[$d] = $got;
            } elseif ($d <= $day) {
                $gifts[$d] = self::card($d, $got);
            }
        }

        return self::view($now, $rules, $opened, true, ['odds' => Calendar::odds($doors, $rules), 'discount' => null, 'notice' => '', 'error' => '', 'preview' => $gifts]);
    }

    private static function view(DateTimeImmutable $now, array $rules, array $opened, bool $may, array $more)
    {
        $today = Calendar::isOpen($now) ? (int) $now->format('j') : 0;
        $doors = [];
        foreach (range(1, 24) as $day) {
            $doors[$day] = match (true) {
                isset($opened[$day]) => 'open',
                $may && Calendar::canOpen($day, $now, $rules['catch_up']) => 'ready',
                Calendar::missed($day, $now, $rules['catch_up']) => 'missed',
                default => 'locked',
            };
        }
        krsort($opened);

        return response()->view('paywarr-seasons::northern-lights', $more + ['preview' => null, 'doors' => $doors, 'today' => $today, 'may' => $may, 'rules' => $rules, 'year' => (int) $now->format('Y'),
            'cards' => array_combine(array_keys($opened), array_map(self::card(...), array_keys($opened), $opened)), 'lit' => count($opened),
            'left' => $today >= 1 && $today < 24 ? $now->modify('tomorrow')->getTimestamp() - $now->getTimestamp() : null,
            'mood' => ChristmasCalendar::setting('calendar_motion', ['full', 'calm', 'off']), 'light' => ChristmasCalendar::setting('calendar_light', ['aurora', 'ember', 'frost']),
            'snow' => ChristmasCalendar::setting('amount', ['normal', 'calm', 'lots'])]);
    }

    /** What an opened door shows: only what this customer already has. */
    public static function card(int $day, array $got): array
    {
        $rarity = Calendar::rarity($got);
        $image = Calendar::imagePath((string) ($got['image'] ?? ''));
        $type = (string) ($got['type'] ?? 'note');
        $n = (int) ($got['amount'] ?? 0);
        $value = match ([$type, $n === 1]) {
            ['days', true] => PaywarrSeasons::t('One free day'), ['days', false] => PaywarrSeasons::t(':n free days', ['n' => $n]),
            ['requests', true] => PaywarrSeasons::t('One free request'), ['requests', false] => PaywarrSeasons::t(':n free requests', ['n' => $n]),
            default => ChristmasCalendar::giftLabel(['name' => null] + $got),
        };
        $name = (string) (($got['name'] ?? '') ?: $value);

        return ['day' => $day, 'type' => $type, 'rarity' => $rarity, 'rarityName' => PaywarrSeasons::t(Calendar::RARITIES[$rarity]), 'name' => $name, 'value' => $value === $name ? '' : $value,
            'big' => match ($type) {
                'days', 'requests' => (string) (int) $got['amount'], 'discount', 'code', 'friend' => (int) $got['amount'] . '%', default => ''
            },
            'text' => (string) ($got['text'] ?? ''), 'got' => ($got['got'] ?? '') === ($got['text'] ?? '') ? '' : (string) ($got['got'] ?? ''), 'code' => (string) ($got['code'] ?? ''), 'surprise' => !empty($got['surprise']),
            'image' => $image !== null ? Storage::disk('public')->url($image) : '', 'link' => (string) Calendar::safeLink((string) ($got['link'] ?? '')), 'linkText' => (string) (($got['link_text'] ?? '') ?: PaywarrSeasons::t('Open'))];
    }

    /** One of the page's own files, kept a year under its version. */
    public static function file(string $version, string $file)
    {
        abort_unless(preg_match('/^[a-z0-9-]{1,40}\.(css|js|woff2|webp)$/D', $file, $kind) === 1 && is_file(__DIR__ . '/lights/' . $file), 404);

        return response((string) file_get_contents(__DIR__ . '/lights/' . $file), 200, ['Content-Type' => self::TYPES[$kind[1]], 'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => hash_equals(self::version(), $version) ? 'public, max-age=31536000, immutable' : 'public, max-age=300']);
    }

    /** Changes when any of the files does; read once a request. */
    public static function version(): string
    {
        static $version;

        return $version ??= substr(hash('sha256', implode('', array_map(fn ($file) => basename($file) . filesize($file) . (str_ends_with($file, 's') ? hash_file('sha256', $file) : ''), glob(__DIR__ . '/lights/*') ?: []))), 0, 16);
    }
}
