<?php

use App\Http\Middleware\MustVerfiyEmail;
use Illuminate\Support\Facades\Route;
use Paymenter\Extensions\Servers\Paywarr\Paywarr;

// Register the legacy paths with separate names so old links keep their original middleware.
$registerPaywarrRoutes = static function (string $prefix, bool $legacy = false): void {
    $names = $legacy ? 'legacy.extensions.wizarr' : 'extensions.wizarr';

    // Customer pages for connecting a Discord account.
    Route::middleware(['web', 'auth'])->prefix("$prefix/discord")->name("$names.discord")->group(function () {
        Route::get('/', [Paywarr::class, 'discordPage']);
        Route::get('/connect', [Paywarr::class, 'discordConnect'])->name('.connect');
        Route::post('/disconnect', [Paywarr::class, 'discordDisconnect'])->name('.disconnect');
    });

    // "Log ind med Discord" for guests; it creates the account when needed.
    Route::get("/$prefix/discord/login", [Paywarr::class, 'discordLogin'])
        ->middleware(['web', 'guest'])->name("$names.discord.login");

    // One callback for both linking (logged in) and signing in (guest), so the
    // Discord application needs a single redirect URL.
    Route::get("/$prefix/discord/callback", [Paywarr::class, 'discordCallback'])
        ->middleware(['web'])->name("$names.discord.callback");

    // Polled by the "your access is ready" banner. Throttled: it asks every 3 seconds at most.
    Route::get("/$prefix/status", [Paywarr::class, 'bannerStatus'])
        ->middleware(['web', 'auth', 'throttle:40,1,paywarr-status'])->name("$names.status");

    // "Report a problem" with a movie or show: becomes a support ticket. For customers with requests.
    Route::middleware(['web', 'auth'])->prefix("$prefix/report")->name("$names.report")->group(function () {
        Route::get('/', [Paywarr::class, 'reportPage']);
        Route::post('/', [Paywarr::class, 'reportSubmit'])->name('.submit');
        Route::get('/poster/{service}', [Paywarr::class, 'reportPoster'])->whereNumber('service')->middleware('throttle:120,1,paywarr-report-poster')->name('.poster');
    });

    // The Requests tab: search, request, discover, my requests. For customers with requests.
    Route::middleware(['web', 'auth'])->prefix("$prefix/requests")->name("$names.requests")->group(function () use ($legacy) {
        Route::get('/', $legacy ? static fn () => redirect()->route('extensions.wizarr.requests', request()->query()) : [Paywarr::class, 'requestsPage']);
        Route::post('/', [Paywarr::class, 'requestsSubmit'])->name('.submit');
        Route::get('/direct', $legacy ? static fn () => redirect()->route('extensions.wizarr.requests.direct', request()->query()) : [Paywarr::class, 'directRequestsPage'])->middleware('throttle:45,1,paywarr-requests-direct')->name('.direct');
        Route::post('/direct', [Paywarr::class, 'directRequestsSubmit'])->middleware('throttle:15,1,paywarr-requests-direct-submit')->name('.direct.submit');
    });

    // A gift card: send its code to a friend.
    Route::middleware(['web', 'auth', 'throttle:30,1,paywarr-gift'])->name("$names.gift")->group(function () use ($prefix) {
        Route::get("$prefix/gift/{service}", [Paywarr::class, 'giftPage'])->whereNumber('service');
        Route::post("$prefix/gift/{service}", [Paywarr::class, 'giftPage'])->whereNumber('service');
    });

    // Customers pause their subscription themselves, and resume (Loyalty).
    Route::middleware(['web', 'auth', 'throttle:30,1,paywarr-pause'])->name("$names.pause")->group(function () use ($prefix) {
        Route::get("$prefix/pause/{service}", [Paywarr::class, 'pausePage'])->whereNumber('service');
        Route::post("$prefix/pause/{service}", [Paywarr::class, 'pausePage'])->whereNumber('service');
    });

    // "Invite a friend": the customer's own code (Loyalty).
    Route::middleware(['web', 'auth', 'throttle:30,1,paywarr-invite'])->name("$names.invite")->group(function () use ($prefix) {
        Route::get("$prefix/invite", [Paywarr::class, 'referralPage']);
        Route::post("$prefix/invite", [Paywarr::class, 'referralPage']);
    });

    // Discord's slash commands (/status, /newlink, /stats, /password). Signed by Discord; no session or CSRF.
    Route::post("/$prefix/discord/interactions", [Paywarr::class, 'discordInteraction'])
        ->middleware(['throttle:120,1,paywarr-discord-interactions'])->name("$names.discord.interactions");

    // "New on the server" mails: stop getting them (a signed link in the mail).
    Route::get("/$prefix/news/off/{user}", [Paywarr::class, 'newsUnsubscribe'])
        ->middleware(['web', \Paymenter\Extensions\Servers\Paywarr\SignedLink::class])->whereNumber('user')
        ->name("$names.news.off");

    // Paywarr's own invitations: the customer makes their user (or a new password) in the client area.
    Route::match(['get', 'post'], "/$prefix/account/{code}", [Paywarr::class, 'ownJoinPage'])
        ->middleware(['web', 'auth', 'throttle:20,1,paywarr-account'])->where('code', '[a-f0-9]{16}')->name("$names.account");

    // Help: guides per device and questions. "Getting started" can be hidden.
    Route::get("/$prefix/help", [Paywarr::class, 'helpPage'])
        ->middleware(['web', 'auth'])->name("$names.help");
    // A media server's guides, for a phone (the help page's QR code): open to anyone, nothing about the customer.
    Route::get("/$prefix/guide/{type}", [Paywarr::class, 'guidePage'])
        ->middleware(['web', 'throttle:60,1,paywarr-guide'])->where('type', 'jellyfin|emby|plex|silo|all')->name("$names.guide");
    // What's new: news about the service, what came since the last visit marked.
    Route::get("/$prefix/whats-new", [Paywarr::class, 'whatsNewPage'])
        ->middleware(['web', 'auth'])->name("$names.whats-new");
    Route::post("/$prefix/checklist/close", [Paywarr::class, 'closeChecklist'])
        ->middleware(['web', 'auth'])->name("$names.checklist.close");

    // The customer changes their media server.
    Route::middleware(['web', 'auth', 'throttle:30,1,paywarr-switch'])->name("$names.switch")->group(function () use ($prefix) {
        Route::get("$prefix/switch/{service}", [Paywarr::class, 'switchPage'])->whereNumber('service');
        Route::post("$prefix/switch/{service}", [Paywarr::class, 'switchPage'])->whereNumber('service');
    });

    // Satisfaction: one click in the mail (signed), then a comment; and why they cancelled.
    Route::middleware(['web', \Paymenter\Extensions\Servers\Paywarr\SignedLink::class, 'throttle:30,1,paywarr-nps'])->name("$names.nps")->group(function () use ($prefix) {
        Route::get("$prefix/nps/{user}/{score}", [Paywarr::class, 'npsAnswer'])->whereNumber('user')->whereNumber('score');
        Route::post("$prefix/nps/{user}/{score}", [Paywarr::class, 'npsAnswer'])->whereNumber('user')->whereNumber('score');
    });
    Route::get("$prefix/why/{cancellation}/{reason}", [Paywarr::class, 'whyAnswer'])
        ->middleware(['web', \Paymenter\Extensions\Servers\Paywarr\SignedLink::class, 'throttle:30,1,paywarr-why'])->whereNumber('cancellation')
        ->name("$names.why");

    // Movie night: what's planned, "I'm coming", and where to watch.
    Route::middleware(['web', 'auth', 'throttle:30,1,paywarr-party'])->name("$names.party")->group(function () use ($prefix) {
        Route::get("$prefix/movie-night", [Paywarr::class, 'partyPage']);
        Route::post("$prefix/movie-night", [Paywarr::class, 'partyPage']);
    });

    // A challenge: the customer's progress and the leaderboard.
    Route::get("$prefix/challenge", [Paywarr::class, 'challengePage'])
        ->middleware(['web', 'auth'])->name("$names.challenge");

    // Friend pass: a free week for a friend, once a month.
    Route::middleware(['web', 'auth', 'throttle:20,1,paywarr-pass'])->name("$names.pass")->group(function () use ($prefix) {
        Route::get("$prefix/friend-pass", [Paywarr::class, 'passPage']);
        Route::post("$prefix/friend-pass", [Paywarr::class, 'passPage']);
    });

    // "My <site name>": the dashboard now; the old address leads there.
    Route::get("$prefix/me", $legacy ? static fn () => redirect()->route('extensions.wizarr.hub', request()->query()) : [Paywarr::class, 'hubPage'])
        ->middleware(['web', 'auth'])->name("$names.hub");
    // The dashboard's parts that ask the media servers, fetched after the page has shown.
    Route::get("$prefix/dashboard/more", [Paywarr::class, 'dashboardMore'])
        ->middleware(['web', 'auth', 'throttle:30,1,paywarr-dashboard-more'])->name("$names.dashboard.more");

    // Watch: go on, what comes next, requests, servers and what is new; the second one asks the media servers.
    Route::get("$prefix/watch", [Paywarr::class, 'watchPage'])
        ->middleware(['web', 'auth'])->name("$names.watch");
    Route::get("$prefix/watch/more", [Paywarr::class, 'watchMore'])
        ->middleware(['web', 'auth', 'throttle:30,1,paywarr-watch-more'])->name("$names.watch.more");

    // Posters Paywarr has listed (My page, the front page, /catalog). Public: no titles in the address.
    Route::get("$prefix/poster/{key}", [Paywarr::class, 'posterImage'])
        ->middleware(['web', 'throttle:300,1,paywarr-poster'])->where('key', '[0-9a-f]{16}')->name("$names.poster");

    // The mail list checkbox at checkout.
    Route::post("$prefix/mail-list", [Paywarr::class, 'mailListToggle'])
        ->middleware(['web', 'auth', 'throttle:30,1,paywarr-mail-list'])->name("$names.mail-list");

    // A friend's link: remembers their code for the cart, then the shop. For visitors too.
    Route::get("$prefix/join/{code}", [Paywarr::class, 'joinPage'])
        ->middleware(['web', 'throttle:30,1,paywarr-join'])->where('code', '[A-Za-z0-9-]{3,40}')->name("$names.join");

    // Unsubscribe from one kind of mail (signed link in every such mail; no login).
    Route::get("$prefix/mail/off/{user}/{kind}", [Paywarr::class, 'mailOffPage'])
        ->middleware(['web', \Paymenter\Extensions\Servers\Paywarr\SignedLink::class, 'throttle:30,1,paywarr-mail-off'])->whereNumber('user')->name("$names.mail.off");
    Route::post("$prefix/mail/off/{user}/{kind}", [Paywarr::class, 'mailOffPage'])
        ->middleware(['web', \Paymenter\Extensions\Servers\Paywarr\SignedLink::class, 'throttle:30,1,paywarr-mail-off-web'])->whereNumber('user')->name("$names.mail.off.web");
    // The mail program's own one-click button (List-Unsubscribe-Post): no session, so no CSRF.
    Route::post("$prefix/mail/off-now/{user}/{kind}", [Paywarr::class, 'mailOffPage'])
        ->middleware([\Paymenter\Extensions\Servers\Paywarr\SignedLink::class, 'throttle:30,1,paywarr-mail-off-now'])->whereNumber('user')->name("$names.mail.off.now");

    // A sold-out product's waiting list (Capacity).
    Route::post("$prefix/waitlist", [Paywarr::class, 'waitlistJoin'])
        ->middleware(['web', 'throttle:10,1,paywarr-waitlist'])->name("$names.waitlist");

    // My devices: playing now (Stop), devices in 30 days, a new password.
    Route::match(['get', 'post'], "$prefix/devices", [Paywarr::class, 'devicesPage'])
        ->middleware(['web', 'auth', 'throttle:30,1,paywarr-devices'])->name("$names.devices");

    // Save with yearly: switch a monthly subscription to the yearly plan at the next renewal.
    Route::match(['get', 'post'], "$prefix/yearly", [Paywarr::class, 'yearlyPage'])
        ->middleware(['web', 'auth', 'throttle:20,1,paywarr-yearly'])->name("$names.yearly");

    // The client area as an app on the home screen: manifest, icons, service worker.
    Route::get("$prefix/app.webmanifest", [Paywarr::class, 'manifestFile'])
        ->middleware(['throttle:120,1,paywarr-manifest'])->name("$names.manifest");
    Route::get("$prefix/app-icon/{size}", [Paywarr::class, 'appIconFile'])
        ->middleware(['throttle:120,1,paywarr-app-icon'])->whereNumber('size')->name("$names.app-icon");
};

$registerPaywarrRoutes('paywarr');
$registerPaywarrRoutes('wizarr', true);

// A shared link grants access only after a signed-in user confirms it.
Route::get('paywarr/invitations/{code}', [Paywarr::class, 'publicInvitePage'])
    ->middleware(['web', 'auth', MustVerfiyEmail::class, 'throttle:45,1,paywarr-public-invite'])->where('code', '[a-zA-Z0-9]{8,32}')->name('extensions.wizarr.public-invite');
Route::post('paywarr/invitations/{code}', [Paywarr::class, 'publicInviteSubmit'])
    ->middleware(['web', 'auth', MustVerfiyEmail::class, 'throttle:12,1,paywarr-public-invite-submit'])->where('code', '[a-zA-Z0-9]{8,32}')->name('extensions.wizarr.public-invite.submit');

// Service status: every media server, up or down, and notices. For everyone.
Route::get('/status', [Paywarr::class, 'statusPage'])
        ->middleware(['web', 'throttle:60,1,paywarr-status-page'])->name('extensions.wizarr.status-page');

// The selection for visitors (with "Show the selection to visitors").
Route::get('catalog', [Paywarr::class, 'catalogPage'])
        ->middleware(['web', 'throttle:60,1,paywarr-catalog'])->name('extensions.wizarr.catalog');

// Coming soon (Sonarr and Radarr's calendars).
Route::get('coming-soon', [Paywarr::class, 'comingPage'])
        ->middleware(['web', 'throttle:60,1,paywarr-coming'])->name('extensions.wizarr.coming');

Route::get('paywarr-sw.js', [Paywarr::class, 'serviceWorkerFile'])
        ->middleware(['throttle:120,1,paywarr-sw'])->name('extensions.wizarr.sw');

// Separate from free media invitations. Never pass a one-time secret in a URL.
Route::get('shop-access', [\Paymenter\Extensions\Servers\Paywarr\AccessControl\ShopPortal::class, 'show'])
    ->middleware(['web', 'throttle:60,1,paywarr-admission-view'])->name('extensions.wizarr.shop-access');
Route::get('shop-access/buy', [\Paymenter\Extensions\Servers\Paywarr\AccessControl\ShopPortal::class, 'buy'])
    ->middleware(['web', 'throttle:60,1,paywarr-admission-buy-view'])->name('extensions.wizarr.shop-access.buy');
Route::post('shop-access/buy', [\Paymenter\Extensions\Servers\Paywarr\AccessControl\ShopPortal::class, 'startBuy'])
    ->middleware(['web', 'throttle:10,1,paywarr-admission-buy'])->name('extensions.wizarr.shop-access.buy.start');
Route::post('shop-access/buy/one-time', [\Paymenter\Extensions\Servers\Paywarr\AccessControl\ShopPortal::class, 'startOneTime'])
    ->middleware(['web', 'auth', 'throttle:10,1,paywarr-admission-buy-once'])->name('extensions.wizarr.shop-access.buy.once');
Route::post('shop-access/buy/register', [\Paymenter\Extensions\Servers\Paywarr\AccessControl\ShopPortal::class, 'buyRegister'])
    ->middleware(['web', 'guest', 'throttle:8,1,paywarr-admission-buy-register'])->name('extensions.wizarr.shop-access.buy.register');
Route::post('shop-access/register', [\Paymenter\Extensions\Servers\Paywarr\AccessControl\ShopPortal::class, 'register'])
    ->middleware(['web', 'guest', 'throttle:8,1,paywarr-admission-register'])->name('extensions.wizarr.shop-access.register');
Route::post('shop-access/redeem', [\Paymenter\Extensions\Servers\Paywarr\AccessControl\ShopPortal::class, 'redeem'])
    ->middleware(['web', 'auth', 'throttle:8,1,paywarr-admission-redeem'])->name('extensions.wizarr.shop-access.redeem');
