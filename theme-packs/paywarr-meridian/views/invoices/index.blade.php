@php($record = (require base_path('themes/paywarr/data/records.php'))['invoice'])
<div class="mr-page">
    <header class="mr-head"><h1 id="mr-invoices">{{ __('navigation.invoices') }}</h1></header>
    <ul class="mr-list" aria-labelledby="mr-invoices">
        @forelse($invoices as $invoice)
        @php($row = $record($invoice))
        <li><a href="{{ $row['url'] }}" wire:navigate>
            <span class="mr-list-date">{{ $row['date'] }}</span>
            <span class="mr-list-title"><strong>{{ $row['title'] }}</strong><small>{{ implode(', ', $row['items']) }}</small></span>
            <span class="mr-chip" data-tone="{{ $row['tone'] }}">{{ $row['status'] }}</span>
            <span class="mr-list-amount">{{ $row['total'] }}</span>
        </a></li>
        @empty
        <li class="mr-empty">{{ __('invoices.no_invoices') }}</li>
        @endforelse
    </ul>
    {{ $invoices->links() }}
</div>
