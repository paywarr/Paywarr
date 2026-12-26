{{-- Making one's own media server user, or a new password. The form is still made in PHP ($body, escaped there). --}}
            <style>
            .pw-join .container{max-width:34rem!important;padding:clamp(1rem,4vw,2rem);border-radius:1.4rem;border:1px solid hsl(var(--color-primary)/.3);background:linear-gradient(155deg,hsl(var(--color-primary)/.14),transparent 16rem);overflow-wrap:anywhere}
            .pw-join .pw-identity{display:grid;gap:.2rem;padding:.8rem 0;margin-bottom:1rem;border-bottom:1px solid hsl(var(--color-neutral))}
            .pw-join :is(input,button){min-height:44px;width:100%;min-width:0;font-size:1rem}
            .pw-join label{min-width:0}
            .pw-join :focus-visible{outline:2px solid currentColor;outline-offset:3px}
            </style><div class="pw-join">@include('wizarr::customer.body')</div>
