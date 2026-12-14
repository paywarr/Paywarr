<section class="space-y-5">
    <h1 class="text-xl font-semibold">{{ __('Crypto administration') }}</h1>
    <p>{{ __('Experimental manual-review gateway. Verify the receiving wallet, network, exact amount and confirmations independently before approving.') }}</p>
    @if(session('crypto_message'))
        <p role="status" class="border border-neutral p-3 rounded">{{ session('crypto_message') }}</p>
    @endif
    @if($canConfigure)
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
                @foreach(['Invoice', 'State', 'Amount', 'Provider ID', 'Transaction reference', 'Review'] as $label)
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
                        <td class="p-3">
                            @if($canApprove && $row[2] === 'evidence_ready' && $row[6])
                                <form method="post" action="{{ route('extensions.paywarr-crypto.approve') }}" class="space-y-2">
                                    @csrf
                                    <input type="hidden" name="order" value="{{ $row[0] }}">
                                    <input type="hidden" name="transaction" value="{{ $row[6] }}">
                                    <label class="flex gap-2"><input type="checkbox" name="confirm_chain" value="1" required>{{ __('I independently verified this payment') }}</label>
                                    <button type="submit" class="border border-neutral rounded px-3 py-2">{{ __('Approve payment') }}</button>
                                </form>
                            @else
                                —
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="p-3">{{ __('No crypto payments yet.') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</section>
