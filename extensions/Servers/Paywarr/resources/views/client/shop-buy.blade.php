<style>
.pw-entry{--accent:hsl(var(--color-primary));--on-accent:hsl(var(--color-on-primary,var(--color-inverted,var(--color-background))));--panel:hsl(var(--color-background-secondary));--line:hsl(var(--color-neutral));--muted:hsl(var(--color-muted,var(--color-base)));--ink:hsl(var(--color-base));--error:hsl(var(--color-error,var(--color-base)));width:min(100% - 2rem,49rem);margin:clamp(2rem,8vh,6rem) auto;color:var(--ink);line-height:1.55;overflow-wrap:anywhere}
.pw-entry section,.pw-entry form{min-width:0;display:flex;flex-direction:column;gap:.8rem}
.pw-entry .pw-entry-panel{padding:clamp(1.25rem,4vw,2.4rem);background:var(--panel);border:1px solid var(--line);border-radius:1.25rem;box-shadow:0 12px 40px hsl(var(--color-neutral)/.12)}
.pw-entry h1{font-size:clamp(1.65rem,4vw,2.35rem);line-height:1.16;font-weight:700;letter-spacing:-.03em}
.pw-entry h2{font-size:1.2rem;font-weight:650}
.pw-entry p{color:var(--muted);font-size:.94rem}
.pw-entry .pw-entry-copy{white-space:pre-wrap}
.pw-entry a{color:var(--accent);text-decoration:underline;text-underline-offset:3px;font-weight:600}
.pw-entry .pw-entry-primary{display:inline-flex;align-items:center;justify-content:center;min-height:44px;background:var(--accent);color:var(--on-accent);padding:.65rem 1rem;border-radius:.65rem;text-decoration:none;font-weight:650}
.pw-entry .pw-entry-amount{font-size:clamp(1.4rem,3vw,1.9rem);font-weight:700;color:var(--ink)}
.pw-entry .pw-entry-check{display:flex;gap:.6rem;align-items:flex-start;margin:0}
.pw-entry .pw-entry-check input{width:auto;margin-top:.3rem}
.pw-entry label{font-size:.92rem;font-weight:600;margin-bottom:-.45rem}
.pw-entry input,.pw-entry textarea{width:100%;min-width:0;color:inherit;background:transparent;border:1px solid var(--line);border-radius:.6rem;padding:.7rem;font-size:1rem}
.pw-entry :focus-visible{outline:2px solid var(--accent);outline-offset:3px}
.pw-entry .pw-entry-links{display:flex;gap:1.2rem;align-items:center;flex-wrap:wrap}
.pw-entry .pw-entry-form{border-top:1px solid var(--line);margin-top:.7rem;padding-top:1.4rem}
.pw-entry [role=alert],.pw-entry [role=status]{border-inline-start:3px solid var(--accent);padding:.55rem .9rem;background:color-mix(in srgb,var(--accent) 8%,transparent)}
.pw-entry [role=alert]{border-color:var(--error)}
.pw-entry .pw-buy-service{border:1px solid var(--line);border-radius:1rem;padding:1rem;display:flex;flex-direction:column;gap:.7rem}
.pw-entry .pw-buy-service header{display:flex;justify-content:space-between;gap:.6rem;flex-wrap:wrap;align-items:baseline}
.pw-entry .pw-buy-product{display:flex;flex-direction:column;gap:.35rem;border-top:1px solid var(--line);padding-top:.7rem}
.pw-entry .pw-buy-plans{display:flex;flex-wrap:wrap;gap:.3rem .9rem;font-size:.9rem}
.pw-entry button.pw-entry-primary{border:0;cursor:pointer;align-self:flex-start}
</style>
<div class="pw-entry" data-shop-buy>
    <section class="pw-entry-panel" aria-labelledby="buy-heading">
        <h1 id="buy-heading">{{ $copy['buy_heading'] }}</h1>
        @if(session('shop_access_error'))
            <p role="alert">{{ session('shop_access_error') }}</p>
        @endif
        @if(!$open || $impersonating)
            <p data-buy-unavailable>{{ $copy['buy_unavailable'] }}</p>
        @else
            @if($copy['buy_intro'] !== '')<p class="pw-entry-copy">{{ $copy['buy_intro'] }}</p>@endif
            @if($chosen)
                <div class="pw-buy-service" data-buy-chosen="{{ $chosen->id }}">
                    <h2>{{ $copy['buy_chosen'] }}</h2>
                    <p><strong>{{ $chosen->name }}</strong></p>
                    @if($user && $verified && $eligible)
                        <a class="pw-entry-primary" data-buy-continue href="{{ route('products.show', ['category' => $chosen->category, 'product' => $chosen]) }}">{{ $copy['buy_continue'] }}</a>
                    @endif
                </div>
            @endif
            @if(!$user)
                @if($copy['buy_signin'] !== '')<p class="pw-entry-copy">{{ $copy['buy_signin'] }}</p>@endif
                <div class="pw-entry-links"><a class="pw-entry-primary" href="{{ route('login') }}">{{ $copy['sign_in'] }}</a></div>
                @if($chosen)
                    @unless(config('settings.registration_disabled'))
                        <form method="post" action="{{ route('extensions.wizarr.shop-access.buy.register') }}" class="pw-entry-form">
                            @csrf
                            <h2>{{ $copy['buy_register_heading'] }}</h2>
                            <label for="buy-register-email">{{ $copy['register_email'] }}</label>
                            <input id="buy-register-email" name="email" type="email" autocomplete="email" maxlength="254" required>
                            <button class="pw-entry-primary" type="submit">{{ $copy['buy_register_button'] }}</button>
                        </form>
                    @endunless
                @endif
            @elseif(!$verified)
                <p class="pw-entry-copy" data-buy-verify>{{ $copy['buy_verify'] }}</p>
                <a href="{{ route('verification.notice') }}">{{ $copy['verify_link'] }}</a>
            @elseif(!$eligible)
                <p class="pw-entry-copy" data-buy-ineligible>{{ $copy['buy_not_eligible'] }}</p>
            @endif
            @if($terms !== '')<p class="pw-entry-copy" data-buy-terms>{{ $terms }}</p>@endif
            @if(!$user || !$verified || $eligible)
                @foreach($catalog as $service)
                    <section class="pw-buy-service" data-buy-service="{{ $service['id'] }}" aria-label="{{ $service['name'] }}">
                        <header><h2>{{ $service['name'] }}</h2>
                            <span data-buy-free="{{ $service['free'] ?? 'unlimited' }}">{{ $service['full'] ? $copy['buy_service_full'] : ($service['free'] === null ? '' : str_replace(':count', (string) $service['free'], $copy['buy_service_free'])) }}</span>
                        </header>
                        @foreach($service['products'] as $product)
                            <form method="post" action="{{ route('extensions.wizarr.shop-access.buy.start') }}" class="pw-buy-product" data-buy-product="{{ $product->id }}">
                                @csrf
                                <input type="hidden" name="product" value="{{ $product->id }}">
                                <strong>{{ $product->name }}</strong>
                                <span class="pw-buy-plans">
                                    @foreach($product->plans as $plan)
                                        <span data-buy-plan="{{ $plan->id }}">{{ $plan->name }}: {{ $plan->price($currency) }}</span>
                                    @endforeach
                                </span>
                                @unless($service['full'])
                                    <label class="pw-entry-check"><input type="checkbox" name="accept" value="1" required> <span>{{ $copy['buy_terms_accept'] }}</span></label>
                                    <button class="pw-entry-primary" type="submit">{{ $copy['buy_choose'] }}</button>
                                @endunless
                            </form>
                        @endforeach
                    </section>
                @endforeach
            @endif
        @endif
        <div class="pw-entry-links"><a href="{{ route('extensions.wizarr.shop-access') }}">{{ $copy['buy_back'] }}</a></div>
    </section>
</div>
