<section class="space-y-4">
    <h1 class="text-xl font-semibold">{{ __('Crypto payments') }}</h1>
    <p>{{ __('Crypto payments are credited only after verification. A pending payment does not activate your subscription.') }}</p>
    <div class="overflow-x-auto">
        <table class="w-full text-sm text-left">
            <thead><tr>
                <th scope="col" class="p-3">{{ __('Invoice') }}</th>
                <th scope="col" class="p-3">{{ __('Amount') }}</th>
                <th scope="col" class="p-3">{{ __('Status') }}</th>
                <th scope="col" class="p-3">{{ __('Crypto amount') }}</th>
                <th scope="col" class="p-3">{{ __('Transaction reference') }}</th>
            </tr></thead>
            <tbody>
                @forelse($rows as $row)
                    <tr class="border-t border-neutral">
                        <td class="p-3">{{ $row['invoice_id'] }}</td>
                        <td class="p-3">{{ $row['price'] }} {{ $row['currency'] }}</td>
                        <td class="p-3">{{ match($row['status']) { 'paid' => __('Paid'), 'awaiting_review' => __('Awaiting review'), default => __('Pending') } }}</td>
                        <td class="p-3">{{ $row['coin_amount'] }} {{ $row['coin'] }}</td>
                        <td class="p-3 break-all">{{ $row['transaction_reference'] ?? '—' }}</td>
                    </tr>
                @empty
                    <tr><td class="p-3" colspan="5">{{ __('No crypto payments yet.') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</section>
