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
            'confirming'=>$row['reason']==='verification_unavailable'?__('Payment detected — verification temporarily unavailable'):__('Confirming payment'),
            'verifying'=>__('Awaiting independent wallet verification'),
            'credited'=>__('Payment recorded'),
            'expired'=>__('Expired — contact support if funds were sent'),
            default=>__('Requires review'),
        };
        return [$invoice,$row,$remaining,$available,$label,$phase];
    }

    /** Display-only evidence from the scheduled verifier; never authorizes credit. */
    private static function progress(array $row,string $phase): array
    {
        $seen=$row['first_seen_at']??null;
        $tx=$row['observed_tx_hash']??null;
        $timely=$seen!==null&&(int)$seen>0&&(int)$seen<(int)$row['expires_at']&&
            is_string($tx)&&preg_match('/\A[a-f0-9]{64}\z/',$tx)===1;
        $count=$row['confirmations']??null;
        $count=$count!==null&&is_numeric($count)&&(int)$count>=0&&(int)$count<=10?(int)$count:null;
        return [
            'detected_before_deadline'=>$timely,
            'confirmations'=>$phase==='credited'?10:($timely&&in_array($phase,['confirming','verifying'],true)&&
                $row['reason']!=='verification_unavailable'?$count:null),
        ];
    }

    public function index(int $invoiceId)
    {
        [$invoice,$row,$remaining,$available,$label,$phase]=$this->attempt($invoiceId);
        $qr=$available?PaymentUri::qr($row['address'],(int)$row['atomic_amount'],$row['network']):null;
        return response()->view('layouts.app',[
            'slot'=>new HtmlString(view('paywarr-moneropay::live',[
                'invoice'=>$invoice,'row'=>$row,'remaining'=>$remaining,'paymentAvailable'=>$available,'label'=>$label,'phase'=>$phase,'qr'=>$qr,
                'progress'=>self::progress($row,$phase),
            ])->render()),'title'=>$row['network']==='stagenet'?__('Monero sandbox payment'):__('Monero payment'),
        ])->header('Cache-Control','private, no-store')->header('Referrer-Policy','no-referrer');
    }

    /** Authenticated POST; the browser can request a check, never provide payment evidence. */
    public function refresh(int $invoiceId)
    {
        $this->attempt($invoiceId); // Verify ownership before any provider or wallet RPC.
        $requested=LiveRuntime::refreshDue($invoiceId);
        return $this->statusResponse($invoiceId,['check_requested'=>$requested]);
    }

    public function status(int $invoiceId)
    {
        return $this->statusResponse($invoiceId);
    }

    private function statusResponse(int $invoiceId,array $extra=[])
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
            'payment'=>$payment,'last_checked_at'=>$row['last_checked_at']]+self::progress($row,$phase)+$extra)
            ->header('Cache-Control','private, no-store')->header('Referrer-Policy','no-referrer');
    }
}
