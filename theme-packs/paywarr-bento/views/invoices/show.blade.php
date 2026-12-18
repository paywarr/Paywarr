@php($row = (require base_path('themes/paywarr/data/records.php'))['invoice']($invoice))
<div class="bn-page">
    @include('parts.invoice.payment')
    <div class="bn-bill">
        <header class="bn-tile"><h1>{{ $row['title'] }}</h1>@include('parts.invoice.dates')</header>
        <div class="bn-tile bn-bill-pay {{ $row['tone'] === 'warning' ? 'is-sun' : '' }}"><b>{{ $row['total'] }}</b>@include('parts.invoice.status')</div>
        <div class="bn-tile bn-bill-who">@include('parts.invoice.parties')</div>
        <div class="bn-tile bn-bill-items"><div>@include('parts.invoice.items')</div>@include('parts.invoice.totals')</div>
        @if($invoice->transactions->isNotEmpty())<div class="bn-tile bn-bill-items"><h2>{{ __('invoices.transactions') }}</h2>@include('parts.invoice.transactions')</div>@endif
        <div class="bn-tile bn-bill-pdf">@include('parts.invoice.pdf')</div>
    </div>
</div>
