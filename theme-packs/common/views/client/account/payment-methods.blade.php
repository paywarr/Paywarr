<x-frame kind="account">
    <section class="pw-set">
        <header><h2>{{ __('account.saved_payment_methods') }}</h2><p>{{ __('account.saved_payment_methods_description') }}</p></header>
        <div>
            @forelse($billingAgreements as $agreement)
            @php($kind = ['american express' => 'american-express', 'sepa_debit' => 'sepa', 'us_bank_account' => 'bank-debit', 'bacs_debit' => 'bank-debit', 'au_becs_debit' => 'bank-debit'][strtolower($agreement->type)] ?? strtolower($agreement->type))
            @php($used = $agreement->services()->count())
            <div class="pw-set-row">
                @if(in_array($kind, ['visa', 'mastercard', 'amex', 'american-express', 'discover', 'paypal', 'sepa', 'ideal', 'bancontact', 'sofort', 'bank-debit'], true))<x-dynamic-component :component="'icons.' . $kind" class="size-9" />@else<x-ri-bank-card-line class="size-6" aria-hidden="true" />@endif
                <div><b>{{ $agreement->name }}</b><small>{{ implode('. ', array_filter([$agreement->gateway?->name, $agreement->expiry ? __('account.expires', ['date' => \Carbon\Carbon::parse($agreement->expiry)->format('m/Y')]) : null, $used ? __('account.services_linked', ['count' => $used]) : null])) }}</small></div>
                <x-button.secondary class="!w-fit" :aria-label="__('Remove') . ': ' . $agreement->name" x-on:click="$store.confirmation.confirm({
                    title: {{ Js::from(__('account.remove_payment_method')) }}, message: {{ Js::from(__('account.remove_payment_method_confirm', ['name' => $agreement->name])) }},
                    confirmText: {{ Js::from(__('account.confirm')) }}, cancelText: {{ Js::from(__('account.cancel')) }}, callback: () => $wire.removePaymentMethod('{{ $agreement->ulid }}') })">{{ __('Remove') }}</x-button.secondary>
            </div>
            @empty
            <p class="pw-set-none">{{ __('account.no_saved_payment_methods') }}</p>
            @endforelse
            @if(count($this->gateways) > 0)
            <div class="pw-set-act"><x-button.primary class="!w-fit" wire:click="$set('setupModalVisible', true)" wire:loading.attr="disabled" wire:target="setupModalVisible">{{ __('account.add_payment_method') }}</x-button.primary></div>
            @elseif($billingAgreements->isEmpty())
            <p class="pw-set-none">{{ __('You pay each invoice yourself. None of the ways to pay here can be saved.') }}</p>
            @endif
        </div>
    </section>
    @if($transactions->isNotEmpty())
    <section class="pw-set">
        <header><h2>{{ __('account.recent_transactions') }}</h2></header>
        <div>
            @foreach($transactions as $transaction)
            @php($state = strtolower($transaction->status->name))
            <a class="pw-set-row" href="{{ route('invoices.show', $transaction->invoice) }}" wire:navigate>
                <div><b>{{ $transaction->formattedAmount }}</b><small>{{ implode(', ', array_filter([$transaction->created_at->format('d M Y'), $transaction->gateway?->name, $transaction->transaction_id])) }}</small></div>
                <span class="pw-set-state" @if($state === 'succeeded') data-on @elseif($state === 'failed') data-bad @endif>{{ __('invoices.transaction_statuses.' . $state) }}</span>
            </a>
            @endforeach
            {{ $transactions->links() }}
        </div>
    </section>
    @endif
    @if($setupModalVisible)
    <x-modal :title="__('account.add_payment_method')" open="true">
        <x-slot name="closeTrigger"><button type="button" wire:click="$set('setupModalVisible', false)" aria-label="{{ __('Close') }}"><x-ri-close-fill class="size-6" /></button></x-slot>
        <div class="pw-set-form">
            @if(count($this->gateways) > 1)
            <x-form.select name="gateway" :label="__('account.input.payment_gateway')" wire:model.live="gateway" hideRequiredIndicator required>
                @foreach($this->gateways as $one)<option value="{{ $one->id }}">{{ $one->name }}</option>@endforeach
            </x-form.select>
            @elseif(count($this->gateways) === 0)
            <p class="pw-set-wrong">{{ __('account.no_payment_gateways_available') }}</p>
            @endif
            <x-button.primary wire:click="createBillingAgreement" wire:loading.attr="disabled"><x-loading target="createBillingAgreement" /><span wire:loading.remove wire:target="createBillingAgreement">{{ __('account.setup_payment_method') }}</span></x-button.primary>
        </div>
        @if($this->setup)
        <x-modal :title="__('account.setup_payment_method')" open>
            <div class="mt-8">{{ $this->setup }}</div>
            <x-slot name="closeTrigger"><button type="button" wire:confirm="{{ __('Are you sure?') }}" wire:click="cancelSetup" wire:loading.attr="disabled" wire:target="cancelSetup" aria-label="{{ __('Close') }}"><x-ri-close-fill class="size-6" /></button></x-slot>
        </x-modal>
        @endif
    </x-modal>
    @endif
</x-frame>
