<div class="space-y-3 sm:text-right sm:ml-auto sm:w-72 mt-10">
    {{-- An older Paymenter has no notes, and one total. --}}
    @php
        $items = $invoice->formattedItemsTotal ?? $invoice->formattedTotal;
        $adjustments = ($invoice->adjustmentNotes ?? collect())->filter(fn ($note) => $note->status === \App\Enums\AdjustmentNoteStatus::Active)->sum('amount');
    @endphp
    @if ($items->tax > 0)
    <div class="flex justify-between">
        <div class="text-sm font-medium text-gray-500 uppercase dark:text-base">{{ __('invoices.subtotal') }}
        </div>
        <div class="text-base font-medium text-gray-900 dark:text-white">
            {{ $items->format($items->subtotal) }}
        </div>
    </div>
    <div class="flex justify-between">
        <div class="text-sm font-medium text-gray-500 uppercase dark:text-base">
            {{ $invoice->tax->name }} ({{ $invoice->tax->rate }}%)
        </div>
        <div class="text-base font-medium text-gray-900 dark:text-white">
            {{ $items->formatted->tax }}
        </div>
    </div>
    @endif
    @if ($adjustments != 0)
    <div class="flex justify-between">
        <div class="text-sm font-medium text-gray-500 uppercase dark:text-base">{{ __('invoices.ledger_adjustments') }}</div>
        <div class="text-base font-medium text-gray-900 dark:text-white">
            {{ new \App\Classes\Price(['price' => $adjustments, 'currency' => $invoice->currency]) }}
        </div>
    </div>
    @endif
    <div class="flex justify-between">
        <div class="text-base font-semibold text-gray-900 uppercase dark:text-white">{{ __('invoices.total') }}</div>
        <div class="text-base font-bold text-gray-900 dark:text-white">
            {{ $invoice->formattedTotal }}
        </div>
    </div>
</div>
@include('parts.invoice.notes')
