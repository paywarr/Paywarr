<style>
.pw-progress{display:grid;grid-template-columns:repeat(4,1fr);gap:.45rem;list-style:none;padding:0;margin:0 0 .6rem;font-size:clamp(.75rem,2vw,.95rem)}
.pw-progress li{border-top:3px solid hsl(var(--color-neutral));padding-top:.45rem}
.pw-progress li[aria-current]{border-color:hsl(var(--color-primary));font-weight:700}
@media(max-width:400px){.pw-progress{grid-template-columns:1fr 1fr}}
.pw-native-progress{width:min(100% - 2rem,49rem);margin:2rem auto 0}
.wh-v2 main:has(>.pw-native-progress) .hub-order-heading .hub-flow{display:none}
</style>
@php($steps = \Paymenter\Extensions\Servers\Paywarr\AccessControl\AdmissionCopy::texts())
<ol class="pw-progress" aria-label="{{ $steps[isset($way) ? 'application_heading' : 'buy_heading'] }}">
    @foreach($way ?? ['buy_step_product', 'buy_step_account', 'buy_step_verify', 'buy_step_payment'] as $label)
        <li @if($loop->iteration === $step) aria-current="step" @endif>{{ $loop->iteration }}. {{ $steps[$label] }}</li>
    @endforeach
</ol>
