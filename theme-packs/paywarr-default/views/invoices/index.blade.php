@php($record = (require base_path('themes/paywarr/data/records.php'))['invoice'])
@php($owed = (require base_path('themes/paywarr/data/overview.php'))()['outstanding'])
<div class="pd-page">
    <header class="pd-head"><div><h1 id="pd-invoices">{{ __('paywarr-theme::overview.places.billing') }}</h1><p class="pd-soft">{{ $owed ? __('paywarr-theme::overview.outstanding') . ': ' . implode(', ', $owed) : __('paywarr-theme::overview.nothing_due') }}</p></div></header>
    <x-places-under key="billing" />
    <section class="pd-card" aria-labelledby="pd-invoices">
        <ul class="pd-rows is-bills">
            @forelse($invoices as $invoice)
            @php($row = $record($invoice))
            <li><a class="pd-row-link" href="{{ $row['url'] }}" wire:navigate><span class="pd-grow"><b>{{ implode(', ', $row['items']) ?: $row['title'] }}</b><small>{{ $row['title'] }}, {{ $row['date'] }}</small></span><span class="pd-st" data-tone="{{ $row['tone'] }}">{{ $row['status'] }}</span><b class="pd-nr">{{ $row['total'] }}</b></a></li>
            @empty
            <li class="pd-soft">{{ __('invoices.no_invoices') }}</li>
            @endforelse
        </ul>
    </section>
    {{ $invoices->links() }}
</div>
