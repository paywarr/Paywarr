<?php
declare(strict_types=1);
namespace Paymenter\Extensions\Gateways\PaywarrBTCPay;

use App\Enums\InvoiceTransactionStatus;
use App\Models\InvoiceTransaction;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\HtmlString;
use Paymenter\Extensions\Gateways\PaywarrCrypto\CryptoPages;

final class Pages
{
    public static function canView($user): bool { return CryptoPages::canView($user); }
    private function result(string $message) { return redirect()->route('extensions.paywarr-btcpay.admin')->with('btcpay_message',__($message)); }
    private static function confirmationHelp(array $seen): string
    {
        if (!empty($seen['unavailable'])) { return __('Confirmation count unavailable.'); }
        if (isset($seen['confirmation_progress'])) {
            return __('Confirmations: :count/:required',$seen['confirmation_progress']);
        }
        return match ($seen['confirmation_diagnostic']??null) {
            'disabled'=>__('The block confirmation counter is disabled. Enable it in the gateway settings.'),
            'unauthorized','forbidden'=>__('Cannot read wallet confirmations. Check the API key has View wallet permission for this store and that the access proxy permits the request.'),
            'unknown_policy'=>__('BTCPay did not return a supported invoice confirmation policy.'),
            'not_found'=>__('The transaction is not available in the store wallet yet.'),
            'invalid_response'=>__('BTCPay returned an invalid wallet confirmation response.'),
            'unsupported_receipt'=>__('This receipt does not support an on-chain confirmation count.'),
            'transport','provider_unavailable','rate_limited','redirect'=>__('The wallet confirmation request failed. Check the BTCPay server and access proxy.'),
            default=>__('Confirmation count unavailable.'),
        };
    }

    /** @return array{string,string} What happened, and what staff should do about it. */
    private static function explain(array $row,array $seen): array
    {
        if ($row['state']==='credited') {
            $help=($seen['reason']??'')==='overpaid'?__('Overpaid by :excess BTC. Refund it from BTCPay Server if the customer asks.',['excess'=>$seen['excess']??'0']):'';
            if (!empty($seen['chain_only'])) { $help=trim($help.' '.self::confirmationHelp($seen)); }
            return [__('Paid'),$help];
        }
        if ($row['state']==='review_ready') {
            return ($seen['reason']??'')==='paid_late'?[__('Paid too late'),__('The full amount arrived after the time ran out. Check it in BTCPay Server, then approve it or refund it.')]:
                [__('Ready to be recorded'),__('The payment is confirmed. It is recorded by itself when the gateway is on and set to the same network.')];
        }
        return match ($row['state']) {
            'pending'=>match ($seen['reason']??'') {
                'partial'=>[__('Part paid'),__('The customer is shown the rest to pay.')],
                'confirming','late_confirming'=>[__('Waiting for confirmation'),self::confirmationHelp($seen)],
                default=>[__('Waiting for payment'),''],
            },
            'test_paid'=>[__('Test paid'),__('Test payments never pay an invoice.').(!empty($seen['chain_only'])?' '.self::confirmationHelp($seen):'')],
            'expired'=>[__('Expired'),__('Nothing was received.')],
            'failed'=>[__('Not started'),__('BTCPay Server could not be used. The customer can try again.')],
            'creating','new','crediting'=>[__('In progress'),''],
            default=>[__('Needs attention'),match ($seen['reason']??'') {
                'partial_expired'=>__('Only part of the amount arrived before the time ran out. Agree with the customer, then refund it or record it on the invoice.'),
                'credit_conflict'=>__('The money arrived, but the invoice was changed, cancelled or already paid, or the transaction was used before. Compare both, then refund it or record it by hand.'),
                'configuration_changed'=>__('The server or store was changed after the customer got the address. Change it back to check this payment.'),
                'settlement_regressed'=>__('A confirmed payment is no longer confirmed. Check the transaction in BTCPay Server.'),
                'provider_exception'=>__('The invoice was changed by hand in BTCPay Server. Check it there.'),
                default=>__('The details from BTCPay Server do not match what the customer was asked to pay. Check the invoice there.'),
            }],
        };
    }

    /** Read Paymenter's native balance, never infer payout completion from local accounting. */
    private static function nativeRefunds(array $rows): array
    {
        if (!Schema::hasColumn('invoice_transactions','refunded_amount')) { return []; }
        $ids=[];
        foreach ($rows as $row) {
            if ($row['environment']==='live'&&$row['state']==='credited') { $ids[]='paywarr-btcpay-'.$row['order_id']; }
        }
        if ($ids===[]) { return []; }
        $transactions=InvoiceTransaction::query()->whereIn('transaction_id',$ids)->get()->groupBy('transaction_id');
        $balances=[];
        foreach ($rows as $row) {
            if ($row['environment']!=='live'||$row['state']!=='credited') { continue; }
            $matches=$transactions->get('paywarr-btcpay-'.$row['order_id']);
            if ($matches===null||$matches->count()!==1) { continue; }
            $transaction=$matches->first();
            if ($transaction===null||(int)$transaction->invoice_id!==(int)$row['invoice_id']||
                (int)$transaction->gateway_id!==(int)$row['gateway_id']||$transaction->status!==InvoiceTransactionStatus::Succeeded||
                InvoicePolicy::decimal((string)$transaction->amount)!==InvoicePolicy::decimal($row['price'])||
                $transaction->refunded_amount===null) { continue; }
            try { $balances[$row['order_id']]=RefundPolicy::balance((string)$transaction->amount,(string)$transaction->refunded_amount); }
            catch (\InvalidArgumentException) { /* An inconsistent native amount remains unknown. */ }
        }
        return $balances;
    }

    public function index()
    {
        abort_unless(self::canView(Auth::user()),404);
        $gateway=null; $networks=[]; $mode='disabled';
        try {
            $gateway=Runtime::record(); $settings=Runtime::settings($gateway); $mode=$gateway->enabled?Runtime::mode($settings):'disabled';
            foreach (['live','test'] as $environment) {
                try { $server=Runtime::client($gateway,$environment)->url; } catch (\Throwable) { $server=null; }
                $networks[$environment]=['server'=>$server,'webhook'=>Runtime::secret($environment)!=='','counter'=>Runtime::confirmationCounterEnabled($settings,$environment)];
            }
        } catch (\Throwable) {}
        $filters=request()->validate([
            'network'=>'nullable|in:live,test',
            'state'=>'nullable|in:pending,review,review_ready,credited,test_paid,expired,failed',
            'reference'=>'nullable|string|max:100',
        ]);
        $history=Runtime::historyQuery((int)Auth::id());
        if (!empty($filters['network'])) { $history->where('environment',$filters['network']); }
        if (!empty($filters['state'])) { $history->where('state',$filters['state']); }
        if (!empty($filters['reference'])) {
            $reference=trim($filters['reference']);
            if ($reference!=='') {
                $history->where(function($q)use($reference) {
                    $q->where('order_id',$reference)->orWhere('provider_id',$reference);
                    if (ctype_digit($reference)&&strlen($reference)<=18) { $q->orWhere('invoice_id',(int)$reference); }
                });
            }
        }
        $pagination=$history->paginate(50)->appends($filters);
        $rows=array_map(static function(array $row) {
            $seen=json_decode($row['observation_json']??'null',true)??[];
            [$label,$help]=self::explain($row,$seen);
            return $row+['seen'=>$seen,'label'=>$label,'help'=>$help,'attention'=>$row['state']==='review'||($seen['reason']??'')==='paid_late'&&$row['state']==='review_ready'];
        },array_map(static fn($row)=>(array)$row,$pagination->items()));
        return view('layouts.app',['slot'=>new HtmlString(view('paywarr-btcpay::admin',[
            'rows'=>$rows,'pagination'=>$pagination,'filters'=>$filters,'mode'=>$mode,'sandbox'=>$gateway!==null&&Runtime::settles(Runtime::settings($gateway),'test'),'networks'=>$networks,'gateway'=>$gateway,'nativeRefunds'=>self::nativeRefunds($rows),
            'canConfigure'=>CryptoPages::canConfigure(Auth::user()),'canApprove'=>CryptoPages::canApprove(Auth::user()),
        ])->render()),'title'=>__('Bitcoin payments')]);
    }
    public function connection(Request $request)
    {
        abort_unless(CryptoPages::canConfigure(Auth::user()),404);
        $data=$request->validate(['environment'=>'required|in:live,test']);
        try {
            $gateway=Runtime::record(); $client=Runtime::client($gateway,$data['environment']);
            if (!$client->check()) { return $this->result('Store response did not match the saved store ID or invoice list.'); }
            if (!Runtime::confirmationCounterEnabled(Runtime::settings($gateway),$data['environment'])) {
                return $this->result('Store and invoice list are accessible. The block confirmation counter is disabled.');
            }
            try {
                if ($client->checkWallet()) { return $this->result('Store, invoices and wallet are readable. Synchronization and payment readiness still need verification.'); }
                $diagnostic='invalid_response';
            } catch (\Throwable $error) { $diagnostic=GreenfieldClient::diagnostic($error); }
            return redirect()->route('extensions.paywarr-btcpay.admin')->with('btcpay_message',
                __('Store and invoices are accessible.').' '.self::confirmationHelp(['confirmation_diagnostic'=>$diagnostic]));
        } catch (\Throwable $error) {
            return $this->result(match (GreenfieldClient::diagnostic($error)) {
                'redirect'=>'The API returned a redirect. Check the HTTPS address and any access proxy or login requirement.',
                'unauthorized'=>'BTCPay rejected authentication. Check the saved API key and access proxy.',
                'forbidden'=>'Access denied. Check store-scoped API permissions and access proxy rules.',
                'not_found'=>'The API or store was not found. Check the server address and store ID.',
                'rate_limited'=>'BTCPay is rate limited. Try the connection test later.',
                'provider_unavailable'=>'BTCPay or its proxy is unavailable. Check the server and node status.',
                'transport'=>'Could not connect. Check DNS, TLS, Docker networking and server availability.',
                'invalid_response'=>'The API returned an unexpected response. Check proxy and BTCPay version.',
                default=>'Check the saved server address, store ID and encrypted API key.',
            });
        }
    }
    public function refresh(Request $request)
    {
        abort_unless(self::canView(Auth::user()),404);
        $data=$request->validate(['order'=>'required|string|max:100']);
        $row=Runtime::find($data['order']);
        abort_if(!$row||($row['environment']==='test'&&(int)$row['actor_id']!==(int)Auth::id()),404);
        try {
            $fresh=Runtime::refresh($data['order']);
            return $this->result(Runtime::unavailable($fresh)?'Payment status unavailable.':'Payment status refreshed.');
        }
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
