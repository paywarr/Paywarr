<?php

namespace Paymenter\Extensions\Others\PaywarrThemeStudio;

use App\Models\Category;
use App\Models\ConfigOption;
use App\Models\Product;
use Closure;
use Paywarr\Studio\Audience;
use Paywarr\Studio\Capabilities;
use Paywarr\Studio\Layout;
use Paywarr\Studio\Look;
use Paywarr\Studio\Menu;
use Illuminate\Http\Request;
use Illuminate\Session\NullSessionHandler;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Qirolab\Theme\Theme;
use Symfony\Component\HttpFoundation\Response;

/**
 * Customer pages with the values in the studio's form, for that staff member
 * and only where the address names them (?theme-studio=<mark>). The values are
 * in this request's config(); the shop's settings and their cache stay as they are.
 *
 * Not in the session: a page that is still loading writes its older copy of the
 * session last, and the newest values would be lost.
 */
final class Preview
{
    public const QUERY = 'theme-studio';

    /** The parts of a page. A preview never dispatches a customer route or refreshes a provider. */
    public static function fragments(string $design, array $document, string $page, string $stage, string $answer = 'ready', ?Audience $audience = null, ?array $shelves = null): array
    {
        require_once base_path('themes/paywarr/data/studio/Layout.php');
        $audience ??= Audience::sample($stage, $answer);
        $pages = Layout::pages();
        abort_unless(isset($pages[$page]), 404);
        Layout::validate($document, $design, false, true);
        $html = [];
        foreach ($pages[$page]['layout'] as $entry) {
            if (isset($entry['slot'])) {
                $html[$entry['slot']] = '<div class="slot" data-slot="' . e($entry['slot']) . '">' . Slots::html($entry['slot'], $audience, $shelves) . '</div>';

                continue;
            }
            $region = $entry['region'];
            $html[$region] = '<div data-region="' . e($region) . '">' . Layout::render($document, $design, "$page.$region", $audience, $shelves) . '</div>';
        }

        return $html;
    }

    /** The page as Studio's frame shows it: the parts, the menu, and the design's real stylesheets under what the document chose. */
    public static function page(string $design, array $values, array $document, string $page, string $stage, string $answer = 'ready', string $data = 'demo'): array
    {
        if (!in_array($data, ['demo', 'live'], true)) {
            throw new \InvalidArgumentException('Unknown preview data source');
        }
        require_once base_path('themes/paywarr/data/studio/Layout.php');
        $audience = $data === 'live' ? Audience::readOnlyPreview(Auth::user()) : Audience::sample($stage, $answer);
        $shelves = $data === 'live' ? (in_array($page, ['home', 'shop', 'checkout'], true) ? self::catalog($page === 'checkout') : []) : null;
        $regions = self::fragments($design, $document, $page, $stage, $answer, $audience, $shelves);
        $theme = Designs::theme($design);
        $stage = $audience->stage();
        $bars = $sides = '';
        $drawn = $document;
        if ($stage !== 'guest') {
            // The design's own menu needs a real customer; its shape is in theme.php, with the places of a shop that has everything.
            foreach (Look::SCREENS as $screen => $query) {
                $preset = $document['navigation']['preset'][$screen] ?? 'theme';
                $drawn['navigation']['preset'][$screen] = $preset === 'theme' ? $theme['menu']['shape'][$screen] ?? 'top' : $preset;
            }
            $icon = fn (string $name): string => svg($name)->toHtml();
            $nav = Menu::sample($document['navigation'] ?? [], $audience);
            $bars = Menu::html($drawn, $nav, true, $icon);
            $sides = Menu::html($drawn, $nav, false, $icon);
        }

        return ['regions' => $regions, 'bar' => $bars, 'menu' => $sides, 'head' => self::head($design, $values, $page),
            'css' => Look::css($document, $theme) . ($stage === 'guest' ? '' : Menu::css($drawn, [])) . implode("\n", Layout::moving($document)),
            'closed' => isset(Layout::pages()[$page]['needs']) && !Capabilities::has(Layout::pages()[$page]['needs'])];
    }

    /** A bounded storefront projection. Never mount Paymenter's checkout, which may add an item on GET. */
    private static function catalog(bool $withOptions): array
    {
        $relations = ['category', 'plans.prices.currency'];
        if ($withOptions) {
            $relations[] = 'configOptions.children';
        }
        $products = Product::where('hidden', false)->whereHas('category')->with($relations)->orderBy('sort')->orderBy('id')->limit(24)->get();
        $card = require base_path('themes/paywarr/data/product.php');
        $shelves = [];
        foreach ($products as $product) {
            /** @var Category $category */
            $category = $product->category;
            $shelves[$product->category_id] ??= ['name' => (string) $category->name, 'products' => []];
            $row = $card($product, $category, []);
            $row['url'] = '#';
            /** @var \Illuminate\Database\Eloquent\Collection<int, ConfigOption> $options */
            $options = $withOptions ? $product->configOptions : new \Illuminate\Database\Eloquent\Collection();
            $row['options'] = $options->map(fn (ConfigOption $option) => [
                'name' => (string) $option->name,
                'choices' => $option->children->where('hidden', false)->pluck('name')->all(),
            ])->all();
            $shelves[$product->category_id]['products'][] = $row;
        }

        return array_values($shelves);
    }

    /** @return array{key: string, html: string, dark: bool, both: bool} */
    private static function head(string $design, array $values, string $page): array
    {
        $before = config('settings');
        config(['settings' => self::settings($design, $values)]);
        try {
            $vite = app(\Illuminate\Foundation\Vite::class);
            $html = $vite(['themes/paywarr/css/app.css'], 'paywarr') . view()->file(base_path('themes/paywarr/views/layouts/colors.blade.php'))->render()
                . $vite(['themes/paywarr/css/v2.css'], 'paywarr') . $vite(["themes/$design/css/appearance.css"], $design)
                . '<style>' . (require base_path('themes/paywarr/data/look.php'))($page)['css'] . '</style><style>' . file_get_contents(base_path('themes/paywarr/data/studio/menu.css')) . '</style>';
            // Styles only: nothing of the shop's runs in the frame.
            preg_match_all('~<link\b[^>]*\brel="stylesheet"[^>]*>|<style\b.*?</style>~s', $html, $found);
            $html = implode("\n", $found[0]);

            return ['key' => substr(md5($design . $html), 0, 12), 'html' => $html, 'dark' => !(require base_path('themes/paywarr/data/scheme.php'))(), 'both' => (require base_path('themes/paywarr/data/modes.php'))() !== null];
        } finally {
            config(['settings' => $before]);
        }
    }

    /** The shop's settings with a design's values in them. A copy, set whole: config() with a dotted key would replace Paymenter's collection. */
    private static function settings(string $design, array $values): \Illuminate\Support\Collection
    {
        $settings = collect(config('settings'))->put('theme', $design);
        foreach (Designs::clean($design, $values) as $name => $value) {
            $settings->put("theme_{$design}_$name", $value);
        }

        return $settings;
    }

    /** Keeps the values for a day and returns their mark for the address. */
    public static function show(string $design, array $values): string
    {
        $preview = ['design' => $design, 'values' => $values];
        $mark = substr(md5((string) json_encode($preview)), 0, 12);
        Cache::put(self::key($mark), $preview, now()->addDay());

        return $mark;
    }

    /** The values kept under a mark, for the same design and staff member. @return array<string, mixed>|null */
    public static function values(string $design, string $mark): ?array
    {
        $preview = Cache::get(self::key($mark));

        return is_array($preview) && $preview['design'] === $design ? $preview['values'] : null;
    }

    private static function key(string $mark): string
    {
        return 'paywarr-theme-studio:' . Auth::id() . ':' . $mark;
    }

    /** Never propagate a staff preview marker to a different authority. */
    public static function sameOrigin(string $origin, string $target): bool
    {
        if (str_contains($target, '\\') || preg_match('/[\x00-\x20]/', $target)) {
            return false;
        }
        $from = parse_url($origin);
        $to = parse_url($target);

        return is_array($from) && is_array($to) && isset($from['scheme'], $from['host'])
            && !isset($to['user']) && !isset($to['pass'])
            && $from['scheme'] === ($to['scheme'] ?? null) && $from['host'] === ($to['host'] ?? null)
            && ($from['port'] ?? null) === ($to['port'] ?? null);
    }

    public function handle(Request $request, Closure $next): Response
    {
        $mark = $request->isMethod('GET') ? $request->query->all()[self::QUERY] ?? null : null;
        $preview = is_string($mark) && preg_match('/^[a-f0-9]{12}$/D', $mark) && Auth::user()?->hasPermission('admin.settings.update')
            ? Cache::get(self::key($mark)) : null;
        if (!is_array($preview) || !isset(Designs::all()[$preview['design']])) {
            return $next($request);
        }
        config(['settings' => self::settings($preview['design'], $preview['values'])]);
        Theme::set($preview['design'], 'default');
        app('view')->getFinder()->flush();
        $request->attributes->set(self::QUERY, true);

        $response = $next($request);
        // A page that leads on to another one of the shop is still the preview there.
        if ($response->isRedirection() && self::sameOrigin(url('/'), $to = (string) $response->headers->get('Location'))) {
            [$address, $fragment] = array_pad(explode('#', $to, 2), 2, null);
            $response->headers->set('Location', $address . (str_contains($address, '?') ? '&' : '?') . self::QUERY . '=' . $mark
                . ($fragment !== null ? '#' . $fragment : ''));
        }
        $response->headers->set('Referrer-Policy', 'no-referrer');
        $response->headers->set('Cache-Control', 'no-store, private');
        // The preview only looks. Its older copy of the session would erase what the studio said meanwhile ("Published").
        $request->session()->setHandler(new NullSessionHandler());

        return $response;
    }

    /** Hook "footer": a preview is for looking at, so nothing in it can be clicked. A question to this staff member is not part of the design. */
    public static function footer(): ?array
    {
        return request()->attributes->get(self::QUERY) ? ['view' => <<<'HTML'
            <style>body > [role="dialog"] { display: none !important; }</style>
            <script>
                document.body.inert = true;
            </script>
            HTML] : null;
    }
}
