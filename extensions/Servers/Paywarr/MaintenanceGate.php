<?php

namespace Paymenter\Extensions\Servers\Paywarr;

use Closure;
use Illuminate\Http\Request;
use Throwable;

/**
 * Maintenance mode: while a maintenance notice with it is on, customers get
 * the "We are back at …" page. Admins, signing in, /status, the admin panel
 * and the payment providers' webhooks are left alone (Paywarr::maintenanceBlocks).
 *
 * Added to the "web" middleware group by Paywarr::boot() while a notice with
 * maintenance mode is planned or on.
 */
class MaintenanceGate
{
    /** The booted extension. Set by Paywarr::boot(). */
    public static ?Paywarr $extension = null;

    public function handle(Request $request, Closure $next)
    {
        if (self::$extension === null) {
            return $next($request);
        }
        try {
            $route = $request->route();
            $notice = Paywarr::maintenanceBlocks($request->user(), is_object($route) ? $route->getName() : null, $request->path(),
                $request->isMethod('post') ? (string) $request->getContent() : '');
        } catch (Throwable $e) {
            report($e);

            return $next($request); // never lock everyone out because of a fault here
        }

        return $notice === null ? $next($request) : self::$extension->maintenancePage($notice);
    }
}
