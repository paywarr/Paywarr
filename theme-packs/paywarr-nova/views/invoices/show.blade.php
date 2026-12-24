@php($row = (require base_path('themes/paywarr/data/records.php'))['invoice']($invoice))
<div class="nv-page is-narrow">
    @include('parts.invoice.payment')
    <a class="nv-back" href="{{ route('invoices') }}" wire:navigate><x-ri-arrow-left-line aria-hidden="true" />{{ __('navigation.invoices') }}</a>
    {{-- Paper: the one light surface in Nova, as it will look when it is printed. --}}
    <article class="nv-paper" aria-labelledby="nv-invoice">
        <header>
            <div><p class="nv-from">{{ config('app.name') }}</p><h1 id="nv-invoice">{{ $row['title'] }}</h1>@include('parts.invoice.dates')</div>
            <div class="nv-pay"><p class="nv-price"><b>{{ $row['total'] }}</b></p>@include('parts.invoice.status')@include('parts.invoice.pdf')</div>
        </header>
        <div class="nv-parties">@include('parts.invoice.parties')</div>
        <div class="nv-scroll">@include('parts.invoice.items')</div>
        @include('parts.invoice.totals')
        @if($invoice->transactions->isNotEmpty())
        <section class="nv-scroll"><h2>{{ __('invoices.transactions') }}</h2>@include('parts.invoice.transactions')</section>
        @endif
    </article>
</div>
