{{-- Each credit or debit note with its reason, as Paymenter shows them: only when the shop has made notes visible to customers. --}}
@php
    $clientAdjustmentNotes = $invoice->adjustmentNotes;
@endphp
@if (config('settings.notes_client_visible', false) && $clientAdjustmentNotes?->isNotEmpty())
<div class="mt-12">
    <h2 class="text-2xl font-bold">{{ __('invoices.ledger_adjustments') }}</h2>
    <div class="mt-4 overflow-x-auto">
        <table class="w-full">
            <thead class="bg-background border border-neutral rounded-lg">
                <tr>
                    <th scope="col"
                        class="p-4 text-xs font-semibold tracking-wider text-left uppercase rounded-l-lg">
                        {{ __('invoices.date') }}
                    </th>
                    <th scope="col" class="p-4 text-xs font-semibold tracking-wider text-left uppercase">
                        {{ __('invoices.type') }}
                    </th>
                    <th scope="col" class="p-4 text-xs font-semibold tracking-wider text-left uppercase">
                        {{ __('invoices.status') }}
                    </th>
                    <th scope="col" class="p-4 text-xs font-semibold tracking-wider text-left uppercase">
                        {{ __('invoices.description') }}
                    </th>
                    <th scope="col"
                        class="p-4 text-xs font-semibold tracking-wider text-left uppercase rounded-r-lg">
                        {{ __('invoices.amount') }}
                    </th>
                </tr>
            </thead>
            <tbody>
                @foreach ($clientAdjustmentNotes as $note)
                <tr>
                    <td class="p-4 font-normal whitespace-nowrap">
                        {{ $note->created_at->format('d M Y H:i') }}
                    </td>
                    <td class="p-4 font-normal whitespace-nowrap">
                        @if($note->type === \App\Enums\AdjustmentNoteType::Credit->value)
                        <span class="text-green-600 font-semibold">{{ __('invoices.credit_note') }}</span>
                        @elseif($note->type === \App\Enums\AdjustmentNoteType::Debit->value)
                        <span class="text-red-600 font-semibold">{{ __('invoices.debit_note') }}</span>
                        @endif
                    </td>
                    <td class="p-4 font-normal whitespace-nowrap">
                        <span class="{{ $note->status === \App\Enums\AdjustmentNoteStatus::Voided ? 'text-red-600 line-through' : 'text-green-600' }}">
                            {{ ucfirst($note->status instanceof \App\Enums\AdjustmentNoteStatus ? $note->status->value : $note->status) }}
                        </span>
                    </td>
                    <td class="p-4 font-normal whitespace-nowrap">
                        {{ $note->description }}
                    </td>
                    <td class="p-4 font-normal whitespace-nowrap">
                        <span class="{{ $note->type === \App\Enums\AdjustmentNoteType::Credit->value ? 'text-green-600' : 'text-red-600' }}">
                            {{ $note->formattedAmount }}
                        </span>
                    </td>
                </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>
@endif
