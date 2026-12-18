<?php

namespace Paymenter\Extensions\Others\PaywarrThemeStudio;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Qirolab\Theme\Theme;
use Symfony\Component\HttpFoundation\Response;

/**
 * Customer pages with the values in the studio's form, for that staff member's
 * session and only where the address asks for it (?theme-studio). The values
 * are in this request's config(); nothing is written to settings or cache.
 */
final class Preview
{
    public const QUERY = 'theme-studio';

    private const SESSION = 'paywarr-theme-studio.preview';

    public static function show(string $design, array $values): void
    {
        session()->put(self::SESSION, ['design' => $design, 'values' => $values]);
    }

    public function handle(Request $request, Closure $next): Response
    {
        $preview = $request->isMethod('GET') && $request->query->has(self::QUERY) && Auth::user()?->hasPermission('admin.settings.update')
            ? $request->session()->get(self::SESSION) : null;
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
        $response->headers->set('Cache-Control', 'no-store, private');

        return $response;
    }

    /** Hook "footer": a preview is for looking at, so nothing in it can be clicked; it keeps its place when it reloads. */
    public static function footer(): ?array
    {
        return request()->attributes->get(self::QUERY) ? ['view' => <<<'HTML'
            <script>
                document.body.inert = true;
                (() => {
                    const key = 'theme-studio' + location.pathname;
                    addEventListener('pagehide', () => sessionStorage.setItem(key, scrollY));
                    addEventListener('load', () => scrollTo(0, Number(sessionStorage.getItem(key))));
                })();
            </script>
            HTML] : null;
    }
}
