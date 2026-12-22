@use('Paymenter\Extensions\Servers\Paywarr\Paywarr')
<style>
.pw-welcome{width:min(100% - 2rem,36rem);margin:clamp(1.25rem,6vh,5rem) auto;overflow-wrap:anywhere;border:1px solid hsl(var(--color-neutral));border-radius:1.5rem;background:hsl(var(--color-background-secondary));box-shadow:0 20px 55px #0002}
.pw-welcome header,.pw-welcome-content{padding:clamp(1.2rem,5vw,2rem)}
.pw-welcome header{background:linear-gradient(115deg,hsl(var(--color-primary)/.19),transparent);border-radius:inherit;border-bottom-left-radius:0;border-bottom-right-radius:0}
.pw-welcome h1{font-size:clamp(1.6rem,6vw,2.4rem);line-height:1.15;letter-spacing:-.03em;font-weight:700;margin:.5rem 0}
.pw-welcome small{display:flex;align-items:center;gap:.6rem;font-weight:600;letter-spacing:.07em;text-transform:uppercase}
.pw-welcome svg{width:1.65rem;flex:none}
.pw-welcome ol{display:grid;gap:1.25rem;list-style:none;padding:0;margin:0 0 1.5rem}
.pw-welcome li{display:grid;grid-template-columns:2rem minmax(0,1fr);gap:.8rem;align-items:start}
.pw-welcome li>span{display:grid;place-items:center;aspect-ratio:1;border-radius:50%;border:1px solid currentColor;font-weight:600}
.pw-welcome li[aria-current] span{background:hsl(var(--color-primary)/.2);border-color:hsl(var(--color-primary))}
.pw-welcome p{font-size:.94rem;line-height:1.55;margin:.2rem 0 0;opacity:.88}
.pw-welcome :is(button,a){display:block;text-align:center;padding:.85rem 1rem;margin-top:1rem;width:100%;border-radius:.85rem;font-weight:700}
.pw-welcome button{background:hsl(var(--color-primary));color:hsl(var(--color-on-primary,0 0% 100%))}
.pw-welcome form[aria-busy] button{cursor:progress;opacity:.8}
.pw-welcome form[aria-busy] button::after{content:" …"}
.pw-welcome [role=alert]{padding:.85rem;border-inline-start:3px solid currentColor;margin-bottom:1rem}
.pw-welcome :focus-visible{outline:3px solid currentColor;outline-offset:4px}
@media(prefers-reduced-motion:no-preference){.pw-welcome li[aria-current] span{animation:pw-arrive .4s ease-out}@keyframes pw-arrive{from{transform:translateY(.5rem);opacity:0}}}
</style>
<section class="pw-welcome" aria-labelledby="pw-welcome-title">
    <header>
        <small><svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7"><rect x="2" y="4" width="20" height="16" rx="4"/><path d="M10 9v6l5-3z" fill="currentColor"/></svg>{{ Paywarr::t('Shared invitation') }}</small>
        <h1 id="pw-welcome-title">{{ $available ? $product : Paywarr::t('Invitation unavailable') }}</h1>
        @if($available)<strong>{{ $server }}</strong>@endif
    </header>
    <div class="pw-welcome-content">
        @if($error)<p role="alert">{{ $error }}</p>@endif
        @if($available)
            <ol>
                <li><span aria-hidden="true">✓</span><div><strong>{{ Paywarr::t('Signed in as') }}</strong><p>{{ $account }}</p></div></li>
                <li aria-current="step"><span>2</span><div><strong>{{ Paywarr::t('Claim access') }}</strong><p>{{ Paywarr::t('We will open your subscription while we prepare access.') }}</p></div></li>
                <li><span>3</span><div><strong>{{ Paywarr::t('Finish setup') }}</strong><p>{{ $guidance }}</p></div></li>
            </ol>
            <p>{{ app()->getLocale() === 'da' ? 'Udløber' : 'Expires' }}
                <time datetime="{{ gmdate('c', $expires) }}">{{ gmdate('Y-m-d H:i', $expires) }} UTC</time>
            </p>
            <script>{!! $submitScript !!}</script>
            <form method="post" action="{{ route('extensions.wizarr.public-invite.submit', $code) }}">
                @csrf
                <button type="submit">{{ Paywarr::t('Claim access') }}</button>
            </form>
        @else
            <p role="status">{{ $guidance }}</p>
            <a href="{{ route('dashboard') }}">{{ Paywarr::t('Go to dashboard') }}</a>
        @endif
    </div>
</section>
