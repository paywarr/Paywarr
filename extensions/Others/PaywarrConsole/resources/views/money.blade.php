@php use Paymenter\Extensions\Others\PaywarrConsole\Figures;
    $most = max(1, ...array_values(array_map(fn ($b) => $b['sums'][Figures::currency()] ?? 0, $outstanding["buckets"]))); @endphp
<div class="c-page c-money">
    <header class="c-head"><h1>{{ __('Money') }}</h1>@if (\App\Admin\Resources\InvoiceResource::canCreate())<a class="c-button is-main" href="{{ \App\Admin\Resources\InvoiceResource::getUrl('create') }}" wire:navigate><x-filament::icon icon="ri-add-line" />{{ __('New invoice') }}</a>@endif</header>
    @isset($month)<dl class="c-facts is-large"><div><dt>{{ __('Received this month') }}</dt><dd>{{ implode(' + ', Figures::lines($month)) }}</dd></div><div><dt>{{ __('Last month') }}</dt><dd>{{ implode(' + ', Figures::lines($last)) }}</dd></div><div><dt>{{ __('Monthly recurring') }}</dt><dd>{{ implode(' + ', Figures::lines($monthly)) }}</dd></div></dl>
    <p class="c-note">{{ __('Received: successful payments less refunds, by the day of the payment.') }} {{ __('Monthly recurring: what active subscriptions bring in a month, a yearly price as a twelfth.') }} {{ __('Outstanding: what remains on unpaid invoices.') }}</p>@endisset
    <div class="c-money-top">
        <section class="c-owed"><h2>{{ __('Outstanding') }} <strong>{{ implode(' + ', Figures::lines($outstanding['total'])) }}</strong></h2>
            <div>@foreach ($outstanding['buckets'] as $name => $entry)<button type="button" wire:click="pick('{{ $name }}')" aria-pressed="{{ $bucket === $name ? 'true' : 'false' }}" @disabled(!$entry['count']) style="--h: {{ round(($entry['sums'][Figures::currency()] ?? 0) / $most, 3) }}; --late: {{ $loop->index }}"><i></i><span>{{ __($name) }}</span><b>{{ implode(' + ', Figures::lines($entry['sums'])) }}</b><small>{{ trans_choice('{0} none|{1} one invoice|[2,*] :count invoices', $entry['count']) }}</small></button>@endforeach</div></section>
        @if ($methods !== null)<section class="c-block"><h2>{{ __('How people paid') }}</h2><p class="c-note">{{ __('90 days, :code', ['code' => Figures::currency()]) }}</p>
            <ul class="c-methods">@forelse ($methods as $method)<li style="--w: {{ round(max(0, $method['total']) / max(0.01, $methods[0]['total']), 3) }}"><span>{{ $method['name'] ?? __('By hand') }}</span><b>{{ Figures::money($method['total']) }}</b><i></i></li>@empty<li class="c-empty"><p>{{ __('No payments in this period.') }}</p></li>@endforelse</ul>
            @if ($mayMethods)<a class="c-more" href="{{ \App\Admin\Resources\GatewayResource::getUrl() }}" wire:navigate>{{ __('Payment methods') }}</a>@endif</section>@endif
    </div>
    <section class="c-table"><h2>{{ $bucket === 'all' ? __('Invoices') : __($bucket) }}</h2>{{ $this->table }}</section>
    <x-filament-actions::modals />
</div>
