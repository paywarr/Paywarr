<div class="hub hub-page hub-invoices-show">
    @include('parts.invoice.payment')
    <div>
        <div class="flex justify-end">
            <div class="max-w-[200px] w-full text-right">
                @include('parts.invoice.pdf')
            </div>
        </div>

        <div class="hub-tile hub-invoice-paper mt-2">
            <h1 class="text-2xl font-bold sm:text-3xl">
                {{ !$invoice->number && config('settings.invoice_proforma', false) ? __('invoices.proforma_invoice', ['id'
            => $invoice->id]) : __('invoices.invoice', ['id' => $invoice->number]) }}
            </h1>
            <div class="sm:flex justify-between pr-4 pt-4">
                @include('parts.invoice.parties')
            </div>
            <div class="sm:flex justify-between pr-4 pt-4 mt-6">
                @include('parts.invoice.dates')
                @include('parts.invoice.status')
            </div>

            <div class="mt-12 border-b border-neutral overflow-x-auto">
                @include('parts.invoice.items')
            </div>
            @include('parts.invoice.totals')

            @if ($invoice->transactions->isNotEmpty())
            <div class="mt-12">
                <h2 class="text-2xl font-bold">{{ __('invoices.transactions') }}</h2>
                @include('parts.invoice.transactions')
            </div>
            @endif

        </div>

    </div>
</div>
