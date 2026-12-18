<style>
.pw-entry{--accent:hsl(var(--color-primary));--on-accent:hsl(var(--color-on-primary,var(--color-inverted,var(--color-background))));--panel:hsl(var(--color-background-secondary));--line:hsl(var(--color-neutral));--muted:hsl(var(--color-muted,var(--color-base)));--ink:hsl(var(--color-base));--error:hsl(var(--color-error,var(--color-base)));width:min(100% - 2rem,49rem);margin:clamp(2rem,8vh,6rem) auto;color:var(--ink);line-height:1.55;overflow-wrap:anywhere}
.pw-entry section,.pw-entry form{min-width:0;display:flex;flex-direction:column;gap:.8rem}
.pw-entry .pw-entry-panel{padding:clamp(1.25rem,4vw,2.4rem);background:var(--panel);border:1px solid var(--line);border-radius:var(--wh-radius,1.25rem);box-shadow:0 12px 40px hsl(var(--color-neutral)/.12)}
.pw-entry h1{font-size:clamp(1.65rem,4vw,2.35rem);line-height:1.16;font-weight:700;letter-spacing:-.03em}
.pw-entry h2{font-size:1.2rem;font-weight:650}
.pw-entry p{color:var(--muted);font-size:.94rem}
.pw-entry .pw-entry-copy{white-space:pre-wrap}
.pw-entry a{color:var(--accent);text-decoration:underline;text-underline-offset:3px;font-weight:600}
.pw-entry .pw-entry-primary{display:inline-flex;align-items:center;justify-content:center;min-height:44px;background:var(--accent);color:var(--on-accent);padding:.65rem 1rem;border-radius:.65rem;text-decoration:none;font-weight:650}
.pw-entry label{font-size:.92rem;font-weight:600;margin-bottom:-.45rem}
.pw-entry input,.pw-entry textarea{width:100%;min-width:0;color:inherit;background:transparent;border:1px solid var(--line);border-radius:.6rem;padding:.7rem;font-size:1rem}
.pw-entry :focus-visible{outline:2px solid var(--accent);outline-offset:3px}
.pw-entry .pw-entry-links{display:flex;gap:1.2rem;align-items:center;flex-wrap:wrap}
.pw-entry .pw-entry-form{border-top:1px solid var(--line);margin-top:.7rem;padding-top:1.4rem}
.pw-entry [role=alert],.pw-entry [role=status]{border-inline-start:3px solid var(--accent);padding:.55rem .9rem;background:color-mix(in srgb,var(--accent) 8%,transparent)}
.pw-entry [role=alert]{border-color:var(--error)}
</style>
<div class="pw-entry" data-shop-access>
    <section class="pw-entry-panel" aria-labelledby="entry-heading">
        <h1 id="entry-heading">{{ $copy[$mode === 'invite' ? 'title_invite' : 'title_application'] }}</h1>
        @if(session('shop_access_notice'))
            <p role="status">{{ session('shop_access_notice') }}</p>
        @endif
        @if(session('shop_access_error'))
            <p role="alert">{{ session('shop_access_error') }}</p>
        @endif
        @if(!$user)
            @php($intro = $copy[$apply ? 'intro_open' : ($full ? 'apply_full' : ($mode === 'invite' ? 'intro_invite' : 'intro_closed'))])
            @if($intro !== '')<p class="pw-entry-copy" @if($full) data-ordinary-full @endif>{{ $intro }}</p>@endif
            @if($copy['intro_signin'] !== '')<p class="pw-entry-copy">{{ $copy['intro_signin'] }}</p>@endif
            <div class="pw-entry-links">
                <a class="pw-entry-primary" href="{{ route('login') }}">{{ $copy['sign_in'] }}</a>
                <a href="{{ route('password.request') }}">{{ $copy['reset_password'] }}</a>
            </div>
            @unless(config('settings.registration_disabled'))
                <form method="post" action="{{ route('extensions.wizarr.shop-access.register') }}" class="pw-entry-form">
                    @csrf
                    <h2>{{ $copy['register_heading'] }}</h2>
                    <label for="entry-register-email">{{ $copy['register_email'] }}</label>
                    <input id="entry-register-email" name="email" type="email" autocomplete="email" maxlength="254" required>
                    <label for="entry-register-code">{{ $copy['invitation_code'] }}</label>
                    <input id="entry-register-code" name="invitation" type="password" autocomplete="one-time-code" maxlength="64" required>
                    <button class="pw-entry-primary" type="submit">{{ $copy['register_button'] }}</button>
                </form>
            @endunless
        @else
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
        @endif
        @if($buy)
            <div class="pw-entry-links pw-entry-form"><a class="pw-entry-primary" data-buy-entry href="{{ route('extensions.wizarr.shop-access.buy') }}">{{ $copy['buy_link'] }}</a></div>
        @endif
        @if($apply && !session('shop_access_notice'))
            @livewire('paywarr-shop-application')
        @endif
    </section>
</div>
