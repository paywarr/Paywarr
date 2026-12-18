@php($record = (require base_path('themes/paywarr/data/records.php'))['invoice'])
<div class="cn-page">
    <h1>{{ __('navigation.invoices') }}</h1>
    <div class="cn-roll">
        @forelse($invoices as $invoice)
        @php($row = $record($invoice))
        <a href="{{ $row['url'] }}" wire:navigate><b>{{ $row['total'] }}</b><span><strong>{{ $row['title'] }}</strong> {{ implode(', ', $row['items']) }}</span><span data-tone="{{ $row['tone'] }}">{{ $row['status'] }}</span><time>{{ $row['date'] }}</time></a>
        @empty
        <p class="cn-nothing">{{ __('invoices.no_invoices') }}</p>
        @endforelse
    </div>
    {{ $invoices->links() }}
</div>
