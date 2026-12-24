@php(extract((require base_path('themes/paywarr/data/storefront.php'))($categories)))
@php($h = 'paywarr-theme::home.')
<div class="pp-page pp-home">
    <section class="pp-welcome">
        <div>
            <p class="pp-note">{{ $badge }}</p>
            <h1 data-pw-headline>{!! $titleHtml !!}</h1>
            <div class="pp-lead">{!! $text !!}</div>
            <div class="pp-actions">
                @if($shopLocked)
                <a class="pp-button" href="{{ $user ? route('extensions.wizarr.discord') : route('login') }}" wire:navigate>{{ __($h . ($user ? 'locked_connect' : 'locked_login')) }}</a>
                @else
                <a class="pp-button" href="{{ $plansUrl }}">{{ $button }}</a>
                @endif
                @if($user)
                <a class="pp-text-link" href="{{ route('dashboard') }}" wire:navigate>{{ __($h . 'to_dashboard') }}</a>
                @elseif($mayRegister)
                <a class="pp-text-link" href="{{ route('register') }}" wire:navigate>{{ __($h . 'create_account') }}</a>
                @endif
            </div>
        </div>
        @if($user)
        <div class="pp-welcome-card">
            <x-engraving />
            <x-stage :films="[6, 1, 3, 4]" />
            <x-membership-card :name="$user->name" :number="$user->id" :since="$user->created_at?->format('Y')" />
            @foreach($watch as $link)
            <a class="pp-text-link" href="{{ $link['url'] }}" target="_blank" rel="noopener">{{ $link['label'] }}</a>
            @endforeach
        </div>
        @else
        <div class="pp-welcome-card">
            <x-engraving />
            <x-stage :films="[6, 1, 3, 4]" />
        </div>
        @endif
    </section>

    {!! hook('pages.home.top') !!}

    @foreach($blocks as $block)
    @if($block === 'plans')
    @if($shelves)
    <section data-pw-block="plans" id="subscriptions" class="pp-section">
        <h2>{{ __($h . 'subscriptions') }}</h2>
        @foreach($shelves as $shelf)
        <div class="pp-tiers">
            @if(count($shelves) > 1 || $shelf['description'])
            <header>
                <h3>{{ $shelf['name'] }}</h3>
                @if($shelf['description'])<div class="pp-prose">{!! $shelf['description'] !!}</div>@endif
            </header>
            @endif
            @foreach($shelf['products'] as $product)
            <article class="pp-tier {{ $product['popular'] ? 'is-popular' : '' }}" data-pw-product>
                <div class="pp-tier-name">
                    @if($product['image'])<img src="{{ $product['image'] }}" alt="" loading="lazy">@else<x-film :nr="$product['id']" />@endif
                    <div>
                        <h4><a href="{{ $product['url'] }}" wire:navigate>{{ $product['name'] }}</a></h4>
                        @if($product['popular'])<span class="pp-chip" data-tone="brass">{{ __($h . 'popular') }}</span>@endif
                        @if($product['trial'])<span class="pp-chip" data-tone="success">{{ __($h . 'trial', ['days' => $product['trial']]) }}</span>@endif
                    </div>
                </div>
                <div class="pp-tier-text">
                    @if($product['description'])<div class="pp-prose">{!! $product['description'] !!}</div>@endif
                    @if($product['features'])<p class="pp-tier-features">{{ implode(', ', $product['features']) }}</p>@endif
                </div>
                <p class="pp-tier-price"><strong>{{ $product['price'] }}</strong> <span>{{ $product['period'] }}</span></p>
                @if($product['available'])
                <a class="pp-button is-quiet" href="{{ $product['buy'] }}" wire:navigate>{{ __($h . 'choose') }}<span class="sr-only"> {{ $product['name'] }}</span></a>
                @else
                <span class="pp-muted">{{ __($h . 'sold_out') }}</span>
                @endif
            </article>
            @endforeach
            @foreach($shelf['groups'] as $group)
            <a class="pp-tier is-group" href="{{ $group['url'] }}" wire:navigate><strong>{{ $group['name'] }}</strong><span class="pp-prose">{!! strip_tags($group['description']) !!}</span><span class="pp-text-link">{{ __('common.button.view_all') }}</span></a>
            @endforeach
        </div>
        @endforeach
    </section>
    @endif

    @elseif($block === 'guide')
    <div data-pw-block="guide" class="pp-letter">
        @if($steps)
        <section>
            <h2>{{ __($h . 'steps_title') }}</h2>
            <ol class="pp-steps">@foreach($steps as $step)<li>{{ $step }}</li>@endforeach</ol>
        </section>
        @endif
        <section>
            <h2>{{ __($h . 'apps_title') }}</h2>
            <p class="pp-muted">{{ __($h . 'apps_text') }}</p>
            <dl class="pp-apps">@foreach($types as $type)<div><dt>{{ ucfirst($type) }}</dt><dd>{{ __($h . 'devices')[$type] }}</dd></div>@endforeach</dl>
        </section>
    </div>

    @else
    <section data-pw-block="faq" class="pp-section pp-faq">
        <h2>{{ __($h . 'faq_title') }}</h2>
        <div>@foreach($faq as $item)<details><summary>{{ $item['question'] }}</summary><p>{{ $item['answer'] }}</p></details>@endforeach</div>
    </section>

    @endif
    @endforeach
    {!! hook('pages.home') !!}
</div>
