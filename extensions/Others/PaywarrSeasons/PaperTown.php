<?php

namespace Paymenter\Extensions\Others\PaywarrSeasons;

use App\Models\User;
use DateTimeImmutable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;

/**
 * The Paper Town: the Christmas calendar as a town cut from paper and lit from behind. Every door is a house;
 * opening one lights it, from the harbour up to the star. A page of its own, so no theme changes it and it
 * changes no theme. It draws what ChristmasCalendar decided: a locked door holds nothing but its number.
 */
final class PaperTown
{
    private const FILES = ['studio.css' => 'text/css; charset=utf-8', 'town.css' => 'text/css', 'town.js' => 'application/javascript', 'grenze-gotisch.woff2' => 'font/woff2', 'hanken-grotesk.woff2' => 'font/woff2'];

    /** From the harbour to the star. */
    private const TERRACES = [[1, 6], [7, 12], [13, 18], [19, 23], [24, 24]];

    /** A house: its gable, width, eaves and ridge (0 is the sky, 262 the ground), its small windows, and what is cut in its door. */
    private const HOUSES = [
        1 => ['peak', 132, 122, 48, 'arch', 'anchor'], 2 => ['step', 126, 110, 40, 'pane', 'fish'], 3 => ['bell', 140, 128, 44, 'arch', 'cup'], 4 => ['flat', 118, 84, 84, 'pane', 'mitten'],
        5 => ['peak', 150, 134, 70, 'round', 'cone'], 6 => ['round', 124, 112, 50, 'arch', 'moon'], 7 => ['step', 138, 118, 36, 'arch', 'heart'], 8 => ['peak', 116, 98, 22, 'pane', 'candle'],
        9 => ['hip', 152, 128, 84, 'round', 'tree'], 10 => ['bell', 122, 106, 28, 'pane', 'bell'], 11 => ['flat', 134, 92, 92, 'arch', 'bird'], 12 => ['peak', 142, 126, 52, 'pane', 'drum'],
        13 => ['round', 136, 118, 44, 'round', 'sun'], 14 => ['peak', 120, 104, 20, 'arch', 'apple'], 15 => ['step', 144, 126, 46, 'pane', 'skate'], 16 => ['hip', 128, 108, 62, 'arch', 'flake'],
        17 => ['bell', 146, 124, 40, 'round', 'bow'], 18 => ['flat', 116, 78, 78, 'pane', 'key'], 19 => ['peak', 138, 116, 34, 'arch', 'lantern'], 20 => ['step', 120, 100, 24, 'round', 'horn'],
        21 => ['round', 148, 126, 52, 'pane', 'flame'], 22 => ['bell', 126, 104, 26, 'arch', 'crown'], 23 => ['peak', 144, 120, 42, 'round', 'gift'], 24 => ['tower', 150, 118, 10, 'arch', 'star'],
    ];

    /** The cuts, each in a 40 by 40 square. */
    public const CUTS = [
        'anchor' => 'M20 3a5 5 0 0 1 2.5 9.3V15H29v4h-6.500V32.500c4.500-.8 7.500-3.600 8.500-7.500l-3 1 3.500-7 5 6-2.500-.3C33 32 27.500 37 20 37S7 32 6 24.700L3.500 25l5-6 3.500 7-3-1c1 3.900 4 6.700 8.500 7.500V19H11v-4h6.500v-2.700A5 5 0 0 1 20 3Zm0 3a2 2 0 1 0 0 4 2 2 0 0 0 0-4Z',
        'fish' => 'M3 20C9 10 21 9 28 17l9-7-2.500 10L37 30l-9-7C21 31 9 30 3 20Zm8-3a2 2 0 1 0 0 4 2 2 0 0 0 0-4Z',
        'cup' => 'M7 14h22v4h2a5.500 5.500 0 0 1 0 11h-3a11 11 0 0 1-21-5Zm22 7v5h2a2.500 2.500 0 0 0 0-5ZM13 3c4 4-2 5 1 9h-3c-3-4 3-5 0-9Zm8 0c4 4-2 5 1 9h-3c-3-4 3-5 0-9ZM6 35h24v3H6Z',
        'mitten' => 'M11 26V13a8 8 0 0 1 16 0v4c2-4 8-3 7 2-1 4-4 6-7 8Zm0 3h16v7H11Z',
        'cone' => 'M20 2l5 7 4 1-1 4 3 3-3 4 1 4-4 2-2 5-3 6-3-6-2-5-4-2 1-4-3-4 3-3-1-4 4-1Zm0 7-3 4 3 4 3-4Zm-6 8-2 3 3 4 3-4Zm12 0-4 3 3 4 3-4Zm-6 5-3 4 3 5 3-5Z',
        'moon' => 'M25 3a17 17 0 1 0 11 26A14.500 14.500 0 0 1 25 3Zm6 6 1.500 3.500L36 14l-3.500 1.500L31 19l-1.500-3.500L26 14l3.500-1.500Z',
        'heart' => 'M20 36C8 27 3 21 3 13.500A8.500 8.500 0 0 1 20 10a8.500 8.500 0 0 1 17 3.500C37 21 32 27 20 36Zm0-20-5 5 5 5 5-5Z',
        'candle' => 'M20 1c5 6 5 11 0 13-5-2-5-7 0-13Zm-5 15h10v17H15Zm-8 18h26v4H7Z',
        'tree' => 'M20 1l8 11h-4l7 9h-4l8 11H22v6h-4v-6H5l8-11H9l7-9h-4Zm0 9-2 3 2 3 2-3Zm-3 12-2 3 2 3 2-3Zm6 0-2 3 2 3 2-3Z',
        'bell' => 'M20 2a3 3 0 0 1 3 3.500c6 1.500 8 7 8 13.500 0 6 2 8 5 10H4c3-2 5-4 5-10 0-6.500 2-12 8-13.500A3 3 0 0 1 20 2Zm-4 30h8a4 4 0 0 1-8 0Z',
        'bird' => 'M3 14c5-1 7-6 13-6 7 0 9 6 11 10l10-6c0 12-8 19-18 19l-3 6h-3l2-6C9 29 8 23 9 17Zm10-1a1.500 1.500 0 1 0 0 3 1.500 1.500 0 0 0 0-3Z',
        'drum' => 'M4 12c0-3 7-6 16-6s16 3 16 6v17c0 3-7 6-16 6S4 32 4 29Zm4 5v8l5-6Zm10 2-6 10 11 1-3-11Zm14-2-6 2 5 7ZM2 3l3-1 9 5-3 1Zm36 0-3-1-9 5 3 1Z',
        'sun' => 'M20 11a9 9 0 1 1 0 18 9 9 0 0 1 0-18ZM18 1h4l-1 7h-2Zm0 38h4l-1-7h-2ZM1 18v4l7-1v-2Zm38 0v4l-7-1v-2ZM5 8l3-3 4 6-1 1Zm30 0-3-3-4 6 1 1ZM5 32l3 3 4-6-1-1Zm30 0-3 3-4-6 1-1Z',
        'apple' => 'M19 11c0-5 3-8 8-9 0 5-3 8-6 9 8-3 14 2 14 10 0 9-6 16-11 16-2 0-3-1-4-1s-2 1-4 1C11 37 5 30 5 21c0-8 6-13 14-10Zm-8 7c-2 2-2 6 0 9 0-4 0-6 3-9Z',
        'skate' => 'M9 3h13v14c2 4 11 3 12 11H9Zm3 5v3h7V8Zm0 6v3h7v-3ZM11 28h3v5h-3Zm15 0h3v5h-3ZM5 32h29c2 0 2-2 2-3l2 1c0 4-1 6-4 6H5Z',
        'flake' => 'M18.500 2h3v7l4-3 1 2-5 4v5l4.500-2.500 1-6.500 2.500.500-.8 4.700 6-3.500 1.500 2.600-6 3.500 4.400 1.700-.9 2.300-6-2.300L23 20l4.700 2.500 6-2.300.9 2.300-4.400 1.700 6 3.500-1.500 2.600-6-3.500.8 4.700-2.500.500-1-6.500-4.500-2.500v5l5 4-1 2-4-3v7h-3v-7l-4 3-1-2 5-4v-5L14 25.500 13 32l-2.500-.5.800-4.700-6 3.500-1.500-2.600 6-3.500-4.400-1.700.9-2.300 6 2.300L17 20l-4.700-2.500-6 2.300-.9-2.300 4.400-1.700-6-3.500 1.500-2.600 6 3.500-.8-4.700L13 8l1 6.500 4.500 2.500v-5l-5-4 1-2 4 3Z',
        'bow' => 'M20 14C15 5 3 4 3 12s11 9 14 7L8 37l7-4 2 5 3-15 3 15 2-5 7 4-9-18c3 2 14 1 14-7s-12-7-17 2Z',
        'key' => 'M20 2a9 9 0 0 1 2 17.700V24h6v4h-6v3h4v4h-4v3h-4V19.700A9 9 0 0 1 20 2Zm0 4a5 5 0 1 0 0 10 5 5 0 0 0 0-10Z',
        'lantern' => 'M18 1h4v3l7 6v3h-1v19h2v5H10v-5h2V13h-1v-3l7-6Zm-3 13v16h10V14Zm5 2c4 5 4 9 0 11-4-2-4-6 0-11Z',
        'horn' => 'M3 6h5c0 13 6 20 15 20 5 0 8-4 8-8a5 5 0 0 0-8-3l-2-3c6-5 15-1 15 7 0 8-6 13-13 13C11 32 3 22 3 6Zm9 26h20v4H12Z',
        'flame' => 'M21 2c1 9 12 13 12 23 0 8-6 13-13 13S7 33 7 25c0-6 4-9 6-13 2 2 3 4 3 7 4-4 6-10 5-17Zm-1 20c-3 4-5 6-5 9a5 5 0 0 0 10 0c0-3-2-5-5-9Z',
        'crown' => 'M3 10l9 8 8-14 8 14 9-8-4 21H7Zm17 9-3 4 3 4 3-4ZM7 33h26v4H7Z',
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

        return self::view($now, $rules, $opened, $may, ['notice' => $notice, 'error' => $error, 'odds' => Calendar::odds($plan, $rules),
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

        return response()->view('paywarr-seasons::paper-town', $more + ['preview' => null, 'doors' => $doors, 'today' => $today, 'may' => $may, 'rules' => $rules, 'year' => (int) $now->format('Y'),
            'cards' => array_combine(array_keys($opened), array_map(self::card(...), array_keys($opened), $opened)), 'terraces' => array_reverse(self::TERRACES), 'lit' => count($opened),
            'left' => $today >= 1 && $today < 24 ? $now->modify('tomorrow')->getTimestamp() - $now->getTimestamp() : null,
            'mood' => ChristmasCalendar::setting('calendar_motion', ['full', 'calm', 'off']), 'light' => ChristmasCalendar::setting('calendar_light', ['ember', 'frost', 'fir']),
            'snow' => ChristmasCalendar::setting('amount', ['normal', 'calm', 'lots']), 'cuts' => self::CUTS]);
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

    /** One of the town's own files, kept a year under its version. */
    public static function file(string $version, string $file)
    {
        abort_unless(isset(self::FILES[$file]), 404);

        return response((string) file_get_contents(__DIR__ . '/town/' . $file), 200, ['Content-Type' => self::FILES[$file], 'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => hash_equals(self::version(), $version) ? 'public, max-age=31536000, immutable' : 'public, max-age=300']);
    }

    public static function version(): string
    {
        return substr(hash('sha256', implode('', array_map(fn ($file) => hash_file('sha256', __DIR__ . '/town/' . $file), ['town.css', 'town.js', 'studio.css']))), 0, 16);
    }

    /** A house as SVG paths: the wall, the snow on its roof and its small windows. The door is the page's own. */
    public static function house(int $day): array
    {
        [$gable, $width, $eaves, $ridge, $window, $cut] = self::HOUSES[$day];
        $l = 100 - $width / 2;
        $r = 100 + $width / 2;
        $roof = match ($gable) {
            'peak' => "M$l $eaves L100 $ridge L$r $eaves",
            'hip' => 'M' . ($l - 6) . " $eaves L" . ($l + 30) . " $ridge H" . ($r - 30) . ' L' . ($r + 6) . " $eaves",
            'flat' => 'M' . ($l - 5) . " $eaves V" . ($eaves - 12) . ' H' . ($r + 5) . " V$eaves",
            'round' => "M$l $eaves C$l " . ($ridge + 8) . ' ' . (100 - $width * .3) . " $ridge 100 $ridge S$r " . ($ridge + 8) . " $r $eaves",
            'bell' => "M$l $eaves C" . ($l + 4) . ' ' . ($eaves - 26) . ' ' . (100 - $width * .16) . ' ' . ($eaves - 14) . ' ' . (100 - $width * .17) . ' ' . (($eaves + $ridge) / 2) . " Q100 $ridge " . (100 + $width * .17) . ' ' . (($eaves + $ridge) / 2)
                . ' C' . (100 + $width * .16) . ' ' . ($eaves - 14) . ' ' . ($r - 4) . ' ' . ($eaves - 26) . " $r $eaves",
            'step' => self::steps($l, $r, $eaves, $ridge),
            default => "M$l $eaves H" . ($l + 38) . ' V66 L100 ' . $ridge . ' L' . ($r - 38) . " 66 V$eaves H$r",
        };
        $holes = '';
        $rows = $gable === 'tower' ? [84] : ($eaves > 112 ? [$eaves - 8] : [min($eaves + 2, 100), min($eaves + 27, 125)]);
        foreach ($rows as $y) {
            foreach ($width > 130 && $gable !== 'tower' ? [-26, 0, 26] : [-15, 15] as $x) {
                $holes .= match ($window) {
                    'arch' => 'M' . (94 + $x) . ' ' . ($y + 16) . 'v-10a6 6 0 0 1 12 0v10Z',
                    'round' => 'M' . (93 + $x) . ' ' . ($y + 8) . 'a7 7 0 1 1 14 0a7 7 0 1 1-14 0Z',
                    default => 'M' . (94 + $x) . " {$y}h5v7h-5Zm7 0h5v7h-5Zm-7 9h5v7h-5Zm7 0h5v7h-5Z",
                };
            }
        }

        return ['wall' => $roof . ' V262 H' . match ($gable) { 'hip' => $l - 6, 'flat' => $l - 5, default => $l } . ' Z', 'roof' => $roof, 'windows' => $holes, 'cut' => $cut, 'chimney' => in_array($gable, ['peak', 'hip', 'flat'], true) ? (int) ($gable === 'hip' ? 88 : ($day % 2 ? $l + 16 : $r - 30)) : null, 'top' => $ridge, 'eaves' => $eaves, 'tower' => $gable === 'tower'];
    }

    private static function steps(float $l, float $r, float $eaves, float $ridge): string
    {
        $n = 4;
        $dx = ($r - $l) / 2 / $n * .8;
        $dy = ($eaves - $ridge) / $n;
        $up = $down = '';
        for ($i = 0; $i < $n; $i++) {
            $up .= " v-$dy h$dx";
            $down .= " h$dx v$dy";
        }

        return "M$l $eaves$up H" . ($r - $n * $dx) . $down;
    }
}
