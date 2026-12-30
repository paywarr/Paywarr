<?php

namespace Paymenter\Extensions\Others\PaywarrThemeStudio;

use App\Admin\Pages\Settings;
use App\Attributes\ExtensionMeta;
use App\Classes\Extension\Extension;
use App\Helpers\ExtensionHelper;
use Filament\Forms\Components\Field;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\View;
use Livewire\Livewire;
use Paymenter\Extensions\Others\PaywarrThemeStudio\Admin\Pages\ThemeStudio;

/**
 * Edits the fields a design lists in its own theme.php, as a draft that
 * customers don't see until it is published. Knows no design by name: the
 * designs, their fields and the published values are Paymenter's own.
 */
#[ExtensionMeta(
    name: 'Paywarr Theme Studio',
    description: 'Change the shop\'s design in a draft with a live preview, and publish it when it is ready. Works with every design, and replaces the fields under Settings → Theme.',
    version: '1.0.0',
    author: 'Paywarr',
    url: 'https://github.com/Lolles1911/Paywarr',
)]
class PaywarrThemeStudio extends Extension
{
    public function boot()
    {
        ExtensionHelper::registerMiddleware(Preview::class);
        Event::listen('permissions', static fn () => ['admin' => ['studio' => [
            'edit' => __('Edit Studio layouts'), 'preview' => __('Preview Studio layouts'),
            'publish' => __('Publish Studio layouts'), 'restore' => __('Restore Studio versions'),
            'import' => __('Import Studio layouts'),
        ]]]);
        Event::listen('footer', fn () => Preview::footer());
        Route::get('/paywarr-studio/{version}/{file}', [self::class, 'script'])->where(['version' => '[a-f0-9]{12}', 'file' => '[a-z]+\.mjs'])->name('paywarr.studio.script');
        View::addNamespace('paywarr-theme-studio', __DIR__ . '/resources/views');
        Field::configureUsing(fn (Field $field) => self::onePlace($field));
    }

    /**
     * The editor's modules, sent by the shop itself: many web servers do not know .mjs, and a browser refuses a module of another type.
     * They import each other by name, so the version is a folder: a cache can never mix two releases.
     */
    public static function script(string $version, string $file): \Symfony\Component\HttpFoundation\BinaryFileResponse
    {
        abort_unless(is_file($path = public_path("paywarr/studio/$file")), 404);

        return response()->file($path, ['Content-Type' => 'text/javascript; charset=utf-8', 'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => $version === self::version() ? 'public, max-age=31536000, immutable' : 'no-store']);
    }

    public static function version(): string
    {
        return substr(md5(implode('', array_map('md5_file', glob(public_path('paywarr/studio/*')) ?: []))), 0, 12);
    }

    /**
     * While the studio is installed, Settings → Theme only leads to it, so a design is edited in one place.
     * Fields the studio cannot edit stay there. What is hidden there is not saved from there.
     */
    private static function onePlace(Field $field): void
    {
        $name = (string) $field->getName();
        if (!str_starts_with($name, 'theme') || !Livewire::current() instanceof Settings) {
            return;
        }
        $design = (string) config('settings.theme', 'default');
        if ($name === 'theme') {
            /** @var view-string $view Registered in boot(), which static analysis does not run. */
            $view = 'paywarr-theme-studio::settings';
            $field->dehydrated(false)->view($view, [
                'name' => Designs::all()[$design] ?? $design,
                'url' => ThemeStudio::canAccess() ? ThemeStudio::getUrl() : null,
            ]);
        } elseif (isset(Designs::fields($design)[substr($name, strlen("theme_{$design}_"))])) {
            $field->hidden();
        }
    }
}
