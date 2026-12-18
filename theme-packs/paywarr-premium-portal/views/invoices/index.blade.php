@php($record = (require base_path('themes/paywarr/data/records.php'))['invoice'])
<div class="pp-page">
    <header class="pp-head"><h1>{{ __('navigation.invoices') }}</h1></header>
    <ul class="pp-list">
        @forelse($invoices as $invoice)
        @php($row = $record($invoice))
        <li><a href="{{ $row['url'] }}" wire:navigate>
            <span class="pp-list-date">{{ $row['date'] }}</span>
            <span class="pp-list-title"><strong>{{ $row['title'] }}</strong><small>{{ implode(', ', $row['items']) }}</small></span>
            <span class="pp-chip" data-tone="{{ $row['tone'] }}">{{ $row['status'] }}</span>
            <span class="pp-list-amount">{{ $row['total'] }}</span>
        </a></li>
        @empty
        <li class="pp-empty">{{ __('invoices.no_invoices') }}</li>
        @endforelse
    </ul>
    {{ $invoices->links() }}
</div>
