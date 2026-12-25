@php use Paymenter\Extensions\Others\PaywarrConsole\Figures; @endphp
@php($quiet = array_sum($received) + array_sum($expected) <= 0 && $change === null)
<div class="c-hero {{ $quiet ? 'is-quiet' : '' }}">
    <div class="c-hero-sum"><h2>{{ trans_choice('Received in :count days', $days) }}</h2>
        <p class="c-huge">{{ implode(' + ', Figures::lines($received)) }}</p>
        @if ($change !== null)<p class="c-delta" data-tone="{{ $change >= 0 ? 'good' : 'bad' }}"><x-filament::icon :icon="$change >= 0 ? 'ri-arrow-right-up-line' : 'ri-arrow-right-down-line'" />{{ __(':percent% against the :days days before', ['percent' => ($change >= 0 ? '+' : '−') . round(abs($change) * 100), 'days' => $days]) }}</p>@endif</div>
    @if ($quiet)<div class="c-empty"><x-filament::icon icon="ri-line-chart-line" /><div><strong>{{ __('No payments in this period.') }}</strong><p>{{ __('Money shows here from the first payment. A shop needs a product with a price and a payment method.') }}</p><p class="c-links"><a class="c-button" href="{{ \App\Admin\Resources\ProductResource::getUrl() }}" wire:navigate>{{ __('Products') }}</a><a class="c-button" href="{{ \App\Admin\Resources\GatewayResource::getUrl() }}" wire:navigate>{{ __('Payment methods') }}</a></p></div></div>
    @else<div class="c-hero-chart" role="img" aria-label="{{ __(':in received, :out expected', ['in' => implode(', ', Figures::lines($received)), 'out' => implode(', ', Figures::lines($expected))]) }}">@include('paywarr-console::parts.chart')</div>
    <p class="c-key"><span class="is-in">{{ __('Received') }}</span><span class="is-ahead">{{ __('Expected renewals') }}</span><span class="is-before">{{ __('The period before') }}</span></p>@endif
</div>
