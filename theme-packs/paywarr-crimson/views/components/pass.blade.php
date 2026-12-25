{{-- The pass to the shop, beside a form that says the same. script.js lights its edge and writes the name that is typed. --}}
<div class="cr-pass" aria-hidden="true">
    <svg class="cr-edge"><path class="cr-a" /><path class="cr-b" pathLength="1" /><path class="cr-c" pathLength="1" /></svg>
    <p class="cr-hd"><b>{{ config('app.name') }}</b></p>
    <p class="cr-who"></p>
    <p class="cr-kd"><span>{{ parse_url(config('app.url'), PHP_URL_HOST) }}</span><span data-cr-steps></span></p>
</div>
