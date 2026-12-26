<?php

namespace Paymenter\Extensions\Others\PaywarrThemeStudio;

use Closure;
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

    /** A synthetic frame must never dispatch a customer route or invoke a real integration. */
    public static function fragments(string $design, array $document, string $page, string $stage): array
    {
        require_once base_path('themes/paywarr/data/studio/Layout.php');
        $audience = \Paywarr\Studio\Audience::sample($stage);
        $pages = \Paywarr\Studio\Layout::pages();
        abort_unless(isset($pages[$page]), 404);
        \Paywarr\Studio\Layout::validate($document, $design);
        $html = [];
        foreach ($pages[$page]['layout'] as $entry) {
            if (isset($entry['slot'])) {
                $html[$entry['slot']] = '<div class="slot">' . e(__(ucfirst($entry['slot']))) . '</div>';
                continue;
            }
            $region = $entry['region'];
            if (!isset($document['pages'][$page]['regions'][$region])) {
                continue;
            }
            $html[$region] = '<div data-region="' . e($region) . '">' . \Paywarr\Studio\Layout::render($document, $design, "$page.$region", $audience) . '</div>';
        }

        return $html;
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
        // A copy, set whole: config() with a dotted key would replace Paymenter's collection.
        $settings = collect(config('settings'))->put('theme', $preview['design']);
        foreach (Designs::clean($preview['design'], $preview['values']) as $name => $value) {
            $settings->put("theme_{$preview['design']}_$name", $value);
        }
        config(['settings' => $settings]);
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
