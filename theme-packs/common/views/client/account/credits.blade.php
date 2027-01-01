@php($credits = Auth::user()->credits)
<x-frame kind="account">
    <section class="pw-set">
        <header><h2>{{ __('Your balance') }}</h2><p>{{ __('You can use it when you pay an invoice.') }}</p></header>
        <div>
            @forelse($credits as $credit)
            <p class="pw-set-sum">{{ $credit->formattedAmount }}@if($credits->count() > 1) <small>{{ $credit->currency->code }}</small>@endif</p>
            @empty
            <p class="pw-set-none">{{ __('account.no_credit') }}</p>
            @endforelse
        </div>
    </section>
    <section class="pw-set">
        <header><h2>{{ __('account.add_credit') }}</h2><p>{{ __('You get an invoice to pay. The credit is added once it is paid.') }}</p></header>
        <form class="pw-set-form" wire:submit.prevent="addCredit">
            <div class="pw-set-pair">
                <x-form.input x-mask:dynamic="$money($input, '.', '', 2)" name="amount" type="number" :label="__('account.input.amount')" :placeholder="__('account.input.amount_placeholder')" wire:model.live.debounce.250ms="amount" hideRequiredIndicator required />
                <x-form.select name="currency" :label="__('account.input.currency')" wire:model.live="currency" hideRequiredIndicator required>
                    @foreach(\App\Models\Currency::all() as $one)<option value="{{ $one->code }}">{{ $one->code }}</option>@endforeach
                </x-form.select>
            </div>
            <x-form.select name="gateway" :label="__('product.payment_method')" wire:model.live="gateway" hideRequiredIndicator required>
                @foreach($gateways as $one)<option value="{{ $one->id }}" wire:key="{{ $one->id }}" @selected($one->id == $gateway)>{{ $one->name }}</option>@endforeach
            </x-form.select>
            <x-button.primary type="submit" class="!w-fit">{{ __('account.add_credit') }}</x-button.primary>
        </form>
    </section>
</x-frame>
