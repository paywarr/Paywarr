@php($row = (require base_path('themes/paywarr/data/records.php'))['invoice']($invoice))
<div class="cn-page cn-booking">
    <div class="cn-booking-main">
        @include('parts.invoice.payment')
        <h1>{{ $row['title'] }}</h1>
        <div class="cn-cols">@include('parts.invoice.dates')@include('parts.invoice.parties')</div>
        <div class="cn-scroll">@include('parts.invoice.items')</div>
        @if($invoice->transactions->isNotEmpty())<h2>{{ __('invoices.transactions') }}</h2>@include('parts.invoice.transactions')@endif
    </div>
    <aside class="cn-stub"><div><p class="cn-price">{{ $row['total'] }}</p>@include('parts.invoice.status')</div><div class="cn-stub-end">@include('parts.invoice.totals')@include('parts.invoice.pdf')</div></aside>
</div>
