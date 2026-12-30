<?php

namespace Paymenter\Extensions\Others\PaywarrConsole;

use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Support\Facades\FilamentView;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\View;
use Throwable;

/** Before an admin page: remembers the chosen shell (?shell=classic|console), and opens Today instead of the old dashboard. */
final class StartInConsole
{
    public static function serving(): void
    {
        $request = request();
        if (Filament::getCurrentPanel()?->getId() === 'admin' && !Shell::on()) {
            // The way back: the classic admin has its own menu for the person signed in. A whole new page, not a change inside this
            // one: Livewire fetches such a link when it is pressed, which would already choose, and it keeps the old look's styles.
            FilamentView::spaUrlExceptions(['*?shell=*']);
            Filament::getCurrentPanel()->userMenuItems(['paywarr-console' => Action::make('paywarr-console')->label('Paywarr Console')->icon('ri-layout-left-line')->url(url('/admin?shell=console'))]);
        }
        if (Filament::getCurrentPanel()?->getId() === 'admin' && Shell::on()) {
            // Two of Filament's frames, the page layout and the page heading, for this request only.
            View::prependNamespace('filament-panels', __DIR__ . '/resources/filament');
            Words::install();
        }
        if (!$request->isMethod('GET') || !$request->is('admin', 'admin/*') || !$request->hasSession() || Filament::getCurrentPanel()?->getId() !== 'admin') {
            return;
        }
        $shell = $request->query('shell');
        if (in_array($shell, ['classic', 'console'], true)) {
            // Someone without a role may not open the admin at all; the panel answers that itself.
            if ($request->user()?->role === null) {
                return;
            }
            Shell::choose($shell);
            // The same page in the other look. One only the console has leads on to the start, below.
            throw new HttpResponseException(redirect($request->fullUrlWithoutQuery('shell')));
        }
        // The console's own pages have no look in the classic admin.
        if (!Shell::on() && str_starts_with(ltrim((string) $request->route()?->getActionName(), '\\'), __NAMESPACE__ . '\\Admin\\Pages\\')) {
            throw new HttpResponseException(redirect('/admin'));
        }
        if (Shell::on() && ($guided = self::guided($request))) {
            throw new HttpResponseException(redirect($guided));
        }
        $today = null;
        try {
            if ($request->is('admin') && Shell::on() && $request->user()?->role) {
                $today = Admin\Pages\Today::getUrl(panel: 'admin');
            }
        } catch (Throwable $e) {
            report($e); // The classic dashboard is always there.
        }
        if ($today !== null) {
            throw new HttpResponseException(redirect($today));
        }
    }

    /** Paymenter's create and edit addresses lead to the console's flow, so every existing link does. ?plain opens the page itself. */
    private static function guided(\Illuminate\Http\Request $request): ?string
    {
        if ($request->has('plain') || !preg_match('/^filament\.admin\.(?:[\w-]+\.)?resources\.([\w-]+)\.(create|edit)$/', (string) $request->route()?->getName(), $m) || Guide::component($m[1], $m[2] === 'create') === null) {
            return null;
        }
        $query = $request->getQueryString();

        return Admin\Pages\Compose::getUrl(['thing' => $m[1], 'record' => $m[2] === 'edit' ? (string) $request->route()->originalParameter('record') : null], panel: 'admin') . ($query ? "?$query" : '');
    }
}
