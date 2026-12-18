@php($row = (require base_path('themes/paywarr/data/records.php'))['invoice']($invoice))
<div class="mc-page">
    <nav class="mc-crumbs" aria-label="{{ __('Breadcrumb') }}"><a href="{{ route('invoices') }}" wire:navigate>{{ __('navigation.invoices') }}</a> <span>{{ $row['title'] }}</span></nav>
    @include('parts.invoice.payment')
    <div class="mc-due" data-tone="{{ $row['tone'] }}"><div><h1>{{ $row['title'] }}</h1><p>{{ $row['total'] }}</p></div>@include('parts.invoice.status')</div>
    <div class="mc-invoice">
        <div class="mc-invoice-head">@include('parts.invoice.dates')@include('parts.invoice.parties')</div>
        <div class="mc-invoice-items">@include('parts.invoice.items')</div>
        <div class="mc-invoice-sum">@include('parts.invoice.pdf')@include('parts.invoice.totals')</div>
    </div>
    @if($invoice->transactions->isNotEmpty())<section class="mc-sheet"><h2>{{ __('invoices.transactions') }}</h2>@include('parts.invoice.transactions')</section>@endif
</div>
