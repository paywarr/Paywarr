<link rel="stylesheet" href="{{ asset('paywarr/monero-checkout.css') . '?v=0.6.4' }}">
<section class="pw-monero" style="max-width:80rem">
    <header class="pw-monero__heading">
        <div class="pw-monero__brand" aria-hidden="true"><x-ri-bit-coin-fill /></div>
        <h1>{{ __('Bitcoin payments') }}</h1>
        <span class="pw-monero__network">{{ ['live'=>__('Mainnet: real Bitcoin'),'test'=>$sandbox?__('Sandbox: test coins pay invoices'):__('Testnet: staff only'),'disabled'=>__('Off')][$mode] }}</span>
    </header>
    @if(session('btcpay_message')) <p role="status" class="pw-monero__sandbox">{{ session('btcpay_message') }}</p> @endif
    @if($errors->any()) <p role="alert" class="pw-monero__sandbox">{{ __('Check the submitted values.') }}</p> @endif
    @if(!$gateway)
        <p class="pw-monero__sandbox">{{ __('Add BTCPay Server under Gateways in the admin area to get started.') }}</p>
    @elseif($canConfigure)
        <div class="grid gap-4 md:grid-cols-2">
            @foreach($networks as $environment=>$network)
                <article class="pw-monero__card"><div class="pw-monero__body" style="display:grid;gap:.75rem">
                    <h2 class="font-semibold">{{ $environment==='live' ? __('Mainnet') : __('Testnet') }}</h2>
                    @if($environment==='live' && getenv('PAYWARR_BTCPAY_LIVE_ENABLED')!=='1')
                        <p role="note" class="pw-monero__sandbox">{{ __('Mainnet blocked by deployment policy. Keep it off until verification is complete.') }}</p>
                    @endif
                    <p>{{ $network['server'] ?? __('Not set up yet. Fill in the address, store ID and API key on the gateway.') }}</p>
                    <p>{{ $network['counter'] ? __('Block confirmation counter enabled. The API key needs View wallet permission for this store.') : __('The block confirmation counter is disabled. Enable it in the gateway settings.') }}</p>
                    <p>{{ !$network['webhook'] ? __('No webhook secret: scheduled reconciliation is used instead.') : ($network['delivery'] ? __('Signed webhook received: :time',['time'=>$network['delivery']['checked_at']]) : __('Webhook secret saved — delivery not verified.')) }}</p>
                    @if($network['diagnostic'])
                        <div data-btcpay-diagnostic class="grid gap-2">
                            <p class="pw-monero__hint">{{ __('Last connection check: :time',['time'=>$network['diagnostic']['checked_at']]) }}</p>
                            <dl class="grid gap-2">
                                @foreach(['connection'=>__('API and store'),'chain'=>__('On-chain method'),'wallet'=>__('Wallet read permission'),'sync'=>__('Node synchronization'),'lightning'=>__('Lightning method')] as $key=>$label)
                                    <div><dt class="font-semibold">{{ $label }}</dt><dd>{{ \Paymenter\Extensions\Gateways\PaywarrBTCPay\Pages::diagnosticLabel($network['diagnostic']['result'][$key]??'not_checked') }}</dd></div>
                                @endforeach
                            </dl>
                        </div>
                    @else
                        <p class="pw-monero__hint">{{ __('No connection check for these settings yet.') }}</p>
                    @endif
                    <p class="pw-monero__hint">{{ __('These are historical checks, not proof of checkout readiness. Verify Lightning node reachability and incoming liquidity in BTCPay Server before enabling Lightning.') }}</p>
                    @if($network['server'])
                        <div><label class="pw-monero__eyebrow" for="webhook-{{ $environment }}">{{ __('Webhook address for BTCPay Server') }}</label>
                            <input id="webhook-{{ $environment }}" {{ __('readonly') }} value="{{ route('extensions.paywarr-btcpay.webhook',['environment'=>$environment]) }}"></div>
                    @endif
                    <form method="post" action="{{ route('extensions.paywarr-btcpay.connection') }}">@csrf
                        <input type="hidden" name="environment" value="{{ $environment }}">
                        <button class="pw-monero__button">{{ __('Test connection') }}</button>
                    </form>
                </div></article>
            @endforeach
        </div>
        <a class="pw-monero__button" style="width:fit-content" href="{{ \App\Admin\Resources\GatewayResource::getUrl('edit',['record'=>$gateway],panel:'admin') }}">{{ __('Change settings') }}</a>
    @endif
    <form method="get" action="{{ route('extensions.paywarr-btcpay.admin') }}" class="grid gap-3 md:grid-cols-3">
        <label>{{ __('Network') }}
            <select name="network" class="block w-full">
                @foreach([''=>__('All networks'),'live'=>__('Mainnet'),'test'=>__('Testnet')] as $value=>$label)
                    <option value="{{ $value }}" @selected(($filters['network']??'')===$value)>{{ $label }}</option>
                @endforeach
            </select>
        </label>
        <label>{{ __('Status') }}
            <select name="state" class="block w-full">
                @foreach([''=>__('All statuses'),'pending'=>__('Pending'),'review'=>__('Needs attention'),'review_ready'=>__('Ready to be recorded'),'credited'=>__('Paid'),'test_paid'=>__('Test paid'),'expired'=>__('Expired'),'failed'=>__('Not started')] as $value=>$label)
                    <option value="{{ $value }}" @selected(($filters['state']??'')===$value)>{{ $label }}</option>
                @endforeach
            </select>
        </label>
        <label>{{ __('Invoice ID or payment reference') }}<input name="reference" maxlength="100" value="{{ $filters['reference']??'' }}"></label>
        <button class="pw-monero__button" type="submit">{{ __('Filter payments') }}</button>
        <a class="pw-monero__button" href="{{ route('extensions.paywarr-btcpay.admin') }}">{{ __('Clear filters') }}</a>
    </form>
    <article class="pw-monero__card"><div class="pw-monero__body overflow-x-auto">
        <p class="pw-monero__hint">{{ __('Refund balances below are Paymenter accounting records, not proof of a Bitcoin payout. Confirm the payout in BTCPay Server before recording a refund.') }}</p>
        <table class="w-full text-sm text-left">
            <thead><tr>@foreach([__('Status'),__('Invoice'),__('Amount'),__('Received'),__('Reference'),''] as $label)<th scope="col" class="p-3">{{ $label }}</th>@endforeach</tr></thead>
            <tbody>
                @forelse($rows as $row)
                    <tr class="border-t border-neutral align-top">
                        <td class="p-3" style="min-width:16rem"><strong>{{ $row['label'] }}</strong>@if($row['environment']==='test') <span class="pw-monero__network">{{ __('Testnet') }}</span>@endif
                            @if($row['help'])<p class="{{ $row['attention'] ? '' : 'pw-monero__hint' }}">{{ $row['help'] }}</p>@endif
                            @if($row['last_checked_at'])<p class="pw-monero__hint">{{ __('Last checked: :time',['time'=>$row['last_checked_at']]) }}</p>@endif
                            @if(!empty($row['seen']['unavailable']))<p class="pw-monero__hint">{{ __('BTCPay Server did not answer the last check.') }}</p>@endif</td>
                        <td class="p-3">@if(isset($invoiceLinks[$row['invoice_id']??0]))<a class="underline" href="{{ $invoiceLinks[$row['invoice_id']] }}">#{{ $row['invoice_id'] }}</a>@else {{ $row['invoice_id']??'' }} @endif</td>
                        <td class="p-3 whitespace-nowrap">{{ $row['price'] }} {{ $row['currency'] }}
                            @if(isset($nativeRefunds[$row['order_id']]))
                                <div data-btcpay-native-refunds class="pw-monero__hint">{{ __('Refunded locally: :amount :currency',['amount'=>$nativeRefunds[$row['order_id']]['refunded'],'currency'=>$row['currency']]) }}</div>
                                <div class="pw-monero__hint">{{ __('Remaining refundable: :amount :currency',['amount'=>$nativeRefunds[$row['order_id']]['remaining'],'currency'=>$row['currency']]) }}</div>
                            @endif
                        </td>
                        <td class="p-3">@if(($row['seen']['paid']??'0')!=='0'){{ $row['seen']['paid'] }} {{ __('BTC') }} @endif</td>
                        <td class="p-3 break-all" style="min-width:12rem">{{ $row['order_id'] }}@foreach($row['seen']['payments']??[] as $id)<div class="pw-monero__hint">{{ $id }}</div>@endforeach</td>
                        <td class="p-3"><div class="grid gap-2">
                            @if($row['provider_id']&&in_array($row['state'],['pending','review_ready','expired','review'],true))
                                <form method="post" action="{{ route('extensions.paywarr-btcpay.refresh') }}">@csrf<input type="hidden" name="order" value="{{ $row['order_id'] }}"><button class="pw-monero__button">{{ __('Check now') }}</button></form>
                            @endif
                            @if($canApprove&&$row['invoice_id']&&$row['state']==='review_ready'&&!empty($row['seen']['fingerprint']))
                                <form method="post" action="{{ route('extensions.paywarr-btcpay.approve') }}" class="grid gap-2">@csrf
                                    <input type="hidden" name="order" value="{{ $row['order_id'] }}"><input type="hidden" name="fingerprint" value="{{ $row['seen']['fingerprint'] }}">
                                    <label class="flex gap-2"><input type="checkbox" style="width:auto" name="confirm_chain" value="1" required>{{ __('I have seen the payment in the wallet') }}</label>
                                    <button class="pw-monero__button pw-monero__button--primary">{{ __('Approve and pay the invoice') }}</button>
                                </form>
                            @endif
                        </div></td>
                    </tr>
                @empty <tr><td class="p-3" colspan="6">{{ __('No Bitcoin payments yet.') }}</td></tr> @endforelse
            </tbody>
        </table>
    </div></article>
    {{ $pagination->links() }}
</section>
