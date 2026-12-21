<style>
.pw-entry{--accent:hsl(var(--color-primary));--on-accent:hsl(var(--color-on-primary,var(--color-inverted,var(--color-background))));--panel:hsl(var(--color-background-secondary));--line:hsl(var(--color-neutral));--muted:hsl(var(--color-muted,var(--color-base)));--ink:hsl(var(--color-base));--error:hsl(var(--color-error,var(--color-base)));width:min(100% - 2rem,66rem);margin:clamp(1rem,5vh,4rem) auto;color:var(--ink);line-height:1.55;overflow-wrap:anywhere}
 .pw-entry *{box-sizing:border-box}.pw-entry section,.pw-entry form{min-width:0;display:flex;flex-direction:column;gap:.8rem}
.pw-entry .pw-entry-panel{padding:clamp(1rem,3vw,2rem);background:var(--panel);border:1px solid var(--line);border-radius:var(--wh-radius,1.25rem);gap:1.25rem;box-shadow:0 12px 40px hsl(var(--color-neutral)/.12)}
.pw-entry .pw-entry-hero{display:grid;gap:.65rem;min-width:0;padding:clamp(.85rem,3vw,1.5rem);border-radius:.85rem;background:linear-gradient(125deg,color-mix(in srgb,var(--accent) 10%,var(--panel)),var(--panel) 75%);border:1px solid var(--line)}
.pw-entry .pw-entry-options{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:.8rem;align-items:start}
.pw-entry .pw-entry-options > :only-child{grid-column:1/-1}
.pw-entry .pw-entry-option{display:grid;gap:.8rem;min-width:0;padding:1rem;border:1px solid var(--line);border-radius:.85rem;background:hsl(var(--color-background));}
.pw-entry .pw-entry-option-header{display:flex;gap:.75rem;align-items:center;min-width:0}
.pw-entry .pw-entry-option-icon{display:grid;place-items:center;flex:0 0 2.5rem;aspect-ratio:1;border-radius:.65rem;background:color-mix(in srgb,var(--accent) 12%,transparent);color:var(--accent);font-size:1.25rem;font-weight:700}
.pw-entry .pw-entry-choice{display:flex;align-items:center;gap:.7rem;justify-content:space-between;text-decoration:none;min-height:44px}
.pw-entry .pw-entry-choice span:last-child{flex:none}
.pw-entry .pw-entry-invitation{grid-column:1/-1}
.pw-entry .pw-entry-invitation summary{display:flex;align-items:center;gap:.75rem;cursor:pointer;list-style:none;font-size:1.08rem;font-weight:650;min-height:44px}
.pw-entry .pw-entry-invitation summary::-webkit-details-marker{display:none}
.pw-entry .pw-entry-invitation summary::after{content:"";width:.6rem;height:.6rem;border-inline-end:2px solid currentColor;border-bottom:2px solid currentColor;transform:rotate(45deg);margin-inline-start:auto;flex:none}
.pw-entry .pw-entry-invitation[open] summary::after{transform:rotate(225deg)}
.pw-entry .pw-entry-invitation[open] form{margin-top:1rem;padding-top:1rem;border-top:1px solid var(--line)}
.pw-entry .pw-entry-form.pw-entry-application{border:1px solid var(--line);border-radius:.85rem;background:hsl(var(--color-background));padding:clamp(1rem,3vw,1.5rem);margin:0;gap:1rem}
.pw-entry .pw-entry-field{display:grid;gap:.35rem;min-width:0}
.pw-entry .pw-entry-field label{margin:0}
.pw-entry .pw-entry-primary{transition:filter .18s ease,transform .18s ease}
.pw-entry .pw-entry-primary:disabled{opacity:.65;cursor:progress}
.pw-entry .pw-entry-primary:hover:not(:disabled){filter:brightness(1.08)}
.pw-entry .pw-entry-status{display:grid;gap:.7rem}
.pw-entry .pw-entry-option a:focus-visible,.pw-entry summary:focus-visible{outline:2px solid var(--accent);outline-offset:3px}
@keyframes pw-entry-in{from{opacity:0;transform:translateY(.4rem)}to{opacity:1;transform:none}}
@media(prefers-reduced-motion:no-preference){.pw-entry .pw-entry-hero,.pw-entry .pw-entry-option,.pw-entry .pw-entry-application{animation:pw-entry-in .35s ease-out both}.pw-entry .pw-entry-invitation[open] form{animation:pw-entry-in .2s ease-out both}.pw-entry .pw-entry-primary:active:not(:disabled){transform:scale(.98)}}
@media(prefers-reduced-motion:reduce){.pw-entry *{animation:none!important;transition:none!important}}
@media(max-width:640px){.pw-entry .pw-entry-options{grid-template-columns:minmax(0,1fr)}.pw-entry .pw-entry-panel{gap:1rem}.pw-entry .pw-entry-primary{min-height:44px}.pw-entry .pw-entry-option{padding:.85rem}}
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
        <header class="pw-entry-hero">
            <h1 id="entry-heading">{{ $copy[$mode === 'invite' ? 'title_invite' : 'title_application'] }}</h1>
            @if(!$user)
                @php($intro = $copy[$apply ? 'intro_open' : ($full ? 'apply_full' : ($mode === 'invite' ? 'intro_invite' : 'intro_closed'))])
                @if($intro !== '')<p class="pw-entry-copy" @if($full) data-ordinary-full @endif>{{ $intro }}</p>@endif
            @endif
        </header>
        @if(session('shop_access_notice'))
            <p role="status">{{ session('shop_access_notice') }}</p>
        @endif
        @if(session('shop_access_error'))
            <p role="alert">{{ session('shop_access_error') }}</p>
        @endif
        <div class="pw-entry-options">
        @if(!$user)
            <div class="pw-entry-option">
                <div class="pw-entry-option-header">
                    <span class="pw-entry-option-icon" aria-hidden="true">↪</span>
                    <div class="pw-entry-links">
                        <a class="pw-entry-primary" href="{{ route('login') }}">{{ $copy['sign_in'] }}</a>
                        <a href="{{ route('password.request') }}">{{ $copy['reset_password'] }}</a>
                    </div>
                </div>
                @if($copy['intro_signin'] !== '')<p class="pw-entry-copy">{{ $copy['intro_signin'] }}</p>@endif
            </div>
        @endif
        @if($buy)
            <div class="pw-entry-option">
                <a class="pw-entry-choice" data-buy-entry href="{{ route('extensions.wizarr.shop-access.buy') }}">
                    <span class="pw-entry-option-header"><span class="pw-entry-option-icon" aria-hidden="true">＋</span>{{ $copy['buy_link'] }}</span><span aria-hidden="true">→</span>
                </a>
            </div>
        @endif
        @if(!$user)
            @unless(config('settings.registration_disabled'))
                <details class="pw-entry-option pw-entry-invitation" data-invitation-choice @if(!$apply || session('shop_access_error')) open @endif>
                    <summary><span class="pw-entry-option-icon" aria-hidden="true">✉</span>{{ $copy['register_heading'] }}</summary>
                    <form method="post" action="{{ route('extensions.wizarr.shop-access.register') }}">
                    @csrf
                    <label for="entry-register-email">{{ $copy['register_email'] }}</label>
                    <input id="entry-register-email" name="email" type="email" autocomplete="email" maxlength="254" required>
                    <label for="entry-register-code">{{ $copy['invitation_code'] }}</label>
                    <input id="entry-register-code" name="invitation" type="password" autocomplete="one-time-code" maxlength="64" required>
                    <button class="pw-entry-primary" type="submit">{{ $copy['register_button'] }}</button>
                    </form>
                </details>
            @endunless
        @else
            <div class="pw-entry-option pw-entry-status">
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
        </div>
        @if($apply && !session('shop_access_notice'))
            @livewire('paywarr-shop-application')
        @endif
    </section>
</div>
