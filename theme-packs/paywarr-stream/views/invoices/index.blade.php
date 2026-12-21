@php($record = (require base_path('themes/paywarr/data/records.php'))['invoice'])
<div class="sx-plain">
    <h1>{{ __('navigation.invoices') }}</h1>
    <ol class="sx-ledger">
        @forelse($invoices as $invoice)
        @php($row = $record($invoice))
        <li><a href="{{ $row['url'] }}" wire:navigate><time>{{ $row['date'] }}</time><span><b>{{ $row['title'] }}</b><small>{{ implode(', ', $row['items']) }}</small></span><em data-tone="{{ $row['tone'] }}">{{ $row['status'] }}</em><strong>{{ $row['total'] }}</strong></a></li>
        @empty
        <li class="sx-empty">{{ __('invoices.no_invoices') }}</li>
        @endforelse
    </ol>
    {{ $invoices->links() }}
</div>
