@php($record = (require base_path('themes/paywarr/data/records.php'))['invoice'])
@php($o = 'paywarr-theme::overview.')
@php(extract((require base_path('themes/paywarr/data/overview.php'))()))
<div class="cr-wrap cr-page">
    <header class="cr-page-h">
        <div><h1>{{ __('paywarr-theme::overview.places.billing') }}</h1><p>{{ $nextDue ? __($o . 'due_one', ['invoice' => $nextDue['title'], 'amount' => $nextDue['total'], 'when' => $nextDue['due'] ?? '']) : __($o . 'all_settled') }}</p></div>
        @if($nextDue)<a class="cr-btn cr-go" href="{{ $nextDue['url'] }}" wire:navigate>{{ __($o . 'pay_now') }}</a>@endif
    </header>
    <x-places-under key="billing" />
    @if(collect($renewals)->contains(fn ($row) => $row['renews'] && $row['days'] !== null))
    <section aria-labelledby="cr-coming"><h2 class="cr-h" id="cr-coming">{{ __($o . 'renewals') }}</h2><x-rail :rows="$renewals" /></section>
    @endif
    @if($invoices->isEmpty())
    <x-blank :title="__('invoices.no_invoices')" :text="__($o . 'no_billing')" />
    @else
    <ul class="cr-bill cr-pane cr-sec">@foreach($invoices as $invoice)<x-bill :row="$record($invoice)" />@endforeach</ul>
    @endif
    {{ $invoices->links() }}
</div>
