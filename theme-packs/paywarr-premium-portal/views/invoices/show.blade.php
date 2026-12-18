@php($row = (require base_path('themes/paywarr/data/records.php'))['invoice']($invoice))
<div class="pp-page">
    @include('parts.invoice.payment')
    <article class="pp-statement">
        <header>
            <div><p class="pp-statement-house">{{ config('app.name') }}</p><h1>{{ $row['title'] }}</h1>@include('parts.invoice.dates')</div>
            <div class="pp-statement-pay"><p class="pp-terms-price"><strong>{{ $row['total'] }}</strong></p>@include('parts.invoice.status')@include('parts.invoice.pdf')</div>
        </header>
        <div class="pp-statement-parties">@include('parts.invoice.parties')</div>
        <div class="pp-scroll">@include('parts.invoice.items')</div>
        @include('parts.invoice.totals')
        @if($invoice->transactions->isNotEmpty())
        <section><h2>{{ __('invoices.transactions') }}</h2>@include('parts.invoice.transactions')</section>
        @endif
    </article>
</div>
