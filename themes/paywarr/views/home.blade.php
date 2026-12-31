@php(extract((require base_path('themes/paywarr/data/storefront.php'))($categories)))
@php($h = 'paywarr-theme::home.')
<div class="hub hub-home" data-pw-home>
    <div class="hub-heading"><span>{{ config('app.name') }} / {{ __('paywarr-theme::home.subscriptions') }}</span><span class="hub-dot" aria-hidden="true"></span></div>
    <div class="hub-grid">
        <section class="hub-intro hub-tile" data-pw-parallax>
            <div class="hub-aurora" aria-hidden="true"><i></i><i></i><i></i></div>
            <div class="hub-orbit" aria-hidden="true" data-depth="18"><i></i><i></i><i></i><b>▶</b></div>
            <div class="hub-copy" data-depth="-6">
                @if($badge)<span class="hub-kicker">{{ $badge }}</span>@endif
                <h1 data-pw-headline>{!! $titleHtml !!}</h1>
                <div class="hub-description">{!! $text !!}</div>
                @if($shopLocked)
                    <a class="hub-cta" href="{{ auth()->check() ? route('extensions.wizarr.discord') : route('login') }}" wire:navigate>{{ auth()->check() ? __('paywarr-theme::home.locked_connect') : __('paywarr-theme::home.locked_login') }} <span aria-hidden="true">↗</span></a>
                @else
                    <a class="hub-cta" href="#subscriptions">{{ $button }} <span aria-hidden="true">↓</span></a>
                @endif
            </div>
        </section>

        {{-- Next to the headline: sign in for visitors, Watch for customers. --}}
        <section class="hub-account hub-tile pw-glow" data-pw-tilt>
            @if($user)
                <span class="hub-symbol"><x-ri-play-circle-line class="size-6" /></span>
                <div class="hub-account-body">
                    <h2>{{ __($h . 'welcome_back', ['name' => trim((string) ($user->first_name ?? '')) ?: $user->name]) }}</h2>
                    @foreach($watch as $link)
                        <a class="hub-account-button" href="{{ $link['url'] }}" target="_blank" rel="noopener">{{ $link['label'] }} <span aria-hidden="true">↗</span></a>
                    @endforeach
                    <a class="hub-account-link" href="{{ route('dashboard') }}" wire:navigate>{{ __($h . 'to_dashboard') }} <span aria-hidden="true">→</span></a>
                </div>
            @else
                <span class="hub-symbol"><x-ri-user-line class="size-6" /></span>
                <div class="hub-account-body">
                    @if($trialDays && !$shopLocked)<span class="pw-badge pw-badge-trial">{{ __($h . 'try_free', ['days' => $trialDays]) }}</span>@endif
                    <h2>{{ __($h . 'member_title') }}</h2>
                    <p>{{ __($h . 'member_text') }}</p>
                    <a class="hub-account-button" href="{{ route('login') }}" wire:navigate>{{ __($h . 'sign_in') }} <span aria-hidden="true">→</span></a>
                    @if($mayRegister)
                    <a class="hub-account-link" href="{{ route('register') }}" wire:navigate>{{ __($h . 'create_account') }}</a>
                    @endif
                </div>
            @endif
        </section>
        @if($steps)
        <section class="hub-guide hub-tile" data-pw-reveal>
            <h2>{{ __('paywarr-theme::home.steps_title') }}</h2>
            <ol>
            @foreach($steps as $i => $step)
                <li><span>0{{ $i+1 }}</span>{{ $step }}</li>
            @endforeach
            </ol>
        </section>
        @endif
    </div>

    {{-- Right under the top: what is going on now (Paywarr Seasons' event card). --}}
    {!! hook('pages.home.top') !!}

    @if($shelves)
    <section id="subscriptions" class="hub-store">
        <div class="hub-heading" data-pw-reveal><h2>{{ __('paywarr-theme::home.subscriptions') }}</h2></div>
        @foreach($shelves as $shelf)
        <div class="pw-shelf" style="--pw-cols: {{ max(1, min(3, count($shelf['products']) + count($shelf['groups']))) }}">
            @if(count($shelves) > 1 || $shelf['description'])
            <header class="pw-shelf-head" data-pw-reveal>
                <h3>{{ $shelf['name'] }}</h3>
                @if($shelf['description'])<div class="hub-description">{!! $shelf['description'] !!}</div>@endif
            </header>
            @endif
            <div class="pw-prices">
                @foreach($shelf['products'] as $product)
                <article class="pw-price hub-tile pw-glow {{ $product['popular'] ? 'is-popular' : '' }}" data-pw-product data-pw-tilt data-pw-reveal>
                    <div class="pw-price-art">
                        @if($product['image'])
                            <img src="{{ $product['image'] }}" alt="" loading="lazy">
                        @else
                            <span class="pw-price-mark" aria-hidden="true">▶</span>
                        @endif
                        <div class="pw-price-badges">
                            @if($product['popular'])<span class="pw-badge pw-badge-popular">★ {{ __($h . 'popular') }}</span>@endif
                            @if($product['trial'])<span class="pw-badge pw-badge-trial">{{ __($h . 'trial', ['days' => $product['trial']]) }}</span>@endif
                        </div>
                    </div>
                    <div class="pw-price-body">
                        <h4>{{ $product['name'] }}</h4>
                        @if($product['price'] !== null)
                        <p class="pw-price-amount"><strong>{{ $product['price'] }}</strong><span>{{ $product['period'] }}</span></p>
                        @endif
                        @if($product['features'])
                        <ul class="pw-price-features">
                            @foreach($product['features'] as $feature)<li>{{ $feature }}</li>@endforeach
                        </ul>
                        @endif
                        @if($product['description'])
                        <div class="pw-price-text hub-description">{!! $product['description'] !!}</div>
                        @endif
                        <div class="pw-price-actions">
                            @if($product['available'])
                            <a class="hub-cta pw-price-cta" href="{{ $product['buy'] }}" wire:navigate>{{ __($h . 'choose') }} <span aria-hidden="true">→</span></a>
                            @else
                            <span class="pw-price-soldout">{{ __($h . 'sold_out') }}</span>
                            @endif
                            <a class="pw-price-more" href="{{ $product['url'] }}" wire:navigate>{{ $product['waitlist'] ?? __($h . 'details') }}</a>
                        </div>
                    </div>
                </article>
                @endforeach
                @foreach($shelf['groups'] as $child)
                <a class="pw-price hub-tile pw-glow pw-price-group" href="{{ $child['url'] }}" wire:navigate data-pw-tilt data-pw-reveal>
                    <div class="pw-price-body">
                        <h4>{{ $child['name'] }}</h4>
                        @if($child['description'])<div class="pw-price-text hub-description">{!! $child['description'] !!}</div>@endif
                        <span class="pw-price-more">{{ __('common.button.view_all') }} <span aria-hidden="true">↗</span></span>
                    </div>
                </a>
                @endforeach
            </div>
        </div>
        @endforeach
    </section>
    @endif

    {{-- Where to watch: the apps of the media servers the shop sells. --}}
    <section class="pw-apps hub-tile" data-pw-reveal>
        <div class="pw-apps-head">
            <h2>{{ __($h . 'apps_title') }}</h2>
            <p class="hub-description">{{ __($h . 'apps_text') }}</p>
            <div class="pw-devices" aria-hidden="true">
                <span><x-ri-tv-2-line class="size-7" /></span><span><x-ri-smartphone-line class="size-7" /></span><span><x-ri-tablet-line class="size-7" /></span><span><x-ri-macbook-line class="size-7" /></span>
            </div>
        </div>
        @if($types)
        <ul class="pw-apps-list">
            @foreach($types as $type)
            <li class="pw-app pw-app-{{ $type }}" data-pw-reveal><strong>{{ ucfirst($type) }}</strong><span>{{ __($h . 'devices')[$type] }}</span></li>
            @endforeach
        </ul>
        @endif
    </section>

    <section class="pw-faq" data-pw-reveal>
        <h2>{{ __($h . 'faq_title') }}</h2>
        <dl class="pw-faq-grid">
            @foreach($faq as $item)
            <div class="pw-faq-item hub-tile" data-pw-reveal><dt>{{ $item['question'] }}</dt><dd>{{ $item['answer'] }}</dd></div>
            @endforeach
        </dl>
    </section>

    {!! hook('pages.home') !!}
</div>
{{-- The movement: cards that tilt and light up under the pointer, a headline that follows it, and sections that slide in.
     Nothing moves for visitors who asked for less motion. Runs again after wire:navigate. --}}
<script>
(function () {
    var root = document.querySelector('[data-pw-home]');
    if (!root || root.dataset.pwReady) return;
    root.dataset.pwReady = '1';
    var still = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    var items = root.querySelectorAll('[data-pw-reveal]');
    if (still || !('IntersectionObserver' in window)) {
        items.forEach(function (el) { el.classList.add('is-in'); });
    } else {
        root.classList.add('pw-animate');
        var io = new IntersectionObserver(function (entries) {
            entries.forEach(function (entry) {
                if (!entry.isIntersecting) return;
                var siblings = Array.prototype.filter.call(entry.target.parentNode.children, function (c) { return c.hasAttribute('data-pw-reveal'); });
                entry.target.style.transitionDelay = Math.min(siblings.indexOf(entry.target), 6) * 80 + 'ms';
                entry.target.classList.add('is-in');
                io.unobserve(entry.target);
            });
        }, { rootMargin: '0px 0px -8% 0px' });
        items.forEach(function (el) { io.observe(el); });
    }
    if (still || !window.matchMedia('(hover: hover)').matches) return;
    root.querySelectorAll('[data-pw-tilt]').forEach(function (card) {
        card.addEventListener('pointermove', function (e) {
            var r = card.getBoundingClientRect(), x = (e.clientX - r.left) / r.width, y = (e.clientY - r.top) / r.height;
            card.style.setProperty('--mx', (x * 100) + '%');
            card.style.setProperty('--my', (y * 100) + '%');
            card.style.setProperty('--rx', ((0.5 - y) * 8).toFixed(2) + 'deg');
            card.style.setProperty('--ry', ((x - 0.5) * 10).toFixed(2) + 'deg');
            card.classList.add('is-tilting');
        });
        card.addEventListener('pointerleave', function () {
            card.classList.remove('is-tilting');
            card.style.removeProperty('--rx');
            card.style.removeProperty('--ry');
        });
    });
    var hero = root.querySelector('[data-pw-parallax]');
    if (hero) {
        var layers = hero.querySelectorAll('[data-depth]');
        hero.addEventListener('pointermove', function (e) {
            var r = hero.getBoundingClientRect(), x = (e.clientX - r.left) / r.width - 0.5, y = (e.clientY - r.top) / r.height - 0.5;
            hero.style.setProperty('--hx', (x * 100 + 50) + '%');
            hero.style.setProperty('--hy', (y * 100 + 50) + '%');
            layers.forEach(function (l) { var d = +l.dataset.depth; l.style.translate = (x * d) + 'px ' + (y * d) + 'px'; });
        });
        hero.addEventListener('pointerleave', function () { layers.forEach(function (l) { l.style.translate = ''; }); });
    }
})();
</script>
