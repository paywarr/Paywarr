@php($row = (require base_path('themes/paywarr/data/records.php'))['invoice']($invoice))
<div class="mr-page">
    @include('parts.invoice.payment')
    <article class="mr-statement" aria-labelledby="mr-statement">
        <header>
            <div><p class="mr-statement-house">{{ config('app.name') }}</p><h1 id="mr-statement">{{ $row['title'] }}</h1>@include('parts.invoice.dates')</div>
            <div class="mr-statement-pay"><p class="mr-terms-price"><strong>{{ $row['total'] }}</strong></p>@include('parts.invoice.status')@include('parts.invoice.pdf')</div>
        </header>
        <div class="mr-statement-parties">@include('parts.invoice.parties')</div>
        <div class="mr-scroll">@include('parts.invoice.items')</div>
        @include('parts.invoice.totals')
        @if($invoice->transactions->isNotEmpty())
        <section><h2>{{ __('invoices.transactions') }}</h2>@include('parts.invoice.transactions')</section>
        @endif
    </article>
</div>
