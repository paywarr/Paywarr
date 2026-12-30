<?php

// Render the pack views in Paymenter using empty commerce fixtures. Compare against
// the same Blade source without the additive markers, including whitespace.
use Illuminate\Support\Facades\DB;
use Paywarr\Studio\Documents;
use Paywarr\Studio\Layout;
use Paywarr\Studio\Audience;
use Qirolab\Theme\Theme;

require_once base_path('themes/paywarr/data/studio/Documents.php');
auth()->setUser(new App\Models\User(['first_name' => 'Sam', 'last_name' => 'Test']));
// Seasons emits its card stylesheet once per request. Each comparison here
// represents a separate request in the same CLI process.
$freshRequest = static function (): void {
    foreach (['styled', 'shownOnTop'] as $name) {
        (new ReflectionProperty(\Paymenter\Extensions\Others\PaywarrSeasons\EventHooks::class, $name))->setValue(null, false);
    }
};
DB::beginTransaction();
try {
    $checked = 0;
    foreach (glob(base_path('themes/paywarr-*')) as $pack) {
        $design = basename($pack);
        foreach (['rings' => 'paywarr-meridian', 'metal' => 'paywarr-ember'] as $variant => $supported) {
            $doc = Layout::blank($design);
            $doc['pages']['dashboard']['regions']['main'] = [
                ['type' => 'shop.subscriptions', 'version' => 1, 'id' => 'plan', 'variant' => $variant],
            ];
            $html = Layout::render($doc, $design, 'dashboard.main', Audience::sample('active'));
            if (!str_contains($html, 'pw-studio-' . ($supported === $design ? $variant : 'list'))) {
                throw new RuntimeException("Variant fallback for $design");
            }
        }
        $settings = collect(config('settings'))->put('theme', $design);
        $pointer = "theme_{$design}_studio_layout";
        config(['settings' => $settings]);
        Theme::set($design, 'default');
        app('view')->getFinder()->flush();
        foreach (['home' => 'home', 'dashboard' => 'dashboard.content'] as $page => $file) {
            $settings->put($pointer, '0');
            $data = ['categories' => collect(), 'active' => 0, 'pending' => 0, 'support' => false, 'tickets' => 0];
            $view = view($file, $data);
            $source = file_get_contents($view->getPath());
            $native = preg_replace("~\\{!! \\(require base_path\\('themes/paywarr/data/region.php'\\)\\)\\('[a-z.]+'\\) !!}~", '', $source);
            $freshRequest();
            $original = app('blade.compiler')::render($native, $data);
            $freshRequest();
            if ($original !== $view->render()) {
                throw new RuntimeException("Changed native output in $design $file");
            }
            $doc = Layout::blank($design);
            foreach (Layout::pages()[$page]['layout'] as $area) {
                if (isset($area['region'])) {
                    $key = $area['region'];
                    $doc['pages'][$page]['regions'][$key][] = ['type' => 'core.text', 'version' => 1,
                        'id' => $key, 'props' => ['text' => "fixture-$key"]];
                }
            }
            $settings->put($pointer, (string) Documents::store($design, $doc));
            $freshRequest();
            $html = view($file, $data)->render();
            foreach ($doc['pages'][$page]['regions'] as $key => $_) {
                $marker = "<p data-node=\"$key\">fixture-$key</p>";
                if (substr_count($html, $marker) !== 1) {
                    throw new RuntimeException("Missing region in $design $file $key");
                }
                $html = str_replace($marker, '', $html);
            }
            if ($original !== $html) {
                throw new RuntimeException("Native content lost in $design $file");
            }
            $checked++;
        }
    }
    if ($checked !== 12) {
        throw new RuntimeException('Unexpected design count');
    }
    echo "studio-views-ok\n";
} finally {
    DB::rollBack();
}
