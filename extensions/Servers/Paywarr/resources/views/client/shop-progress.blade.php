<style>
.pw-progress{display:grid;grid-template-columns:repeat(4,1fr);gap:.45rem;list-style:none;padding:0;margin:0 0 .6rem;font-size:clamp(.75rem,2vw,.95rem)}
.pw-progress li{border-top:3px solid hsl(var(--color-neutral));padding-top:.45rem}
.pw-progress li[aria-current]{border-color:hsl(var(--color-primary));font-weight:700}
@media(max-width:400px){.pw-progress{grid-template-columns:1fr 1fr}}
.pw-native-progress{width:min(100% - 2rem,49rem);margin:2rem auto 0}
.wh-v2 main:has(>.pw-native-progress) .hub-order-heading .hub-flow{display:none}
</style>
<ol class="pw-progress" aria-label="Premium Access">
    @foreach(['Product','Account','Verify email','Payment'] as $label)
        <li @if($loop->iteration === $step) aria-current="step" @endif>{{ $loop->iteration }}. {{ $label }}</li>
    @endforeach
</ol>
