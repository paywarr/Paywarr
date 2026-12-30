<?php
declare(strict_types=1);

use Illuminate\Cache\ArrayStore;
use Illuminate\Cache\Repository;
use Illuminate\Cache\RateLimiter as MoneroTestLimiter;
use Illuminate\Http\Request;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Symfony\Component\HttpFoundation\Response;

// Exercise the real Laravel middleware with the exact registered route arguments.
// Isolated in-memory counters cannot interfere with other integration tests.
$moneroLimiter=new MoneroTestLimiter(new Repository(new ArrayStore()));
$moneroThrottle=new ThrottleRequests($moneroLimiter);
$moneroRequest=Request::create('/moneropay/stagenet');
$moneroRequest->setUserResolver(static fn()=>$nativeAdmin);
$moneroRequestRoute=static function(string $suffix)use($moneroThrottle,$moneroRequest):int {
    $route=app('router')->getRoutes()->getByName('extensions.paywarr-moneropay.'.$suffix);
    checkCrypto($route!==null,'missing MoneroPay route '.$suffix);
    $middleware=array_values(array_filter($route->gatherMiddleware(),static fn($m)=>is_string($m)&&str_starts_with($m,'throttle:')));
    checkCrypto(count($middleware)>0,'missing rate limit for '.$suffix);
    $next=static fn($request)=>new Response('',200);
    foreach (array_reverse($middleware) as $entry) {
        $args=explode(',',substr($entry,strlen('throttle:')));
        $inner=$next;
        $next=static fn($request)=>$moneroThrottle->handle($request,$inner,...$args);
    }
    try { return $next($moneroRequest)->getStatusCode(); }
    catch (ThrottleRequestsException $e) { return $e->getStatusCode(); }
};
for ($i=0;$i<6;$i++) { checkCrypto($moneroRequestRoute('stage')===200,'ordinary reads unexpectedly throttled'); }
for ($i=0;$i<5;$i++) { checkCrypto($moneroRequestRoute('connection')===200,'connection quota contaminated by reads'); }
checkCrypto($moneroRequestRoute('connection')===429,'connection limit not enforced');
for ($i=0;$i<5;$i++) {
    checkCrypto($moneroRequestRoute($i%2===0?'create':'create-fiat')===200,'creation quota contaminated by connection or reads');
}
checkCrypto($moneroRequestRoute('create')===429,'shared creation limit not enforced');
checkCrypto($moneroRequestRoute('create-fiat')===429,'fiat route bypassed creation limit');
checkCrypto($moneroRequestRoute('stage')===200,'creation cooldown blocked normal page');
checkCrypto($moneroRequestRoute('status')===200,'creation cooldown blocked status polling');
echo "MONEROPAY-THROTTLE-INTEGRATION-OK\n";
