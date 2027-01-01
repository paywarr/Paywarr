<style>
.pw-entry{--accent:hsl(var(--color-primary));--on-accent:hsl(var(--color-on-primary,var(--color-inverted,var(--color-background))));--panel:hsl(var(--color-background-secondary));--line:hsl(var(--color-neutral));--muted:hsl(var(--color-muted,var(--color-base)));--ink:hsl(var(--color-base));--error:hsl(var(--color-error,var(--color-base)));width:min(100% - 2rem,66rem);margin:clamp(1rem,5vh,4rem) auto;color:var(--ink);line-height:1.55;overflow-wrap:anywhere;min-width:0}
.pw-entry *{box-sizing:border-box}
.pw-entry .pw-entry-panel{display:grid;min-width:0;gap:clamp(1rem,3vw,2rem);padding:clamp(1.25rem,4vw,2.5rem);background:var(--panel);border:1px solid var(--line);border-radius:var(--wh-radius,1.25rem);box-shadow:0 12px 40px hsl(var(--color-neutral)/.12)}
.pw-entry-hero{display:grid;grid-template-columns:minmax(0,1.1fr) minmax(0,.9fr);gap:clamp(1.25rem,5vw,3rem);align-items:center}
.pw-entry-intro{display:grid;gap:1rem;min-width:0}
.pw-entry h1{font-size:clamp(1.9rem,4.5vw,3rem);line-height:1.12;font-weight:750;letter-spacing:-.035em;margin:0}
.pw-entry h2{font-size:1.2rem;font-weight:650;margin:0}
.pw-entry p{color:var(--muted);font-size:.94rem;margin:0}
.pw-entry .pw-entry-intro p{font-size:clamp(1rem,2vw,1.125rem)}
.pw-entry .pw-entry-copy{white-space:pre-wrap}
.pw-entry a{color:var(--accent);text-decoration:underline;text-underline-offset:3px;font-weight:600}
.pw-entry-actions{display:grid;gap:.65rem;min-width:0}
.pw-entry .pw-entry-primary,.pw-entry .pw-entry-secondary{display:flex;align-items:center;justify-content:center;min-height:44px;min-width:0;padding:.8rem 1rem;border-radius:.65rem;text-decoration:none;text-align:center;font-weight:650;transition:background .18s ease,filter .18s ease,transform .18s ease}
.pw-entry .pw-entry-primary{background:var(--accent);color:var(--on-accent);border:1px solid var(--accent)}
.pw-entry .pw-entry-secondary{border:1px solid var(--accent);color:var(--accent);background:transparent}
.pw-entry .pw-entry-secondary:hover{background:color-mix(in srgb,var(--accent) 10%,transparent)}
.pw-entry .pw-entry-primary:hover:not(:disabled){filter:brightness(1.08)}
.pw-entry .pw-entry-primary:disabled{opacity:.65;cursor:progress}
.pw-entry .pw-entry-links{display:flex;gap:.7rem 1.1rem;align-items:center;flex-wrap:wrap}
.pw-entry .pw-entry-links a{display:inline-flex;align-items:center;min-height:44px}
.pw-entry .pw-entry-form,.pw-entry .pw-entry-status{display:grid;gap:1rem;min-width:0}
.pw-entry .pw-entry-form{border-top:1px solid var(--line);margin-top:.7rem;padding-top:1.4rem}
.pw-entry .pw-entry-form.pw-entry-application,.pw-entry .pw-entry-invitation-form{border:0;padding:0;margin:0;gap:1rem}
.pw-entry .pw-entry-field{display:grid;gap:.35rem;min-width:0}
.pw-entry label{font-size:.92rem;font-weight:600}
.pw-entry input,.pw-entry textarea{width:100%;min-width:0;color:inherit;background:transparent;border:1px solid var(--line);border-radius:.6rem;padding:.7rem;font-size:1rem}
.pw-entry :focus-visible{outline:2px solid var(--accent);outline-offset:3px}
.pw-entry [role=alert],.pw-entry [role=status]{border-inline-start:3px solid var(--accent);padding:.55rem .9rem;background:color-mix(in srgb,var(--accent) 8%,transparent)}
.pw-entry [role=alert]{border-color:var(--error)}
.pw-entry .pw-entry-detail{max-width:45rem;margin-inline:auto;width:100%}
.pw-entry .pw-entry-detail header{display:grid;gap:.55rem}
.pw-entry .pw-entry-detail .pw-entry-back{justify-self:start;display:inline-flex;align-items:center;min-height:44px}
.pw-entry .pw-entry-next{padding:1rem;border:1px solid var(--line);border-radius:.65rem;background:color-mix(in srgb,var(--accent) 5%,var(--panel));display:grid;gap:.35rem}
@keyframes pw-entry-in{from{opacity:0;transform:translateY(.4rem)}to{opacity:1;transform:none}}
@media(prefers-reduced-motion:no-preference){.pw-entry-panel{animation:pw-entry-in .35s ease-out both}.pw-entry .pw-entry-primary:active:not(:disabled),.pw-entry .pw-entry-secondary:active{transform:scale(.98)}}
@media(prefers-reduced-motion:reduce){.pw-entry *{animation:none!important;transition:none!important}}
@media(max-width:720px){.pw-entry-hero{grid-template-columns:minmax(0,1fr)}.pw-entry .pw-entry-panel{gap:1rem}.pw-entry .pw-entry-links{gap:.15rem .85rem}}
</style>
{{-- Where the visitor stands on the way in; only for the way that starts with an application. --}}
@php($at = match (true) {
    $mode !== 'application' => 0,
    $screen === 'invitation' || $status === 'invited' => 3,
    $status === 'pending' || session()->has('shop_access_notice') => 2,
    $screen === 'apply' => 1,
    default => 0,
})
<div class="pw-entry" data-shop-access data-entry-screen="{{ $screen }}">
    <section class="pw-entry-panel @if($screen !== 'home') pw-entry-detail @endif" aria-labelledby="entry-heading">
        @if($at)@include('wizarr::client.shop-progress', ['step' => $at, 'way' => ['way_apply', 'way_answer', 'way_invitation', 'way_shop']])@endif
        @if($screen === 'apply')
            <a class="pw-entry-back" href="{{ route('extensions.wizarr.shop-access') }}">{{ $copy['buy_back'] }}</a>
            <header><h1 id="entry-heading">{{ $copy['application_heading'] }}</h1></header>
            @if(session('shop_access_discord') && $copy['discord_apply'] !== '')<p role="status">{{ $copy['discord_apply'] }}</p>@endif
            @livewire('paywarr-shop-application')
            @if($copy['application_next'] !== '')<aside class="pw-entry-next"><h2>{{ $copy['application_next_heading'] }}</h2><p class="pw-entry-copy">{{ $copy['application_next'] }}</p></aside>@endif
        @elseif($screen === 'invitation')
            <a class="pw-entry-back" href="{{ route('extensions.wizarr.shop-access') }}">{{ $copy['buy_back'] }}</a>
            <header><h1 id="entry-heading">{{ $copy['register_heading'] }}</h1></header>
            @if(session('shop_access_error'))<p role="alert">{{ session('shop_access_error') }}</p>@endif
            <form method="post" action="{{ route('extensions.wizarr.shop-access.register') }}" class="pw-entry-form pw-entry-invitation-form">
                @csrf
                <div class="pw-entry-field"><label for="entry-register-email">{{ $copy['register_email'] }}</label>
                <input id="entry-register-email" name="email" type="email" autocomplete="email" maxlength="254" required></div>
                <div class="pw-entry-field"><label for="entry-register-code">{{ $copy['invitation_code'] }}</label>
                <input id="entry-register-code" name="invitation" type="password" autocomplete="one-time-code" maxlength="64" required></div>
                <button class="pw-entry-primary" type="submit">{{ $copy['register_button'] }}</button>
            </form>
            <div class="pw-entry-links"><a href="{{ route('login') }}">{{ $copy['sign_in'] }}</a></div>
        @else
            @if(session('shop_access_notice'))<p role="status">{{ session('shop_access_notice') }}</p>@endif
            @if(session('shop_access_error'))<p role="alert">{{ session('shop_access_error') }}</p>@endif
            <div class="pw-entry-hero">
                <header class="pw-entry-intro">
                    <h1 id="entry-heading">{{ $copy[$mode === 'invite' ? 'title_invite' : 'title_application'] }}</h1>
                    @if(!$user)
                        @php($intro = $copy[$apply ? 'intro_open' : ($full ? 'apply_full' : ($mode === 'invite' ? 'intro_invite' : 'intro_closed'))])
                        @if($intro !== '')<p class="pw-entry-copy" @if($full) data-ordinary-full @endif>{{ $intro }}</p>@endif
                    @endif
                </header>
                <div class="pw-entry-actions">
                    @if(!$user)
                        <a class="pw-entry-primary" href="{{ route('login') }}">{{ $copy['sign_in'] }}</a>
                    @endif
                    @if($buy)
                        <a class="pw-entry-secondary" data-buy-entry href="{{ route('extensions.wizarr.shop-access.buy') }}">{{ $copy['buy_link'] }}</a>
                    @endif
                    @if($apply && !session('shop_access_notice'))
                        <a class="pw-entry-secondary" data-apply-entry href="{{ route('extensions.wizarr.shop-access', ['view' => 'apply']) }}">{{ $copy['application_heading'] }}</a>
                    @endif
                    @if(!$user)
                        <div class="pw-entry-links">
                            @unless(config('settings.registration_disabled'))
                                <a data-invitation-choice href="{{ route('extensions.wizarr.shop-access', ['view' => 'invitation']) }}">{{ $copy['register_heading'] }}</a>
                            @endunless
                            <a href="{{ route('password.request') }}">{{ $copy['reset_password'] }}</a>
                        </div>
                        @if($copy['intro_signin'] !== '')<p class="pw-entry-copy">{{ $copy['intro_signin'] }}</p>@endif
                    @endif
                </div>
            </div>
            @if($user)
            <div class="pw-entry-status">
            <p>{{ $user->email }}</p>
            @if(!$verified)
                @if($copy['verify_message'] !== '')<p class="pw-entry-copy">{{ $copy['verify_message'] }}</p>@endif
                <a href="{{ route('verification.notice') }}">{{ $copy['verify_link'] }}</a>
            @else
                <p data-admission-status="{{ $status }}">{{ $copy[match ($status) {
                    'pending', 'invited', 'expired', 'declined', 'revoked', 'lapsed' => 'status_' . $status,
                    default => $apply ? 'status_apply' : ($full ? 'apply_full' : 'status_invite'),
                }] }}</p>
                @if(in_array($status, ['none', 'pending', 'invited'], true) && !session()->has('impersonating'))
                    <form method="post" action="{{ route('extensions.wizarr.shop-access.redeem') }}" class="pw-entry-form">
                        @csrf
                        <label for="entry-invitation">{{ $copy['invitation_code'] }}</label>
                        <input id="entry-invitation" name="invitation" type="password" autocomplete="one-time-code" maxlength="64" required>
                        <button class="pw-entry-primary" type="submit">{{ $copy['redeem_button'] }}</button>
                    </form>
                @endif
            @endif
            @if($attempt)
                @if($copy['buy_pending'] !== '')<p class="pw-entry-copy">{{ $copy['buy_pending'] }}</p>@endif
                <div class="pw-entry-links"><a class="pw-entry-primary" data-buy-resume href="{{ route('invoices.show', \App\Models\Invoice::find($attempt->invoice_id) ?? $attempt->invoice_id) }}">{{ $copy['buy_resume'] }}</a></div>
            @endif
            <div class="pw-entry-links"><a href="{{ route('dashboard') }}">{{ $copy['account_link'] }}</a><a href="{{ route('tickets') }}">{{ $copy['support_link'] }}</a></div>
            </div>

            @endif
        @endif
    </section>
</div>
