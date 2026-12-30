<?php
declare(strict_types=1);

namespace Paymenter\Extensions\Gateways\PaywarrMoneroPay;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\HtmlString;

final class StagePages
{
    private function actor(): int
    {
        abort_unless(MoneroAccess::canConfigure(Auth::user()) && Schema::hasTable('paywarr_monero_stage_attempts'),404);
        return (int)Auth::id();
    }

    private function result(string $message,?string $order=null)
    {
        return redirect()->route('extensions.paywarr-moneropay.stage', $order===null?[]:['order'=>$order])
            ->with('monero_stage_message',__($message));
    }

    public static function historyStates(): array
    {
        return [
            'creating'=>__('In progress'),'pending'=>__('Awaiting test payment'),
            'confirming'=>__('Confirming'),'test_paid'=>__('Test payment detected and unlocked'),
            'expired'=>__('Expired'),'review'=>__('Requires review'),
        ];
    }

    public function index(Request $request)
    {
        $actor=$this->actor();
        $order=$request->query('order');
        abort_if($order!==null && (!is_string($order)||!preg_match('/\Apw-xmr-stage-[a-f0-9]{32}\z/',$order)),404);
        $selected=$order===null?null:StageRuntime::find($actor,$order);
        abort_if($order!==null && $selected===null,404);
        $filters=$request->validate([
            'state'=>'nullable|in:'.implode(',',array_keys(self::historyStates())),
            'reference'=>['nullable','string','regex:/\Apw-xmr-stage-[a-f0-9]{32}\z/'],
            'page'=>'nullable|integer|min:1|max:1000000',
        ]);
        $page=(int)($filters['page']??1);
        unset($filters['page']);
        $history=StageRuntime::historyPage($actor,$filters,$page)->appends($filters+($order===null?[]:['order'=>$order]));
        $configured=false; $paymentAvailable=false; $qr=null;
        try {
            $client=MoneroPayClient::configured(); $wallet=WalletRpc::configured(); $configured=true;
            if ($selected && $selected['state']==='pending' && $selected['endpoint']===$client->url && $selected['wallet_identity']===$wallet->identity &&
                strtotime((string)$selected['expires_at'])>now()->timestamp && MoneroPayClient::stageAddress($selected['address'])) {
                $paymentAvailable=true;
                $qr=PaymentUri::qr($selected['address'],(int)$selected['atomic_amount']);
            }
        } catch (\Throwable) {}
        return response()->view('layouts.app',[
            'slot'=>new HtmlString(view('paywarr-moneropay::stage',[
                'history'=>$history,'filters'=>$filters,'states'=>self::historyStates(),'selected'=>$selected,'configured'=>$configured,
                'paymentAvailable'=>$paymentAvailable,'qr'=>$qr,'ratesConfigured'=>MarketRates::configured(),
            ])->render()),'title'=>__('MoneroPay Stagenet'),'sidebar'=>true,
        ])->header('Cache-Control','private, no-store')->header('Referrer-Policy','no-referrer');
    }

    public function status(string $order)
    {
        $actor=$this->actor();
        abort_unless(preg_match('/\Apw-xmr-stage-[a-f0-9]{32}\z/',$order),404);
        $row=StageRuntime::find($actor,$order);
        abort_if($row===null,404);
        $remaining=max(0,strtotime((string)$row['expires_at'])-now()->timestamp);
        $available=false;
        try {
            $available=$remaining>0 && $row['state']==='pending' &&
                $row['endpoint']===MoneroPayClient::configured()->url &&
                $row['wallet_identity']===WalletRpc::configured()->identity &&
                MoneroPayClient::stageAddress($row['address']);
        } catch (\Throwable) {}
        $label=$row['state']==='pending' && $remaining===0?__('Expired — refresh status'):match($row['state']) {
            'pending'=>__('Awaiting test payment'), 'confirming'=>__('Confirming'),
            'test_paid'=>__('Test payment detected and unlocked'), 'expired'=>__('Expired'),
            default=>__('Requires review'),
        };
        return response()->json(['label'=>$label,'remaining'=>$remaining,'payment_available'=>$available,
            'last_checked_at'=>$row['last_checked_at']])
            ->header('Cache-Control','private, no-store')->header('Referrer-Policy','no-referrer');
    }

    public function connection()
    {
        $this->actor();
        try { $healthy=MoneroPayClient::configured()->healthy() && WalletRpc::configured()->height()>0; } catch (\Throwable) { $healthy=false; }
        return $this->result($healthy?'Stagenet API reachable. Confirm wallet network separately.':'Stagenet connection failed.');
    }

    public function create(Request $request)
    {
        $actor=$this->actor();
        $data=$request->validate(['amount'=>['required','string','max:16','regex:/\A(?:0|[1-9][0-9]{0,2})(?:\.[0-9]{1,12})?\z/']]);
        try {
            $order=StageRuntime::begin($actor,$data['amount'],MoneroPayClient::configured(),WalletRpc::configured());
            return $this->result('Stagenet payment request created. Never send mainnet funds.',$order);
        } catch (\Throwable) {
            return $this->result('Could not create test request. Inspect history before retrying.');
        }
    }

    public function createFiat(Request $request)
    {
        $actor=$this->actor();
        $data=$request->validate([
            'currency'=>'required|in:DKK,EUR,USD',
            'fiat_price'=>['required','string','regex:/\A(?:0|[1-9][0-9]{0,7})(?:\.[0-9]{1,2})?\z/'],
        ]);
        try {
            $order=StageRuntime::beginFiat($actor,$data['currency'],$data['fiat_price'],MoneroPayClient::configured(),WalletRpc::configured());
            return $this->result('Test fiat quote locked. Never send mainnet funds.',$order);
        } catch (\Throwable) {
            return $this->result('Fresh XMR quote or test request unavailable. Inspect history before retrying.');
        }
    }

    public function refresh(Request $request)
    {
        $actor=$this->actor();
        $data=$request->validate(['order'=>['required','string','regex:/\Apw-xmr-stage-[a-f0-9]{32}\z/']]);
        abort_unless(StageRuntime::find($actor,$data['order']),404);
        try {
            StageRuntime::refresh($actor,$data['order'],MoneroPayClient::configured(),WalletRpc::configured());
            return $this->result('Test receipt checked.',$data['order']);
        } catch (\Throwable) {
            return $this->result('Test receipt unavailable.',$data['order']);
        }
    }
}
