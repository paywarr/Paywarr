@php use Paymenter\Extensions\Others\PaywarrConsole\Figures; @endphp
<div class="c-hero">
    <div class="c-hero-sum"><h2>{{ trans_choice('Received in :count days', $days) }}</h2>
        <p class="c-huge">{{ implode(' + ', Figures::lines($received)) }}</p>
        @if ($change !== null)<p class="c-delta" data-tone="{{ $change >= 0 ? 'good' : 'bad' }}"><x-filament::icon :icon="$change >= 0 ? 'ri-arrow-right-up-line' : 'ri-arrow-right-down-line'" />{{ __(':percent% against the :days days before', ['percent' => ($change >= 0 ? '+' : '−') . round(abs($change) * 100), 'days' => $days]) }}</p>@endif</div>
    <div class="c-hero-chart" role="img" aria-label="{{ __(':in received, :out expected', ['in' => implode(', ', Figures::lines($received)), 'out' => implode(', ', Figures::lines($expected))]) }}">@include('paywarr-console::parts.chart')</div>
    <p class="c-key"><span class="is-in">{{ __('Received') }}</span><span class="is-ahead">{{ __('Expected renewals') }}</span><span class="is-before">{{ __('The period before') }}</span></p>
</div>
