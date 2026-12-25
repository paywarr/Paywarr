@php($row = (require base_path('themes/paywarr/data/records.php'))['invoice']($invoice))
<div class="cr-wrap cr-page cr-slim">
    @include('parts.invoice.payment')
    <x-back :href="route('invoices')">{{ __('navigation.invoices') }}</x-back>
    <article class="cr-pane cr-d2 cr-sheet cr-thread" aria-labelledby="cr-invoice">
        <header>
            <div>
                <h1 id="cr-invoice">{{ $row['title'] }}</h1>
                @include('parts.invoice.dates')
            </div>
            <div class="cr-pay">
                <p class="cr-num">{{ $row['total'] }}</p>
                @include('parts.invoice.status')
                @include('parts.invoice.pdf')
            </div>
        </header>
        <div class="cr-well cr-parties">@include('parts.invoice.parties')</div>
        <div class="cr-scroll">@include('parts.invoice.items')</div>
        @include('parts.invoice.totals')
        @unless($invoice->transactions->isEmpty())
        <section class="cr-scroll" aria-labelledby="cr-paid"><h2 class="cr-h" id="cr-paid">{{ __('invoices.transactions') }}</h2>@include('parts.invoice.transactions')</section>
        @endunless
    </article>
</div>
