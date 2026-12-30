<?php
declare(strict_types=1);

namespace Paymenter\Extensions\Gateways\PaywarrMoneroPay;

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Paymenter\Extensions\Gateways\PaywarrCrypto\CryptoPages;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\HtmlString;

final class WalletPages
{
    private function authorize(string $network): void
    {
        abort_unless(MoneroAccess::canConfigure(Auth::user())&&Schema::hasTable('paywarr_monero_config')&&
            in_array($network,['stagenet','mainnet'],true),404);
    }

    public static function historyStates(): array
    {
        return [
            'creating'=>__('In progress'),'pending'=>__('Waiting for payment'),
            'confirming'=>__('Waiting for confirmation'),'wallet_pending'=>__('Awaiting wallet verification'),
            'review'=>__('Needs attention'),'expired'=>__('Expired'),'credited'=>__('Paid'),
        ];
    }

    /** Read native invoice attempts, independently of wallet RPC availability. */
    public function history(string $network, array $filters)
    {
        $this->authorize($network);
        $query=DB::table('paywarr_monero_live_attempts')->where('network',$network)->orderByDesc('id')
            ->select(['invoice_id','order_id','network','state','atomic_amount','last_checked_at']);
        if (!empty($filters['state'])) { $query->where('state',$filters['state']); }
        $reference=trim($filters['reference']??'');
        if ($reference!=='') {
            $query->where(function($q)use($reference){
                $q->where('order_id',$reference);
                if (ctype_digit($reference)&&strlen($reference)<=18) { $q->orWhere('invoice_id',(int)$reference); }
            });
        }
        return $query->paginate(50)->appends($filters);
    }

    public function index(string $network)
    {
        $this->authorize($network);
        $filters=request()->validate([
            'state'=>'nullable|in:'.implode(',',array_keys(self::historyStates())),
            'reference'=>'nullable|string|max:100',
        ]);
        $history=$this->history($network,$filters);
        return response()->view('layouts.app',[
            'slot'=>new HtmlString(view('paywarr-moneropay::wallet',[
                'network'=>$network,'history'=>$history,'filters'=>$filters,'states'=>self::historyStates(),
                'invoiceLinks'=>CryptoPages::invoiceLinks(array_column($history->items(),'invoice_id')),
            ])->render()),
            'title'=>__('MoneroPay wallet'),'sidebar'=>true,
        ])->header('Cache-Control','private, no-store')->header('Referrer-Policy','no-referrer');
    }

    public function status(string $network)
    {
        $this->authorize($network);
        $data=RateLimiter::attempt('paywarr:monero-wallet-overview:'.$network.':'.Auth::id(),3,
            static function()use($network):array {
                try {
                    return ['available'=>true,'checked_at'=>now()->toIso8601String()]+WalletRpc::configured($network)->overview();
                } catch (\Throwable) {
                    // Never disclose endpoints, credentials or misleading zero balances.
                    return ['available'=>false,'network'=>$network];
                }
            },60);
        if ($data===false) { $data=['available'=>false,'network'=>$network]; }
        return response()->json($data,$data['available']?200:503)
            ->header('Cache-Control','private, no-store')->header('Referrer-Policy','no-referrer');
    }
}
