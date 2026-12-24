@php($row = (require base_path('themes/paywarr/data/records.php'))['invoice']($invoice))
<div class="em-page">
    @include('parts.invoice.payment')
    <a class="em-back" href="{{ route('invoices') }}" wire:navigate><x-ri-arrow-left-line aria-hidden="true" />{{ __('navigation.invoices') }}</a>
    <div class="em-cols">
        <article class="em-card em-invoice" aria-labelledby="em-invoice">
            <header><h1 id="em-invoice">{{ $row['title'] }}</h1>@include('parts.invoice.dates')</header>
            <div class="em-parties">@include('parts.invoice.parties')</div>
            <div class="em-scroll">@include('parts.invoice.items')</div>
            @include('parts.invoice.totals')
            @if($invoice->transactions->isNotEmpty())
            <section class="em-scroll"><h2>{{ __('invoices.transactions') }}</h2>@include('parts.invoice.transactions')</section>
            @endif
        </article>
        <aside class="em-card em-total em-settle">
            <p class="em-price"><b>{{ $row['total'] }}</b></p>
            @include('parts.invoice.status')
            @include('parts.invoice.pdf')
        </aside>
    </div>
</div>
