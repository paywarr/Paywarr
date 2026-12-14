<section class="space-y-5">
    <h1 class="text-xl font-semibold">{{ __('Crypto administration') }}</h1>
    <p>{{ __('Experimental crypto gateway. Verify the receiving wallet, network, exact amount and confirmations independently before manual approval. Automatic Bitcoin mode requires a separately configured watch-only Bitcoin Core node.') }}</p>
    @if(session('crypto_message'))
        <p role="status" class="border border-neutral p-3 rounded">{{ session('crypto_message') }}</p>
    @endif
    @if($canConfigure)
        <section class="rounded border border-neutral p-4 space-y-2">
            <h2 class="font-semibold">{{ __('Crypto Sandbox') }}</h2>
            <p>{{ __('Simulate test payments without Bitcart credentials or a wallet. Live payments stay separate.') }}</p>
            <a class="underline" href="{{ route('extensions.paywarr-crypto.sandbox') }}">{{ __('Open sandbox') }}</a>
        </section>
        <form method="post" action="{{ route('extensions.paywarr-crypto.token') }}" class="space-y-2">
            @csrf
            <label for="crypto-token">{{ __('New Bitcart API token') }}</label>
            <input id="crypto-token" name="api_token" type="password" required autocomplete="new-password" maxlength="4096" class="block border border-neutral rounded p-2 bg-background-secondary w-full">
            <button type="submit" class="border border-neutral rounded px-4 py-2">{{ __('Save token') }}</button>
        </form>
        <form method="post" action="{{ route('extensions.paywarr-crypto.test') }}">
            @csrf
            <button type="submit" class="border border-neutral rounded px-4 py-2">{{ __('Test connection') }}</button>
        </form>
    @endif
    <div class="overflow-x-auto">
        <table class="w-full text-sm text-left">
            <thead><tr>
                @foreach(['Invoice', 'State', 'Amount', 'Provider ID', 'Transaction reference', 'Payment evidence', 'Review'] as $label)
                    <th scope="col" class="p-3">{{ __($label) }}</th>
                @endforeach
            </tr></thead>
            <tbody>
                @forelse($rows as $row)
                    <tr class="border-t border-neutral">
                        <td class="p-3">{{ $row[1] }}</td>
                        <td class="p-3">{{ $row[2] }}</td>
                        <td class="p-3">{{ $row[3] }} {{ $row[4] }}</td>
                        <td class="p-3 break-all">{{ $row[5] }}</td>
                        <td class="p-3 break-all">{{ $row[6] }}</td>
                        <td class="p-3 break-all">
                            @if(!empty($row[7]['coin']))
                                <div>{{ $row[7]['coin_amount'] }} {{ $row[7]['coin'] }}</div>
                                <div>{{ __('Network') }}: {{ $row[7]['network'] ?? __('Verify in wallet') }}</div>
                                <div>{{ __('Receiving address') }}: {{ $row[7]['receiving_address'] }}</div>
                                <div>{{ __('Confirmations') }}: {{ $row[7]['confirmations'] }} / {{ $row[7]['required_confirmations'] }}</div>
                            @else
                                {{ $row[7]['reason'] ?? '—' }}
                            @endif
                        </td>
                        <td class="p-3">
                            @if($canApprove && $row[2] === 'evidence_ready' && $row[6] && !empty($row[7]['fingerprint']))
                                <form method="post" action="{{ route('extensions.paywarr-crypto.approve') }}" class="space-y-2">
                                    @csrf
                                    <input type="hidden" name="order" value="{{ $row[0] }}">
                                    <input type="hidden" name="transaction" value="{{ $row[6] }}">
                                    <input type="hidden" name="fingerprint" value="{{ $row[7]['fingerprint'] }}">
                                    <label class="flex gap-2"><input type="checkbox" name="confirm_chain" value="1" required>{{ __('I independently verified this payment') }}</label>
                                    <button type="submit" class="border border-neutral rounded px-3 py-2">{{ __('Approve payment') }}</button>
                                </form>
                            @else
                                —
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="p-3">{{ __('No crypto payments yet.') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</section>
