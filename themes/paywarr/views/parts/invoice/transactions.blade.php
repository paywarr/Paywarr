@php($hasRefunds = $invoice->transactions->contains(fn ($transaction) => $transaction->refunded_amount > 0))
<div class="mt-4 overflow-x-auto">
    <table class="w-full">
        <thead class="bg-background border border-neutral rounded-lg">
            <tr>
                <th scope="col"
                    class="p-4 text-xs font-semibold tracking-wider text-left uppercase rounded-l-lg">
                    {{ __('invoices.date') }}
                </th>
                <th scope="col" class="p-4 text-xs font-semibold tracking-wider text-left uppercase">
                    {{ __('invoices.transaction_id') }}
                </th>
                <th scope="col" class="p-4 text-xs font-semibold tracking-wider text-left uppercase">
                    {{ __('invoices.gateway') }}
                </th>
                <th scope="col" class="p-4 text-xs font-semibold tracking-wider text-left uppercase">
                    {{ __('invoices.amount') }}
                </th>
                @if($hasRefunds)
                <th scope="col" class="p-4 text-xs font-semibold tracking-wider text-left uppercase">
                    {{ __('invoices.refunded_amount') }}
                </th>
                @endif
                <th scope="col"
                    class="p-4 text-xs font-semibold tracking-wider text-left uppercase rounded-r-lg">
                    {{ __('invoices.status') }}
                </th>
            </tr>
        </thead>
        <tbody>
            @foreach ($invoice->transactions->sortByDesc('created_at') as $transaction)
            <tr>
                <td class="p-4 font-normal whitespace-nowrap">
                    {{ $transaction->created_at->format('d M Y H:i') }}
                </td>
                <td class="p-4 font-normal whitespace-nowrap">{{ $transaction->transaction_id }}
                </td>
                <td class="p-4 font-normal whitespace-nowrap">
                    @if($transaction->is_credit_transaction)
                    {{ __('invoices.paid_with_credits') }}
                    @else
                    {{ $transaction->gateway?->name }}
                    @endif
                </td>
                <td class="p-4 font-normal whitespace-nowrap">{{ $transaction->formattedAmount }}
                </td>
                @if($hasRefunds)
                <td class="p-4 font-normal whitespace-nowrap">{{ $transaction->refunded_amount > 0 ? $transaction->formattedRefundedAmount : '-' }}</td>
                @endif
                <td class="p-4 font-normal whitespace-nowrap">
                    @if($transaction->status == \App\Enums\InvoiceTransactionStatus::Succeeded)
                    <span class="text-green-600 font-semibold">{{
                    __('invoices.transaction_statuses.succeeded') }}</span>
                    @elseif($transaction->status == \App\Enums\InvoiceTransactionStatus::Processing)
                    <span class="text-yellow-600 font-semibold flex items-center">
                        {{ __('invoices.transaction_statuses.processing') }}
                        <x-ri-loader-5-fill aria-hidden="true"
                            class="size-6 me-2 fill-yellow-600 animate-spin" />
                    </span>
                    @elseif($transaction->status == \App\Enums\InvoiceTransactionStatus::Failed)
                    <span class="text-red-600 font-semibold">{{ __('invoices.transaction_statuses.failed')
                    }}</span>
                    @endif
                </td>
            </tr>
            @endforeach
        </tbody>
    </table>
</div>
