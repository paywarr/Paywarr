@php($row = (require base_path('themes/paywarr/data/records.php'))['invoice']($invoice))
<div class="pd-page">
    @include('parts.invoice.payment')
    <div class="pd-two is-bill">
        <article class="pd-card pd-paper" aria-labelledby="pd-bill">
            <header class="pd-head"><div><h1 id="pd-bill">{{ $row['title'] }}</h1>@include('parts.invoice.dates')</div>@include('parts.invoice.pdf')</header>
            <div class="pd-parties">@include('parts.invoice.parties')</div>
            <div class="pd-scroll" tabindex="0" role="region" aria-label="{{ $row['title'] }}">@include('parts.invoice.items')</div>
            @include('parts.invoice.totals')
            @if($invoice->transactions->isNotEmpty())
            <section class="pd-paid-by"><h2>{{ __('invoices.transactions') }}</h2><div class="pd-scroll">@include('parts.invoice.transactions')</div></section>
            @endif
        </article>
        <aside class="pd-card pd-pay" data-tone="{{ $row['tone'] }}" aria-label="{{ $row['status'] }}"><p class="pd-soft">{{ __('invoices.total') }}</p><p class="pd-price">{{ $row['total'] }}</p>@include('parts.invoice.status')</aside>
    </div>
</div>
