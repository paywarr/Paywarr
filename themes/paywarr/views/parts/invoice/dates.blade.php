<div class="">
    <p class="text-base">{{ !$invoice->number && config('settings.invoice_proforma', false) ?
    __('invoices.proforma_invoice_date') : __('invoices.invoice_date') }}: {{
    $invoice->created_at->format('d M Y') }}</p>
    @if($invoice->due_at)
    <p class="text-base">{{ __('invoices.due_date') }}: {{ $invoice->due_at->format('d M Y') }}</p>
    @endif
    @if($invoice->number)
    <p class="text-base">{{ __('invoices.invoice_no')}}: {{ $invoice->number }}</p>
    @endif
</div>
