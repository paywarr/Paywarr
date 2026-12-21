@php($row = (require base_path('themes/paywarr/data/records.php'))['invoice']($invoice))
<div class="sx-sheet">
    <section class="sx-sheet-main">
        <header class="sx-bill-head"><h1>{{ $row['title'] }}</h1>@include('parts.invoice.status')</header>
        @include('parts.invoice.payment')
        <div class="sx-split">@include('parts.invoice.parties')@include('parts.invoice.dates')</div>
        <div class="sx-scroll">@include('parts.invoice.items')</div>
        @if($invoice->transactions->isNotEmpty())<h2>{{ __('invoices.transactions') }}</h2>@include('parts.invoice.transactions')@endif
    </section>
    <aside class="sx-receipt"><p class="sx-total">{{ $row['total'] }}</p>@include('parts.invoice.totals')@include('parts.invoice.pdf')</aside>
</div>
