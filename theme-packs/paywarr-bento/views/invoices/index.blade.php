@php($record = (require base_path('themes/paywarr/data/records.php'))['invoice'])
<div class="bn-page">
    <h1>{{ __('navigation.invoices') }}</h1>
    <div class="bn-bills">
        @forelse($invoices as $invoice)
        @php($row = $record($invoice))
        <a class="bn-tile {{ $row['tone'] === 'warning' ? 'is-sun' : '' }}" href="{{ $row['url'] }}" wire:navigate><span class="bn-state" data-tone="{{ $row['tone'] }}">{{ $row['status'] }}</span><b>{{ $row['total'] }}</b><strong>{{ $row['title'] }}</strong><span>{{ implode(', ', $row['items']) }}</span><small>{{ $row['date'] }}</small></a>
        @empty
        <div class="bn-tile bn-none"><h2>{{ __('invoices.no_invoices') }}</h2></div>
        @endforelse
    </div>
    {{ $invoices->links() }}
</div>
