<?php
declare(strict_types=1);
namespace Paymenter\Extensions\Gateways\PaywarrBTCPay;

use Closure;
use RuntimeException;
use Illuminate\Support\Facades\Http;

final class GreenfieldClient
{
    /** Block confirmations and BTCPay's name for them. Accepting none is deliberately left out. */
    public const SPEED=[1=>'MediumSpeed',2=>'LowMediumSpeed',6=>'LowSpeed'];
    public readonly string $url;
    public function __construct(string $url,public readonly string $storeId,#[\SensitiveParameter] private readonly string $key,private readonly Closure $transport)
    {
        $this->url=rtrim($url,'/');
        $parts=parse_url($this->url);
        if (!filter_var($url,FILTER_VALIDATE_URL)||strlen($url)>512||preg_match('/[\x00-\x20\x7f\\\\]/',$url)||
            ($parts['scheme']??null)!=='https'||empty($parts['host'])||isset($parts['user'])||isset($parts['pass'])||
            isset($parts['query'])||isset($parts['fragment'])||!preg_match('/\A[A-Za-z0-9_-]{1,128}\z/',$storeId)||
            !preg_match('/\A[\x21-\x7e]{1,4096}\z/',$key)) { throw new RuntimeException('Invalid Greenfield configuration'); }
    }
    public static function http(string $url,string $store,#[\SensitiveParameter] string $key): self
    {
        return new self($url,$store,$key,static function($verb,$url,$headers,$body): array {
            try {
                $optional=str_contains($url,'/wallet/transactions');
                $req=Http::withHeaders($headers)->asJson()->connectTimeout($optional?3:5)->timeout($optional?3:15)->withOptions(['allow_redirects'=>false]);
                $res=$verb==='POST'?$req->post($url,$body):$req->get($url);
            } catch (\Throwable) { throw new RuntimeException('BTCPay transport unavailable', 1001); }
            // Only status codes, never response bodies, redirect URLs or exception details.
            if (!$res->successful()) { throw new RuntimeException('BTCPay HTTP failure', $res->status()); }
            if (!is_array($res->json())) { throw new RuntimeException('Invalid Greenfield response', 1002); }
            return $res->json();
        });
    }
    /** Safe diagnostic categories for staff; never display raw transport exceptions. */
    public static function diagnostic(\Throwable $error): string
    {
        $code=$error->getCode();
        return match (true) {
            $code>=300&&$code<400=>'redirect',
            $code===401=>'unauthorized',
            $code===403=>'forbidden',
            $code===404=>'not_found',
            $code===429=>'rate_limited',
            $code>=500&&$code<600=>'provider_unavailable',
            $code===1001=>'transport',
            $code===1002=>'invalid_response',
            default=>'configuration_or_evidence',
        };
    }

    private function request(string $verb,string $path,array $body=[],bool $invoiceResource=false): array
    {
        return ($this->transport)($verb,$this->url.'/api/v1'.($invoiceResource?'':'/stores/'.$this->storeId).$path,
            ['Authorization'=>'token '.$this->key,'Accept'=>'application/json'],$body);
    }
    public function check(): bool
    {
        $store=$this->request('GET','');
        return ($store['id']??null)===$this->storeId && array_is_list($this->request('GET','/invoices?take=1'));
    }
    /** BTCPay 2.5.1: existing store-settings permission, no config or wallet secrets requested. */
    public function enabledMethods(): array
    {
        $methods=$this->request('GET','/payment-methods?onlyEnabled=true&includeConfig=false');
        if (!array_is_list($methods)) { throw new RuntimeException('Invalid payment methods',1002); }
        $enabled=[];
        foreach ($methods as $method) {
            if (!is_array($method)||!is_string($method['paymentMethodId']??null)||!is_bool($method['enabled']??null)) {
                throw new RuntimeException('Invalid payment method',1002);
            }
            if ($method['enabled']) { $enabled[]=$method['paymentMethodId']; }
        }
        return $enabled;
    }

    /** Server-reported sync only, not payment or incoming-liquidity evidence. */
    public function synchronized(): bool
    {
        $info=$this->request('GET','/server/info',[],true);
        if (!is_bool($info['fullySynched']??null)) { throw new RuntimeException('Invalid server info',1002); }
        return $info['fullySynched'];
    }

    /** Probe only read access, without returning wallet data to staff or callers. */
    public function checkWallet(): bool
    {
        return array_is_list($this->request('GET','/payment-methods/BTC-CHAIN/wallet/transactions?limit=1'));
    }
    private function id(string $id): string
    {
        if (!preg_match('/\A[A-Za-z0-9_-]{1,128}\z/',$id)) { throw new RuntimeException('Invalid invoice ID'); }
        return $id;
    }
    public function checkout(string $url): string
    {
        if (!str_starts_with($url,$this->url.'/i/')||!preg_match('/\A[A-Za-z0-9_-]{1,128}\z/',substr($url,strlen($this->url.'/i/')))) {
            throw new RuntimeException('Unexpected checkout URL');
        }
        return $url;
    }
    public function create(array $attempt,?string $return=null,bool $lightning=false,int $confirmations=6): array
    {
        if ($attempt['store_id']!==$this->storeId) { throw new RuntimeException('Store mismatch'); }
        $checkout=['paymentMethods'=>$lightning?['BTC-CHAIN','BTC-LN']:['BTC-CHAIN'],'defaultPaymentMethod'=>'BTC-CHAIN',
            'lazyPaymentMethods'=>false,'paymentTolerance'=>0,'speedPolicy'=>self::SPEED[$confirmations]];
        if ($return!==null) { $checkout['redirectURL']=$return; }
        $remote=$this->request('POST','/invoices',['amount'=>$attempt['price'],'currency'=>$attempt['currency'],
            'metadata'=>['orderId'=>$attempt['order_id']],'checkout'=>$checkout]);
        $id=$this->id($remote['id']??'');
        if (($remote['status']??null)!=='New'||!InvoicePolicy::matches(array_replace($attempt,['provider_id'=>$id]),$remote)) {
            throw new RuntimeException('Unexpected Greenfield invoice');
        }
        if (($remote['checkout']['speedPolicy']??$checkout['speedPolicy'])!==$checkout['speedPolicy']) { throw new RuntimeException('Confirmation policy not applied'); }
        if ($this->checkout($remote['checkoutLink']??'')!==$this->url.'/i/'.$id) { throw new RuntimeException('Checkout ID mismatch'); }
        return $remote;
    }
    /** BTCPay signs the raw body: "sha256=" and an HMAC with the webhook's own secret. */
    public static function signed(string $body,?string $signature,#[\SensitiveParameter] string $secret): bool
    {
        return $secret!==''&&is_string($signature)&&hash_equals('sha256='.hash_hmac('sha256',$body,$secret),$signature);
    }
    public function fetch(string $id): array { return $this->request('GET','/invoices/'.$this->id($id),[],true); }

    /**
     * Read-only quote for a verified stored invoice. Use a separate refund-scoped
     * credential; this does not create a claim, approve a payout or book a refund.
     */
    public function refundQuote(array $attempt,string $method): array
    {
        if (($attempt['store_id']??null)!==$this->storeId||
            !in_array($method,['BTC-CHAIN','BTC-LN'],true)||!is_string($attempt['provider_id']??null)) {
            throw new RuntimeException('Invalid refund context');
        }
        $id=$this->id($attempt['provider_id']);
        $invoice=$this->fetch($id);
        if (!InvoicePolicy::matches($attempt,$invoice)||($invoice['status']??null)!=='Settled'||
            !in_array($invoice['additionalStatus']??null,['None','PaidLate','PaidOver'],true)) {
            throw new RuntimeException('Refund invoice mismatch');
        }
        $quote=$this->request('GET','/invoices/'.$id.'/refund/'.$method,[],true);
        $value=InvoicePolicy::decimal($quote['invoiceAmount']??null);
        $price=InvoicePolicy::decimal($attempt['price']);
        $over=$invoice['additionalStatus']==='PaidOver';
        if (($quote['paymentCurrency']??null)!=='BTC'||($quote['invoiceCurrency']??null)!==$attempt['currency']||
            $value===null||$price===null||($value!==$price&&(!$over||InvoicePolicy::compare($value,$price)<0))) {
            throw new RuntimeException('Refund quote mismatch');
        }
        foreach (['paymentAmountThen','paymentAmountNow'] as $field) {
            $value=InvoicePolicy::decimal($quote[$field]??null);
            if ($value===null||$value==='0'||InvoicePolicy::compare($value,'21000000')>0) {
                throw new RuntimeException('Invalid refund quote amount');
            }
        }
        // BTCPay returns null for no excess and reports the fiat value of what was actually paid.
        $excess=$quote['overpaidPaymentAmount']??null;
        $amount=$excess===null?'0':InvoicePolicy::decimal($excess);
        if ($amount===null||($over?$amount==='0':$amount!=='0')||
            InvoicePolicy::compare($amount,$quote['paymentAmountThen'])>=0) {
            throw new RuntimeException('Invalid overpayment quote');
        }
        return $quote;
    }

    /** Display only: read the actual invoice policy and the least-confirmed accounted transaction.
     * Never supply settlement evidence or assume that a missing count means zero.
     */
    public function confirmationProgress(array $invoice,array $evidence,?string &$diagnostic=null): ?array
    {
        $diagnostic='unsupported_receipt';
        $required=array_search($invoice['checkout']['speedPolicy']??null,self::SPEED,true)?:null;
        $ids=$evidence['chain_transactions']??[];
        if ($required===null) { $diagnostic='unknown_policy'; return null; }
        if (empty($evidence['chain_only'])||empty($evidence['full'])||
            $ids===[]||count($ids)>4) { return null; }
        $minimum=null;
        foreach ($ids as $id) {
            if (!is_string($id)||!preg_match('/\A[a-f0-9]{64}\z/',$id)) { return null; }
            try { $tx=$this->request('GET','/payment-methods/BTC-CHAIN/wallet/transactions/'.$id); }
            catch (\Throwable $error) { $diagnostic=self::diagnostic($error); return null; }
            $diagnostic='invalid_response';
            $raw=$tx['confirmations']??null;
            if (($tx['transactionHash']??null)!==$id||
                !(is_string($raw)||is_int($raw))||!preg_match('/\A[0-9]{1,9}\z/',(string)$raw)) { return null; }
            $count=(int)$raw;
            if (($tx['status']??null)!==($count===0?'Unconfirmed':'Confirmed')) { return null; }
            $minimum=$minimum===null?$count:min($minimum,$count);
        }
        $diagnostic=null;
        return ['count'=>$minimum,'required'=>$required];
    }

    public function methods(string $id): array { return $this->request('GET','/invoices/'.$this->id($id).'/payment-methods',[],true); }
}
