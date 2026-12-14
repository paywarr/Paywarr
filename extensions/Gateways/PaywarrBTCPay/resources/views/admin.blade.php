<section class="space-y-5">
    <h1 class="text-xl font-semibold">{{ __('BTCPay administration') }}</h1>
    <p>{{ __('Live payments require independent operator verification. Test checkout uses real testnet transactions, never live invoices.') }}</p>
    @if(session('btcpay_message')) <p role="status" class="rounded border border-neutral p-3">{{ session('btcpay_message') }}</p> @endif
    @if($errors->any()) <p role="alert">{{ __('Check the submitted values.') }}</p> @endif
    @if($canConfigure)
        <div class="grid gap-4 md:grid-cols-2">
            @foreach(['test'=>'Testnet','live'=>'Live'] as $environment=>$label)
                <section class="rounded border border-neutral p-4 space-y-3">
                    <h2 class="font-semibold">{{ __($label) }}</h2>
                    <form method="post" action="{{ route('extensions.paywarr-btcpay.key') }}" class="space-y-2">
                        @csrf
                        <input type="hidden" name="environment" value="{{ $environment }}">
                        <label for="key-{{ $environment }}">{{ __('API key') }}</label>
                        <input id="key-{{ $environment }}" name="api_key" type="password" maxlength="4096" required autocomplete="new-password" class="block w-full border border-neutral rounded p-2 bg-background-secondary">
                        <button class="border border-neutral rounded px-4 py-2">{{ __('Save key') }}</button>
                    </form>
                    <form method="post" action="{{ route('extensions.paywarr-btcpay.connection') }}">
                        @csrf
                        <input type="hidden" name="environment" value="{{ $environment }}">
                        <button class="border border-neutral rounded px-4 py-2">{{ __('Test connection') }}</button>
                    </form>
                </section>
            @endforeach
        </div>
        <section class="rounded border border-neutral p-4 space-y-3">
            <h2 class="font-semibold">{{ __('External test payment — no real funds') }}</h2>
            <p><a class="underline" href="https://testnet.demo.btcpayserver.org/" target="_blank" rel="noopener noreferrer">{{ __('Open BTCPay testnet account') }}</a></p>
            <form method="post" action="{{ route('extensions.paywarr-btcpay.test') }}" class="space-y-3">
                @csrf
                <div class="flex flex-wrap gap-3">
                    <div><label for="test-price" class="block">{{ __('Amount') }}</label><input id="test-price" name="price" type="number" step="0.01" min="0.01" max="99999999.99" value="99.00" required class="border border-neutral rounded p-2 bg-background-secondary"></div>
                    <div><label for="test-currency" class="block">{{ __('Currency') }}</label><select id="test-currency" name="currency" class="border border-neutral rounded p-2 bg-background-secondary">@foreach(['DKK','EUR','USD','GBP','SEK','NOK','CHF','CAD','AUD'] as $currency)<option>{{ $currency }}</option>@endforeach</select></div>
                </div>
                <button class="border border-neutral rounded px-4 py-2">{{ __('Open external test checkout') }}</button>
            </form>
        </section>
    @endif
    <h2 class="font-semibold">{{ __('Payment attempts') }}</h2>
    <div class="overflow-x-auto">
        <table class="w-full text-sm text-left">
            <thead><tr>@foreach(['Environment','Reference','Invoice','Amount','State','Evidence','Actions'] as $label)<th scope="col" class="p-3">{{ __($label) }}</th>@endforeach</tr></thead>
            <tbody>
                @forelse($rows as $row)
                    @php($evidence=json_decode($row['observation_json']??'null',true))
                    <tr class="border-t border-neutral">
                        <td class="p-3 font-semibold">{{ $row['environment']==='test' ? __('TESTNET') : __('LIVE') }}</td>
                        <td class="p-3 break-all">{{ $row['order_id'] }}</td><td class="p-3">{{ $row['invoice_id']??'—' }}</td>
                        <td class="p-3">{{ $row['price'] }} {{ $row['currency'] }}</td><td class="p-3">{{ $row['state'] }}</td>
                        <td class="p-3 break-all">{{ $evidence['reason']??'—' }}<div>{{ $evidence['amount']??'' }} {{ isset($evidence['amount'])?'BTC':'' }}</div><div>{{ $evidence['address']??'' }}</div><div>{{ $evidence['payment_id']??'' }}</div></td>
                        <td class="p-3 space-y-2">
                            @if(in_array($row['state'],['pending','review_ready'],true))
                                <form method="post" action="{{ route('extensions.paywarr-btcpay.refresh') }}">@csrf<input type="hidden" name="order" value="{{ $row['order_id'] }}"><button class="border border-neutral rounded p-2">{{ __('Refresh status') }}</button></form>
                            @endif
                            @if($canApprove&&$row['environment']==='live'&&$row['state']==='review_ready'&&!empty($evidence['fingerprint']))
                                <form method="post" action="{{ route('extensions.paywarr-btcpay.approve') }}" class="space-y-2">
                                    @csrf<input type="hidden" name="order" value="{{ $row['order_id'] }}"><input type="hidden" name="fingerprint" value="{{ $evidence['fingerprint'] }}">
                                    <label class="flex gap-2"><input type="checkbox" name="confirm_chain" value="1" required>{{ __('I independently verified the mainnet wallet, transaction and confirmations') }}</label>
                                    <button class="border border-neutral rounded p-2">{{ __('Approve live payment') }}</button>
                                </form>
                            @endif
                        </td>
                    </tr>
                @empty <tr><td class="p-3" colspan="7">{{ __('No BTCPay payments yet.') }}</td></tr> @endforelse
            </tbody>
        </table>
    </div>
</section>
