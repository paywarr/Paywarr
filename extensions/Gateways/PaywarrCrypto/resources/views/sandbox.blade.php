<section class="space-y-5">
    <header class="space-y-2">
        <h1 class="text-xl font-semibold">{{ __('Crypto Sandbox') }}</h1>
        <div class="rounded border border-neutral p-3" role="note">
            <strong>{{ __('TEST MODE — No real funds') }}</strong>
            <p>{{ __('Test payments are simulated locally. They never affect live invoices, revenue, subscriptions or wallets.') }}</p>
        </div>
        <a class="underline" href="{{ route('extensions.paywarr-crypto.admin') }}">{{ __('Back to Crypto administration') }}</a>
    </header>
    @if(session('sandbox_message'))
        <p role="status">{{ session('sandbox_message') }}</p>
    @endif
    <form method="post" action="{{ route('extensions.paywarr-crypto.sandbox.create') }}" class="space-y-3">
        @csrf
        <h2 class="font-semibold">{{ __('Create test payment') }}</h2>
        <div class="flex flex-wrap gap-3">
            <div class="flex-1 min-w-32">
                <label for="sandbox-price" class="block">{{ __('Amount') }}</label>
                <input id="sandbox-price" name="price" type="number" min="0.01" max="99999999.99" step="0.01" value="99.00" required class="block w-full rounded border border-neutral bg-background-secondary p-2">
            </div>
            <div>
                <label for="sandbox-currency" class="block">{{ __('Currency') }}</label>
                <select id="sandbox-currency" name="currency" class="block rounded border border-neutral bg-background-secondary p-2">
                    @foreach(['DKK','EUR','USD','GBP','SEK','NOK','CHF','CAD','AUD'] as $currency)
                        <option value="{{ $currency }}">{{ $currency }}</option>
                    @endforeach
                </select>
            </div>
        </div>
        @if($errors->any())
            <p role="alert">{{ __('Enter a positive amount with up to two decimal places.') }}</p>
        @endif
        <button type="submit" class="rounded bg-primary px-4 py-2 font-semibold text-white">{{ __('Create test payment') }}</button>
    </form>
    <h2 class="font-semibold">{{ __('Your test payment history') }}</h2>
    <div class="overflow-x-auto">
        <table class="w-full text-sm text-left">
            <thead><tr>
                @foreach(['Test reference','Amount','Status','Scenario','Created'] as $label)
                    <th scope="col" class="p-3">{{ __($label) }}</th>
                @endforeach
            </tr></thead>
            <tbody>
                @forelse($rows as $row)
                    <tr class="border-t border-neutral">
                        <td class="p-3"><a class="underline break-all" href="{{ route('extensions.paywarr-crypto.sandbox.show', ['reference' => $row['reference']]) }}">{{ $row['reference'] }}</a></td>
                        <td class="p-3">{{ $row['price'] }} {{ $row['currency'] }}</td>
                        <td class="p-3">{{ __('Test') }} · {{ __($row['state']) }}</td>
                        <td class="p-3">{{ $row['scenario'] ? __(\Paymenter\Extensions\Gateways\PaywarrCrypto\SandboxSimulation::SCENARIOS[$row['scenario']] ?? $row['scenario']) : '—' }}</td>
                        <td class="p-3">{{ $row['created_at'] }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="p-3">{{ __('No test payments yet.') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</section>
