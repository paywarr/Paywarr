<?php
declare(strict_types=1);
namespace Paymenter\Extensions\Gateways\PaywarrBTCPay;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\HtmlString;
use Paymenter\Extensions\Gateways\PaywarrCrypto\CryptoPages;
use Paymenter\Extensions\Gateways\PaywarrCrypto\CheckoutPolicy;

final class Pages
{
    public static function canView($user): bool { return CryptoPages::canView($user); }
    private function result(string $message) { return redirect()->route('extensions.paywarr-btcpay.admin')->with('btcpay_message',__($message)); }
    public function index()
    {
        abort_unless(self::canView(Auth::user()),404);
        return view('layouts.app',['slot'=>new HtmlString(view('paywarr-btcpay::admin',[
            'rows'=>Runtime::history((int)Auth::id()),'canConfigure'=>CryptoPages::canConfigure(Auth::user()),
            'canApprove'=>CryptoPages::canApprove(Auth::user()),
        ])->render()),'title'=>__('BTCPay administration')]);
    }
    public function key(Request $request)
    {
        abort_unless(CryptoPages::canConfigure(Auth::user()),404);
        $data=['environment'=>$request->input('environment'),'api_key'=>$request->input('api_key')];
        if (!in_array($data['environment'],['live','test'],true)||!is_string($data['api_key'])||!preg_match('/\A[\x21-\x7e]{1,4096}\z/',$data['api_key'])) { return $this->result('Invalid API key'); }
        try {
            Runtime::record()->settings()->updateOrCreate(['key'=>$data['environment'].'_api_key'],
                ['encrypted'=>true,'type'=>'string','value'=>$data['api_key']]);
            return $this->result('API key saved.');
        } catch (\Throwable) { return $this->result('Could not save API key.'); }
    }
    public function connection(Request $request)
    {
        abort_unless(CryptoPages::canConfigure(Auth::user()),404);
        $data=$request->validate(['environment'=>'required|in:live,test']);
        try { $ok=Runtime::client(Runtime::record(),$data['environment'])->check(); } catch (\Throwable) { $ok=false; }
        return $this->result($ok?'Store and invoice API reachable. Check wallet separately.':'Connection failed.');
    }
    public function testCheckout(Request $request)
    {
        abort_unless(CryptoPages::canConfigure(Auth::user()),404);
        $data=$request->validate(['price'=>['required','string','regex:/\A[0-9]{1,8}(?:\.[0-9]{1,2})?\z/'],
            'currency'=>'required|in:DKK,EUR,USD,GBP,SEK,NOK,CHF,CAD,AUD']);
        try {
            $link=Runtime::begin(Runtime::record(),'test',CheckoutPolicy::quote($data['currency'],$data['price']),
                null,(int)Auth::id(),route('extensions.paywarr-btcpay.admin'));
            return redirect()->away($link);
        } catch (\Throwable) { return $this->result('Test checkout failed or requires review. Check your testnet store and wallet.'); }
    }
    public function refresh(Request $request)
    {
        abort_unless(self::canView(Auth::user()),404);
        $data=$request->validate(['order'=>'required|string|max:100']);
        $row=Runtime::find($data['order']);
        abort_if(!$row||($row['environment']==='test'&&(int)$row['actor_id']!==(int)Auth::id()),404);
        try { Runtime::refresh($data['order']); return $this->result('Payment status refreshed.'); }
        catch (\Throwable) { return $this->result('Payment status unavailable.'); }
    }
    public function approve(Request $request)
    {
        abort_unless(CryptoPages::canApprove(Auth::user()),404);
        $data=$request->validate(['order'=>'required|string|max:100','fingerprint'=>'required|string|size:64','confirm_chain'=>'accepted']);
        try { Runtime::approve($data['order'],$data['fingerprint'],(int)Auth::id()); return $this->result('Live payment recorded.'); }
        catch (\Throwable) { return $this->result('Payment not approved. Check the invoice and evidence.'); }
    }
}
