<?php
declare(strict_types=1);

namespace Paymenter\Extensions\Gateways\PaywarrMoneroPay;

use App\Models\Invoice;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\HtmlString;

final class LivePages
{
    private function attempt(int $invoiceId): array
    {
        abort_unless(Auth::check()&&Schema::hasTable('paywarr_monero_live_attempts'),404);
        $invoice=Invoice::query()->whereKey($invoiceId)->where('user_id',Auth::id())->firstOrFail();
        $row=LiveRuntime::find($invoiceId);
        abort_if($row===null,404);
        $network=$row['network'];
        abort_unless(in_array($network,['mainnet','stagenet'],true),404);
        $remaining=max(0,(int)$row['expires_at']-now()->timestamp);
        $available=false;
        try {
            $gateway=LiveRuntime::record();
            $client=MoneroPayClient::configured($network);
            $wallet=WalletRpc::configured($network);
            $available=$remaining>0&&$row['state']==='pending'&&$row['reason']===null&&
                $invoice->status===Invoice::STATUS_PENDING&&
                InvoiceQuote::quote($invoice->currency_code,$invoice->remaining)===['currency'=>$row['currency'],'price'=>$row['fiat_price']]&&
                LiveRuntime::enabled($gateway,$network)&&(int)$row['gateway_id']===(int)$gateway->id&&
                $client->url===$row['endpoint']&&hash_equals($row['wallet_identity'],$wallet->identity)&&$client->address($row['address']);
        } catch (\Throwable) {}
        // A pending invoice is not necessarily safe to pay (e.g. a provider outage).
        // Never invite the customer to send funds while verification is unavailable.
        $phase=match($row['state']){
            'pending'=>$remaining===0?'expired':($available?'awaiting':'unavailable'),
            'confirming'=>'confirming','wallet_pending','crediting'=>'verifying',
            'credited'=>'credited','expired'=>'expired','creating'=>'unavailable',
            default=>'review',
        };
        $label=match($phase){
            'awaiting'=>__('Awaiting payment'),
            'unavailable'=>__('Payment temporarily unavailable'),
            'confirming'=>__('Confirming payment'),
            'verifying'=>__('Awaiting independent wallet verification'),
            'credited'=>__('Payment recorded'),
            'expired'=>__('Expired — contact support if funds were sent'),
            default=>__('Requires review'),
        };
        return [$invoice,$row,$remaining,$available,$label,$phase];
    }

    public function index(int $invoiceId)
    {
        [$invoice,$row,$remaining,$available,$label,$phase]=$this->attempt($invoiceId);
        $qr=$available?PaymentUri::qr($row['address'],(int)$row['atomic_amount'],$row['network']):null;
        return response()->view('layouts.app',[
            'slot'=>new HtmlString(view('paywarr-moneropay::live',[
                'invoice'=>$invoice,'row'=>$row,'remaining'=>$remaining,'paymentAvailable'=>$available,'label'=>$label,'phase'=>$phase,'qr'=>$qr,
            ])->render()),'title'=>$row['network']==='stagenet'?__('Monero sandbox payment'):__('Monero payment'),
        ])->header('Cache-Control','private, no-store')->header('Referrer-Policy','no-referrer');
    }

    public function status(int $invoiceId)
    {
        [$invoice,$row,$remaining,$available,$label,$phase]=$this->attempt($invoiceId);
        // Return the pinned instructions only while the same server-side safety checks pass.
        // This lets a page opened during an outage recover without issuing a new address.
        $payment=$available?[
            'amount'=>AtomicAmount::format((int)$row['atomic_amount']),
            'address'=>$row['address'],
            'qr'=>PaymentUri::qr($row['address'],(int)$row['atomic_amount'],$row['network']),
        ]:null;
        return response()->json(['label'=>$label,'phase'=>$phase,'remaining'=>$remaining,'payment_available'=>$available,
            'payment'=>$payment,'last_checked_at'=>$row['last_checked_at']])
            ->header('Cache-Control','private, no-store')->header('Referrer-Policy','no-referrer');
    }
}
