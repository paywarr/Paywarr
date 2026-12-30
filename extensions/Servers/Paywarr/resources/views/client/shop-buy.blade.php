<style>
.pw-entry{--accent:hsl(var(--color-primary));--on-accent:hsl(var(--color-on-primary,var(--color-inverted,var(--color-background))));--panel:hsl(var(--color-background-secondary));--line:hsl(var(--color-neutral));--muted:hsl(var(--color-muted,var(--color-base)));--ink:hsl(var(--color-base));--error:hsl(var(--color-error,var(--color-base)));width:min(100% - 2rem,62rem);margin:clamp(2rem,5vh,4rem) auto;color:var(--ink);line-height:1.55;overflow-wrap:anywhere}
.pw-entry section,.pw-entry form{min-width:0;display:flex;flex-direction:column;gap:.8rem}
.pw-entry .pw-entry-panel{padding:clamp(1.25rem,4vw,2.4rem);background:var(--panel);border:1px solid var(--line);border-radius:var(--wh-radius,1.25rem);box-shadow:0 12px 40px hsl(var(--color-neutral)/.12)}
.pw-entry h1{font-size:clamp(1.65rem,4vw,2.35rem);line-height:1.16;font-weight:700;letter-spacing:-.03em}
.pw-entry h2{font-size:1.2rem;font-weight:650}
.pw-entry p{color:var(--muted);font-size:.94rem}
.pw-entry .pw-entry-copy{white-space:pre-wrap}
.pw-entry a{color:var(--accent);text-decoration:underline;text-underline-offset:3px;font-weight:600}
.pw-entry .pw-entry-primary{display:inline-flex;align-items:center;justify-content:center;min-height:44px;background:var(--accent);color:var(--on-accent);padding:.65rem 1rem;border-radius:.65rem;text-decoration:none;font-weight:650}
.pw-entry .pw-buy-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,20rem),1fr));gap:1rem}
.pw-entry .pw-buy-service{display:flex;flex-direction:column;gap:.8rem;border:1px solid var(--line);border-radius:1rem;padding:clamp(.8rem,3vw,1.3rem);background:hsl(var(--color-background));min-width:0}
.pw-entry .pw-buy-product{border-top:1px solid var(--line);padding-top:1rem;flex:1}
.pw-entry .pw-buy-plans>div,.pw-entry .pw-buy-title,.pw-entry .pw-entry-links{display:flex;flex-wrap:wrap;gap:.35rem .65rem;align-items:baseline}
.pw-entry .pw-buy-title{justify-content:space-between}
.pw-entry .pw-buy-title span{font-size:.875rem}
.pw-entry .pw-buy-plans strong{font-size:1.3rem;margin-inline-start:auto}
.pw-entry .pw-entry-check{display:flex;gap:.65rem;align-items:flex-start;font-size:.925rem;margin-top:auto}
.pw-entry .pw-entry-check input{flex:none;width:1.15rem;height:1.15rem;accent-color:var(--accent);margin-top:.15rem}
.pw-entry .pw-entry-primary{cursor:pointer;border:none}
.pw-entry :focus-visible{outline:2px solid var(--accent);outline-offset:3px}
.pw-entry [role=alert]{border-inline-start:3px solid var(--error);padding-inline:1rem}
.pw-entry .pw-actions{display:grid;gap:1rem;grid-template-columns:repeat(auto-fit,minmax(min(100%,16rem),1fr))}
.pw-entry .pw-actions>*{display:flex;flex-direction:column;gap:.6rem;justify-content:end}
.pw-entry .pw-actions a{border:1px solid var(--accent);border-radius:.65rem;text-align:center;padding:.65rem;min-height:44px;text-decoration:none}
@media(max-width:400px){.pw-entry .pw-entry-panel{padding:1rem}}
</style>
<div class="pw-entry" data-shop-buy>
    <section class="pw-entry-panel" aria-labelledby="buy-heading">
        <h1 id="buy-heading">{{ $copy['buy_heading'] }}</h1>
        @if(session('shop_access_error'))<p role="alert">{{ session('shop_access_error') }}</p>@endif
        @if((!$open && !$once) || $impersonating)
            <p data-buy-unavailable>{{ $copy['buy_unavailable'] }}</p>
        @elseif($verified && !$eligible && !$once)
            <p data-buy-ineligible>{{ $copy['buy_not_eligible'] }}</p>
        @else
            @php($summary = $chosen && !request()->has('change'))
            @if($once && !$summary)
                <section class="pw-buy-service" data-buy-once aria-labelledby="buy-once-heading">
                    <h2 id="buy-once-heading">{{ $copy['buy_once_heading'] }}</h2>
                    @if($copy['buy_once_intro'] !== '')<p class="pw-entry-copy">{{ $copy['buy_once_intro'] }}</p>@endif
                    <div class="pw-buy-plans"><div><span>{{ $copy['buy_total'] }}</span><strong data-buy-total="{{ $once['total'] }}">{{ $once['total_text'] }}</strong></div></div>
                    @if((float) $once['tax'] > 0)<p data-buy-tax="{{ $once['tax'] }}">{{ str_replace(':tax', $once['tax_text'], $copy['buy_tax']) }}</p>@endif
                    @if(!$verified && config('settings.tax_enabled', false))<p>{{ $copy['buy_tax_later'] }}</p>@endif
                    <p>{{ $once['validity_days'] === null ? $copy['buy_lifetime'] : str_replace(':days', (string) $once['validity_days'], $copy['buy_days']) }}</p>
                    @if($once['terms'] !== '')<p class="pw-entry-copy" data-buy-once-terms>{{ $once['terms'] }}</p>@endif
                    @if(!$user)
                        <div class="pw-actions">
                            @unless(config('settings.registration_disabled'))
                                <form method="post" action="{{ route('extensions.wizarr.shop-access.buy.register') }}">
                                    @csrf
                                    <input type="hidden" name="access" value="{{ \Paymenter\Extensions\Servers\Paywarr\AccessControl\OneTimeAccess::POOL }}">
                                    <button class="pw-entry-primary" type="submit">{{ $copy['buy_register_button'] }}</button>
                                </form>
                            @endunless
                            <div><p>{{ $copy['buy_signin'] }}</p><a href="{{ route('login') }}">{{ $copy['sign_in'] }}</a></div>
                        </div>
                    @elseif(!$verified)
                        <p data-buy-verify>{{ $copy['buy_verify'] }}</p>
                        <a class="pw-entry-primary" href="{{ route('verification.notice') }}">{{ $copy['verify_link'] }}</a>
                    @else
                        <form method="post" action="{{ URL::temporarySignedRoute('extensions.wizarr.shop-access.buy.once', now()->addMinutes(30), ['offer' => $once['token']], false) }}">
                            @csrf
                            <label class="pw-entry-check"><input type="checkbox" name="accept" value="1" required> {{ $copy['buy_terms_accept'] }}</label>
                            <button class="pw-entry-primary" type="submit">{{ $copy['buy_button'] }}</button>
                        </form>
                    @endif
                </section>
            @endif
            @if($open && (!$verified || $eligible))
            @if($once && !$summary)<h2>{{ $copy['buy_products_heading'] }}</h2>@endif
            @php($step = !$summary ? 1 : (!$user ? 2 : (!$verified ? 3 : 4)))
            @include('wizarr::client.shop-progress')
            @if($summary)
                <section class="pw-buy-service" data-buy-chosen="{{ $chosen->id }}">
                    <div class="pw-buy-title">
                        <h2>{{ $copy['buy_chosen'] }}</h2>
                        <a href="{{ request()->fullUrlWithQuery(['change' => 1]) }}">{{ $copy['buy_change'] }}</a>
                    </div>
                    <strong>{{ $catalog[$chosen->server_id]['name'] }} · {{ $chosen->name }}</strong>
                    @include('wizarr::client.shop-plans', ['product' => $chosen])
                </section>
                @if(!$user)
                    <div class="pw-actions">
                        @unless(config('settings.registration_disabled'))
                            <form method="post" action="{{ route('extensions.wizarr.shop-access.buy.register') }}">
                                @csrf
                                <h2>{{ $copy['buy_register_heading'] }}</h2>
                                <button class="pw-entry-primary" type="submit">{{ $copy['buy_register_button'] }}</button>
                            </form>
                        @endunless
                        <div><p>{{ $copy['buy_signin'] }}</p><a href="{{ route('login') }}">{{ $copy['sign_in'] }}</a></div>
                    </div>
                @elseif(!$verified)
                    <p data-buy-verify>{{ $copy['buy_verify'] }}</p>
                    <a class="pw-entry-primary" href="{{ route('verification.notice') }}">{{ $copy['verify_link'] }}</a>
                @elseif($chosen->category && $eligible)
                    <a class="pw-entry-primary" href="{{ route('products.checkout', ['category' => $chosen->category, 'product' => $chosen]) }}">{{ $copy['buy_continue'] }}</a>
                @else
                    <p>{{ $copy['buy_changed'] }}</p>
                @endif
            @else
                @if($copy['buy_intro'] !== '')<p class="pw-entry-copy">{{ $copy['buy_intro'] }}</p>@endif
                @if($terms !== '')<p class="pw-entry-copy" data-buy-terms>{{ $terms }}</p>@endif
                <div class="pw-buy-grid">
                    @foreach($catalog as $service)
                        <section class="pw-buy-service" data-buy-service="{{ $service['id'] }}">
                            <div class="pw-buy-title"><h2>{{ $service['name'] }}</h2>
                                <span data-buy-free="{{ $service['free'] ?? 'unlimited' }}">{{ $service['full'] ? $copy['buy_service_full'] : ($service['free'] === null ? $copy['buy_service_open'] : str_replace(':count', (string) $service['free'], $copy['buy_service_free'])) }}</span>
                            </div>
                            @foreach($service['products'] as $product)
                                <form method="post" action="{{ URL::temporarySignedRoute('extensions.wizarr.shop-access.buy.start', now()->addMinutes(30), ['product' => $product->id, 'server' => $service['id'], 'terms' => hash('sha256', $terms)], false) }}" class="pw-buy-product" data-buy-product="{{ $product->id }}">
                                    @csrf
                                    <strong>{{ $product->name }}</strong>
                                    @include('wizarr::client.shop-plans')
                                    @if(!$service['full'] && $product->stock !== 0 && $product->plans->contains(fn ($plan) => $plan->price($currency)->price > 0))
                                        <label class="pw-entry-check"><input type="checkbox" name="accept" value="1" required> {{ $copy['buy_terms_accept'] }}</label>
                                        <button class="pw-entry-primary" type="submit">{{ $copy['buy_choose'] }}</button>
                                    @else
                                        <p>{{ $copy['buy_unavailable'] }}</p>
                                    @endif
                                </form>
                            @endforeach
                        </section>
                    @endforeach
                </div>
            @endif
            @endif
        @endif
        <div class="pw-entry-links"><a href="{{ route('extensions.wizarr.shop-access') }}">{{ $copy['buy_back'] }}</a></div>
    </section>
</div>
