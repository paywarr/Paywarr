@php($row = (require base_path('themes/paywarr/data/records.php'))['invoice']($invoice))
<div class="jd-page is-narrow">
    @include('parts.invoice.payment')
    <a class="jd-back" href="{{ route('invoices') }}" wire:navigate><x-ri-arrow-left-line aria-hidden="true" />{{ __('navigation.invoices') }}</a>
    {{-- The receipt: a sheet of polished silver, dark on light as it will be printed. --}}
    <article class="jd-slip jd-sheet" aria-labelledby="jd-invoice">
        <header>
            <div><p class="jd-from">{{ config('app.name') }}</p><h1 id="jd-invoice">{{ $row['title'] }}</h1>@include('parts.invoice.dates')</div>
            <div class="jd-pay"><p class="jd-price"><b>{{ $row['total'] }}</b></p>@include('parts.invoice.status')@include('parts.invoice.pdf')</div>
        </header>
        <div class="jd-parties">@include('parts.invoice.parties')</div>
        <div class="jd-scroll">@include('parts.invoice.items')</div>
        @include('parts.invoice.totals')
        @if($invoice->transactions->isNotEmpty())
        <section class="jd-scroll"><h2>{{ __('invoices.transactions') }}</h2>@include('parts.invoice.transactions')</section>
        @endif
    </article>
</div>
