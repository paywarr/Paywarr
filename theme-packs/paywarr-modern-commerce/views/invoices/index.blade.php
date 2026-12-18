@php($record = (require base_path('themes/paywarr/data/records.php'))['invoice'])
<div class="mc-page">
    <h1>{{ __('navigation.invoices') }}</h1>
    <table class="mc-ledger">
        <thead><tr><th scope="col">{{ __('invoices.invoice_no') }}</th><th scope="col">{{ __('invoices.invoice_date') }}</th><th scope="col">{{ __('invoices.item') }}</th><th scope="col">{{ __('services.status') }}</th><th scope="col">{{ __('invoices.total') }}</th></tr></thead>
        <tbody>
            @forelse($invoices as $invoice)
            @php($row = $record($invoice))
            <tr><th scope="row"><a href="{{ $row['url'] }}" wire:navigate>{{ $row['title'] }}</a></th><td>{{ $row['date'] }}</td><td>{{ implode(', ', $row['items']) }}</td><td><x-status :tone="$row['tone']">{{ $row['status'] }}</x-status></td><td>{{ $row['total'] }}</td></tr>
            @empty
            <tr><td colspan="5">{{ __('invoices.no_invoices') }}</td></tr>
            @endforelse
        </tbody>
    </table>
    {{ $invoices->links() }}
</div>
