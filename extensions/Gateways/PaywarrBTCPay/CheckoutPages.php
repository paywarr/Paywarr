<?php
declare(strict_types=1);
namespace Paymenter\Extensions\Gateways\PaywarrBTCPay;

use App\Models\Invoice;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\HtmlString;
use Paymenter\Extensions\Gateways\PaywarrCrypto\CheckoutPolicy;

final class CheckoutPages
{
    private static function qr(string $uri): ?string
    {
        try {
            $svg=(new Writer(new ImageRenderer(new RendererStyle(256),new SvgImageBackEnd())))->writeString($uri);
            return 'data:image/svg+xml;base64,'.base64_encode($svg);
        } catch (\Throwable) { return null; }
    }

    /** The customer's own payment; a test payment belongs to the member of staff who made it. */
    private static function own(string $order): array
    {
        $row=Runtime::find($order);
        abort_if($row===null,404);
        $invoice=Runtime::bound($row)?Invoice::query()->whereKey($row['invoice_id'])->first():null;
        $owner=Runtime::bound($row)?$invoice?->user_id:$row['actor_id'];
        abort_if($owner===null||(int)$owner!==(int)Auth::id(),404);
        return [$row,$invoice];
    }

    /** Instructions are only given while paying them is safe. */
    private static function view(array $row,?Invoice $invoice): array
    {
        $seen=json_decode($row['observation_json']??'null',true)??[];
        $reason=$seen['reason']??''; $left=max(0,(int)$row['expires_at']-now()->timestamp);
        $phase=match ($row['state']) {
            'credited','test_paid'=>'credited',
            'expired'=>'expired',
            'pending'=>in_array($reason,['awaiting_payment','partial'],true)?($left>0?$reason:'closing'):'confirming',
            'review_ready'=>InvoicePolicy::automatic($seen)?'confirming':'review',
            'failed'=>'expired',
            default=>'review',
        };
        $phase=$phase==='awaiting_payment'?'awaiting':$phase;
        $payable=false;
        if (in_array($phase,['awaiting','partial'],true)) {
            try {
                $gateway=Runtime::record((int)$row['gateway_id']);
                $client=Runtime::client($gateway,$row['environment']);
                $settings=Runtime::settings($gateway);
                $payable=empty($seen['unavailable'])&&$gateway->enabled&&Runtime::mode($settings)===$row['environment']&&
                    Runtime::settles($settings,$row['environment'])===Runtime::bound($row)&&
                    $client->url===$row['server_url']&&$client->storeId===$row['store_id']&&
                    InvoicePolicy::address((string)($seen['address']??''),$row['environment'])&&($seen['due']??'0')!=='0'&&
                    ($invoice===null||($invoice->status===Invoice::STATUS_PENDING&&
                        CheckoutPolicy::quote($invoice->currency_code,$invoice->remaining)===['currency'=>$row['currency'],'price'=>$row['price']]));
            } catch (\Throwable) {}
            if (!$payable) { $phase='unavailable'; }
        }
        $payment=null;
        if ($payable) {
            $uri='bitcoin:'.$seen['address'].'?amount='.$seen['due'];
            $bolt=$seen['lightning']??null;
            $lnAmount=InvoicePolicy::decimal($seen['lightning_amount']??null);
            $lnObserved=$seen['lightning_observed_at']??null;
            $lnExpiry=$seen['lightning_expires_at']??null;
            $now=now()->timestamp;
            // Hide only the alternative if its provider evidence is absent/stale.
            // Keep the on-chain quote and existing settlement authority unchanged.
            $lnLeft=0;
            if (is_int($lnObserved)&&$lnObserved>0&&$lnObserved<=$now&&is_int($lnExpiry)&&
                $lnAmount!==null&&$lnAmount!=='0'&&InvoicePolicy::bolt11($bolt,$row['environment'])&&
                (bool)($settings['lightning']??false)) {
                $lnLeft=max(0,min($lnObserved+60,$lnExpiry,(int)$row['expires_at'])-$now);
            }
            if ($lnLeft===0) { $bolt=null; }
            $payment=['amount'=>$seen['due'],'address'=>$seen['address'],'uri'=>$uri,'qr'=>self::qr($uri),
                'lightning'=>$bolt,'lightning_amount'=>$bolt?$lnAmount:null,'lightning_remaining'=>$lnLeft,
                'lightning_uri'=>$bolt?'lightning:'.$bolt:null,'lightning_qr'=>$bolt?self::qr('LIGHTNING:'.strtoupper($bolt)):null];
        }
        $test=!Runtime::bound($row);
        [$label,$notice]=match ($phase) {
            'awaiting'=>[__('Waiting for your payment'),__('Send the amount in one payment before the time runs out. This page updates by itself.')],
            'partial'=>[__('Part of the amount has arrived'),__('We received :paid BTC. Send the rest, shown here, before the time runs out.',['paid'=>$seen['paid']??'0'])],
            'confirming'=>[__('Payment received, waiting for confirmation'),$test
                ?__('Do not send anything more. You can close this page. The test completes after confirmation; the real invoice remains unpaid.')
                :__('Do not send anything more. You can close this page. We will update your invoice when the payment is confirmed.')],
            'credited'=>$test?[__('Test payment confirmed'),__('The test worked. Testnet coins have no value, so the invoice is not paid.')]:
                [__('Invoice paid'),$reason==='overpaid'?__('You sent :excess BTC more than needed. Contact support to have it returned.',['excess'=>$seen['excess']]):__('Thank you. Your payment is confirmed.')],
            'closing','expired'=>[__('The time ran out'),__('Do not pay to the earlier address. Go back to the invoice to get a new one. If you have already paid, contact support.')],
            'unavailable'=>[__('Payment is paused'),__('Do not send a payment right now. This page checks again by itself.')],
            default=>[__('We need to look at this payment'),__('Do not send anything more. Contact support and give them the reference on this page.')],
        };
        // Optional wallet evidence is independent of invoice settlement and never used to approve a payment.
        // A check timestamp denotes an attempted check, not a guarantee of fresh provider evidence.
        $confirmation=null;
        if ($phase==='confirming'||($phase==='credited'&&!empty($seen['chain_only'])&&
            !empty($seen['full'])&&($seen['confirmation_diagnostic']??null)!=='disabled')) {
            $received=InvoicePolicy::decimal($seen['paid']??null);
            $confirmation=['received'=>$received!=='0'?$received:null,
                'checked_at'=>empty($row['last_checked_at'])?null:\Illuminate\Support\Carbon::parse($row['last_checked_at'])->utc()->toIso8601String(),
                'unavailable'=>!empty($seen['unavailable']),
                'complete'=>$phase==='credited',
                'progress'=>empty($seen['unavailable'])?($seen['confirmation_progress']??null):null];
        }
        $receipt=null;
        if (in_array($phase,['confirming','credited'],true)) {
            $received=InvoicePolicy::decimal($seen['paid']??null);
            $first=$seen['first_received_at']??null;
            $first=is_int($first)&&$first>0&&$first<=now()->timestamp?$first:null;
            // Terminal attempts are not refreshed or mutated. updated_at is the recorded completion,
            // not the block's mining time, and for live payments includes successful native credit.
            $completed=$phase==='credited'&&!empty($row['updated_at'])
                ?\Illuminate\Support\Carbon::parse($row['updated_at'])->utc():null;
            $receipt=['received'=>$received!=='0'?$received:null,
                'first_received_at'=>$first?\Illuminate\Support\Carbon::createFromTimestampUTC($first)->toIso8601String():null,
                'completed_at'=>$completed?->toIso8601String(),
                'elapsed_seconds'=>$first?max(0,($completed?->timestamp??now()->timestamp)-$first):null,
                'transactions'=>array_values(array_filter($seen['chain_transactions']??[],static fn($id)=>is_string($id)&&preg_match('/\A[a-f0-9]{64}\z/',$id)))];
        }
        return ['phase'=>$phase,'label'=>$label,'notice'=>$notice,'remaining'=>$left,'payment'=>$payment,'confirmation'=>$confirmation,'receipt'=>$receipt,
            'final'=>in_array($phase,['credited','expired'],true)];
    }

    private static function secure($response)
    {
        return $response->header('Cache-Control','private, no-store')->header('Referrer-Policy','no-referrer');
    }

    public function index(string $order)
    {
        [$row,$invoice]=self::own($order);
        return self::secure(response()->view('layouts.app',['title'=>__('Pay with Bitcoin'),
            'slot'=>new HtmlString(view('paywarr-btcpay::checkout',['row'=>$row,'invoice'=>$invoice,'now'=>self::view($row,$invoice)])->render())]));
    }

    public function status(string $order)
    {
        self::own($order);
        Runtime::refreshDue($order);
        [$row,$invoice]=self::own($order);
        return self::secure(response()->json(self::view($row,$invoice)));
    }

    public function webhook(Request $request,string $environment)
    {
        $body=$request->getContent();
        try { $gateway=Runtime::record(); $secret=Runtime::secret($environment,$gateway); $store=Runtime::settings($gateway)[$environment.'_store']??null; }
        catch (\Throwable) { abort(404); }
        abort_unless(strlen($body)<=65536&&GreenfieldClient::signed($body,$request->header('BTCPay-Sig'),$secret),403);
        $event=json_decode($body,true);
        $id=is_array($event)?($event['invoiceId']??null):null;
        // Other events and other invoices of the store are none of our business, but a valid call.
        if (!is_string($id)||!preg_match('/\A[A-Za-z0-9_-]{1,128}\z/',$id)||($event['storeId']??null)!==$store) { return response()->noContent(); }
        Diagnostics::webhook($gateway,$environment,$id);
        return Runtime::notified($environment,$id)?response()->noContent():response('',503);
    }
}
