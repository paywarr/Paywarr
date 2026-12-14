<section class="space-y-5">
    <header class="space-y-2">
        <h1 class="text-xl font-semibold">{{ __('Sandbox checkout') }}</h1>
        <p class="rounded border border-neutral p-3"><strong>{{ __('TEST MODE — No real funds') }}</strong> · {{ __('Simulated checkout only. Do not send cryptocurrency.') }}</p>
        <a class="underline" href="{{ route('extensions.paywarr-crypto.sandbox') }}">{{ __('Back to test payments') }}</a>
    </header>
    <div class="rounded border border-neutral p-4 space-y-3">
        <p class="text-2xl font-semibold">{{ $payment['price'] }} {{ $payment['currency'] }}</p>
        <p class="break-all">{{ $payment['reference'] }}</p>
        <dl class="space-y-2">
            <div><dt class="font-semibold">{{ __('Test status') }}</dt><dd>{{ __($payment['state']) }}</dd></div>
            <div><dt class="font-semibold">{{ __('Verification result') }}</dt><dd>{{ $payment['assessment'] }} · {{ $payment['reason'] }}</dd></div>
        </dl>
        @if(session('sandbox_message'))
            <p role="status">{{ session('sandbox_message') }}</p>
        @endif
        @if($errors->any())
            <p role="alert">{{ __('Choose a valid test scenario.') }}</p>
        @endif
        @if($payment['state'] === 'pending')
            <form method="post" action="{{ route('extensions.paywarr-crypto.sandbox.simulate', ['reference' => $payment['reference']]) }}" class="space-y-3">
                @csrf
                <fieldset class="space-y-2">
                    <legend class="font-semibold">{{ __('Simulate payment outcome') }}</legend>
                    @foreach($scenarios as $value => $label)
                        <label class="flex items-center gap-2 rounded border border-neutral p-3">
                            <input type="radio" name="scenario" value="{{ $value }}" @checked($value === 'success') required>
                            {{ __($label) }}
                        </label>
                    @endforeach
                </fieldset>
                <button type="submit" class="rounded bg-primary px-4 py-2 font-semibold text-white">{{ __('Run simulation') }}</button>
            </form>
        @else
            <p>{{ __('This test payment is final. Create a new test payment to try another outcome.') }}</p>
            <a class="underline" href="{{ route('extensions.paywarr-crypto.sandbox') }}">{{ __('Create another test payment') }}</a>
        @endif
    </div>
</section>
