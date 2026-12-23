<?php

namespace Paymenter\Extensions\Others\PaywarrConsole;

use Filament\Facades\Filament;
use Illuminate\Http\Exceptions\HttpResponseException;
use Throwable;

/** Before an admin page: remembers the chosen shell (?shell=classic|console), and opens Today instead of the old dashboard. */
final class StartInConsole
{
    public static function serving(): void
    {
        $request = request();
        if (!$request->isMethod('GET') || !$request->is('admin', 'admin/*') || !$request->hasSession() || Filament::getCurrentPanel()?->getId() !== 'admin') {
            return;
        }
        $shell = $request->query('shell');
        if (in_array($shell, ['classic', 'console'], true)) {
            $request->session()->put(Shell::KEY, $shell);
            throw new HttpResponseException(redirect('/admin'));
        }
        if (isset(Shell::LOOKS[$look = (string) $request->query('look')])) {
            $request->session()->put(Shell::LOOK, $look);
            throw new HttpResponseException(redirect($request->url()));
        }
        // The console's own pages have no look in the classic admin.
        if (!Shell::on() && str_starts_with(ltrim((string) $request->route()?->getActionName(), '\\'), __NAMESPACE__ . '\\Admin\\Pages\\')) {
            throw new HttpResponseException(redirect('/admin'));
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
}
