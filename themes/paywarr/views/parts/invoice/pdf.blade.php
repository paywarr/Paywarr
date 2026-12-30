<span class="cursor-pointer text-base underline" wire:click="downloadPDF">
    <span wire:loading wire:target="downloadPDF">
        <x-ri-loader-5-fill class="size-6 animate-spin" />
    </span>
    <span wire:loading.remove wire:target="downloadPDF">
        {{ __('invoices.download_pdf') }}
    </span>
</span>
